<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Asset;
use App\Models\AssetSupplier;
use App\Models\AssetType;
use App\Models\Place;
use App\Models\WorkOrder;
use App\Models\ApprovalType;
use App\Models\CompleteOrder;
use Illuminate\Support\Facades\DB;
class WorkOrderService
{
    public function createOrUpdate($info)
    {
        if (isset($info['id']) && $info['id']) {
            $WorkOrder = WorkOrder::find($info['id']);
            $bool = $WorkOrder->update($info);//编辑菜单
        } else {
            $bool = WorkOrder::create($info); // 新增菜单
        }
        return $bool;

    }

    public function createComplete($info)
    {
        $bool = CompleteOrder::create($info);
        return $bool;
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
        $query = WorkOrder::whereNot('table_name', 'daily')->query();
        if ($param['status']) {
            if ($param['status'] == 1) {
                $query->where(['status' => $param['status']]);
                $query->whereRaw("FIND_IN_SET('" . $id . "', user_id)");
                $query->orderBy('created_at', 'desc');
            } elseif ($param['status'] == 2) {
                $oaIds = CompleteOrder::where('user_id',$id)->select(['real_id','table_name'])->get()->toArray();
                $orderIds = [];
                foreach ($oaIds as $v){
                    $orderId = WorkOrder::where(['real_id'=>$v['real_id'],'table_name'=>$v['table_name']])->value('id');
                    if($orderId && !in_array($orderId,$orderIds)){
                        array_push($orderIds,$orderId);
                    }
                }
                $query->whereIn('id', $orderIds);
                $query->orderBy('updated_at', 'desc');
            } else {
                $query->where('applicant', $id)->orderBy('created_at', 'desc');
            }
        }
        $total = $query->count();
        $list = $query->select(['id', 'real_id', 'table_name','status','updated_at'])->forPage($param['page'], $param['limit'])->get()->toArray();
        if ($total > 0) {
            $rest = ApprovalType::where(['parent_id'=>1,'status'=>1])->pluck('id')->toArray();
            $out = ApprovalType::where(['parent_id'=>3,'status'=>1])->pluck('id')->toArray();
            foreach ($list as &$item) {
                $itemInfo = DB::table($item['table_name'])->where('id', $item['real_id'])->first();
                if ($itemInfo) {
                    $itemInfo = (array)$itemInfo;
                    if ($item['table_name'] == 'oas') {
                        if ($itemInfo['type'] == 2) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的加班申请';
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['type'] = 2;
                            $item['order_type'] = '加班';
                            $item['info'] = [
                                'started_at'=>$itemInfo['started_at'],
                                'end_at'=>$itemInfo['end_at'],
                                'duration'=>$itemInfo['duration'],
                                'unit'=>'小时',
                                'notes'=>$itemInfo['notes']
                            ];
                        } elseif (in_array($itemInfo['type'], $out)) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的出差申请';
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['type'] = 3;
                            $item['order_type'] = ApprovalType::where('id',$itemInfo['type'])->value('name');
                            $tools = config('sass.transTool');
                            $item['info'] = [
                                'started_at'=>$itemInfo['started_at'],
                                'end_at'=>$itemInfo['end_at'],
                                'duration'=>$itemInfo['duration'],
                                'unit'=>'天',
                                'notes'=>$itemInfo['notes'],
                                'tool'=>$itemInfo['tool'],
                                'toolName'=>isset($tools[$itemInfo['tool']]) ? $tools[$itemInfo['tool']] : '自驾'
                            ];
                        } elseif ($itemInfo['type'] == 12) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的调休申请';
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['type'] = 1;
                            $item['order_type'] = ApprovalType::where('id',$itemInfo['type'])->value('name');
                            $item['info'] = [
                                'started_at'=>$itemInfo['started_at'],
                                'end_at'=>$itemInfo['end_at'],
                                'duration'=>$itemInfo['duration'],
                                'unit'=>'小时',
                                'notes'=>$itemInfo['notes']
                            ];
                        }elseif ($itemInfo['type'] == 23) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的调班申请';
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['type'] = 1;
                            $item['order_type'] = ApprovalType::where('id',$itemInfo['type'])->value('name');
                            $item['info'] = [
                                'started_day'=>$itemInfo['started_day'],
                                'end_day'=>$itemInfo['end_day'],
                                'notes'=>$itemInfo['notes']
                            ];
                        }elseif (in_array($itemInfo['type'], $rest)) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $item['name'] = $username . '的请假申请';
                            $item['created_at'] = $itemInfo['created_at'];
                            $item['username'] = $username;
                            $item['type'] = 1;
                            $item['order_type'] = ApprovalType::where('id',$itemInfo['type'])->value('name');
                            $item['info'] = [
                                'started_at'=>$itemInfo['started_at'],
                                'end_at'=>$itemInfo['end_at'],
                                'duration'=>$itemInfo['duration'],
                                'unit'=>'小时',
                                'notes'=>$itemInfo['notes']
                            ];
                        }
                    } elseif ($item['table_name'] == 'activity') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] = $username . '的活动申请';
                        $item['activity_id'] = $itemInfo['activity_id'];
                        $item['info'] = [];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['type'] = 19;
                        $item['order_type'] = '活动申请';
                    } elseif ($item['table_name'] == 'information') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] = $username . '的信息发布申请';
                        $item['info_id'] = $itemInfo['info_id'];
                        $item['info'] = [];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['type'] = 20;
                        $item['order_type'] = '信息发布申请';
                    } elseif ($item['table_name'] == 'asset_repairs') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $mobile = AdminUser::where('id', $itemInfo['applicant'])->value('mobile');
                        $Asset = Asset::find($itemInfo['asset_id']);
                        $typeInfo = AssetType::find($Asset['type']);
                        if ($typeInfo) {
                            if ($typeInfo->parent_id == 0) {
                                $type_name = $typeInfo->name;
                            } else {
                                $parent = AssetType::where('id', $typeInfo->parent_id)->value('name');
                                $type_name = $typeInfo->name . '-' . $parent;
                            }
                        }
                        $item['name'] = $username . '的报修申请';
                        $item['username'] = $username;
                        $item['type'] = 4;
                        $item['order_type'] = '资产报修';
                        $place = Place::find($Asset['place_id']);
                        $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
                        $manager_name = AdminUser::where('id', $Asset['manager'])->value('username');
                        $item['created_at'] = $itemInfo['created_at'];
                        $Support = AssetSupplier::find($Asset['supplier']);
                        if ($Support) {
                            $supplier_name = $Support->name;
                            $supplier_mobile = $Support->mobile;
                        } else {
                            $supplier_name = '';
                            $supplier_mobile = '';
                        }

                        $item['info'] = [
                            'asset_name'=>$Asset->name,
                            'code'=>$Asset->code,
                            'type_name'=>$type_name,
                            'model'=>$Asset->model,
                            'brand'=>$Asset->brand,
                            'price'=>$Asset->price,
                            'supplier_name'=>$supplier_name,
                            'supplier_mobile'=>$supplier_mobile,
                            'place_name'=>$newFloor[$place['floor']] . $place['name'],
                            'manager_name'=>$manager_name,
                            'applicant_mobile'=>$mobile,
                            'cost'=>$itemInfo['cost'],
                            'report_content'=>$itemInfo['report_content'],
                            'report_img'=>$itemInfo['report_img']?explode(',', $itemInfo['report_img']):[],
                            'broken'=>$itemInfo['broken'],
                            'repairer'=>$itemInfo['repairer'],
                            'repairer_name'=> AdminUser::where('id', $itemInfo['repairer'])->value('username'),
                            'repair_img'=>$itemInfo['repair_img']?explode(',', $itemInfo['repair_img']):[],
                            'repair_start_at'=>$itemInfo['repair_start_at'],
                            'repair_end_at'=>$itemInfo['repair_end_at'],
                            'real_cost'=>$itemInfo['real_cost'],
                            'state'=>$itemInfo['state'],
                        ];

                    } elseif ($item['table_name'] == 'reservation') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] = $username . '的内部预约申请';
                        $item['info'] = [];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['type'] = 18;
                        $item['order_type'] = '内部预约申请';
                    }elseif ($item['table_name'] == 'team_reservation') {
                        $item['name'] =  '团队预约申请';
                        $item['team_id'] = $itemInfo['team_id'];
                        $item['info'] = [];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = '';
                        $item['type'] = 21;
                        $item['order_type'] = '团队预约申请';
                    }elseif ($item['table_name'] == 'place_check') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $item['name'] =  '场地预约申请';
                        $item['info'] = [];
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['type'] = 22;
                        $item['order_type'] = '场地预约申请';
                    }
                    if ($param['status'] == 2) {
                        $item['result'] = $itemInfo['status'];
                    } else {
                        $item['result'] = 1;
                    }
                    $item['info']['flow'] = [];
                    $refuse = $itemInfo['refuse']??'';
                    $flow = CompleteOrder::where(['real_id' => $item['real_id'],'table_name' =>$item['table_name']])->select(['user_id','step', 'updated_at', 'status'])->get();
                    if (!$flow->isEmpty()) {
                        foreach ($flow as $v) {
                            $approver = AdminUser::where('id', $v['user_id'])->value('username');
                            if($v['status']==2){
                                $state = $approver ? '通过':'自动通过';

                            }else{
                                $state = '未通过';
                            }
                            $item['info']['flow'][] = [
                                'approver' => $approver??'',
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
}
