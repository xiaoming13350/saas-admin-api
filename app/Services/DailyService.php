<?php

namespace App\Services;

use App\Models\Daily;
use App\Models\AdminUser;
use App\Models\ApprovalOa;
use App\Models\OriginFlow;
use App\Models\WorkOrder;
use App\Models\CompleteOrder;
use Carbon\Carbon;

class DailyService
{

    /**
     * Notes:待审批运维日报id
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $WorkOrderIds = WorkOrder::where(['table_name' => 'daily', 'status' => 1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();
        $Ids = Daily::whereIn('id', $WorkOrderIds)->pluck('id')->toArray();
        $data = [
            'Ids' => $Ids
        ];
        return $data;
    }


    public function getList($param)
    {
        $month = $param['month']; // '2026-12'

        // 当月第一天 00:00:00
        $start = Carbon::parse($month)->startOfMonth();
        // 当月最后一天 23:59:59
        $end = Carbon::parse($month)->endOfMonth();


        $query = Daily::whereBetween('report_date', [$start, $end]);
        if ($param['status']) {
            $query->where('status', $param['status']);
        }
        $total = $query->count();

        // 获取分页列表数据
        $list = $query->select(['id', 'report_date', 'step', 'status', 'updated_at'])
            ->forPage($param['page'], $param['limit'])
            ->orderBy('updated_at', 'desc')
            ->get()
            ->toArray();

        // 处理状态格式化
        foreach ($list as &$value) {
            if ($value['status'] == 2) {
                $value['status_text'] = '已终审';
            }elseif($value['status'] == 0) {
                $value['status_text'] = '待提交';
            } else {
                if ($value['step'] == 1) {
                    $value['status_text'] = '待值班组长审核';
                } else {
                    $value['status_text'] = '待运营主管审核';
                }
            }
            unset($value['step']); // 移除不需要返回前端的字段
        }
        unset($value); // 断开引用，好习惯

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $param['page'],
            'limit' => $param['limit'],
        ];

        return $data;
    }

    public function getData($startDate, $endDate)
    {
        //客流数据图
        if (empty($startDate) || empty($endDate)) {
            // 推荐做法：使用 Validator 拦截，或者给默认值
            $startDate = $startDate ?: Carbon::now()->subDays(6)->toDateString();
            $endDate = $endDate ?: Carbon::now()->toDateString();
        }

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();

        if ($start->gt($end)) {
            return response()->json(['message' => '开始日期不能大于结束日期'], 400);
        }

        $records = OriginFlow::where('place_id', 999)
            ->whereBetween('reportBeginTime', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->orderBy('reportBeginTime', 'asc')
            ->get(['reportBeginTime', 'totalInCount']);
        $getDailyLatest = function ($records) {
            return $records->groupBy(function ($item) {
                return Carbon::parse($item->reportBeginTime)->toDateString();
            })->map(function ($group) {
                return $group->sortByDesc('reportBeginTime')->first()->totalInCount;
            })->toArray();
        };
        $dailyData = $getDailyLatest($records);
        $trendData = [];
        $daysDiff = $start->diffInDays($end); // 计算相差天数

        for ($i = 0; $i <= $daysDiff; $i++) {
            $currentDate = $start->copy()->addDays($i);
            $dateString = $currentDate->toDateString();
            $label = $currentDate->format('m.d');
            $value = $dailyData[$dateString] ?? 0;
            $trendData[] = [
                'label' => $label,
                'value' => $value
            ];
        }

        //客流数据表

        $dailyData = Daily::whereBetween('report_date', [$startDate, $endDate])->get();
        $dailyCount = count($dailyData);
        $flowData = [];

        $flows = [];
        $safety = [];
        $hygiene = [];
        $place_desc = [];
        $edu_activity = [];
        $services = [];
        $promotions = [];
        $training = [];
        $totalAm = 0;
        $totalPm = 0;
        $totalAllPlace = 0;
        $totalAmCinema = 0;
        $totalCustomAll = 0;
        $totalCheckAll = 0;
        $totalCheckAllIn = 0;
        $totalDeviceBroken = 0;
        $totalDeviceIntact = 0;
        $totalCheckInPercent = 0;
        if ($dailyCount > 0) {
            foreach ($dailyData as $value) {
                $checkInPercent = $value['check_all'] > 0 ? ($value['check_all_in'] / $value['check_all']) : 0;
                $flowData[] = [
                    'report_date' => $value['report_date'],
                    'flow_am' => $value['flow_am'],
                    'flow_pm' => $value['flow_pm'],
                    'flow_all_place' => $value['flow_all_place'],
                    'flow_all_cinema' => $value['flow_all_cinema'],
                    'custom_all' => $value['custom_all'],
                    'check_all' => $value['check_all'],
                    'check_all_in' => $value['check_all_in'],
                    'check_in_percent' =>  $checkInPercent,
                    'device_broken' => $value['device_broken'],
                    'device_intact' => $value['device_intact'],
                ];
                $totalAm += $value['flow_am'];
                $totalPm += $value['flow_pm'];
                $totalAllPlace += $value['flow_all_place'];
                $totalAmCinema += $value['flow_all_cinema'];
                $totalCustomAll += $value['custom_all'];
                $totalCheckAll += $value['check_all'];
                $totalCheckAllIn += $value['check_all_in'];
                $totalCheckInPercent += $value['check_in_percent'];
                $totalDeviceBroken += $value['device_broken'];
                $totalDeviceIntact += (float) str_replace('%', '', $value['device_intact']);


                $flows = [
                    'report_date' => $value['report_date'],
                    'flows' => $value['flows'],
                ];
                $safety = [
                    'report_date' => $value['report_date'],
                    'safety' => $value['safety'],
                ];
                $hygiene = [
                    'report_date' => $value['report_date'],
                    'hygiene' => $value['hygiene'],
                ];
                $place_desc = [
                    'report_date' => $value['report_date'],
                    'place_desc' => $value['place_desc'],
                ];
                $edu_activity = [
                    'report_date' => $value['report_date'],
                    'edu_activity' => $value['edu_activity'],
                ];
                $services = [
                    'report_date' => $value['report_date'],
                    'services' => $value['services'],
                ];
                $promotions = [
                    'report_date' => $value['report_date'],
                    'promotions' => $value['promotions'],
                ];
                $training = [
                    'report_date' => $value['report_date'],
                    'training' => $value['training']
                ];
            }
        }

        $flowData[] = [
            'report_date' => '合计/平均',
            'flow_am' => $totalAm,
            'flow_pm' => $totalPm,
            'flow_all_place' => $totalAllPlace,
            'flow_all_cinema' => $totalAmCinema,
            'custom_all' => $totalCustomAll,
            'check_all' => $totalCheckAll,
            'check_all_in' => $totalCheckAllIn,
            'check_in_percent' => $dailyCount > 0 ? ($totalCheckInPercent / $dailyCount) : 0,
            'device_broken' => $totalDeviceBroken,
            'device_intact' => $dailyCount > 0 ? round(($totalDeviceIntact / $dailyCount), 2) . '%' : '0%'
        ];

        //在岗员工
        $onDutyData = [
            'tkdwc_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('tkdwc_worker'),
            'czjyz_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('czjyz_worker'),
            'mlxjy_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('mlxjy_worker'),
            'yjdsj_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('yjdsj_worker'),
            'cxmgc_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('cxmgc_worker'),
            'qmyy_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('qmyy_worker'),
            'fourdyy_worker' => Daily::whereBetween('report_date', [$startDate, $endDate])->sum('fourdyy_worker')
        ];
        $onDutyData['all'] = $onDutyData['tkdwc_worker'] + $onDutyData['czjyz_worker'] + $onDutyData['mlxjy_worker'] + $onDutyData['yjdsj_worker'] + $onDutyData['cxmgc_worker'] + $onDutyData['qmyy_worker'] + $onDutyData['fourdyy_worker'];
        $onDutyData['all_place'] = $onDutyData['tkdwc_worker'] + $onDutyData['czjyz_worker'] + $onDutyData['mlxjy_worker'] + $onDutyData['yjdsj_worker'] + $onDutyData['cxmgc_worker'];
        $onDutyData['all_cinema'] = $onDutyData['qmyy_worker'] + $onDutyData['fourdyy_worker'];

// 返回结果给前端...

        $data = [
            'trend' => $trendData,
            'flow_data' => $flowData,
            'on_duty_data' => $onDutyData,
            'flows' => $flows,
            'safety' => $safety,
            'hygiene' => $hygiene,
            'place_desc' => $place_desc,
            'edu_activity' => $edu_activity,
            'services' => $services,
            'promotions' => $promotions,
            'training' => $training,
        ];
        return $data;
    }


    public function info($id,$report_date)
    {
        if($id){
            $Daily = Daily::where('id', $id)->first();
        }else{
            $Daily = Daily::where('report_date', $report_date)->first();
        }
        if ($Daily) {
            $flowArr = [];
            $flow = CompleteOrder::where(['real_id' => $Daily['id'], 'table_name' => 'daily'])->select(['user_id', 'updated_at', 'status'])->get();
            if (!$flow->isEmpty()) {
                foreach ($flow as $v) {
                    $approver = AdminUser::where('id', $v['user_id'])->value('username');
                    if ($v['status'] == 2) {
                        $state = $approver ? '通过' : '自动通过';
                        $approver = $approver ?? '系统自动审批';

                    } else {
                        $state = '未通过';
                    }

                    $flowArr[] = [
                        'approver' => $approver ?? '',
                        'approver_at' => $v['updated_at'],
                        'status' => $state,
                        'refuse' => $v['status'] == 2 ? '' : $Daily['refuse'],
                    ];
                }
            }
            if ($Daily->status == 1) {
                $incomplete = [];
                $approvers = explode(',', $Daily['approver']);
                if ($approvers) {
                    foreach ($approvers as $key => $val) {
                        if ($key + 1 >= $Daily['step']) {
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
                $flowArr = array_merge($flowArr, $incomplete);
            }
            $data = [
                'id' => $Daily['id'],
                'report_date' => $Daily['report_date'],
                'weather' => $Daily['weather'],
                'tkdwc_worker' => $Daily['tkdwc_worker'],
                'czjyz_worker' => $Daily['czjyz_worker'],
                'mlxjy_worker' => $Daily['mlxjy_worker'],
                'yjdsj_worker' => $Daily['yjdsj_worker'],
                'cxmgc_worker' => $Daily['cxmgc_worker'],
                'qmyy_worker' => $Daily['qmyy_worker'],
                'fourdyy_worker' => $Daily['fourdyy_worker'],
                'devices' => $Daily['devices'],
                'device_broken' => $Daily['device_broken'],
                'device_intact' => $Daily['device_intact'],
                'safety' => $Daily['safety'],
                'hygiene' => $Daily['hygiene'],
                'place_desc' => $Daily['place_desc'],
                'edu_activity' => $Daily['edu_activity'],
                'services' => $Daily['services'],
                'promotions' => $Daily['promotions'],
                'training' => $Daily['training'],
                'flows' => $Daily['flows'],
                'flow_am' => $Daily['flow_am'],
                'flow_pm' => $Daily['flow_pm'],
                'flow_all_place' => $Daily['flow_all_place'],
                'flow_all_cinema' => $Daily['flow_all_cinema'],
                'custom_all' => $Daily['custom_all'],
                'check_all' => $Daily['check_all'],
                'check_all_in' => $Daily['check_all_in'],
                'created_at' => $Daily['created_at'],
                'flow' => $flowArr,
                'step' => $Daily['step'],
                'status' => $Daily['status']
            ];
        } else {
            return jsonErrorReturn('fail', '运维日报审批单不存在！');
        }

        return $data;
    }

    public function create($info)
    {
        $bool = Daily::create($info);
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
    public function approve($realId, $status, $refuse)
    {
        $nextApprover = '';
        $nextStep = '';
        $Daily = Daily::find($realId);
        if ($status == 3) {
            $bool = $Daily->update(['status' => $status, 'refuse' => $refuse, 'updated_at' => now()]);
        } else {
            $step = $Daily['step'];
            $approvers = explode(',', $Daily['approver']);
            if ($step == count($approvers)) {
                $bool = $Daily->update(['status' => $status, 'updated_at' => now()]);

            } else {
                $nextApprover = $approvers[$step];
                $nextStep = $step + 1;
                $bool = $Daily->update(['step' => $step + 1, 'updated_at' => now()]);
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
    public function getApprover($userId, $type)
    {
        $configId = ApprovalOa::whereRaw('FIND_IN_SET(?, user_id)', [$userId])->where(['type' => $type, 'term' => 2, 'status' => 1])->value('id');
        if (!$configId) {
            return [];
        }
        $Approval = ApprovalOa::find($configId);
        return $Approval;
    }

}
