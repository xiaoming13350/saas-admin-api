<?php

namespace App\Services;

use App\Models\Place;
use App\Models\TeamReservation;
use App\Models\AdminUser;
use App\Models\Department;
use App\Models\ApprovalOa;
use App\Models\WorkOrder;
use App\Models\CompleteOrder;

class TeamService
{
    /**
     * Notes:待审批预约id
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $WorkOrderIds = WorkOrder::where(['table_name'=>'team_reservation','status'=>1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();
        $Ids = TeamReservation::whereIn('id',$WorkOrderIds)->pluck('team_id')->toArray();
        $data=[
            'Ids'=>$Ids
        ];
        return $data;
    }
    public function info($id)
    {
        $TeamReservation = TeamReservation::where('team_id',$id)->first();
        if($TeamReservation){
            $flowArr=[];
            $flow = CompleteOrder::where(['real_id' => $TeamReservation['id'],'table_name'=>'team_reservation'])->select(['user_id', 'updated_at', 'status'])->get();
            if (!$flow->isEmpty()) {
                foreach ($flow as $v) {
                    $approver = AdminUser::where('id', $v['user_id'])->value('username');
                    if ($v['status'] == 2) {
                        $state ='通过';

                    } else {
                        $state = '未通过';
                    }

                    $flowArr[] = [
                        'approver' => $approver ?? '',
                        'approver_at' => $v['updated_at'],
                        'state' => $v['status'],
                        'status' => $state,
                        'refuse' => $v['status'] == 2 ? '' : $TeamReservation['refuse'],
                    ];
                }

            }
            if($TeamReservation->status==1){
                $incomplete = [];
                $approvers = explode(',',$TeamReservation['approver']);
                if($approvers){
                    foreach ($approvers as $key=>$val){
                        if($key+1>=$TeamReservation['step']){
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
            $data = [
                'id'=>$TeamReservation['id'],
                'team_id'=>$TeamReservation['team_id'],
                'username'=>'',
                'created_at'=>$TeamReservation['created_at'],
                'flow'=>$flowArr,
            ];
        }else{
            return jsonErrorReturn('fail', '预约审批单不存在！');
        }

        return $data;
    }
    public function create($info)
    {
        $bool = TeamReservation::create($info);
        return $bool;
    }
    /**
     * Notes:审批
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return array
     */
    public function approve($realId,$status,$refuse)
    {
        $TeamReservation = TeamReservation::find($realId);
        $nextApprover='';
        $nextStep = '';
        if($status==3){
            $bool=$TeamReservation->update(['status' => $status,'refuse'=>$refuse, 'updated_at' => now()]);
        }else{
            $step = $TeamReservation['step'];
            $approvers = explode(',',$TeamReservation['approver']);
            if ($step == count($approvers)) {
                $bool = $TeamReservation->update(['status' => $status, 'updated_at' => now()]);

            } else {
                $nextApprover = $approvers[$step];
                $nextStep = $step+1;
                $bool = $TeamReservation->update(['step' => $step + 1, 'updated_at' => now()]);
            }
        }
        $data=[
            'bool'=>$bool,
            'nextApprover'=>$nextApprover,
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
    public function getApprover()
    {
        $configId = ApprovalOa::where(['type' => 21, 'status' => 1])->value('id');
        if (!$configId) {
            return [];
        }
        $Approval = ApprovalOa::find($configId);
        return $Approval;
    }

}
