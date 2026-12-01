<?php

namespace App\Services;

use App\Models\Approval;
use App\Models\ApprovalOa;
use App\Models\ApprovalType;
use App\Models\ApprovalDetail;

class ApproveService
{
    /**
     * Notes:业务类型列表
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:13
     * @return array
     */
    public function types($type)
    {
        if($type==1){
            $Approvals = ApprovalType::where(['parent_id' => 0, 'status' => 1])
                ->whereIn('id', [1,2,3,12,23])
                ->select(['id', 'parent_id', 'name'])
                ->orderBy('id', 'asc')
                ->get();
        }elseif($type==2){
            $Approvals = ApprovalType::where(['parent_id' => 0, 'status' => 1])
                ->whereNotIn('id', [1,2,3,12,23])
                ->select(['id', 'parent_id', 'name'])
                ->orderBy('id', 'asc')
                ->get();
        }else{
            $Approvals = $this->getAllCategories();
        }
        return $Approvals;
    }


    /**
     * Notes:考勤审批配置列表
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:27
     * @return array
     */
    public function getOaList($type)
    {
        $Approvals = ApprovalOa::where(['type' => $type, 'status' => 1])->get();
        if (!$Approvals->isEmpty()) {
            foreach ($Approvals as &$val) {
                $val['userIds'] = $val['user_id'];
                $val['user_id'] = explode(',', $val['user_id']);
                $val['copy_for'] = explode(',', $val['copy_for']);
                if($val['term']==1){
                    if($val['start_at']==0){
                        $val['term_name'] = '天数≦'.$val['end_at'].'天';
                    }else{
                        if($val['end_at'] == 999){
                            $val['term_name'] = '天数＞'.$val['start_at'].'天';
                        }else{
                            $val['term_name'] = $val['start_at'].'天'.'＜天数≦'.$val['end_at'].'天';
                        }
                    }
                }else{
                    $val['term_name'] = '无条件';
                }

                $userGroup = collect(explode(',', $val['user_group']))
                    ->map(fn($item) => array_map('intval', explode('-', $item)))->toArray();

                $val['user_group'] = $userGroup;
            }
        }
        $data = [
            'list' => $Approvals,
            'total' => count($Approvals)
        ];

        return $data;
    }

    /**
     * Notes:审批配置列表
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:27
     * @return array
     */
    public function getList($type)
    {
        $Approvals = Approval::where(['type' => $type, 'status' => 1])->get();
        if (!$Approvals->isEmpty()) {
            foreach ($Approvals as &$val) {
                $val['category'] = $val['department_id'] ? 1 : 2;
                $val['category_id'] = $val['department_id'] ?? $val['user_id'];
                $terms = [];
                $detail = ApprovalDetail::where(['config_id' => $val->id])->get();
                if (!$detail->isEmpty()) {
                    foreach ($detail as $v) {
                        $terms[] = [
                            'start_at' => $v->start_at,
                            'end_at' => $v->end_at,
                            'way' => $v->way,
                            'step' => $v->step,
                            'user_group' => $v->user_group ? array_map('intval', explode(',', $v->user_group)) : []
                        ];
                    }
                }
                $val['term'] = $terms;
                unset($val['department_id'], $val['user_id']);
            }
        }
        $data = [
            'list' => $Approvals,
            'total' => count($Approvals)
        ];

        return $data;
    }

    /**
     * Notes:新增审批配置
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function create($info)
    {
        $bool = Approval::create($info); // 新增审批配置
        return $bool;

    }

    /**
     * Notes:修改审批配置
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function update($info)
    {
        $approval = Approval::find($info['id']);
        unset($info['id']);
        $bool = $approval->update($info);
        return $bool;

    }

    /**
     * Notes:删除审批配置
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function delete($id)
    {
        ApprovalDetail::where(['config_id' => $id])->delete();
        return true;
    }

    /**
     * Notes:新增/修改详情审批配置
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function createDetail($info)
    {
        $bool = ApprovalDetail::create($info); // 新增审批配置
        return (bool)$bool;

    }

    /**
     * Notes:删除审批详情配置
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function deleteDetail($id, $type, $type2)
    {
        if ($type2 == 1) {//部门配置
            $bool = Approval::where(['department_id' => $id, 'type' => $type])->update(['updated_at' => now(), 'status' => 2]);
        } else {//个人配置
            $bool = Approval::where(['user_id' => $id, 'type' => $type])->update(['updated_at' => now(), 'status' => 2]);
        }

        return (bool)$bool;

    }

    /**
     * Notes:获取下级业务
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:51
     * @param $parentId
     * @return mixed
     */
    private function getAllCategories($parentId = 0)
    {
        $categories = ApprovalType::where(['parent_id' => $parentId, 'status' => 1])
            ->where('id', '!=', 21)
            ->select(['id', 'parent_id', 'name'])
            ->orderBy('id', 'asc')
            ->get();

        $categories->each(function ($category) {
            $category->children = $this->getAllCategories($category->id);
        });

        return $categories;
    }

}
