<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\AdminUser;
use App\Models\Approval;
use App\Models\ApprovalOa;
use App\Models\ApprovalDetail;
use App\Models\Department;
use App\Models\WorkOrder;
use App\Models\CompleteOrder;

class ActivityService
{
    /**
     * Notes:是否需要审批
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return int[]
     */
    public function check($userId,$departmentId)
    {
        $configId = Approval::where(['user_id'=>$userId,'type'=>19,'status'=>1])->value('id');
        if(!$configId){//若无个人配置，则搜索部门配置
            $configId =  Department::getParentConfig($departmentId, 19);
        }
        if($configId){
            $way = ApprovalDetail::where(['config_id'=>$configId])->value('way');
            if($way==1){
                $status = 1;
            }else{
                $status = 2;
            }
        }else{
            $status = 0;
        }
        $data=[
            'status'=>$status
        ];
        return $data;
    }

    /**
     * Notes:待审批活动id
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $WorkOrderIds = WorkOrder::where(['table_name'=>'activity','status'=>1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();
        $Ids = Activity::whereIn('id',$WorkOrderIds)->pluck('activity_id')->toArray();
        $data=[
            'Ids'=>$Ids
        ];
        return $data;
    }
    public function info($id)
    {
        $Activity = Activity::where('activity_id',$id)->first();
        if($Activity){
            $flowArr=[];
            $flow = CompleteOrder::where(['real_id' => $Activity['id'],'table_name'=>'activity'])->select(['user_id', 'updated_at', 'status'])->get();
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
                        'refuse' => $v['status'] == 2 ? '' : $Activity['refuse'],
                    ];
                }
            }
            if($Activity->status==1){
                $incomplete = [];
                $approvers = explode(',',$Activity['approver']);
                if($approvers){
                    foreach ($approvers as $key=>$val){
                        if($key+1>=$Activity['step']){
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
                'id'=>$Activity['id'],
                'activity_id'=>$Activity['activity_id'],
                'username'=>AdminUser::where('id',$Activity['applicant'])->value('username'),
                'created_at'=>$Activity['created_at'],
                'flow'=>$flowArr,
            ];
        }else{
            return jsonErrorReturn('fail', '活动审批单不存在！');
        }

        return $data;
    }
    public function create($info)
    {
        $bool = Activity::create($info);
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
        $nextApprover='';
        $nextStep = '';
        $Activity = Activity::find($realId);
        if($status==3){
            $bool=$Activity->update(['status' => $status,'refuse'=>$refuse, 'updated_at' => now()]);
        }else{
            $step = $Activity['step'];
            $approvers = explode(',',$Activity['approver']);
            if ($step == count($approvers)) {
                $bool = $Activity->update(['status' => $status, 'updated_at' => now()]);

            } else {
                $nextApprover = $approvers[$step];
                $nextStep = $step+1;
                $bool = $Activity->update(['step' => $step + 1, 'updated_at' => now()]);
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
    public function getApprover($userId, $type)
    {
        $configId = ApprovalOa::whereRaw('FIND_IN_SET(?, user_id)', [$userId])->where(['type' => $type,'term'=>2 , 'status' => 1])->value('id');
        if (!$configId) {
            return [];
        }
        $Approval = ApprovalOa::find($configId);
        return $Approval;
    }

}
