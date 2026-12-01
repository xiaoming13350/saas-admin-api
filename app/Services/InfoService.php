<?php

namespace App\Services;

use App\Models\Info;
use App\Models\AdminUser;
use App\Models\Approval;
use App\Models\ApprovalDetail;
use App\Models\Department;
use App\Models\WorkOrder;
use App\Models\CompleteOrder;

class InfoService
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
        $configId = Approval::where(['user_id'=>$userId,'type'=>20,'status'=>1])->value('id');
        if(!$configId){//若无个人配置，则搜索部门配置
            $configId =  Department::getParentConfig($departmentId, 20);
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
     * Notes:待审批信息发布id
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $WorkOrderIds = WorkOrder::where(['table_name'=>'information','status'=>1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();
        $Ids = Info::whereIn('id',$WorkOrderIds)->pluck('info_id')->toArray();
        $data=[
            'Ids'=>$Ids
        ];
        return $data;
    }
    public function info($id)
    {
        $Infos = Info::where('info_id',$id)->first();
        if($Infos){
            $flowArr=[];
            $flow = CompleteOrder::where(['real_id' => $Infos['id'],'table_name'=>'information'])->select(['user_id', 'updated_at', 'status'])->get();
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
                        'refuse' => $v['status'] == 2 ? '' : $Infos['refuse'],
                    ];
                }
            }
            $data = [
                'id'=>$Infos['id'],
                'info_id'=>$Infos['info_id'],
                'username'=>AdminUser::where('id',$Infos['applicant'])->value('username'),
                'created_at'=>$Infos['created_at'],
                'flow'=>$flowArr,
            ];
        }else{
            return jsonErrorReturn('fail', '信息发布审批单不存在！');
        }

        return $data;
    }
    public function create($info)
    {
        $bool = Info::create($info);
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
        $nextApprover='over';
        $nextStep = 1;
        $Infos = Info::find($realId);
        if($status==3){
            $bool=$Infos->update(['status' => $status,'refuse'=>$refuse, 'updated_at' => now()]);
        }else{
            $step = $Infos['step'];
            $approvers = json_decode($Infos['approver'],true);
            if($step==count($approvers)){
                $bool=$Infos->update(['status' => $status, 'updated_at' => now()]);
            }else{
                $appoversInfo = explode('-',$approvers[$step]);
                $nextApprover = $appoversInfo[0];
                $nextStep = $appoversInfo[1];
                $bool=$Infos->update(['step' => $step+1, 'updated_at' => now()]);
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
    public function getApprover($userId, $department)
    {
        $configId = Approval::where(['user_id'=>$userId,'type'=>20,'status'=>1])->value('id');
        if(!$configId){//若无个人配置，则搜索部门配置
            $configId = Department::getParentConfig($department,20);
        }
        $info = ApprovalDetail::where(['config_id' =>$configId])
//            ->where('way', 1)
            ->select('user_group', 'step')
            ->get();

        if(!$info->isEmpty()){
            $data = $info->map(function ($item) {
                return $item->user_group . '-' . $item->step;
            })->toArray();
        }else{
            $data=[];
        }
        return $data;
    }

}
