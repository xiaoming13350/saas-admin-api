<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\ApprovalDetail;
use App\Models\ApprovalOa;
use App\Models\ApprovalType;
use App\Models\Asset;
use App\Models\AssetSupplier;
use App\Models\AssetType;
use App\Models\CompleteOrder;
use App\Models\Oa;
use App\Models\Place;
use App\Models\Schedule;
use App\Models\Approval;
use App\Models\Department;
use App\Models\WorkOrder;
use App\Models\Attendance;
use App\Models\RestTimeLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class OaService
{
    /**
     * Notes:申请类型
     * User: LJX
     * Date: 2024/3/12
     * Time: 11:22
     * @param $oaType
     * @param $rest_time
     * @param $years_time
     * @return array|\Illuminate\Config\Repository|\Illuminate\Contracts\Foundation\Application|mixed
     */
    public function types($oaType, $rest_time, $years_time)
    {
        $data = [];

        if ($oaType != 2) {
            $types = ApprovalType::where(['parent_id' => $oaType, 'status' => 1])->select('id', 'name')->get();

            foreach ($types as $value) {
                $dataItem = [
                    'id' => $value['id'],
                    'value' => $value['name'],
                ];

                if ($value['id'] == 12) {
                    $dataItem['rest_time'] = $rest_time;
                    $dataItem['unit'] ='小时';
                }
                if ($value['id'] == 13) {
                    $dataItem['rest_time'] = (float)$years_time;
                    $dataItem['unit'] ='天';
                }
                $data[] = $dataItem;
            }
        } else {
            $data[] = [
                "id" => 2,
                "value" => "加班"
            ];
        }


        return $data;
    }

    /**
     * Notes:待审批OAid
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $Ids = WorkOrder::where(['table_name' => 'oas', 'status' => 1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();;
        $data = [
            'Ids' => $Ids
        ];
        return $data;
    }

    /**
     * Notes:我发起的审批列表
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:07
     * @param $param
     * @param $id
     * @return array
     */
    public function getMyList($param, $id)
    {
        $query = Oa::query();
        $rest = ApprovalType::where(['parent_id' => 1, 'status' => 1])->pluck('id')->toArray();
        $out = ApprovalType::where(['parent_id' => 3, 'status' => 1])->pluck('id')->toArray();
        if (!empty($param['oaType'])) {
            if ($param['oaType'] == 1) {//请假
                $query->whereIn('type', $rest);
            } elseif ($param['oaType'] == 2) {//外出
                $query->whereIn('type', $out);
            } elseif ($param['oaType'] == 3) {//加班
                $query->where('type', 2);
            } elseif ($param['oaType'] == 12) {//调休
                $query->where('type', 12);
            } elseif ($param['oaType'] == 23) {//调班
                $query->where('type', 23);
            }
        }
        $total = $query->where('user_id', $id)->count();
        $list = $query->where('user_id', $id)->orderBy('created_at', 'desc')->select(['id', 'type', 'started_at', 'end_at', 'duration','refuse', 'created_at', 'updated_at', 'status'])->forPage($param['page'], $param['limit'])->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                $item['type_name'] = ApprovalType::where('id', $item['type'])->value('name');
                $item['unit'] ='小时';
                if ($item['type'] == 15) {
                    $item['duration'] =(int)$item['duration'];
                    $item['unit'] ='天';
                }
                $item['state'] = $item['status'];
                unset($item['status']);
                $item['flow'] = [];
                $flow = CompleteOrder::where(['real_id' => $item['id'],'table_name' => 'oas'])->select(['user_id', 'updated_at', 'status'])->get();
                if (!$flow->isEmpty()) {
                    foreach ($flow as $v) {
                        $approver = AdminUser::where('id', $v['user_id'])->value('username');
                        if ($v['status'] == 2) {
                            $state = $approver ? '通过' : '自动通过';
                            $approver = $approver ? $approver : '系统自动审批';
                        } else {
                            $state = '未通过';
                        }
                        $item['flow'][] = [
                            'approver' => $approver ?? '',
                            'approver_at' => $v['updated_at'],
                            'status' => $state,
                            'refuse' => $v['status'] == 2 ? '' : $item['refuse'],
                        ];
                    }
                }
            }
        }

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $param['page'],
            'limit' => $param['limit'],
        ];
        return $data;
    }

    /**
     * Notes:oa详情
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:11
     * @param $id
     * @return mixed
     */
    public function info($id,$is_v2)
    {
        $Oa = Oa::find($id);
        if ($Oa) {
            $Oa->username = AdminUser::where('id', $Oa->user_id)->value('username');
            $Oa->type_name = ApprovalType::where('id', $Oa->type)->value('name');
            $Oa->unit ='小时';
            if ($Oa->type == 15) {
                $Oa->duration =(int)$Oa->duration;
                $Oa->unit ='天';
            }
            $flowArr = [];
            $flow = CompleteOrder::where(['real_id' => $id,'table_name' => 'oas'])->select(['user_id', 'updated_at', 'status'])->get();
            if (!$flow->isEmpty()) {
                foreach ($flow as $v) {
                    $approver = AdminUser::where('id', $v['user_id'])->value('username');
                    if ($v['status'] == 2) {
                        $state = $approver ? '通过' : '自动通过';
                        $status = $approver ? 2 : 4;
                        $approver = $approver ? $approver : '系统自动审批';
                    } else {
                        $state = '未通过';
                        $status = 3;
                    }

                    $flowArr[] = [
                        'approver' => $approver ?? '',
                        'approver_at' => $v['updated_at'],
                        'status' => $state,
                        'state' => $status,
                        'refuse' => $v['status'] == 2 ? '' : $Oa['refuse'],
                    ];
                }
            }
            if($Oa->status==1){
                $incomplete = [];
                $approvers = explode(',',$Oa['approver']);
                if($approvers){
                    foreach ($approvers as $key=>$val){
                        if($key+1>=$Oa['step']){
                            $approverId = explode('-', $val);
                            $approverNameArr = AdminUser::whereIn('id',$approverId)->pluck('username')->toArray();
                            if($approverNameArr){
                                $approverName = implode('/',$approverNameArr);
                            }else{
                                $approverName = '自动通过';
                            }
                            $incomplete[]=[
                                'approver' => $approverName,
                                'approver_at' => '',
                                'status' => '待审批',
                                'state' => 1,
                                'refuse' => '',
                            ];
                        }
                    }
                }
                $flowArr = array_merge($flowArr,$incomplete);
            }
            $Oa->flow = $flowArr;
        }
        return $Oa;

    }


    /**获取后台审批列表
     * Notes:
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:19
     * @param $param
     * @param $id
     * @return array
     */
    public function getOaList($param, $id)
    {
        $query = OA::query();
        if ($param['name']) {
            $userId = AdminUser::where('username', 'like', "%{$param['name']}%")->pluck('id');
            $query->whereIn('user_id', $userId);
        }
        $rest = ApprovalType::where(['parent_id' => 1, 'status' => 1])->pluck('id')->toArray();
        $out = ApprovalType::where(['parent_id' => 3, 'status' => 1])->pluck('id')->toArray();
        if (!empty($param['type'])) {
            $type = [];
            if (in_array(1, $param['type'])) {
                $type = array_merge($type, $rest);
            }
            if (in_array(3, $param['type'])) {
                $type = array_merge($type, $out);
            }
            if (in_array(2, $param['type'])) {
                $type[] = 2;
            }
            if (in_array(12, $param['type'])) {
                $type[] = 12;
            }
            if (in_array(23, $param['type'])) {
                $type[] = 23;
            }
            $type = array_values(array_unique($type));
            $query->whereIn('type', $type);
        }
        if (!empty($param['is_approve'])) {
            $query->where('is_approve', $param['is_approve']);
        }
        if ($param['status']) {
            $query->where('status', $param['status']);
        }else{
            $query->where('status', '<',4);
        }

        $total = $query->count();
        if (!empty($param['page']) && !empty($param['limit'])) {
            $query->forPage($param['page'], $param['limit']);
        }
        $list = $query->orderBy('created_at', 'desc')->get();
        if ($total > 0) {
            foreach ($list as &$item) {
                $item->orderId = WorkOrder::where(['real_id' => $item->id, 'table_name' => 'oas'])->value('id');
                $userInfo = AdminUser::where('id', $item->user_id)->first();
                if ($userInfo) {
                    $item->name = $userInfo->username;
                    $item->mobile = $userInfo->mobile;
                    $item->department = Department::where('id', $userInfo->department_id)->value('name');
                } else {
                    $item->name = '';
                    $item->mobile = '';
                    $item->department = '';
                }
                $typeName = ApprovalType::where('id', $item->type)->value('name');
                $typeParentId = ApprovalType::where('id', $item->type)->value('parent_id');
                $typeParentName = ApprovalType::where('id', $typeParentId)->value('name');
                if($item->type == 15){
                    $item->typeName = $typeName??'';
                }else{
                    $item->typeName = $typeParentName?$typeParentName.' ('.$typeName.')': $typeName ;
                }
                $flowArr = [];
                $flow = CompleteOrder::where(['real_id' => $item->id,'table_name' => 'oas'])->select(['user_id', 'updated_at', 'status'])->get();
                if (!$flow->isEmpty()) {
                    foreach ($flow as $v) {
                        $approver = AdminUser::where('id', $v['user_id'])->value('username');
                        if ($v['status'] == 2) {
                            $state = $approver ? '通过' : '自动通过';
                            $approver = $approver ? $approver : '系统自动审批';
                        } else {
                            $state = '未通过';
                        }
                        $flowArr[] = [
                            'approver' => $approver ?? '',
                            'approver_at' => $v['updated_at'],
                            'status' => $state,
                            'refuse' => $v['status'] == 2 ? '' : $item['refuse'],
                        ];
                    }
                }
                $item->flow = $flowArr;
            }
        }

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $param['page'],
            'limit' => $param['limit'],
        ];
        return $data;
    }

    /**
     * Notes:获取工单列表
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:23
     * @param $param
     * @param $id
     * @return array
     */
    public function getOrder($param, $id)
    {
        $approvalType = ApprovalType::where('status', 1)->pluck('name', 'id');

        $query = WorkOrder::whereNot('table_name', 'daily')->query();
        if ($param['status']) {
            if ($param['status'] == 1) {
                $query->where(['status' => $param['status']]);
                $query->whereRaw("FIND_IN_SET('" . $id . "', user_id)");
                $query->orderBy('updated_at', 'desc');
            } elseif ($param['status'] == 2) {
                $oaIds = CompleteOrder::where('user_id', $id)->select(['real_id', 'table_name'])->get()->toArray();
                $orderIds = [];
                foreach ($oaIds as $v) {
                    $orderId = WorkOrder::where(['real_id' => $v['real_id'], 'table_name' => $v['table_name']])->value('id');
                    if ($orderId && !in_array($orderId, $orderIds)) {
                        array_push($orderIds, $orderId);
                    }
                }
                $query->whereIn('id', $orderIds);
                $query->orderBy('updated_at', 'desc');
            } else {
                $query->where('applicant', $id)->orderBy('updated_at', 'desc');
            }
        }

        $total = $query->count();
        $list = $query->select(['id', 'real_id', 'table_name', 'updated_at'])->forPage($param['page'], $param['limit'])->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                $itemInfo = DB::table($item['table_name'])->where('id', $item['real_id'])->first();
                if ($itemInfo) {
                    $itemInfo = (array)$itemInfo;
                    if ($item['table_name'] == 'oas') {
                        if ($itemInfo['type'] == 2) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的加班申请';
                            $item['type'] = 2;
                            $item['started_at'] = $itemInfo['started_at'];
                            $item['end_at'] = $itemInfo['end_at'];
                            $item['reason'] = $itemInfo['notes'];
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['order_type'] = '加班';
                        }elseif ($itemInfo['type'] == 12) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的调休申请';
                            $item['type'] = 12;
                            $item['started_at'] = $itemInfo['started_day'];
                            $item['end_at'] = $itemInfo['end_day'];
                            $item['apm1'] = $itemInfo['apm1'];
                            $item['apm2'] = $itemInfo['apm2'];
                            $item['reason'] = $itemInfo['notes'];
                            $item['img_url'] = explode(',',$itemInfo['img_url']);
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['order_type'] = '调休';
                        }elseif ($itemInfo['type'] == 23) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的AB班调岗申请';
                            $item['type'] = $itemInfo['type'];
                            $item['started_day'] = $itemInfo['started_day'];
                            $item['end_day'] = $itemInfo['end_day'];
                            $item['reason'] = $itemInfo['notes'];
                            $item['img_url'] = explode(',',$itemInfo['img_url']);
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['order_type'] = 'AB班调岗申请';
                        } elseif (in_array($itemInfo['type'], [14, 15])) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的外出申请';
                            $item['type'] = 15;
                            $item['started_day'] = $itemInfo['started_day'];
                            $item['end_day'] = $itemInfo['end_day'];
                            $item['reason'] = $itemInfo['notes'];
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['order_type'] = $approvalType[$itemInfo['type']] ?? '未知';
                            $item['tool'] = $itemInfo['tool'] ;
                            $item['from'] = $itemInfo['from'];
                            $item['to'] = $itemInfo['to'];

                        } elseif (in_array($itemInfo['type'],[3, 4, 5, 6, 7, 8, 9, 10,11,13,24,25,26])) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的请假申请';
                            $item['type'] = 1;
                            $item['type_name'] = $approvalType[$itemInfo['type']] ?? '未知';
                            $item['started_at'] = $itemInfo['started_day'];
                            $item['end_at'] = $itemInfo['end_day'];
                            $item['apm1'] = $itemInfo['apm1'];
                            $item['apm2'] = $itemInfo['apm2'];
                            $item['reason'] = $itemInfo['notes'];
                            $item['img_url'] = explode(',',$itemInfo['img_url']);
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['order_type'] = $approvalType[$itemInfo['type']] ?? '未知';
                        }
                        $item['state'] = $itemInfo['status'];
                    } elseif ($item['table_name'] == 'activity') {
                        $item['name'] = $itemInfo['name'];
                        $item['type'] = 19;
                        $info['activity_id'] = $itemInfo['activity_id'];
                        $item['activity_time'] = $itemInfo['activity_time'];
                        $item['area'] = $itemInfo['area'];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['order_type'] = '活动申请';
                        $item['state'] = $itemInfo['status'];
                    } elseif ($item['table_name'] == 'information') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] = $username . '的信息发布申请';
                        $item['type'] = 20;
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['order_type'] = '信息发布申请';
                        $item['state'] = $itemInfo['status'];
                    }elseif ($item['table_name'] == 'asset_repairs') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $Asset = Asset::find($itemInfo['asset_id']);
                        $item['name'] = $username . '的报修申请';
                        $item['type'] = 4;
                        $item['asset_name'] = $Asset->name;
                        $item['type_name'] = AssetType::where('id', $Asset->type)->value('name');
                        $place = Place::find($Asset['place_id']);
                        $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
                        $item['position'] = $newFloor[$place['floor']] . $place['name'];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['state'] = $itemInfo['state'];
                        $item['username'] = $username;
                        $item['order_type'] = '展项维修';
                    } elseif ($item['table_name'] == 'reservation') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] = $username . '的场地预约申请';
                        $item['type'] = 18;
                        $place = Place::find($itemInfo['place_id']);
                        $item['place_name'] = $place['name'];
                        $item['floor_name'] = config('sass.floor')[$place['floor']];
                        $item['order_type'] = '场地预约';
                        $item['state'] = $itemInfo['status'];
                    }elseif ($item['table_name'] == 'team_reservation') {
                        $item['name'] = $itemInfo['name'];
                        $item['team_time'] = $itemInfo['team_time'];
                        $item['team_count'] = $itemInfo['team_count'];
                        $item['type'] = 21;
                        $placeIds = explode(',',$itemInfo['place_id']);
                        $placeName = Place::whereIN('id',$placeIds)->pluck('name')->toArray();
                        $item['place_name'] = implode(',',$placeName);
                        $item['floor_name'] = '';
                        $item['order_type'] = '团队预约申请';
                        $item['state'] = $itemInfo['status'];
                    }elseif ($item['table_name'] == 'place_check') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] = $username . '的场地申请';
                        $item['type'] = 22;
                        $item['place_name'] = $itemInfo['place_name'];
                        $item['floor_name'] = '';
                        $item['order_type'] = '场地申请';
                        $item['state'] = $itemInfo['status'];
                    }

                    if ($param['status'] == 2) {
                        $item['table'] = 1;
                    } else {
                        $item['table'] = 0;
                    }
                    $item['flow'] = [];
                    $refuse = $itemInfo['refuse'] ?? '';
                    $flow = CompleteOrder::where(['real_id' => $item['real_id'],'table_name' => $item['table_name']])->select(['user_id', 'step', 'updated_at', 'status'])->get();
                    if (!$flow->isEmpty()) {
                        foreach ($flow as $v) {
                            $approver = AdminUser::where('id', $v['user_id'])->value('username');
                            if ($v['status'] == 2) {
                                $state = $approver ? '通过' : '自动通过';
                                $approver = $approver ? $approver : '系统自动审批';
                            } else {
                                $state = '未通过';
                            }
                            $item['flow'][] = [
                                'approver' => $approver ?? '',
                                'approver_at' => $v['updated_at'],
                                'status' => $state,
                                'refuse' => $v['status'] == 2 ? '' : $refuse,
                            ];
                        }
                    }
                    unset($item['table_name']);
                } else {
                    unset($item);
                }

            }
        }

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $param['page'],
            'limit' => $param['limit'],
        ];
        return $data;
    }

    /**
     * Notes:工单详情
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:28
     * @param $id
     * @return array
     */
    public function getOrderInfo($id,$is_v2)
    {
        $approvalType = ApprovalType::where('status', 1)->pluck('name', 'id');
        $orderInfo = WorkOrder::find($id);

        if ($orderInfo) {
            $order = DB::table($orderInfo->table_name)->where('id', $orderInfo->real_id)->first();
            if ($order) {
                $order = (array)$order;
                $info = [];
                if ($orderInfo->table_name == 'oas') {
                    $user = AdminUser::where('id', $order['user_id'])->first();
                    if($order['img_url']){
                        $order['img_url'] = explode(',',$order['img_url']);
                    }else{
                        $order['img_url'] = [];
                    }
                    if ($order['type'] == 2) {
                        $info['username'] = $user->username;
                        $info['mobile'] = $user->mobile;
                        $info['started_at'] = $order['started_at'];
                        $info['end_at'] = $order['end_at'];
                        $info['duration'] = $order['duration'];
                        $info['reason'] = $order['notes'];
                        $info['created_at'] = $order['created_at'];
                    }elseif ($order['type'] == 12) {
                        $info['username'] = $user->username;
                        $info['mobile'] = $user->mobile;
                        $info['started_at'] = $order['started_day'];
                        $info['end_at'] = $order['end_day'];
                        $info['apm1'] = $order['apm1'];
                        $info['apm2'] = $order['apm2'];
                        $info['duration'] = $order['duration'];
                        $info['reason'] = $order['notes'];
                        $info['img_url'] = $order['img_url'] ;
                        $info['created_at'] = $order['created_at'];
                    }elseif ($order['type'] == 23) {
                        $info['username'] = $user->username;
                        $info['mobile'] = $user->mobile;
                        $info['started_at'] = $order['started_day'];
                        $info['end_at'] = $order['end_day'];
                        $info['img_url'] = $order['img_url'] ;
                        $info['duration'] = $order['duration'];
                        $info['reason'] = $order['notes'];
                        $info['created_at'] = $order['created_at'];
                    } elseif (in_array($order['type'], [14, 15])) {
                        $info['name'] = $user->username . '的外出申请';
                        $info['username'] = $user->username;
                        $info['mobile'] = $user->mobile;
                        $info['type_name'] = $approvalType[$order['type']] ?? '未知';
                        $info['started_at'] = $order['started_at'];
                        $info['end_at'] = $order['end_at'];
                        $info['duration'] = $order['duration'];
                        $info['reason'] = $order['notes'];
                        if ($order['type'] == 15) {
                            $info['tool'] = $order['tool'];
                            $info['from'] = $order['from'];
                            $info['to'] = $order['to'];
                        }
                        $info['created_at'] = $order['created_at'];
                    } elseif (in_array($order['type'], [3, 4, 5, 6, 7, 8, 9, 10,11,13,24,25,26])) {
                        $info['username'] = $user->username;
                        $info['mobile'] = $user->mobile;
                        $info['type_name'] = $approvalType[$order['type']] ?? '未知';
                        $info['started_at'] = $order['started_day'];
                        $info['end_at'] = $order['end_day'];
                        $info['apm1'] = $order['apm1'];
                        $info['apm2'] = $order['apm2'];
                        $info['img_url'] = $order['img_url'] ;
                        $info['duration'] = $order['duration'];
                        $info['reason'] = $order['notes'];
                        $info['created_at'] = $order['created_at'];
                    }
                } elseif ($orderInfo->table_name == 'activity') {
                    $username = AdminUser::where('id', $order['applicant'])->value('username');
                    $info['name'] = $username . '的活动申请';
                    $info['type'] = 19;
                    $info['activity_id'] = $order['activity_id'];
                    $info['created_at'] = $order['created_at'];
                    $info['username'] = $username;
                    $info['order_type'] = '活动申请';
                } elseif ($orderInfo->table_name == 'information') {
                    $username = AdminUser::where('id', $order['applicant'])->value('username');
                    $info['name'] = $username . '的信息发布申请';
                    $info['type'] = 20;
                    $info['created_at'] = $order['created_at'];
                    $info['username'] = $username;
                    $info['order_type'] = '信息发布申请';
                }elseif ($orderInfo->table_name == 'reservation') {
                    $username = AdminUser::where('id', $order['applicant'])->value('username');
                    $info['name'] = $username . '的场地预约申请';
                    $info['type'] = 18;
                    $info['created_at'] = $order['created_at'];
                    $info['username'] = $username;
                    $info['order_type'] = '场地预约申请';
                } elseif ($orderInfo->table_name == 'team_reservation') {
                    $info['name'] = '团队预约申请';
                    $info['type'] = 21;
                    $info['team_id'] = $order['team_id'];
                    $info['created_at'] = $order['created_at'];
                    $info['username'] = '';
                    $info['order_type'] = '团队预约申请';
                } elseif ($orderInfo->table_name == 'asset_repairs') {
                    $applicant = AdminUser::find($order['applicant']);
                    $Asset = Asset::find($order['asset_id']);
                    $info['asset_name'] = $Asset->name;
                    $info['code'] = $Asset->code;
                    $info['type_name'] = AssetType::where('id', $Asset->type)->value('name');
                    $info['model'] = $Asset->model;
                    $info['brand'] = $Asset->brand;
                    $info['supplier'] = AssetSupplier::where('id', $Asset->supplier)->value('name');
                    $info['supplier_mobile'] = $Asset->supplier_mobile;
                    $place = Place::find($Asset['place_id']);
                    $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
                    $info['position'] = $newFloor[$place['floor']] . $place['name'];
                    $info['username'] = $applicant->username;
                    $info['mobile'] = $applicant->mobile;
                    $info['level'] = $order['level'];
                    $info['type'] = $order['type'];
                    $info['interact'] = $order['interact'];
                    $info['unit'] = $order['unit'];
                    $info['created_at'] = $order['created_at'];
                    $info['report_content'] = $order['report_content'];
                    if ($order['report_img']) {
                        $info['report_img'] = explode(',', $order['report_img']);
                    } else {
                        $info['report_img'] = [];
                    }
                }
                $flowArr = [];
                $completeCount = 0;
                $statusCompleteLate = 2;
                $stepCompleteLate = 1;
                $flow = CompleteOrder::where(['real_id' => $orderInfo['real_id'],'table_name' =>$orderInfo->table_name])->get();
                if (!$flow->isEmpty()) {
                    if($orderInfo->table_name == 'asset_repairs'){
                        $completeCount = count($flow);
                        foreach ($flow as $v) {
                            $statusCompleteLate = $v['status'];
                            $stepCompleteLate = $v['step'];
                            if ($v['step'] == 1) {
                                $approver = AdminUser::where('id', $v['user_id'])->value('username');
                                if ($v['status'] == 2) {
                                    $state = $approver ? '通过' : '自动通过';
                                    $approver = $approver ?? '系统自动审批';
                                } else {
                                    $state = '未通过';
                                }
                                $name = '审批人';
                            } else {
                                $approver = AdminUser::where('id', $v['user_id'])->value('username');
                                if ($v['status'] == 2) {
                                    $state = '已接单';
                                    $name = '接单人';
                                } else {
                                    $state = '已处理';
                                    $name = '维修人';
                                }
                                $approver = $approver ??'';
                            }
                            $flowArr[] = [
                                'name' => $name,
                                'approver' => $approver ?? '',
                                'approver_at' => $v['updated_at'],
                                'status' => $state,
                                'refuse' => $v['status'] == 2 ? '' : $order['refuse'],
                            ];
                        }
                    }else{
                        foreach ($flow as $v) {
                            $approver = AdminUser::where('id', $v['user_id'])->value('username');
                            if ($v['status'] == 2) {
                                $state = $approver ? '通过' : '自动通过';
                                $status = $approver ? 2 : 4;
                                $approver = $approver ??'系统自动审批';
                            } else {
                                $state = '未通过';
                                $status = 3;
                            }
                            $flowArr[] = [
                                'approver' => $approver ?? '',
                                'approver_at' => $v['updated_at'],
                                'status' => $state,
                                'state' => $status,
                                'refuse' => $v['status'] == 2 ? '' : $order['refuse'],
                            ];
                            if($v['status'] != 2){
                                break;
                            }
                        }
                    }

                }
                $incomplete = [];

                if($orderInfo->table_name == 'asset_repairs'){
                    if ($order['step'] == 1) {
                        $approvers = json_decode($order['approver'], true);
                        if ($approvers) {
                            foreach ($approvers as $key => $val) {
                                if ($key + 1 > $completeCount) {
                                    $appoversInfo = explode('-', $val);
                                    $approverId = explode(',', $appoversInfo[0]);
                                    $stepNow = $appoversInfo[1];
                                    $approverNameArr = AdminUser::whereIn('id', $approverId)->pluck('username')->toArray();
                                    if ($approverNameArr) {
                                        $approverName = implode('/', $approverNameArr);
                                    } else {
                                        $approverName = '自动通过';
                                    }
                                    if ($stepNow == 1) {
                                        $incomplete[] = [
                                            'name' => '审批人',
                                            'approver' => $approverName,
                                            'approver_at' => '',
                                            'status' => '待审批',
                                            'state' => 1,
                                            'refuse' => '',
                                        ];
                                    } else {
                                        $incomplete[] = [
                                            'name' => '接单人',
                                            'approver' => $approverName,
                                            'approver_at' => '',
                                            'status' => '待接单',
                                            'state' => 1,
                                            'refuse' => '',
                                        ];
                                        $incomplete[] = [
                                            'name' => '维修人',
                                            'approver' => $approverName,
                                            'approver_at' => '',
                                            'status' => '待维修',
                                            'state' => 1,
                                            'refuse' => '',
                                        ];
                                    }

                                }
                            }
                        }
                    } else {
                        $approvers = json_decode($order['approver'], true);
                        if ($approvers) {
                            $approversCount = count($approvers);
                            $repairer = $approvers[$approversCount - 1];
                            $appoversInfo = explode('-', $repairer);
                            $approverId = explode(',', $appoversInfo[0]);

                            $approverNameArr = AdminUser::whereIn('id', $approverId)->pluck('username')->toArray();
                            if ($approverNameArr) {
                                $approverName = implode('/', $approverNameArr);
                            } else {
                                $approverName = '自动通过';
                            }
                            if ($statusCompleteLate == 2) {
                                if ($stepCompleteLate == 1) {
                                    $incomplete[] = [
                                        'name' => '接单人',
                                        'approver' => $approverName,
                                        'approver_at' => '',
                                        'status' => '待接单',
                                        'state' => 1,
                                        'refuse' => '',
                                    ];
                                    $incomplete[] = [
                                        'name' => '维修人',
                                        'approver' => $approverName,
                                        'approver_at' => '',
                                        'status' => '待维修',
                                        'state' => 1,
                                        'refuse' => '',
                                    ];
                                }else{
                                    $incomplete[] = [
                                        'name' => '维修人',
                                        'approver' => $approverName,
                                        'approver_at' => '',
                                        'status' => '待维修',
                                        'state' => 1,
                                        'refuse' => '',
                                    ];
                                }

                            }
                        }

                    }
                    if ($incomplete) {
                        $flowArr = array_merge($flowArr, $incomplete);
                    }
                }else{
                    if($orderInfo['status']==1) {
                        if($orderInfo['table_name']=='oas' || $orderInfo['table_name']=='activity' || $orderInfo['table_name']=='team_reservation' ){
                            $approvers = explode(',',$order['approver']);
                            if ($approvers) {
                                foreach ($approvers as $key => $val) {
                                    if ($key + 1 >= $order['step']) {
                                        $approverId = explode('-', $val);
                                        $approverNameArr = AdminUser::whereIn('id', $approverId)->pluck('username')->toArray();
                                        if ($approverNameArr) {
                                            $approverName = implode('/', $approverNameArr);
                                        } else {
                                            $approverName = '自动通过';
                                        }
                                        $incomplete[] = [
                                            'approver' => $approverName,
                                            'approver_at' => '',
                                            'status' => '待审批',
                                            'state' => 1,
                                            'refuse' => '',
                                        ];
                                    }
                                }
                            }
                        }else{
                            $approvers = json_decode($order['approver'], true);
                            if ($approvers) {
                                foreach ($approvers as $key => $val) {
                                    if ($key + 1 >= $order['step']) {
                                        $appoversInfo = explode('-', $val);
                                        $approverId = explode(',', $appoversInfo[0]);
                                        $approverNameArr = AdminUser::whereIn('id', $approverId)->pluck('username')->toArray();
                                        if ($approverNameArr) {
                                            $approverName = implode('/', $approverNameArr);
                                        } else {
                                            $approverName = '自动通过';
                                        }
                                        $incomplete[] = [
                                            'approver' => $approverName,
                                            'approver_at' => '',
                                            'status' => '待审批',
                                            'state' => 1,
                                            'refuse' => '',
                                        ];
                                    }
                                }
                            }
                        }

                        $flowArr = array_merge($flowArr,$incomplete);
                    }
                }

                $info['flow'] = $flowArr;

            } else {
                $info = [];
            }

        } else {
            $info = [];
        }
        return $info;
    }

    // 计算请假时长的方法
    public function calculateLeaveDuration($startDate, $endDate, $scheduleId,$userId)
    {
        $startDay = Carbon::parse($startDate)->startOfDay();
        $endDay = Carbon::parse($endDate)->startOfDay();
        $totalDuration = 0; // 初始化总时长
        $schedule = Schedule::find($scheduleId);

        if ($startDay == $endDay) {
            $startDateTime = Carbon::parse($startDate);
            $endDateTime = Carbon::parse($endDate);
            $currentDate = $startDay->toDateString();
            $startTime1 = Carbon::parse($currentDate . ' ' . $schedule['start_at1']);
            $endTime1 = Carbon::parse($currentDate . ' ' . $schedule['end_at1']);

            if($schedule['start_at2']){
                $startTime2 = Carbon::parse($currentDate . ' ' . $schedule['start_at2']);
                $endTime2 = Carbon::parse($currentDate . ' ' . $schedule['end_at2']);
            }

            $workDays = explode(',', $schedule->work_days);
            // 判断是否为工作日
            $isWorkDay = $this->isWorkDay($currentDate, $workDays);
            //AB岗调换判断
            if($isWorkDay){
                $exists = Oa::where([
                    'user_id'  => $userId,
                    'type'     => 23,
                    'status'   => 2,
                    'started_day'  => $currentDate,
                ])->exists();

                $isWorkDay = $exists ? false : $isWorkDay;
            }else{
                $exists = Oa::where([
                    'user_id'  => $userId,
                    'type'     => 23,
                    'status'   => 2,
                    'end_day'  => $currentDate,
                ])->exists();

                $isWorkDay = $exists ? true : $isWorkDay;
            }
            if ($isWorkDay) {

                $overlap1 = 0;
                $overlap2 = 0;
                // 计算第一段上班时间的交集
                if ($startDateTime->lt($endTime1)) {
                    $overlap1 = $this->calculateOverlap($startDateTime, $endDateTime, $startTime1, $endTime1);
                }

                // 计算第二段上班时间的交集
                if($schedule['start_at2']){
                    if ($endDateTime->gt($startTime2)) {
                        $overlap2 = $this->calculateOverlap($startDateTime, $endDateTime, $startTime2, $endTime2);
                    }
                }


                // 累加时长
                $totalDuration += $overlap1 + $overlap2;
            }
        } else {
            $startDateTime = Carbon::parse($startDate);
            $endDateTime = Carbon::parse($endDate);
            while ($startDay->lte($endDay)) {
                $currentDate = $startDay->toDateString();
                $startTime1 = Carbon::parse($currentDate . ' ' . $schedule['start_at1']);
                $endTime1 = Carbon::parse($currentDate . ' ' . $schedule['end_at1']);
                if($schedule['start_at2']){
                    $startTime2 = Carbon::parse($currentDate . ' ' . $schedule['start_at2']);
                    $endTime2 = Carbon::parse($currentDate . ' ' . $schedule['end_at2']);
                }

                $workDays = explode(',', $schedule->work_days);
                // 判断是否为工作日
                $isWorkDay = $this->isWorkDay($currentDate, $workDays);
                //AB岗调换判断
                if($isWorkDay){
                    $exists = Oa::where([
                        'user_id'  => $userId,
                        'type'     => 23,
                        'status'   => 2,
                        'started_day'  => $currentDate,
                    ])->exists();

                    $isWorkDay = $exists ? false : $isWorkDay;
                }else{
                    $exists = Oa::where([
                        'user_id'  => $userId,
                        'type'     => 23,
                        'status'   => 2,
                        'end_day'  => $currentDate,
                    ])->exists();

                    $isWorkDay = $exists ? true : $isWorkDay;
                }

                if ($isWorkDay) {
                    $overlap1 = 0;
                    $overlap2 = 0;
                    // 计算第一段上班时间的交集
                    if ($startDateTime->lt($endTime1)) {
                        $overlap1 = $this->calculateOverlap($startDateTime, $endDateTime, $startTime1, $endTime1);
                    }

                    // 计算第二段上班时间的交集
                    if($schedule['start_at2']){
                        if ($endDateTime->gt($startTime2)) {
                            $overlap2 = $this->calculateOverlap($startDateTime, $endDateTime, $startTime2, $endTime2);
                        }
                    }
                    // 累加时长
                    $totalDuration += $overlap1 + $overlap2;
                }

                // 将日期移动到下一天
                $startDay->addDay();
                $startDateTime = $startDay;
            }
        }

        // 计算小时数 3.5小时为单位
        $unitMinutes = 3.5 * 60;                   // 210 分钟
        $rounded_hours = floor($totalDuration / $unitMinutes) * 3.5;

        return $rounded_hours;
    }

    // 计算加班时长的方法
    public function calculateExtraDuration($startDate, $endDate, $scheduleId,$userId)
    {
        $startDay = Carbon::parse($startDate)->startOfDay();
        $startDayFirst = Carbon::parse($startDate)->startOfDay();
        $endDay = Carbon::parse($endDate)->startOfDay();
        $totalDuration = 0; // 初始化总时长
        $schedule = Schedule::find($scheduleId);

        if ($startDay == $endDay) {
            $startDateTime = Carbon::parse($startDate);
            $endDateTime = Carbon::parse($endDate);
            $currentDate = $startDay->toDateString();
            $startTime1 = Carbon::parse($currentDate . ' ' . $schedule['start_at1']);
            $endTime1 = Carbon::parse($currentDate . ' ' . $schedule['end_at1']);

            if ($schedule['start_at2']) {
                $startTime2 = Carbon::parse($currentDate . ' ' . $schedule['start_at2']);
                $endTime2 = Carbon::parse($currentDate . ' ' . $schedule['end_at2']);
            }

            $workDays = explode(',', $schedule->work_days);
            // 判断是否为工作日
            $isWorkDay = $this->isWorkDay($currentDate, $workDays);
            //AB岗调换判断
            if($isWorkDay){
                $exists = Oa::where([
                    'user_id'  => $userId,
                    'type'     => 23,
                    'status'   => 2,
                    'started_day'  => $currentDate,
                ])->exists();

                $isWorkDay = $exists ? false : $isWorkDay;
            }else{
                $exists = Oa::where([
                    'user_id'  => $userId,
                    'type'     => 23,
                    'status'   => 2,
                    'end_day'  => $currentDate,
                ])->exists();

                $isWorkDay = $exists ? true : $isWorkDay;
            }
            if ($isWorkDay) {

                if ($endDateTime->lte($startTime1)) {
                    $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                } else if ($endDateTime->gt($startTime1) && $endDateTime->lte($endTime1)) {
                    if ($startDateTime->lt($startTime1)) {
                        $totalDuration += $startDateTime->diffInMinutes($startTime1);
                    } else {
                        $totalDuration += 0;

                    }
                } else {
                    if ($schedule['start_at2']) {
                        // 计算第二段上班时间的情况
                        if ($endDateTime->lte($startTime2)) {
                            if ($startDateTime->lt($startTime1)) {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startTime1);
                            } else if ($startDateTime->gt($startTime1) && $startDateTime->lte($endTime1)) {
                                $totalDuration += $endDateTime->diffInMinutes($endTime1);
                            } else {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                            }
                        } else if ($endDateTime->gt($startTime2) && $endDateTime->lte($endTime2)) {
                            if ($startDateTime->lt($startTime1)) {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startTime1) - $endDateTime->diffInMinutes($startTime2);
                            } else if ($startDateTime->gt($startTime1) && $startDateTime->lte($endTime1)) {
                                $totalDuration += $startTime2->diffInMinutes($endTime1);
                            } else if ($startDateTime->gt($endTime1) && $startDateTime->lte($startTime2)) {
                                $totalDuration += $startTime2->diffInMinutes($startDateTime);
                            } else {
                                $totalDuration += 0;
                            }
                        } else {
                            if ($startDateTime->lt($startTime1)) {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startTime1) - $endTime2->diffInMinutes($startTime2);
                            } else if ($startDateTime->gt($startTime1) && $startDateTime->lte($endTime1)) {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startDateTime) - $endTime2->diffInMinutes($startTime2);
                            } else if ($startDateTime->gt($endTime1) && $startDateTime->lte($startTime2)) {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime2->diffInMinutes($startTime2);
                            } else if ($startDateTime->gt($startTime2) && $startDateTime->lte($endTime2)) {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime2->diffInMinutes($startDateTime);
                            } else {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                            }
                        }
                    } else {
                        if ($startDateTime->lt($endTime1)) {
                            $totalDuration += $endDateTime->diffInMinutes($endTime1);
                        } else {
                            $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                        }
                    }

                }

            } else {
                $totalDuration += $endDateTime->diffInMinutes($startDateTime);
            }
        } else {
            while ($startDay->lte($endDay)) {
                if ($startDay->lt($endDay)) {
                    if ($startDayFirst == $startDay) {
                        $startDateTime = Carbon::parse($startDate);
                        $endDateTime = $startDateTime->copy()->addDay()->setTime(0, 0, 0);
                    } else {
                        $startDateTime = $startDay;
                        $endDateTime = $startDay->copy()->addDay()->setTime(0, 0, 0);;
                    }

                } else {
                    $startDateTime = $endDay;
                    $endDateTime = Carbon::parse($endDate);
                }

                $currentDate = $startDay->toDateString();
                $startTime1 = Carbon::parse($currentDate . ' ' . $schedule['start_at1']);
                $endTime1 = Carbon::parse($currentDate . ' ' . $schedule['end_at1']);

                if ($schedule['start_at2']) {
                    $startTime2 = Carbon::parse($currentDate . ' ' . $schedule['start_at2']);
                    $endTime2 = Carbon::parse($currentDate . ' ' . $schedule['end_at2']);
                }

                $workDays = explode(',', $schedule->work_days);
                // 判断是否为工作日
                $isWorkDay = $this->isWorkDay($currentDate, $workDays);
                //AB岗调换判断
                if($isWorkDay){
                    $exists = Oa::where([
                        'user_id'  => $userId,
                        'type'     => 23,
                        'status'   => 2,
                        'started_day'  => $currentDate,
                    ])->exists();

                    $isWorkDay = $exists ? false : $isWorkDay;
                }else{
                    $exists = Oa::where([
                        'user_id'  => $userId,
                        'type'     => 23,
                        'status'   => 2,
                        'end_day'  => $currentDate,
                    ])->exists();

                    $isWorkDay = $exists ? true : $isWorkDay;
                }

                if ($isWorkDay) {

                    if ($endDateTime->lte($startTime1)) {
                        $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                    } else if ($endDateTime->gt($startTime1) && $endDateTime->lte($endTime1)) {
                        if ($startDateTime->lt($startTime1)) {
                            $totalDuration += $startDateTime->diffInMinutes($startTime1);
                        } else {
                            $totalDuration += 0;

                        }
                    } else {
                        if ($schedule['start_at2']) {
                            // 计算第二段上班时间的情况
                            if ($endDateTime->lte($startTime2)) {
                                if ($startDateTime->lt($startTime1)) {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startTime1);
                                } else if ($startDateTime->gt($startTime1) && $startDateTime->lte($endTime1)) {
                                    $totalDuration += $endDateTime->diffInMinutes($endTime1);
                                } else {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                                }
                            } else if ($endDateTime->gt($startTime2) && $endDateTime->lte($endTime2)) {
                                if ($startDateTime->lt($startTime1)) {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startTime1) - $endDateTime->diffInMinutes($startTime2);
                                } else if ($startDateTime->gt($startTime1) && $startDateTime->lte($endTime1)) {
                                    $totalDuration += $startTime2->diffInMinutes($endTime1);
                                } else if ($startDateTime->gt($endTime1) && $startDateTime->lte($startTime2)) {
                                    $totalDuration += $startTime2->diffInMinutes($startDateTime);
                                } else {
                                    $totalDuration += 0;
                                }
                            } else {
                                if ($startDateTime->lt($startTime1)) {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startTime1) - $endTime2->diffInMinutes($startTime2);
                                } else if ($startDateTime->gt($startTime1) && $startDateTime->lte($endTime1)) {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime1->diffInMinutes($startDateTime) - $endTime2->diffInMinutes($startTime2);
                                } else if ($startDateTime->gt($endTime1) && $startDateTime->lte($startTime2)) {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime2->diffInMinutes($startTime2);
                                } else if ($startDateTime->gt($startTime2) && $startDateTime->lte($endTime2)) {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime) - $endTime2->diffInMinutes($startDateTime);
                                } else {
                                    $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                                }
                            }
                        } else {
                            if ($startDateTime->lt($endTime1)) {
                                $totalDuration += $endDateTime->diffInMinutes($endTime1);
                            } else {
                                $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                            }
                        }

                    }

                } else {
                    $totalDuration += $endDateTime->diffInMinutes($startDateTime);
                }

                // 将日期移动到下一天
                $startDay->addDay();

            }
        }
        // 计算小时数 3.5小时为单位
        $unitMinutes = 3.5 * 60;                   // 210 分钟
        $rounded_hours = floor($totalDuration / $unitMinutes) * 3.5;

        return $rounded_hours;
    }


    // 计算出差时长的方法
    public function calculateAwayDuration($startDate, $endDate)
    {
        $startDay = Carbon::parse($startDate)->startOfDay();
        $endDay = Carbon::parse($endDate)->startOfDay();

        $rounded_days = 1 + $endDay->diffInDays($startDay);
        return $rounded_days;
    }

    /**
     * Notes:审批
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return array
     */
    public function approve($realId, $status, $refuse)
    {
        $nextApprover = '';
        $nextStep = '';
        $OA = Oa::find($realId);
        $targetUser = AdminUser::find($OA->user_id);
        if ($status == 3) {
            $bool = $OA->update(['status' => $status, 'refuse' => $refuse, 'updated_at' => now()]);
            if($OA->type == 12 || $OA->type == 13) {
                if ($OA->type == 12) {//调休撤回减调休
                    AdminUser::where('id', $OA->user_id)->increment('rest_time', $OA->duration);
                    $beforeValue = (float)$targetUser->rest_time;
                    $afterValue = $beforeValue + (float)$OA->duration;
                    $changeValue = (float)$OA->duration;
                    $fieldType = 1;
                    $changeType = 1;
                    $note = '调休被拒绝，撤销调休' . $changeValue . '小时';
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
                    $note = '年假被拒绝，撤销年假' . $changeValue . '天';
                }
                $logData = [
                    'user_id' => $OA->user_id,       // 被修改人 ID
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
            }
        } else {
            $step = $OA['step'];
            $approvers = explode(',',$OA['approver']);
            if ($step == count($approvers)) {
                $bool = $OA->update(['status' => $status, 'updated_at' => now()]);
                if ($bool) {
                    if ($OA->type == 2) {//加班加调休
                        AdminUser::where('id', $OA->user_id)->increment('rest_time', $OA->duration);
                        $beforeValue = (float)$targetUser->rest_time;
                        $afterValue = $beforeValue + (float)$OA->duration;
                        $changeValue = (float)$OA->duration;
                        $fieldType = 1;
                        $changeType = 1;
                        $note = '加班审批通过，增加调休' . $changeValue . '小时';

                        $logData = [
                            'user_id' => $OA->user_id,       // 被修改人 ID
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
                    }

                    if($OA->type == 23 ){
                        Attendance::where(['user_id'=>$OA->user_id,'work_date'=>$OA->started_day])->update(['dayType'=>2,'updated_at'   => now()]);
                        Attendance::where(['user_id'=>$OA->user_id,'work_date'=>$OA->end_day])->update(['dayType'=>1,'updated_at'   => now()]);
                    }
                    // ② 新增：同步时长到考勤表
                    $this->syncOaToAttendance($OA);
                }
            } else {
                $nextApprover = $approvers[$step];
                $nextStep = $step+1;
                $bool = $OA->update(['step' => $step + 1, 'updated_at' => now()]);
            }
        }
        $data = [
            'bool' => $bool,
            'nextApprover' => $nextApprover,
            'nextStep' => $nextStep,
        ];
        return $data;
    }

    /**获取审批
     * Notes:
     * User: LJX
     * Date: 2024/3/11
     * Time: 11:16
     * @param $type
     * @param $department
     * @param $duration
     * @return array
     */
    public function getApprover($userId, $type, $duration)
    {
        $rest = ApprovalType::where(['parent_id' => 1, 'status' => 1])->pluck('id')->toArray();
        $out = ApprovalType::where(['parent_id' => 3, 'status' => 1])->pluck('id')->toArray();
        if (in_array($type, $rest)) {
            $type = 1;
        } elseif (in_array($type, $out)) {
            $type = 3;
        }
        $durationDays = $duration / 7;
        $configId = ApprovalOa::whereRaw('FIND_IN_SET(?, user_id)', [$userId])->where(['type' => $type,'term'=>2 , 'status' => 1])->value('id');
        if (!$configId) {
            //若没有无条件配置，则搜索有条件配置
            $configId = ApprovalOa::whereRaw('FIND_IN_SET(?, user_id)', [$userId])->where(['type' => $type,'term'=>1 ,'status' => 1])->where('start_at', '<', $durationDays)->where('end_at', '>=', $durationDays)->value('id');
            if(!$configId){
                return [];
            }
        }
        $Approval = ApprovalOa::find($configId);
        return $Approval;
    }


    public function create($info)
    {
        $bool = Oa::create($info);
        return $bool;
    }

    /**
     * Notes:判断是否为工作日
     * User: LJX
     * Date: 2024/3/11
     * Time: 14:36
     * @param $date
     * @return bool
     */
    private function isWorkDay($date, $workDays)
    {
        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
        if ($dayOfWeek == 0) {
            $dayOfWeek = 7;
        }

        return in_array($dayOfWeek, $workDays);
    }

    /** 计算两个时间段的交集时长
     *
     * Notes:
     * User: LJX
     * Date: 2024/3/11
     * Time: 14:36
     * @param $start1
     * @param $end1
     * @param $start2
     * @param $end2
     * @return mixed
     */
    private function calculateOverlap($start1, $end1, $start2, $end2)
    {
        $overlapStart = max($start1, $start2);
        $overlapEnd = min($end1, $end2);

        return max(0, $overlapEnd->diffInMinutes($overlapStart));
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
