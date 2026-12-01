<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\ApprovalDetail;
use App\Models\Asset;
use App\Models\AssetRepair;
use App\Models\AssetSupplier;
use App\Models\AssetType;
use App\Models\CompleteOrder;
use App\Models\Department;
use App\Models\Place;
use App\Models\Approval;
use App\Models\WorkOrder;

class RepairService
{

    /**
     * Notes:待审批维修id
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $Ids = WorkOrder::where(['table_name' => 'asset_repairs', 'status' => 1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();;
        $data = [
            'Ids' => $Ids
        ];
        return $data;
    }

    /**
     * Notes:维修列表
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:07
     * @param $param
     * @param $id
     * @return array
     */
    public function list($param)
    {
        $query = AssetRepair::query();
        if (!empty($param['name'])) {
            $query->where('asset_name', 'like', "%{$param['name']}%");
        }
        if (!empty($param['state'])) {
            $query->where('state', $param['state']);
        }
        if (!empty($param['start_time']) && !empty($param['end_time'])) {
            $start_time = date('Y-m-d', strtotime($param['start_time'])) . " 00:00:00";
            $end_time = date('Y-m-d', strtotime($param['end_time'])) . " 23:59:59";
            $query->whereBetween('created_at', [$start_time, $end_time]);
        }
        if (!empty($param['applicant'])) {
            $query->where('applicant', $param['applicant']);
        }
        if (!empty($param['repairer'])) {
            $query->where('repairer', $param['repairer']);
        }
        if (!empty($param['is_approve'])) {
            $query->where('is_approve', $param['is_approve']);
        }
        $total = $query->count();
        if (!empty($param['page']) && !empty($param['limit'])) {
            $query->forPage($param['page'], $param['limit']);
        }
        $list = $query->where('status', 1)->orderBy('id', 'desc')->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                $asset = Asset::find($item['asset_id']);
                if (!$asset) {
                    continue;
                }
                $item['asset_name'] = $asset->name;
                $place = Place::find($asset['place_id']);
                $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
                $item['place_name'] = $newFloor[$place['floor']] . $place['name'];
                $item['status_name'] = config('sass.repair_status')[$item['state']];
                $typeInfo = AssetType::find($asset->type);
                if ($typeInfo) {
                    if ($typeInfo->parent_id == 0) {
                        $item['type_name'] = $typeInfo->name;
                    } else {
                        $parent = AssetType::where('id', $typeInfo->parent_id)->value('name');
                        $item['type_name'] = $typeInfo->name . '-' . $parent;
                    }
                }

                $item['applicant_name'] = AdminUser::where('id', $item['applicant'])->value('username');
                $item['repairer_name'] = AdminUser::where('id', $item['repairer'])->value('username');
                if ($item['report_img']) {
                    $item['report_img'] = explode(',', $item['report_img']);
                } else {
                    $item['report_img'] = [];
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
     * Notes:维修详情
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:11
     * @param $id
     * @return mixed
     */
    public function info($id)
    {
        $assetRepair = AssetRepair::find($id);
        if ($assetRepair) {
            $Asset = Asset::find($assetRepair->asset_id);
            $typeInfo = AssetType::find($Asset['type']);
            if ($typeInfo) {
                if ($typeInfo->parent_id == 0) {
                    $assetRepair['type_name'] = $typeInfo->name;
                } else {
                    $parent = AssetType::where('id', $typeInfo->parent_id)->value('name');
                    $assetRepair['type_name'] = $typeInfo->name . '-' . $parent;
                }
            }
            $assetRepair['code'] = $Asset['code'];
            $assetRepair['model'] = $Asset['model'];
            $assetRepair['price'] = $Asset['price'];
            $place = Place::find($Asset['place_id']);
            $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
            $assetRepair['place_name'] = $newFloor[$place['floor']] . $place['name'];
            $Support = AssetSupplier::find($Asset['supplier']);
            if ($Support) {
                $assetRepair['supplier_name'] = $Support->name;
                $assetRepair['supplier_mobile'] = $Support->mobile;
            } else {
                $assetRepair['supplier_name'] = '';
                $assetRepair['supplier_mobile'] = '';
            }
            $assetRepair['manager_name'] = AdminUser::where('id', $Asset['manager'])->value('username');
            $assetRepair['applicant_name'] = AdminUser::where('id', $assetRepair['applicant'])->value('username');
            $assetRepair['applicant_mobile'] = AdminUser::where('id', $assetRepair['applicant'])->value('mobile');

            $assetRepair['repairer_name'] = AdminUser::where('id', $assetRepair['repairer'])->value('username');
            if ($assetRepair['report_img']) {
                $assetRepair['report_img'] = explode(',', $assetRepair['report_img']);
            } else {
                $assetRepair['report_img'] = [];
            }
            if ($assetRepair['repair_img']) {
                $assetRepair['repair_img'] = explode(',', $assetRepair['repair_img']);
            } else {
                $assetRepair['repair_img'] = [];
            }

            $flowArr = [];
            $completeCount = 0;
            $flow = CompleteOrder::where(['real_id' => $id,'table_name' => 'asset_repairs'])->get();
            $statusCompleteLate = 2;
            $stepCompleteLate = 1;
            if (!$flow->isEmpty()) {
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
                        $approver = $approver ?? '';
                    }
                    $flowArr[] = [
                        'name' => $name,
                        'approver' => $approver ?? '',
                        'approver_at' => $v['updated_at'],
                        'status' => $state,
                        'refuse' => $v['status'] == 2 ? '' : $assetRepair['refuse'],
                    ];
                }
            }
            $incomplete = [];

            if ($assetRepair->step == 1) {
                $approvers = json_decode($assetRepair['approver'], true);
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

                $approvers = json_decode($assetRepair['approver'], true);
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
            $assetRepair->flow = $flowArr;
        }
        return $assetRepair;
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
        $nextApprover = 'over';
        $nextStep = 1;
        if ($status == 2) {
            $state = 2;
            $assetStatus = 4;
        } else {
            $state = 6;
            $assetStatus = 1;
        }
        $bool2 = true;

        $AssetRepair = AssetRepair::find($realId);
        if ($status == 3) {
            $bool = $AssetRepair->update(['state' => $state, 'refuse' => $refuse, 'approved_at' => now(), 'updated_at' => now()]);
        } else {
            $step = $AssetRepair['step'];
            $approvers = json_decode($AssetRepair['approver'], true);
            if ($step == count($approvers)) {
                $bool = $AssetRepair->update(['state' => $state, 'approved_at' => now(), 'updated_at' => now()]);
            } else {
                $appoversInfo = explode('-', $approvers[$step]);
                $nextApprover = $appoversInfo[0];
                $nextStep = $appoversInfo[1];
                if ($nextStep == 2) {
                    $bool = $AssetRepair->update(['state' => $state, 'step' => $step + 1, 'approved_at' => now(), 'updated_at' => now()]);
                } else {
                    $bool = $AssetRepair->update(['step' => $step + 1, 'updated_at' => now()]);
                    $bool2 = false;
                }
            }
        }
        //修改资产状态
        if ($bool2) {
            Asset::where('id', $AssetRepair->asset_id)->update(['state' => $assetStatus, 'updated_at' => now()]);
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
    public function getApprover($userId, $department, $cost)
    {
        $configId = Approval::where(['user_id' => $userId, 'type' => 4, 'status' => 1])->value('id');
        if (!$configId) {//若无个人配置，则搜索部门配置
            $configId = Department::getParentConfig($department, 4);
        }

        $info1 = ApprovalDetail::where(['config_id' => $configId, 'step' => 1])
            ->where('start_at', '<=', $cost)
//            ->where('way', 1)
            ->select('user_group', 'step')
            ->get();

        if (!$info1->isEmpty()) {
            $data1 = $info1->map(function ($item) {
                return $item->user_group . '-' . $item->step;
            })->toArray();
        } else {
            $data1 = [];
        }

        $info2 = ApprovalDetail::where(['config_id' => $configId, 'step' => 2])->select('user_group', 'step')->get();
        if (!$info2->isEmpty()) {
            $data2 = $info2->map(function ($item) {
                return $item->user_group . '-' . $item->step;
            })->toArray();
        } else {
            $data2 = [];
        }
        $data = array_merge($data1, $data2);
        return $data;
    }

    /**获取接单人
     * Notes:
     * User: LJX
     * Date: 2024/3/11
     * Time: 11:16
     * @param $type
     * @param $department
     * @param $duration
     * @return array
     */
    public function getReceiver($userId, $department)
    {
        $configId = Approval::where(['user_id' => $userId, 'type' => 4, 'status' => 1])->value('id');
        if (!$configId) {//若无个人配置，则搜索部门配置
            $configId = Department::getParentConfig($department, 4);
        }

        $users = ApprovalDetail::where(['config_id' => $configId, 'step' => 2])->value('user_group');
        if ($users) {
            $usersArr = explode(',', $users);
            $data = AdminUser::whereIn('id', $usersArr)->where('status', 1)->select(['id', 'username'])->get();
        } else {
            $data = [];
        }

        return $data;
    }

    public function create($info)
    {
        $bool = AssetRepair::create($info);
        return $bool;
    }
}
