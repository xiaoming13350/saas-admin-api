<?php

namespace App\Http\Controllers;

use App\Models\Info;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\InfoService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class InfoController extends Controller
{
    protected $infoService;

    protected $workOrderService;


    public function __construct(InfoService $infoService, WorkOrderService $workOrderService)
    {
        $this->infoService = $infoService;
        $this->workOrderService = $workOrderService;
    }

    /**
     * Notes:信息发布审批判断接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function check()
    {
        $user = auth('api')->user();
        $data = $this->infoService->check($user->id, $user->department_id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:待审批信息发布id接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingId()
    {
        $user = auth('api')->user();
        $data = $this->infoService->pending($user->id);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:信息发布审批流详情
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
            return jsonErrorReturn('fail', '信息发布id不能为空！');
        }
        $data = $this->infoService->info($id);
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
            return jsonErrorReturn('fail', '信息发布id不能为空！');
        }
        $info = [
            'info_id' => $request->input('id'),
            'applicant' => $user->id,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        //删除旧信息发布审批
        $oldInfos = Info::where(['info_id' => $info['info_id']])->first();
        if ($oldInfos) {
            WorkOrder::where(['real_id' => $oldInfos->id, 'table_name' => 'information'])->delete();
            $oldInfos->delete();
        }

        //获取审批人
        $approval = $this->infoService->getApprover($user->id, $user->department_id);
        if (!$approval) {
            return jsonSuccessReturn([], '无需审批');
        }
        try {
            DB::beginTransaction();
            $info['approver'] = json_encode($approval);
            $Infos = $this->infoService->create($info);
            if ($Infos) {
                $isApprove = 2;
                $stepCount = 1;
                foreach($approval as $val){
                    $appoversInfo = explode('-',$val);
                    $appovers = $appoversInfo[0];
                    $step = $appoversInfo[1];
                    if(!$appovers){
                        $completeOrder = [
                            'user_id' => 0,
                            'applicant' => $Infos->applicant,
                            'real_id' => $Infos->id,
                            'table_name' => 'information',
                            'created_at' => now(),
                            'updated_at' => now(),
                            'step' => $step,
                            'status' => 2,
                        ];
                        $this->workOrderService->createComplete($completeOrder);
                        $stepCount++;
                    }else{
                        $isApprove = 1;
                        break;
                    }
                }

                $Infos = Info::find($Infos->id);
                if($isApprove==2){
                    $Infos->update(['updated_at'=>now(),'status'=>2,'step'=>count($approval),'is_approve'=>2]);
                }else{
                    $Infos->update(['updated_at'=>now(),'step'=>$stepCount]);
                }
                //生成工单
                $order = [
                    'user_id' => $appovers,
                    'applicant' => $info['applicant'],
                    'real_id' => $Infos->id,
                    'table_name' => 'information',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => $isApprove==2?2:1,
                    'step' => $step,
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
     * Notes:信息发布审批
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
        $Infos = Info::where(['info_id' => $id,'status'=>1])->first();
        if (!$Infos) {
            return jsonErrorReturn('fail', '该信息发布审批单不存在！');
        }
        if (!$status) {
            return jsonErrorReturn('fail', '审批状态不能为空！');
        }
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }

        try {
            DB::beginTransaction();
            $data = $this->infoService->approve($Infos->id, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];
            if ($bool) {

                $order = WorkOrder::where(['real_id' => $Infos->id, 'table_name' => 'information', 'status' => 1])->first();
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $order->applicant,
                    'real_id' => $order->real_id,
                    'table_name' => $order->table_name,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => $order->step,
                    'status' => $status,
                ];
                $this->workOrderService->createComplete($completeOrder);
                if (!$nextApprover) {
                    do {
                        $data = $this->infoService->approve($id, $status, $refuse);
                        $nextApprover = $data['nextApprover'];
                        $nextStep = $data['nextStep'];
                        $completeOrder = [
                            'user_id' => 0,
                            'applicant' => $order->applicant,
                            'real_id' => $id,
                            'table_name' => $order->table_name,
                            'created_at' => now(),
                            'updated_at' => now(),
                            'step' => $order->step,
                            'status' => $status,
                        ];
                        $this->workOrderService->createComplete($completeOrder);
                    } while (!$nextApprover && $nextApprover !=='over'); // 继续循环，直到 $nextApprover 不为空或者等于over
                    if($nextApprover=='over'){
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                        $url = config('sass.send_api')['information']['url'];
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
                            $sysn = [
                                'token'=>$token,
                                'method'=>'patch',
                                'url'=>$url,
                                'info'=>json_encode($sendinfo),
                                'error_log'=>$result['msg'],
                                'status'=>2,
                                'created_at'=>now(),
                                'updated_at'=>now(),
                            ];
                            DB::table('sysn_log')->insert($sysn);

                            return jsonErrorReturn('fail', '审批结果同步失败！' . $result['msg']);
                        }
                    }else{
                        $info = [
                            'id' => $order->id,
                            'user_id' => $nextApprover,
                            'step' => $nextStep,
                            'updated_at' => now(),
                        ];
                    }
                } else {
                    if($nextApprover == 'over'){
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                        $url = config('sass.send_api')['information']['url'];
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
                            $sysn = [
                                'token'=>$token,
                                'method'=>'patch',
                                'url'=>$url,
                                'info'=>json_encode($sendinfo),
                                'error_log'=>$result['msg'],
                                'status'=>2,
                                'created_at'=>now(),
                                'updated_at'=>now(),
                            ];
                            DB::table('sysn_log')->insert($sysn);

                            return jsonErrorReturn('fail', '审批结果同步失败！' . $result['msg']);


                        }
                    }else{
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

    public function sendDate($token, $method, $url, $data)
    {
        Log::info('调了cy接口');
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
