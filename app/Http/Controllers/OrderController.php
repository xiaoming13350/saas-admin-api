<?php

namespace App\Http\Controllers;

use App\Models\Activity;
use App\Models\Info;
use App\Models\Asset;
use App\Models\AssetRepair;
use App\Models\TeamReservation;
use App\Services\ActivityService;
use App\Services\DailyService;
use App\Services\InfoService;
use App\Services\RepairService;
use App\Services\ReservationService;
use App\Services\PlaceCheckService;
use App\Services\TeamService;
use Illuminate\Http\Request;
use App\Models\Oa;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use App\Services\OaService;
use App\Services\WorkOrderService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OrderController extends Controller
{

    protected $oaService;
    protected $activityService;
    protected $dailyService;
    protected $infoService;

    protected $workOrderService;
    protected $repairService;
    protected $reservationService;
    protected $placeCheckService;
    protected $teamService;


    public function __construct(OaService $oaService, ActivityService $activityService, DailyService $dailyService, InfoService $infoService, WorkOrderService $workOrderService, RepairService $repairService, ReservationService $reservationService, PlaceCheckService $placeCheckService, TeamService $teamService)
    {
        $this->oaService = $oaService;
        $this->activityService = $activityService;
        $this->dailyService = $dailyService;
        $this->infoService = $infoService;
        $this->workOrderService = $workOrderService;
        $this->repairService = $repairService;
        $this->reservationService = $reservationService;
        $this->placeCheckService = $placeCheckService;
        $this->teamService = $teamService;
    }


    /**
     * Notes: 工单列表接口(后台)
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function adminOrder(Request $request)
    {
        $param = [
            'page' => $request->input('page', 1),
            'limit' => $request->input('limit', 10),
            'status' => $request->input('status', 1)
        ];
        $admin = auth('api')->user();

        $data = $this->workOrderService->getOrder($param, $admin->id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 工单列表接口(小程序)
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function order(Request $request)
    {
        $param = [
            'page' => $request->input('page', 1),
            'limit' => $request->input('limit', 10),
            'status' => $request->input('status', 1)
        ];
        $admin = auth('api')->user();

        $data = $this->oaService->getOrder($param, $admin->id);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:工单详情接口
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
            $url = $request->url(); // 获取请求的完整URL
            $is_v2 = true;
            // 检查URL中是否包含"v2"
            if (strpos($url, '/v2/') === false) {
                $is_v2 = false;
            }
            $info = $this->oaService->getOrderInfo($id, $is_v2);
            if ($info) {
                return jsonSuccessReturn($info);
            } else {
                return jsonErrorReturn('fail', '数据不存在！');
            }
        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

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
        $token = $request->header('x-token');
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
            return jsonErrorReturn('fail', '工单ID不能为空！');
        } else {
            $order = WorkOrder::find($id);
            if (!$order) {
                return jsonErrorReturn('fail', '工单不存在！');
            }
            $realId = $order->real_id;
        }
        try {
            DB::beginTransaction();

            if ($order->table_name == 'oas') {
                // 修改OA审批
                $service = $this->oaService;

            } elseif ($order->table_name == 'activity') {
                $service = $this->activityService;

            } elseif ($order->table_name == 'daily') {
                $service = $this->dailyService;

            } elseif ($order->table_name == 'information') {
                $service = $this->infoService;

            } elseif ($order->table_name == 'asset_repairs') {
                $service = $this->repairService;

            } elseif ($order->table_name == 'reservation') {
                $service = $this->reservationService;

            } elseif ($order->table_name == 'place_check') {
                $service = $this->placeCheckService;

            } elseif ($order->table_name == 'team_reservation') {
                $service = $this->teamService;
            } else {
                return jsonErrorReturn('fail', '请稍等！');
            }
            $data = $service->approve($realId, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];
            if ($bool) {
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

                if(in_array($order->table_name, ['oas', 'activity', 'team_reservation','daily'])){
                    if(!$nextApprover){
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                        if ($order->table_name == 'activity') {
                            $url = config('sass.send_api')['activity']['url'];
                            $ActivityId = Activity::where('id', $realId)->value('activity_id');
                            if (!$ActivityId) {
                                return jsonErrorReturn('fail', '该活动不存在！');
                            }
                            $sendinfo = [
                                'ID' => (int)$ActivityId
                            ];
                            if ($status == 2) {
                                $url = $url . $ActivityId . "/pass";
                            } else {
                                $url = $url . "fail";
                                $sendinfo['reason'] = $refuse;
                            }
                            $result = $this->sendDate($token, 'patch', $url, $sendinfo);
                            if (!isset($result['code']) || $result['code'] != 0) {

                                return jsonErrorReturn('fail', '审批结果同步失败！' . $result['msg']);


                            }
                        }
                        if ($order->table_name == 'team_reservation') {
                            $TeamId = TeamReservation::where('id', $realId)->value('team_id');
                            $url = config('sass.send_api')['teamReservation_get']['url'];
                            $result = $this->sendDate($token, 'get', $url, []);
                            if (!isset($result['code']) || $result['code'] != 0 || !$result['data']['groupAppointVersion']) {

                                return jsonErrorReturn('fail', '获取同步接口配置失败！' . $result['msg']);
                            }else{
                                $version = $result['data']['groupAppointVersion'];
                                if($version == 1){
                                    $url1 = config('sass.send_api')['teamReservation']['url'];
                                    $sendinfo1 = [
                                        'ID' => (int)$TeamId
                                    ];
                                    if ($status == 2) {
                                        $url1 = $url1 . $TeamId . "/pass";
                                    } else {
                                        $url1 = $url1 . "fail";
                                        $sendinfo1['reason'] = $refuse;
                                    }
                                }else{
                                    $url1 = config('sass.send_api')['teamReservation_v2']['url'];
                                    $sendinfo1 = [
                                        'id' => (int)$TeamId
                                    ];
                                    if ($status == 2) {
                                        $url1 = $url1 . $TeamId . "/approve";
                                    } else {
                                        $url1 = $url1 .$TeamId .  "/reject";
                                        $sendinfo1['reason'] = $refuse;
                                    }
                                }

                                $result1 = $this->sendDate($token, 'patch', $url1, $sendinfo1);
                                if (!isset($result1['code']) || $result1['code'] != 0) {

                                    return jsonErrorReturn('fail', '审批结果同步失败！' . $result1['msg']);
                                }
                            }
                        }
                    }else{
                        $info = [
                            'id' => $order->id,
                            'user_id' => implode(',',explode('-',$nextApprover)),
                            'step' => $nextStep,
                            'updated_at' => now(),
                        ];
                    }

                }else{
                    if (!$nextApprover) {
                        do {
                            $data = $service->approve($id, $status, '');
                            $nextApprover = $data['nextApprover'];
                            $nextStep = $data['nextStep'];
                            $completeOrder = [
                                'user_id' => 0,
                                'applicant' => $order->applicant,
                                'real_id' => $realId,
                                'table_name' => $order->table_name,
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
                            if ($order->table_name == 'information') {
                                $url = config('sass.send_api')['information']['url'];
                                $InformationId = Info::where('id', $realId)->value('info_id');
                                if (!$InformationId) {
                                    return jsonErrorReturn('fail', '该信息不存在！');
                                }
                                $sendinfo = [
                                    'ID' => (int)$InformationId
                                ];
                                if ($status == 2) {
                                    $url = $url . $InformationId . "/pass";
                                } else {
                                    $url = $url . "fail";
                                    $sendinfo['reason'] = $refuse;
                                }
                                $result = $this->sendDate($token, 'patch', $url, $sendinfo);
                                if (!isset($result['code']) || $result['code'] != 0) {

                                    return jsonErrorReturn('fail', '审批结果同步失败！' . $result['msg']);


                                }
                            }

                        } else {
                            $info = [
                                'id' => $order->id,
                                'user_id' => $nextApprover,
                                'step' => $nextStep,
                                'updated_at' => now(),
                            ];
                        }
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
        $OA = Oa::find($id);
        if (!$OA) {
            return jsonErrorReturn('fail', '该申请单不存在！');
        }
        if ($OA->applicant != $admin->id) {
            return jsonErrorReturn('fail', '无法撤销他人申请单！');
        }
        if (!$OA->state > 3) {
            return jsonErrorReturn('fail', '流程已完结，无法撤销！');
        }

        try {
            DB::beginTransaction();
            // 修改维修审批人
            if ($OA->update(['state' => 7, 'updated_at' => now()])) {

                Asset::where('id', $OA->asset_id)->update(['state' => 1, 'updated_at' => now()]);
                WorkOrder::where(['real_id' => $id, 'table_name' => 'asset_repairs'])->delete();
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
     * Notes：团队预约审批
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function teamApprove($token, $id, $status, $refuse)
    {

        $teamReservation = TeamReservation::where(['team_id' => $id, 'status' => 1])->first();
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

        try {
            DB::beginTransaction();
            $order = WorkOrder::where(['real_id' => $teamReservation->id, 'table_name' => 'team_reservation', 'status' => 1])->first();
            $data = $this->teamService->approve($teamReservation->id, $status, $refuse, $admin->id);
            if ($data['bool']) {
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'real_id' => $order->real_id,
                    'table_name' => $order->table_name,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => $order->step,
                    'status' => $status,
                ];
                $this->workOrderService->createComplete($completeOrder);
                $info = [
                    'id' => $order->id,
                    'user_id' => $data['nextApprover'],
                    'status' => $data['state'] ? 2 : 1,
                    'step' => $order->step + 1,
                    'updated_at' => now(),
                ];
                $bool2 = $this->workOrderService->createOrUpdate($info);
                if ($bool2 && $data['state']) {
                    //同步审核结果
                    $url = config('sass.send_api')['teamReservation']['url'];
                    $sendinfo = [
                        'ID' => (int)$id
                    ];
                    if ($status == 2) {
                        $url = $url . "pass";
                    } else {
                        $url = $url . "fail";
                        $sendinfo['reason'] = $refuse;
                    }
                    $result = $this->sendDate($token, 'patch', $url, $sendinfo);
                    if (!isset($result['code']) || $result['code'] != 0) {

                        return jsonErrorReturn('fail', '审批结果同步失败！' . $result['msg']);
                    }

                }

                DB::commit();
                return jsonSuccessReturn([], '审批成功');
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
        Log::info('调了cy-接口'.json_encode($data).' '.now());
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
