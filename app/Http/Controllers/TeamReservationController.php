<?php

namespace App\Http\Controllers;

use App\Models\TeamReservation;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\TeamService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TeamReservationController extends Controller
{
    protected $teamService;

    protected $workOrderService;


    public function __construct(TeamService $teamService, WorkOrderService $workOrderService)
    {
        $this->teamService = $teamService;
        $this->workOrderService = $workOrderService;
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
        $data = $this->teamService->pending($user->id);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:预约审批流详情
     * User: LJX
     * Date: 2024/7/25
     * Time: 19:48
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function info(Request $request)
    {
        $id = $request->input('id');
        if (!$id) {
            return jsonErrorReturn('fail', '团队预约id不能为空！');
        }
        $data = $this->teamService->info($id);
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
        $id = $request->input('id');
        $team_name = $request->input('teamName');
        $team_count = $request->input('number');
//        $place_id = $request->input('place_id');
        if (!$id) {
            return jsonErrorReturn('fail', '预约id不能为空！');
        }
        if (!$team_name) {
            return jsonErrorReturn('fail', '团队名称不能为空！');
        }
//        if (!$place_id) {
//            return jsonErrorReturn('fail', '预约场地id不能为空！');
//        }
        $teamDate = $request->input('appointDate');
        if (!$teamDate) {
            return jsonErrorReturn('fail', '团队日期不能为空！');
        }
        $startTime = $request->input('startTime');
        if (!$startTime) {
            return jsonErrorReturn('fail', '团队开始时间不能为空！');
        }
        $endTime = $request->input('endTime');
        if (!$endTime) {
            return jsonErrorReturn('fail', '团队结束时间不能为空！');
        }
        $teamTime = $teamDate.' '.$startTime.'-'.$endTime;
        $info = [
            'team_id' => $id,
            'name' => $team_name,
            'team_time' => $teamTime,
            'team_count' => $team_count,
//            'place_id' => implode(',',$place_id),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        //获取审批人
        $approval = $this->teamService->getApprover();
        if (!$approval) {
            return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
        }

        try {
            DB::beginTransaction();
            $info['approver'] = $approval['user_group'];
            $info['copy_for'] = $approval['copyFor'];
            $info['step'] = 1;
            $teamReservation = $this->teamService->create($info);
            if ($teamReservation) {
                $isApprove = 2;
                if($approval['way']==1){
                    $isApprove = 1;
                    $appovers = explode(',',$approval['user_group'])[0];
                }else{
                    $completeOrder = [
                        'user_id' => 0,
                        'real_id' => $teamReservation->id,
                        'table_name' => 'team_reservation',
                        'created_at' => now(),
                        'updated_at' => now(),
                        'step' => 1,
                        'status' => 2,
                    ];
                    $this->workOrderService->createComplete($completeOrder);
                }

                //生成工单
                $order = [
                    'user_id' => implode(',',explode('-',$appovers)),
                    'applicant' => 0,
                    'real_id' => $teamReservation->id,
                    'table_name' => 'team_reservation',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => $isApprove==2?2:1,
                    'step' => 1,
                ];
                $bool = $this->workOrderService->createOrUpdate($order);
                if ($bool) {
                    DB::commit();
                    return jsonSuccessReturn([], '创建成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '工单生成失败，创建失败！');
                }
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '创建失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:预约审批
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function approve(Request $request)
    {
        $token = $request->header('x-token');
        $id = $request->input('id', '');
        $status = $request->input('status', '');
        $refuse = $request->input('refuse', '');
        $teamReservation = TeamReservation::where(['team_id' => $id,'status'=>1])->first();
        if (!$teamReservation) {
            return jsonErrorReturn('fail', '该预约审批单不存在！');
        }
        if (!$status) {
            return jsonErrorReturn('fail', '审批状态不能为空！');
        }
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $order = WorkOrder::where(['real_id' => $teamReservation->id, 'table_name' => 'team_reservation', 'status' => 1])->first();
        $currentId = explode(',',$order->user_id);
        if(!in_array($admin->id,$currentId)){
            return jsonErrorReturn('fail', '您不是当前审批人无法审批！');
        }
        try {
            DB::beginTransaction();
            $data = $this->teamService->approve($teamReservation->id, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];
            if ($bool) {
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => 0,
                    'real_id' => $teamReservation->id,
                    'table_name' => $order->table_name,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => $order->step,
                    'status' => $status,
                ];
                $this->workOrderService->createComplete($completeOrder);
                if (!$nextApprover) {
                    $info = [
                        'id' => $order->id,
                        'status' => 2,
                        'updated_at' => now(),
                    ];

                    $url = config('sass.send_api')['teamReservation_get']['url'];
                    $result = $this->sendDate($token, 'get', $url, []);
                    if (!isset($result['code']) || $result['code'] != 0 || !$result['data']['groupAppointVersion']) {

                        return jsonErrorReturn('fail', '获取同步接口配置失败！' . $result['msg']);
                    }else{
                        $version = $result['data']['groupAppointVersion'];
                        if($version == 1){
                            $url1 = config('sass.send_api')['teamReservation']['url'];
                            $sendinfo1 = [
                                'ID' => (int)$id
                            ];
                            if ($status == 2) {
                                $url1 = $url1 . $id . "/pass";
                            } else {
                                $url1 = $url1 . "fail";
                                $sendinfo1['reason'] = $refuse;
                            }
                        }else{
                            $url1 = config('sass.send_api')['teamReservation_v2']['url'];
                            $sendinfo1 = [
                                'id' => (int)$id
                            ];
                            if ($status == 2) {
                                $url1 = $url1 . $id . "/approve";
                            } else {
                                $url1 = $url1 .$id .  "/reject";
                                $sendinfo1['reason'] = $refuse;
                            }
                        }

                        $result1 = $this->sendDate($token, 'patch', $url1, $sendinfo1);
                        if (!isset($result1['code']) || $result1['code'] != 0) {

                            return jsonErrorReturn('fail', '审批结果同步失败！' . $result1['msg']);
                        }
                    }


                } else {
                    $info = [
                        'id' => $order->id,
                        'user_id' => implode(',',explode('-',$nextApprover)),
                        'step' => $nextStep,
                        'updated_at' => now(),
                    ];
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
        $id = $request->input('id');
        if (!$id) {
            return jsonErrorReturn('fail', '团队预约id不能为空！');
        }

        $teamReservation = TeamReservation::where(['team_id' => $id])->first();
        if (!$teamReservation) {
            return jsonErrorReturn('fail', '该预约审批单不存在！');
        }
        try {
            DB::beginTransaction();

            if ($teamReservation->update(['status'=>4,'updated_at'=>now()])) {
                WorkOrder::where(['real_id'=>$teamReservation->id,'table_name'=>'team_reservation'])->update(['status'=>3,'updated_at' => now()]);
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

    public function sendDate($token, $method, $url, $data)
    {
        Log::info('调了cy接口'.json_encode($data),['time'=>now()]);
        try {
            // 推送数据
            $client = Http::withHeaders([
                'x-token' => $token
            ]);

            switch ($method) {
                case 'get':
                    $response = $client->get($url);
                    break;
                case 'post':
                    $response = $client->post($url, $data);
                    break;
                case 'put':
                    $response = $client->put($url, $data);
                    break;
                case 'delete':
                    $response = $client->delete($url . $data['ID']);
                    break;
                case 'patch':
                    $response = $client->patch($url, $data);
                    break;
                // 可以根据需要添加其他请求方式，比如 delete、patch 等
                default:
                    $response = $client->get($url);
                    break;
            }
            // 解析响应获取
            return $response->json();
        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => $e->getMessage()];
        }
    }


}
