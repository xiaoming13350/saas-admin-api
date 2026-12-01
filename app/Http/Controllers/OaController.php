<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\AdminUser;
use App\Models\Asset;
use App\Models\RestTimeLog;
use App\Models\Schedule;
use App\Services\RepairService;
use Illuminate\Http\Request;
use App\Models\Oa;
use App\Models\ApprovalType;
use App\Models\WorkOrder;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Services\OaService;
use App\Services\WorkOrderService;

class OaController extends Controller
{
    /**
     * @var OaService OA服务
     */
    protected $oaService;
    /**
     * @var WorkOrderService 工单服务
     */
    protected $workOrderService;
    protected $repairService;


    public function __construct(OaService $oaService, WorkOrderService $workOrderService, RepairService $repairService)
    {
        $this->oaService = $oaService;
        $this->workOrderService = $workOrderService;
        $this->repairService = $repairService;
    }


    /**
     * Notes:调休时长
     * User: LJX
     * Date: 2023/7/3
     * Time: 15:45
     * @return \Illuminate\Http\JsonResponse
     *
     */
    public function restTime()
    {
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }

        return jsonSuccessReturn(['rest_time'=>$admin->rest_time,'unit'=>'小时']);
    }

    /**
     * Notes:oa类型
     * User: LJX
     * Date: 2023/7/3
     * Time: 15:45
     * @return \Illuminate\Http\JsonResponse
     *
     */
    public function types(Request $request)
    {
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $oaType = $request->input('oa_type', '');
        if (!$oaType) {
            return jsonErrorReturn('fail', 'oa_type不能为空！');
        }

        $data = $this->oaService->types($oaType, $admin->rest_time, $admin->years_time);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:计算时长接口
     * User: LJX
     * Date: 2023/10/10
     * Time: 10:21
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function calculate(Request $request)
    {
        $started_at = $request->input('started_at', '');
        $end_at = $request->input('end_at', '');
        $type = $request->input('type', 1);
        if (!empty($started_at) && !empty($end_at)) {
            if ($started_at > $end_at) {
                return jsonSuccessReturn(['duration' => 0,'unit'=>'小时']);
            }
        } else {
            return jsonErrorReturn('fail', '起止时间不能为空！');
        }

        $admin = auth('api')->user();

        $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$admin->id])
            ->where('month', Carbon::now()->month)
            ->first();

        if (!$schedule) {
            return jsonErrorReturn('fail', '请先添加考勤排班！');
        }

        $scheduleId = $schedule->id;
        if(in_array($type,[15])){
            $duration = $this->oaService->calculateAwayDuration($started_at,$end_at);
            $unit='天';
        }else if($type==2){
            $duration = $this->oaService->calculateExtraDuration($started_at,$end_at,$scheduleId,$admin->id);
            if($duration<3.5){
                return jsonErrorReturn('fail', '加班以半天/3.5小时为单位计算，不足半天/3.5小时不计！');
            }
            $unit='小时';
        }else{
            $apm1 = $request->input('apm1', 1);
            $apm2 = $request->input('apm2', 1);
            if($apm1==1){
                $started_at = $started_at.' 09:00:00';
            }else{
                $started_at = $started_at.' 13:30:00';
            }
            if($apm2==1){
                $end_at = $end_at.' 12:30:00';
            }else{
                $end_at = $end_at.' 17:00:00';
            }
            if(in_array($type,[3, 4, 5, 6, 7, 8, 9, 10,11,12,13,24,25,26])){
                $oaOldList = Oa::where('user_id', $admin->id)
                    ->whereIn('status', [1,2])
                    ->whereIn('type', [3, 4, 5, 6, 7, 8, 9, 10,11,12,13,24,25,26])
                    ->where('started_at', '<', $end_at)
                    ->where('end_at', '>', $started_at)
                    ->get(['started_at', 'end_at']);

                if ($oaOldList->isNotEmpty()) {
                    $msgList = $oaOldList->map(function ($item) {
                        return $item->started_at . ' 至 ' . $item->end_at;
                    })->implode('；');
                    return jsonErrorReturn('fail', '该时间段已有请休假记录：' . $msgList);
                }
            }
            $duration = $this->oaService->calculateLeaveDuration($started_at,$end_at,$scheduleId,$admin->id);
            //计算请假时长（单位：小时）t 超过半小时的部分按照0.5小时计算
            if($duration<3.5){
                return jsonErrorReturn('fail', '请调休以半天/3.5小时为单位计算，不足半天/3.5小时不计！');
            }
            $unit='小时';
        }

        // 返回结果
        return jsonSuccessReturn(['duration' => $duration,'unit'=>$unit]);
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
            'page' => $request->input('page', 1),
            'limit' => $request->input('limit', 10),
            'oaType' => $request->input('oa_type', '')
        ];

        $admin = auth('api')->user();

        $data = $this->oaService->getMyList($param, $admin->id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 考勤列表接口（后台）
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function oaList(Request $request)
    {
        $param = [
            'page' => $request->input('page', ''),
            'limit' => $request->input('limit', ''),
            'name' => $request->input('name', ''),
            'type' => $request->input('type'),
            'is_approve' => $request->input('is_approve'),
            'status' => $request->input('state', '')
        ];
        $admin = auth('api')->user();

        $data = $this->oaService->getOaList($param, $admin->id);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:待审批OAid接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingId()
    {
        $user = auth('api')->user();
        $data = $this->oaService->pending($user->id);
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
        $validator = Validator::make($request->all(), [
            'type' => 'required',
            'started_at' => 'required',
            'end_at' => 'required',
//            'duration' => 'required',
            'notes' => 'required',
        ], [
            'type.required' => '类型不能为空',
            'started_at.required' => '开始时间不能为空',
            'end_at.required' => '结束时间不能为空',
//            'duration.required' => '时长不能为空',
            'notes.required' => '事由不能为空'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'user_id' => $admin->id,
            'type' => $request->input('type'),
            'started_at' => $request->input('started_at'),
            'end_at' => $request->input('end_at'),
            'started_day' => $request->input('started_at'),
            'end_day' => $request->input('end_at'),
            'apm1' => $request->input('apm1'),
            'apm2' => $request->input('apm2'),
            'notes' => $request->input('notes'),
            'duration' => $request->input('duration'),
            'img_url' => $request->input('img_url'),
            'is_approve' => 1,
            'step' => 1,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if(in_array($info['type'],[ 3, 4, 5, 6, 7, 8, 9, 10,11,12,13,24,25,26])){
            if($info['apm1']==1){
                $info['started_at'] = $info['started_at'].' 09:00:00';
            }else{
                $info['started_at'] = $info['started_at'].' 13:30:00';
            }
            if($info['apm2']==1){
                $info['end_at'] = $info['end_at'].' 12:30:00';
            }else{
                $info['end_at'] = $info['end_at'].' 17:00:00';
            }
            $oaOldList = Oa::where('user_id', $admin->id)
                ->whereIn('status', [1,2])
                ->whereIn('type', [3, 4, 5, 6, 7, 8, 9, 10,11,12,13,24,25,26])
                ->where('started_at', '<', $info['end_at'])
                ->where('end_at', '>', $info['started_at'])
                ->get(['started_at', 'end_at']);

            if ($oaOldList->isNotEmpty()) {
                $msgList = $oaOldList->map(function ($item) {
                    return $item->started_at . ' 至 ' . $item->end_at;
                })->implode('；');
                return jsonErrorReturn('fail', '该时间段已有请休假记录：' . $msgList);
            }
        }


        if($info['type'] == 2){
            $oaOldList = Oa::where('user_id', $admin->id)
                ->whereIn('status', [1,2])
                ->where('type', 2)
                ->where('started_at', '<', $info['end_at'])
                ->where('end_at', '>', $info['started_at'])
                ->get(['started_at', 'end_at']);

            if ($oaOldList->isNotEmpty()) {
                $msgList = $oaOldList->map(function ($item) {
                    return $item->started_at . ' 至 ' . $item->end_at;
                })->implode('；');
                return jsonErrorReturn('fail', '该时间段已有加班记录：' . $msgList);
            }

        }

        if ($info['duration'] == 0) {
            return jsonErrorReturn('fail', '时长不能为0！');
        }
        if ($info['type'] == 12) {//验证调休时间剩余
            if ($info['duration'] > $admin->rest_time) {
                return jsonErrorReturn('fail', '剩余调休时间不足！');
            }
        }
        if ($info['type'] == 13) {//验证年假时间剩余
            if ($info['duration'] > $admin->years_time*7) {
                return jsonErrorReturn('fail', '剩余年假时间不足！');
            }
        }

        if($info['type']==23){
            $info['started_at'] =  $info['started_at']." 09:00:00";
            $info['end_at'] =  $info['end_at']." 09:00:00";
            if($info['started_day'] == $info['end_day']){
                return jsonErrorReturn('fail', '日期不能相同！');
            }else{
                if ($info['started_day'] <= date('Y-m-d') || $info['end_day'] <= date('Y-m-d')) {
                    return jsonErrorReturn('fail', '不能选择以往日期');
                }
            }

            $oaOldList = Oa::where('user_id', $admin->id)
                ->whereIn('status', [1,2])
                ->where('type', 23)
                ->where('started_day', $info['started_day'])
                ->get(['started_at']);

            if ($oaOldList->isNotEmpty()) {
                $msgList = $oaOldList->map(function ($item) {
                    return $item->started_at ;
                })->implode('；');
                return jsonErrorReturn('fail', '该日期已有调班记录：' . $msgList);
            }

            $info['duration'] = 0;
        }else{
            $started_at = $info['started_at'];
            $end_at = $info['end_at'];
            if (!empty($started_at) && !empty($end_at)) {
                if ($started_at > $end_at) {
                    return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
                }
            } else {
                return jsonErrorReturn('fail', '起止时间不能为空！');
            }
        }

        if ($info['type'] == 15) {
            $info['tool'] = $request->input('tool');
            $info['from'] = $request->input('from');
            $info['to'] = $request->input('to');
        }

        if ($info['img_url']) {
            $info['img_url'] = implode(',', $info['img_url']);
        }else{
            $info['img_url'] = '';
        }

        $duration = $info['duration'];
        if($info['type']!=2 && $info['type']!=13 && $info['type']!=15){
            $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$admin->id])
                ->where('month', Carbon::now()->month)
                ->first();
            if(!$schedule){
                return jsonErrorReturn('fail', '暂无排班！');
            }else{
                //计算一天的工时
                $times = time_diff($schedule->start_at1, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);
                $times = $times/60;
                $duration = ceil($info['duration']/$times);
            }
        }
        //获取审批人/抄送人
        $approval = $this->oaService->getApprover($admin->id,$info['type'], $duration);
        if(!$approval){
            return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
        }

        try {
            DB::beginTransaction();
            $info['approver'] = $approval['user_group'];
            $info['copy_for'] = $approval['copyFor'];
            $info['step'] = 1;
            $oa = $this->oaService->create($info);//生成OA审批单
            if ($oa) {
                $isApprove = 2;
                $appovers = '';
                if($approval['way']==1){
                    $isApprove = 1;
                    $appovers = explode(',',$approval['user_group'])[0];
                }else{
                    $completeOrder = [
                        'user_id' => 0,
                        'applicant' =>$admin->id,
                        'real_id' => $oa->id,
                        'table_name' => 'oas',
                        'created_at' => now(),
                        'updated_at' => now(),
                        'step' => 1,
                        'status' => 2,
                    ];
                    $this->workOrderService->createComplete($completeOrder);
                }

                $OA = Oa::find($oa->id);
                $targetUser = AdminUser::find($OA->user_id);
                if($isApprove==2){
                    $OA->update(['updated_at'=>now(),'status'=>2,'is_approve'=>2]);
                    if ($OA->type == 2) {//加班加调休
                        AdminUser::where('id', $OA->user_id)->increment('rest_time', $OA->duration);
                        $beforeValue = (float)$targetUser->rest_time;
                        $afterValue = $beforeValue + (float)$OA->duration;
                        $changeValue = (float)$OA->duration;
                        $fieldType = 1;
                        $changeType = 1;
                        $note = '加班审批通过，增加调休'.$changeValue.'小时';
                        $logData = [
                            'user_id'      => $OA->user_id,       // 被修改人 ID
                            'operator_id'  => 0,   // 操作人 ID (新增字段)
                            'oa_id'        => $oa->id,
                            'field_type'   => $fieldType,
                            'change_type'  => $changeType,
                            'change_value' => $changeValue,
                            'before_value' => $beforeValue,
                            'after_value'  => $afterValue,
                            'remark'       => $note,
                            'created_at'   => now(),
                            'updated_at'   => now()
                        ];

                        RestTimeLog::create($logData);
                    }
                    if($OA->type == 23 ){
                        Attendance::where(['user_id'=>$OA->user_id,'work_date'=>$OA->started_day])->update(['dayType'=>2,'updated_at'   => now()]);
                        Attendance::where(['user_id'=>$OA->user_id,'work_date'=>$OA->end_day])->update(['dayType'=>1,'updated_at'   => now()]);
                    }

                    // ② 新增：同步时长到考勤表
                    $this->syncOaToAttendance($OA);
                }else{
                    $OA->update(['updated_at'=>now()]);
                }
                //生成工单
                $order = [
                    'user_id' => implode(',',explode('-',$appovers)),
                    'applicant' => $admin->id,
                    'real_id' => $oa->id,
                    'table_name' => 'oas',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => $isApprove==2?2:1,
                    'step' => 1,
                ];
                $bool = $this->workOrderService->createOrUpdate($order);
                if ($bool) {
                    if($OA->type == 12 || $OA->type == 13) {
                        if ($OA->type == 12) {//调休减调休
                            AdminUser::where('id', $OA->user_id)->decrement('rest_time', $OA->duration);
                            $beforeValue = (float)$targetUser->rest_time;
                            $afterValue = $beforeValue - (float)$OA->duration;
                            $changeValue = (float)$OA->duration;
                            $fieldType = 1;
                            $changeType = 2;
                            $note = '调休审批通过，减少调休' . $changeValue . '小时';
                        }
                        if ($OA->type == 13) {//年假减年假
                            // 1. 小时换算成天（因为 duration 是 3.5 的倍数，除以 7 结果必然是 .0 或 .5）
                            $days = $OA->duration / 7;

                            // 2. 执行扣减
                            AdminUser::where('id', $OA->user_id)->decrement('years_time', $days);

                            $beforeValue = (float)$targetUser->years_time;
                            $afterValue = $beforeValue - (float)$days;
                            $changeValue = (float)$days;
                            $fieldType = 2;
                            $changeType = 2;
                            $note = '年假审批通过，减少年假' . $changeValue . '天';
                        }
                        $logData = [
                            'user_id' => $OA->user_id,       // 被修改人 ID
                            'operator_id' => 0,   // 操作人 ID (新增字段)
                            'oa_id' => $oa->id,
                            'field_type' => $fieldType,
                            'change_type' => $changeType,
                            'change_value' => $changeValue,
                            'before_value' => $beforeValue,
                            'after_value' => $afterValue,
                            'remark' => $note,
                            'created_at' => now(),
                            'updated_at' => now()
                        ];

                        RestTimeLog::create($logData);
                    }

                    DB::commit();
                    return jsonSuccessReturn(['oa_id' => $oa->id, 'work_id' => $bool->id], '提交成功');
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


    /**
     * Notes:查看接口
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
            $url = $request->url(); // 获取请求的完整URL
            $is_v2 = true;
            // 检查URL中是否包含"v2"
            if (strpos($url, '/v2/') === false) {
                $is_v2 = false;
            }
            $Oa = $this->oaService->info($id,$is_v2);
            if ($Oa) {
                return jsonSuccessReturn($Oa);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

    }

    /**
     * Notes:当日考勤状态接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkOa(Request $request)
    {
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        // 获取今天的日期
        $today = Carbon::today();

        // 查询是否有申请记录
        $oa = Oa::where('started_day', '<=', $today)->where('end_day', '>=', $today)->where('status', 2)->get();
        if ($oa->isEmpty()) {
            $data = [
                'status' => ''
            ];
        } else {
            $status = [];
            foreach ($oa as $val) {
                $typeName = ApprovalType::where('status', 1)
                    ->where('id', $val->type)
                    ->value('name');;
                $status[] = $typeName . $val->duration . '小时';
            }
            $data = [
                'status' => $status
            ];
        }
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:大屏工单概览统计
     * User: LJX
     * Date: 2023/10/18
     * Time: 17:22
     * @return \Illuminate\Http\JsonResponse
     */
    public function screen()
    {

        $statusAll = DB::table('work_orders')->count();
        $incomplete = DB::table('work_orders')->where('status', 1)->count();
        $completed = DB::table('work_orders')->where('status', 2)->count();
        $statusCounts = [
            'all' => $statusAll,
            'incomplete' => $incomplete,
            'completed' => $completed,
        ];

        $oaType = ApprovalType::where('status', 1)->pluck('name', 'id');
        foreach ($oaType as &$value) {
            $value['count'] = DB::table('oas')->where('type', $value['id'])->count();
        }

        $repair = DB::table('asset_repairs')->count();
        $oaType[] = [
            'id' => 0,
            'count' => $repair,
            'value' => '维修'
        ];
        $info = [
            'order' => $statusCounts,
            'type' => $oaType
        ];
        return jsonSuccessReturn($info);
    }



    /**
     * Notes:oa审批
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
            $Oa = Oa::where(['id' => $id,'status'=>1])->first();
            if (!$Oa) {
                return jsonErrorReturn('fail', 'oa审批不存在！');
            }

        }
        $order = WorkOrder::where(['real_id'=>$id,'table_name'=>'oas','status'=>1])->first();
        $currentId = explode(',',$order->user_id);
        if(!in_array($admin->id,$currentId)){
            return jsonErrorReturn('fail', '您不是当前审批人无法审批！');
        }
        try {
            DB::beginTransaction();
            // 修改OA审批
            $data = $this->oaService->approve($id, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];
            if ($bool) {
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $Oa->user_id,
                    'real_id' => $id,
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
        $OA = Oa::find($id);
        if (!$OA) {
            return jsonErrorReturn('fail', '该申请单不存在！');
        }
        if ($OA->user_id!=$admin->id) {
            return jsonErrorReturn('fail', '无法撤销他人申请单！');
        }

        try {
            DB::beginTransaction();
            if($OA->status==2){
                if(in_array($OA->type ,[2,12,13])) {
                    $targetUser = AdminUser::find($admin->id);
                    if ($OA->type == 2) {//加班撤回新增调休
                        AdminUser::where('id', $OA->user_id)->decrement('rest_time', $OA->duration);
                        $beforeValue = (float)$targetUser->rest_time;
                        $afterValue = $beforeValue - (float)$OA->duration;
                        $changeValue = (float)$OA->duration;
                        $fieldType = 1;
                        $changeType = 2;
                        $note = '加班申请撤销，撤销调休' . $changeValue . '小时';
                    }
                    if ($OA->type == 12) {//调休撤回减调休
                        AdminUser::where('id', $OA->user_id)->increment('rest_time', $OA->duration);
                        $beforeValue = (float)$targetUser->rest_time;
                        $afterValue = $beforeValue + (float)$OA->duration;
                        $changeValue = (float)$OA->duration;
                        $fieldType = 1;
                        $changeType = 1;
                        $note = '调休审批撤销，撤销调休' . $changeValue . '小时';
                    }
                    if ($OA->type == 13) {//年假撤回减年假
                        // 1. 小时换算成天（因为 duration 是 3.5 的倍数，除以 7 结果必然是 .0 或 .5）
                        $days = $OA->duration / 7;

                        // 2. 执行扣减
                        AdminUser::where('id', $OA->user_id)->increment('years_time', $days);

                        $beforeValue = (float)$targetUser->years_time;
                        $afterValue = $beforeValue + (float)$days;
                        $changeValue = (float)$days;
                        $fieldType = 2;
                        $changeType = 1;
                        $note = '年假审批撤销，撤销年假' . $changeValue . '天';
                    }
                    $logData = [
                        'user_id' => $admin->id,       // 被修改人 ID
                        'operator_id' => 0,   // 操作人 ID (新增字段)
                        'oa_id' => $OA->id,
                        'field_type' => $fieldType,
                        'change_type' => $changeType,
                        'change_value' => $changeValue,
                        'before_value' => $beforeValue,
                        'after_value' => $afterValue,
                        'remark' => $note,
                        'created_at' => now(),
                        'updated_at' => now()
                    ];

                    RestTimeLog::create($logData);
                    // 新增：反向从考勤表扣减
                    $this->reverseOaFromAttendance($OA);
                }

                if($OA->type == 23 ){
                    Attendance::where(['user_id'=>$OA->user_id,'work_date'=>$OA->end_day])->update(['dayType'=>2,'updated_at'   => now()]);
                    Attendance::where(['user_id'=>$OA->user_id,'work_date'=>$OA->started_day])->update(['dayType'=>1,'updated_at'   => now()]);
                }
            }

            if ($OA->update(['status'=>4,'updated_at'=>now()])) {
                WorkOrder::where(['real_id'=>$id,'table_name'=>'oas'])->update(['status'=>3,'updated_at' => now()]);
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


    /**
     * 撤销时，从考勤表扣减对应时长（两个字段都扣）
     */
    protected function reverseOaFromAttendance($oa)
    {
        if ($oa->type == 2) {
            $this->subAttendanceHours(
                $oa->user_id,
                $oa->started_day,
                'extra_hours',
                'extra_hours_edit',
                (float) $oa->duration
            );
            return;
        }

        $leaveTypes = [3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 24, 25, 26];
        if (!in_array($oa->type, $leaveTypes)) {
            return;
        }

        $start = Carbon::parse($oa->started_day);
        $end   = Carbon::parse($oa->end_day);

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $hours = $this->calcLeaveHoursInDay($oa, $day->toDateString());
            if ($hours > 0) {
                $this->subAttendanceHours(
                    $oa->user_id,
                    $day->toDateString(),
                    'leave_hours',
                    'leave_hours_edit',
                    $hours
                );
            }
        }
    }

    /**
     * 从考勤表某天扣减时长，避免负数（记录不存在则跳过）
     * 同时扣减原始字段和可编辑字段
     */
    protected function subAttendanceHours($userId, $day, $field, $editField, $hours)
    {
        if ($hours <= 0) return;

        $attendance = Attendance::where('user_id', $userId)
            ->where('work_date', $day)
            ->first();

        // 找不到考勤记录，直接跳过
        if (!$attendance) {
            return;
        }

        $attendance->update([
            $field       => max(0, $attendance->$field - $hours),
            $editField   => max(0, $attendance->$editField - $hours),
            'updated_at' => now(),
        ]);
    }

    /**
     * OA 审批通过后，把时长同步到考勤表
     */
    protected function syncOaToAttendance($oa)
    {
        // 加班：不跨天，直接累加
        if ($oa->type == 2) {
            $this->addAttendanceHours(
                $oa->user_id,
                $oa->started_day,
                'extra_hours',
                'extra_hours_edit',
                (float) $oa->duration
            );
            return;
        }

        // 请假类型：按天拆分累加
        $leaveTypes = [3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 24, 25, 26];
        if (!in_array($oa->type, $leaveTypes)) {
            return;
        }

        $start = Carbon::parse($oa->started_day);
        $end   = Carbon::parse($oa->end_day);

        for ($day = $start->copy(); $day->lte($end); $day->addDay()) {
            $hours = $this->calcLeaveHoursInDay($oa, $day->toDateString());
            if ($hours > 0) {
                $this->addAttendanceHours(
                    $oa->user_id,
                    $day->toDateString(),
                    'leave_hours',
                    'leave_hours_edit',
                    $hours
                );
            }
        }
    }

    /**
     * 给考勤表某天某字段累加时长（记录不存在则跳过，不新增）
     * 同时更新原始字段和可编辑字段
     */
    protected function addAttendanceHours($userId, $day, $field, $editField, $hours)
    {
        if ($hours <= 0) return;

        $attendance = Attendance::where('user_id', $userId)
            ->where('work_date', $day)
            ->first();

        // 找不到考勤记录，直接跳过
        if (!$attendance) {
            return;
        }

        $attendance->increment($field, $hours);
        $attendance->increment($editField, $hours);
        $attendance->update(['updated_at' => now()]);
    }

    /**
     * 计算单条请假记录在指定日期的时长（半天 3.5h 为单位）
     */
    protected function calcLeaveHoursInDay($oa, $targetDay)
    {
        $apm1 = $oa->apm1 ?? 1;
        $apm2 = $oa->apm2 ?? 2;

        $startOffset = ($targetDay == $oa->started_day)
            ? ($apm1 == 1 ? 0 : 1)
            : 0;

        $endOffset = ($targetDay == $oa->end_day)
            ? ($apm2 == 1 ? 1 : 2)
            : 2;

        return max(0, ($endOffset - $startOffset) * 3.5);
    }


}
