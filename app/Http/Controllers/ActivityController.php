<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\ActivityService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ActivityController extends Controller
{
    protected $activityService;

    protected $workOrderService;


    public function __construct(ActivityService $activityService, WorkOrderService $workOrderService)
    {
        $this->activityService = $activityService;
        $this->workOrderService = $workOrderService;
    }

    /**
     * Notes:活动审批判断接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function check()
    {
        $user = auth('api')->user();
        $data = $this->activityService->check($user->id, $user->department_id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:待审批活动id接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingId()
    {
        $user = auth('api')->user();
        $data = $this->activityService->pending($user->id);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:活动审批流详情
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
            return jsonErrorReturn('fail', '活动id不能为空！');
        }
        $data = $this->activityService->info($id);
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
        $id = $request->input('id');
        if (!$id) {
            return jsonErrorReturn('fail', '活动id不能为空！');
        }
        $area = $request->input('area');
        if (!$area) {
            return jsonErrorReturn('fail', '活动详细地址不能为空！');
        }
        $name = $request->input('name');
        if (!$name) {
            return jsonErrorReturn('fail', '活动名称不能为空！');
        }
//        $activityDate = $request->input('activityDate');
//        if (!$activityDate) {
//            return jsonErrorReturn('fail', '活动日期不能为空！');
//        }
        $startTime = $request->input('startTime');
        if (!$startTime) {
            return jsonErrorReturn('fail', '活动开始时间不能为空！');
        }
        $endTime = $request->input('endTime');
        if (!$endTime) {
            return jsonErrorReturn('fail', '活动结束时间不能为空！');
        }
        $activityTime = $startTime.'-'.$endTime;
        $info = [
            'activity_id' => $id,
            'name' => $name,
            'area' => $area,
            'activity_time' => $activityTime,
            'applicant' => $user->id,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        //删除旧活动审批
        $oldActivity = Activity::where(['activity_id' => $info['activity_id']])->first();
        if ($oldActivity) {
            WorkOrder::where(['real_id' => $oldActivity->id, 'table_name' => 'activity'])->delete();
            $oldActivity->delete();
        }

        //获取审批人
        $approval = $this->activityService->getApprover($user->id, 19);
        if (!$approval) {
            return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
        }
        try {
            DB::beginTransaction();
            $info['approver'] = $approval['user_group'];
            $info['copy_for'] = $approval['copyFor'];
            $info['step'] = 1;
            $activity = $this->activityService->create($info);
            if ($activity) {
                $isApprove = 2;
                if($approval['way']==1){
                    $isApprove = 1;
                    $appovers = explode(',',$approval['user_group'])[0];
                }else{
                    $completeOrder = [
                        'user_id' => 0,
                        'applicant' =>$user->id,
                        'real_id' => $activity->id,
                        'table_name' => 'activity',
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
                    'real_id' => $activity->id,
                    'table_name' => 'activity',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => $isApprove==2?2:1,
                    'step' => 1,
                ];
                $bool = $this->workOrderService->createOrUpdate($order);
                if ($bool) {
                    DB::commit();
                    return jsonSuccessReturn(['activity_id' => $activity->id, 'work_id' => $bool->id], '提交成功');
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
     * Notes:活动审批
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
        $activity = Activity::where(['activity_id' => $id,'status'=>1])->first();
        if (!$activity) {
            return jsonErrorReturn('fail', '该活动审批单不存在！');
        }
        if (!$status) {
            return jsonErrorReturn('fail', '审批状态不能为空！');
        }
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $order = WorkOrder::where(['real_id'=>$activity->id,'table_name'=>'activity','status'=>1])->first();
        $currentId = explode(',',$order->user_id);
        if(!in_array($admin->id,$currentId)){
            return jsonErrorReturn('fail', '您不是当前审批人无法审批！');
        }
        try {
            DB::beginTransaction();
            $data = $this->activityService->approve($activity->id, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];

            if ($bool) {
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $activity->user_id,
                    'real_id' => $activity->id,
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
                    $url = config('sass.send_api')['activity']['url'];
                    $sendinfo = [
                        'ID' => (int)$id
                    ];
                    if ($status == 2) {
                        $url = $url . $id . "/pass";
                    } else {
                        $url = $url . "fail";
                        $sendinfo['reason'] = $refuse;
                    }
                    $result = $this->sendDate($token, 'patch', $url, $sendinfo);
                    if (!isset($result['code']) || $result['code'] != 0) {

                        return jsonErrorReturn('fail', '审批结果同步失败！' . $result['msg']);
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
