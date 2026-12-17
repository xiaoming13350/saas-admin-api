<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\CompleteOrder;
use App\Models\Daily;
use App\Models\OriginFlow;
use App\Models\Place;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\DailyService;

class DailyController extends Controller
{
    protected $dailyService;

    protected $workOrderService;


    public function __construct(DailyService $dailyService, WorkOrderService $workOrderService)
    {
        $this->dailyService = $dailyService;
        $this->workOrderService = $workOrderService;
    }

    /**
     * Notes:待审批报表id接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingId()
    {
        $user = auth('api')->user();
        $data = $this->dailyService->pending($user->id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 我发起的审批列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $param = [
            'page' => $request->input('page', ''),
            'limit' => $request->input('limit', ''),
            'status' => $request->input('status', ''),
            'month' => $request->input('month', '')
        ];
        $data = $this->dailyService->getList($param);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 数据汇总接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function dailyData(Request $request)
    {
        $start = $request->input('start_date', '');
        $end = $request->input('end_date', '');
        if ($start && $end) {
            // 可增加格式校验（可选）
            if ($start > $end) {
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }

        }

        $data = $this->dailyService->getData($start, $end);
        return jsonSuccessReturn($data);
    }
    /**
     * Notes:报表审批详情
     * User: LJX
     * Date: 2024/7/25
     * Time: 19:48
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function info(Request $request)
    {
        $id = $request->input('id');
        $report_date = $request->input('report_date');
        if (!$id && !$report_date) {
            return jsonErrorReturn('fail', '报表单id/日期不能为空！');
        }
        $data = $this->dailyService->info($id,$report_date);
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
        $user = auth('api')->user();
        $type = $request->input('type',1);
        $report_date = $request->input('report_date');
        if (!$report_date) {
            return jsonErrorReturn('fail', '报表单日期不能为空！');
        }

        $daily = Daily::where('report_date',$report_date)->first();
        if($daily){
            $users = $daily['applicant'];
            if($users){
                $usersArr = explode(',',$users);
                if(in_array($user->id,$usersArr)){
                    $applicant = $users;
                }else{
                    $applicant = $users.','.$user->id;
                }
            }else{
                $applicant = $user->id;
            }
        }else{
            $applicant = $user->id;
        }
        $info = [
            'report_date' => $report_date,
            'weather' => $request->input('weather'),
            'tkdwc_worker' => $request->input('tkdwc_worker'),
            'czjyz_worker' => $request->input('czjyz_worker'),
            'mlxjy_worker' => $request->input('mlxjy_worker'),
            'yjdsj_worker' => $request->input('yjdsj_worker'),
            'cxmgc_worker' => $request->input('cxmgc_worker'),
            'qmyy_worker' => $request->input('qmyy_worker'),
            'fourdyy_worker' => $request->input('fourdyy_worker'),
            'devices' => $request->input('devices'),
            'device_broken' => $request->input('device_broken'),
            'device_intact' => $request->input('device_intact'),
            'safety' => $request->input('safety'),
            'hygiene' => $request->input('hygiene'),
            'place_desc' => $request->input('place_desc'),
            'edu_activity' => $request->input('edu_activity'),
            'services' => $request->input('services'),
            'promotions' => $request->input('promotions'),
            'training' => $request->input('training'),
            'flows' => $request->input('flows'),
            'flow_am' => $request->input('flow_am'),
            'flow_pm' => $request->input('flow_pm'),
            'flow_all_place' => $request->input('flow_all_place'),
            'flow_all_cinema' => $request->input('flow_all_cinema'),
            'custom_all' => $request->input('custom_all'),
            'check_all' => $request->input('check_all'),
            'check_all_in' => $request->input('check_all_in'),
            'applicant' => $applicant,
            'status' => $type==1?0:1,
            'step' => $type==1?0:1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        //获取审批人
        $approval = $this->dailyService->getApprover($user->id, 27);
        if (!$approval) {
            return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
        }
        $info['approver'] = $approval['user_group'];
        $info['copy_for'] = $approval['copyFor'];
        try {
            DB::beginTransaction();
            if($daily){
                $dailyBool = $daily->update($info);
                $id = $daily->id;
            }else{
                $dailyBool = $this->dailyService->create($info);
                $id = $dailyBool->id;
            }

            if ($dailyBool) {
                if($type==1){
                    DB::commit();
                    return jsonSuccessReturn(['id' => $id], '保存成功');
                }
                $isApprove = 2;
                if($approval['way']==1){
                    $isApprove = 1;
                    $appovers = explode(',',$approval['user_group'])[0];
                }else{
                    $completeOrder = [
                        'user_id' => 0,
                        'applicant' =>$user->id,
                        'real_id' => $id,
                        'table_name' => 'daily',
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
                    'applicant' => $user->id,
                    'real_id' => $id,
                    'table_name' => 'daily',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => $isApprove==2?2:1,
                    'step' => 1,
                ];
                $bool = $this->workOrderService->createOrUpdate($order);
                if ($bool) {
                    DB::commit();
                    return jsonSuccessReturn(['id' => $id, 'work_id' => $bool->id], '提交成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '工单生成失败，提交失败！');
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
     * Notes: 审核接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        $id = $request->input('id');
        if (!$id) {
            return jsonErrorReturn('fail', '报表单id不能为空！');
        }
        $daily = Daily::find($id);
        if (!$daily) {
            return jsonErrorReturn('fail', '报表单不存在！');
        }
        $info = [
            'weather' => $request->input('weather'),
            'tkdwc_worker' => $request->input('tkdwc_worker'),
            'czjyz_worker' => $request->input('czjyz_worker'),
            'mlxjy_worker' => $request->input('mlxjy_worker'),
            'yjdsj_worker' => $request->input('yjdsj_worker'),
            'cxmgc_worker' => $request->input('cxmgc_worker'),
            'qmyy_worker' => $request->input('qmyy_worker'),
            'fourdyy_worker' => $request->input('fourdyy_worker'),
            'devices' => $request->input('devices'),
            'device_broken' => $request->input('device_broken'),
            'device_intact' => $request->input('device_intact'),
            'safety' => $request->input('safety'),
            'hygiene' => $request->input('hygiene'),
            'place_desc' => $request->input('place_desc'),
            'edu_activity' => $request->input('edu_activity'),
            'services' => $request->input('services'),
            'promotions' => $request->input('promotions'),
            'training' => $request->input('training'),
            'flows' => $request->input('flows'),
            'flow_am' => $request->input('flow_am'),
            'flow_pm' => $request->input('flow_pm'),
            'flow_all_place' => $request->input('flow_all_place'),
            'flow_all_cinema' => $request->input('flow_all_cinema'),
            'custom_all' => $request->input('custom_all'),
            'check_all' => $request->input('check_all'),
            'check_all_in' => $request->input('check_all_in'),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();
            $daily->update($info);

            $approveResult = $this->approve($id);

            if ($approveResult !== true && !is_null($approveResult)) {
                DB::rollback();
                return $approveResult; // 直接返回 approve 里面的错误提示（如无权限等）
            }

            DB::commit();
            return jsonSuccessReturn('审核成功！');

        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:报表审批
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function approve($id)
    {
        $daily = Daily::where(['id' => $id,'status'=>1])->first();
        if (!$daily) {
            return jsonErrorReturn('fail', '该报表审批单不存在！');
        }
        $status = 2;
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $order = WorkOrder::where(['real_id'=>$daily->id,'table_name'=>'daily','status'=>1])->first();
        $currentId = explode(',',$order->user_id);
        if(!in_array($admin->id,$currentId)){
            return jsonErrorReturn('fail', '您不是当前审批人无法审批！');
        }
            $data = $this->dailyService->approve($daily->id, $status, '');
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];

            if ($bool) {
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $daily->user_id,
                    'real_id' => $daily->id,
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
                } else {
                    $info = [
                        'id' => $order->id,
                        'user_id' => implode(',',explode('-',$nextApprover)),
                        'step' => $nextStep,
                        'updated_at' => now(),
                    ];
                }

                $bool2 = $this->workOrderService->createOrUpdate($info);

                if (!$bool2) {
                    DB::rollback();
                    return jsonErrorReturn('fail', '审批失败！');
                }
            }
    }


    /**
     * Notes:运营报表数据接口
     * User: LJX
     * Date: 2026/12/9
     * Time: 16:44
     * @return \Illuminate\Http\JsonResponse
     */
    public function report(Request $request)
    {
        //1.整馆客流
        $placeId = 999;
        $date = Carbon::createFromFormat('Y-m-d', $request->input('date'));
        $daily = Daily::where('report_date',$request->input('date'))->first();
        if(!$daily){
            $step = 0;
            $applicantsName='';
        }else{
            $step = $daily['step'];
            $applicants = AdminUser::whereIn('id',explode(',',$daily['applicant']))->pluck('username')->toArray();
            $applicantsName = implode('/',$applicants);
        }
        $totalInfo = OriginFlow::where('place_id', $placeId)
            ->where('reportBeginTime', '>=', $date->copy()->startOfDay()->toDateTimeString())
            ->orderBy('reportBeginTime', 'desc')
            ->first();
        if ($totalInfo) {
            $todayCount = $totalInfo['totalInCount'];
        } else {
            $todayCount = 0;
        }

        //2.设备情况
        $places = Place::where(['status' => 1, 'type' => 1])
            ->whereIn('id',config('sass.kzb_place'))
            ->withCount([
                'assets as normal_count' => function ($query) {
                    $query->where('status', 1);
                },
                'assets as repair_count' => function ($query) {
                    $query->where('status', '!=', 1);
                }
            ])
            ->get();

        $device = [];
        $totalNormal = 0;
        $totalRepair = 0;


        foreach ($places as $place) {
            $normal = $place->normal_count;
            $repair = $place->repair_count;

            $device[] = [
                'id'     => $place->id,
                'place'  => $place->name,
                'all' => $normal + $repair,
                'repair' => $repair,
                'intact_rate' => round($normal / ($normal + $repair) * 100, 2) . '%',
            ];

            $totalNormal += $normal;
            $totalRepair += $repair;
        }

        $deviceDesc = [
            'all'     => $totalNormal + $totalRepair,
            'intact_rate' => round($totalNormal / ($totalNormal + $totalRepair) * 100, 2) . '%',
            'broken_rate' => round($totalRepair / ($totalNormal + $totalRepair) * 100, 2) . '%',
            'normal' => $totalNormal,
            'repair' => $totalRepair,
        ];

        //审核流程
        $user = auth('api')->user();
        $approval = $this->dailyService->getApprover($user->id, 27);
        if (!$approval) {
            return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
        }
        $approvers = $approval['user_group'];

        $incomplete = [
            [
                'approver' => '填报人：'.$applicantsName,
                'name' =>'填报员填报',
                'status'=>$step==0?1:0
            ]
        ];

        //已审批步骤对应的实际审批人（step: 1=值班组长 2=运营主管）
        $actualApprovers = [];
        if ($daily) {
            $completedList = CompleteOrder::where('real_id', $daily->id)
                ->where('table_name', 'daily')
                ->get(['step', 'user_id'])
                ->toArray();
            foreach ($completedList as $item) {
                $actualApprovers[$item['step']] = $item['user_id'];
            }
        }

        $approvers = explode(',',$approvers);
        if($approvers){
            foreach ($approvers as $key=>$val){
                $currentStep = $key + 1;
                if (isset($actualApprovers[$currentStep])) {
                    //该步骤已被审批：只显示实际审批人的名字
                    $approverName = AdminUser::where('id', $actualApprovers[$currentStep])->value('username') ?: '自动通过';
                } else {
                    //未审批：显示配置中的所有候选审批人
                    $approverId = explode('-', $val);
                    $approverNameArr = AdminUser::whereIn('id',$approverId)->pluck('username')->toArray();
                    if($approverNameArr){
                        $approverName = implode('/',$approverNameArr);
                    }else{
                        $approverName = '自动通过';
                    }
                }
                $incomplete[]=[
                    'approver' => $key == 0 ? '组长：'.$approverName:'主管：'.$approverName,
                    'name' => $key == 0 ? '值班组长确认':'运营主管确认（终审）',
                    'status'=>$currentStep==$step?1:0
                ];

            }
        }
        $data = [
            'todayCount' => $todayCount,
            'deviceList' => $device,
            'device' => $deviceDesc,
            'flow' => $incomplete,
        ];
        return jsonSuccessReturn($data);
    }

}
