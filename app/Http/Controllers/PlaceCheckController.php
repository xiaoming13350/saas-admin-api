<?php

namespace App\Http\Controllers;

use App\Models\Place;
use Illuminate\Http\Request;
use App\Models\PlaceCheck;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use App\Services\PlaceCheckService;
use App\Services\WorkOrderService;

class PlaceCheckController extends Controller
{
    /**
     * @var PlaceCheckService 场地申请服务
     */
    protected $PlaceCheckService;
    /**
     * @var WorkOrderService 工单服务
     */
    protected $workOrderService;

    public function __construct(PlaceCheckService $PlaceCheckService, WorkOrderService $workOrderService)
    {
        $this->PlaceCheckService = $PlaceCheckService;
        $this->workOrderService = $workOrderService;
    }


    /**
     * Notes: 预约场地列表
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function place()
    {
        $data = $this->PlaceCheckService->getPlace();
        return jsonSuccessReturn($data);
    }


    /**
     * Notes: 我发起的预约列表
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $admin = auth('api')->user();
        $data = $this->PlaceCheckService->getMyList($admin->id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:预约详情接口（小程序）
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function info(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $reservation = $this->PlaceCheckService->info($id);
            if ($reservation) {
                return jsonSuccessReturn($reservation);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

    }


    /**
     * Notes: 申请列表接口（后台）
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function list(Request $request)
    {
        $param = [
            'page' => $request->input('page', ''),
            'limit' => $request->input('limit', ''),
            'name' => $request->input('name', ''),
            'place_id' => $request->input('place_id'),
            'is_approve' => $request->input('is_approve'),
            'status' => $request->input('status', '')
        ];

        $data = $this->PlaceCheckService->getList($param);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:待审批预约id接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingId()
    {
        $user = auth('api')->user();
        $data = $this->PlaceCheckService->pending($user->id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 新增接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function create(Request $request)
    {
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }


        $placeName = $request->input('place_name');
        if (!$placeName) {
            return jsonErrorReturn('fail', '场地名称不能为空！');
        }

        $preData = $request->input('pre_data');
        if (!$preData && !is_array($preData)) {
            return jsonErrorReturn('fail', '申请参数错误！');
        }

        foreach ($preData as $val) {
            $info = [
                'applicant' => $admin->id,
                'place_name' => $placeName,
                'pre_date' => $val['pre_date'],
                'started_at' => $val['started_at'],
                'end_at' => $val['end_at'],
                'useto' => $val['useto'],
                'people_count' => $val['people_count'],
                'content' => $val['content'],
                'step' => 1,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];

            if (!empty($info['started_at']) && !empty($info['end_at'])) {
                if ($info['started_at'] > $info['end_at']) {
                    return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
                }
            } else {
                return jsonErrorReturn('fail', '起止时间不能为空！');
            }

            //获取审批人
            $approval = $this->PlaceCheckService->getApprover($admin->id, 22, $admin->department_id);
            if (!$approval) {
                return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
            }

            try {
                DB::beginTransaction();
                $info['approver'] = json_encode($approval);
                $reservation = $this->PlaceCheckService->create($info);
                if ($reservation) {//生成Reservation审批单
                    $isApprove = 2;
                    $stepCount = 1;
                    foreach ($approval as $val) {
                        $appoversInfo = explode('-', $val);
                        $appovers = $appoversInfo[0];
                        $step = $appoversInfo[1];
                        if (!$appovers) {
                            $completeOrder = [
                                'user_id' => 0,
                                'applicant' => $admin->id,
                                'real_id' => $reservation->id,
                                'table_name' => 'place_check',
                                'created_at' => now(),
                                'updated_at' => now(),
                                'step' => $step,
                                'status' => 2,
                            ];
                            $this->workOrderService->createComplete($completeOrder);
                            $stepCount++;
                        } else {
                            $isApprove = 1;
                            break;
                        }
                    }

                    $Reservation = PlaceCheck::find($reservation->id);
                    if ($isApprove == 2) {
                        $Reservation->update(['updated_at' => now(), 'status' => 2, 'step' => count($approval), 'is_approve' => 2]);
                    } else {
                        $Reservation->update(['updated_at' => now(), 'step' => $stepCount]);
                    }
                    //生成工单
                    $order = [
                        'user_id' => $appovers,
                        'applicant' => $admin->id,
                        'real_id' => $Reservation->id,
                        'table_name' => 'place_check',
                        'created_at' => now(),
                        'updated_at' => now(),
                        'status' => $isApprove == 2 ? 2 : 1,
                        'step' => $step,
                    ];
                    $bool = $this->workOrderService->createOrUpdate($order);
                    if ($bool) {
                        
                    } else {
                        DB::rollback();
                        return jsonErrorReturn('fail', '工单生成失败，提交失败！');
                    }
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '提交失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }
        }
        DB::commit();
        return jsonSuccessReturn([], '提交成功');
    }


    /**
     * Notes:查看接口（后台）
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $Reservation = $this->PlaceCheckService->show($id);
            if ($Reservation) {
                return jsonSuccessReturn($Reservation);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

    }

    /**
     * Notes:内部预约审批
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function approve(Request $request)
    {
        $id = $request->input('id', '');
        $status = $request->input('status', '');
        $refuse = $request->input('refuse', '');


        if (!$status) {
            return jsonErrorReturn('fail', '审批状态不能为空！');
        }
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        if (!$id) {
            return jsonErrorReturn('fail', '审批ID不能为空！');
        } else {
            $Reservation = PlaceCheck::where(['id' => $id, 'status' => 1])->first();
            if (!$Reservation) {
                return jsonErrorReturn('fail', '内部预约单不存在！');
            }

        }
        try {
            DB::beginTransaction();
            // 修改Reservation审批
            $data = $this->PlaceCheckService->approve($id, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];
            if ($bool) {
                $order = WorkOrder::where(['real_id' => $id, 'table_name' => 'place_check', 'status' => 1])->first();
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $order->applicant,
                    'real_id' => $id,
                    'table_name' => 'place_check',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => $order->step,
                    'status' => $status,
                ];
                $this->workOrderService->createComplete($completeOrder);
                if (!$nextApprover) {
                    do {
                        $data = $this->PlaceCheckService->approve($id, $status, $refuse);
                        $nextApprover = $data['nextApprover'];
                        $nextStep = $data['nextStep'];
                        $completeOrder = [
                            'user_id' => 0,
                            'applicant' => $order->applicant,
                            'real_id' => $id,
                            'table_name' => 'place_check',
                            'created_at' => now(),
                            'updated_at' => now(),
                            'step' => $order->step,
                            'status' => $status,
                        ];
                        $this->workOrderService->createComplete($completeOrder);
                    } while (!$nextApprover && $nextApprover !== 'over'); // 继续循环，直到 $nextApprover 不为空或者等于over
                    if ($nextApprover == 'over') {
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                    } else {
                        $info = [
                            'id' => $order->id,
                            'user_id' => $nextApprover,
                            'step' => $nextStep,
                            'updated_at' => now(),
                        ];
                    }
                } else {
                    if ($nextApprover == 'over') {
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                    } else {
                        $info = [
                            'id' => $order->id,
                            'user_id' => $nextApprover,
                            'step' => $nextStep,
                            'updated_at' => now(),
                        ];
                    }
                }
                $bool2 = $this->workOrderService->createOrUpdate($info);

                if ($bool2) {
                    DB::commit();
                    return jsonSuccessReturn([], '审批成功');
                }
            }

            DB::rollback();
            return jsonErrorReturn('fail', '审批失败！');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:撤销接口
     * User: LJX
     * Date: 2024/4/28
     * Time: 15:01
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancel(Request $request)
    {
        $id = $request->input('id', '');
        $admin = auth('api')->user();
        $Reservation = PlaceCheck::find($id);
        if (!$Reservation) {
            return jsonErrorReturn('fail', '预约不存在！');
        }
        if ($Reservation->applicant != $admin->id) {
            return jsonErrorReturn('fail', '无法撤销他人预约！');
        }

        try {
            DB::beginTransaction();

            if ($Reservation->update(['status'=>4,'updated_at'=>now()])) {
                WorkOrder::where(['real_id'=>$id,'table_name'=>'place_check'])->update(['status'=>3,'updated_at' => now()]);
                DB::commit();
                return jsonSuccessReturn([], '撤销成功');
            }

            DB::rollback();
            return jsonErrorReturn('fail', '撤销失败！');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

}
