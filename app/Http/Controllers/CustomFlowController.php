<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Carbon\CarbonPeriod;
use App\Models\Place;
use App\Models\OriginFlow;
use App\Models\Heatmap;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class CustomFlowController extends Controller
{

    protected $placeList = [3, 4, 5, 6, 7, 8];

    /**
     * Notes:过载设置查看接口
     * User: LJX
     * Date: 2025/6/25
     * Time: 17:39
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function overFlow()
    {
        $places = Place::whereIn('id', $this->placeList)
            ->with('latestFlow')
            ->get();

        $data = $places->map(function ($place) {
            $flow = $place->latestFlow;
            $customer = $flow ? max(0, $flow->totalInCount - $flow->totalOutCount) : 0;

            return [
                'id' => $place->id,
                'name' => $place->name,
                'customer' => $customer,
                'full_customer' => $place->full_customer,
                'alarm_customer' => $place->alarm_customer,
            ];
        });

        return jsonSuccessReturn($data);
    }

    /**
     * Notes:过载设置接口
     * User: LJX
     * Date: 2025/6/25
     * Time: 17:39
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function overFlowSet(Request $request)
    {
        $id = $request->input('id', '');
        $fullNumber = $request->input('full_customer', '');
        $alarmNumber = $request->input('alarm_customer', '');
        if ($id) {
            $Place = Place::find($id);
            if (!$Place) {
                return jsonErrorReturn('fail', '场地不存在！');
            }

            $info = [
                'updated_at' => now()
            ];
            if ($fullNumber) {
                $info['full_customer'] = $fullNumber;
            }
            if ($alarmNumber) {
                $info['alarm_customer'] = $alarmNumber;
            }

            if (!$fullNumber && !$alarmNumber) {
                return jsonSuccessReturn([], '编辑成功');
            } else {
                try {
                    DB::beginTransaction();

                    if ($Place->update($info)) {
                        DB::commit();
                        return jsonSuccessReturn([], '编辑成功');
                    } else {
                        DB::rollback();
                        return jsonErrorReturn('fail', '编辑失败！');
                    }
                } catch (\Exception $e) {
                    DB::rollback();
                    return jsonErrorReturn('fail', $e->getMessage());
                }
            }


        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }


    /**
     * Notes:过载通知查看接口
     * User: LJX
     * Date: 2025/6/25
     * Time: 17:39
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function overAlarm(Request $request)
    {

        $Alarm = DB::table('over_alarm_config')->select(['content'])->find(1);
        if ($Alarm) {
            return jsonSuccessReturn($Alarm);
        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }


    }

    /**
     * Notes:过载通知设置接口
     * User: LJX
     * Date: 2025/6/25
     * Time: 17:39
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function overAlarmSet(Request $request)
    {
        $content = $request->input('content', '');
        try {
            DB::beginTransaction();

            if (DB::table('over_alarm_config')->where('id', 1)->update(['content' => $content, 'updated_at' => now()])) {
                DB::commit();
                return jsonSuccessReturn([], '编辑成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '编辑失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }

    }


    /**
     * Notes:整馆客流统计
     * User: LJX
     * Date: 2026/9/5
     * Time: 14:45
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getFlowStatistics(Request $request)
    {
        $type = $request->input('type');
        $placeId = 999; // 可改为参数

        if (!in_array($type, ['week', 'month', 'year'])) {
            return jsonSuccessReturn([]);
        }

        $now = Carbon::now();
        $today = $now->toDateString();

        // 辅助函数：按日期分组取每日最新累计值
        $getDailyLatest = function ($records) {
            return $records->groupBy(function ($item) {
                return Carbon::parse($item->reportBeginTime)->toDateString();
            })->map(function ($group) {
                return $group->sortByDesc('reportBeginTime')->first()->totalInCount;
            })->toArray();
        };

        switch ($type) {
            case 'week':
                // 本周周一 ~ 周日
                $start = $now->copy()->startOfWeek(Carbon::MONDAY);
                $end = $now->copy()->endOfWeek(Carbon::SUNDAY);
                // 上周同一周期
                $lastStart = $start->copy()->subWeek();
                $lastEnd = $end->copy()->subWeek();

                // 获取本周和上周的所有记录
                $records = OriginFlow::where('place_id', $placeId)
                    ->whereBetween('reportBeginTime', [$lastStart->toDateTimeString(), $end->toDateTimeString()])
                    ->orderBy('reportBeginTime', 'asc')
                    ->get(['reportBeginTime', 'totalInCount']);

                // 按日期分组取最新累计值
                $dailyData = $getDailyLatest($records);

                $weekDays = ['周一', '周二', '周三', '周四', '周五', '周六', '周日'];
                $currentWeek = [];
                $lastWeek = [];

                for ($i = 0; $i < 7; $i++) {
                    $currentDate = $start->copy()->addDays($i)->toDateString();
                    $lastDate = $lastStart->copy()->addDays($i)->toDateString();
                    $label = $weekDays[$i] . ' (' . Carbon::parse($currentDate)->format('m.d') . ')';
                    // 本周值
                    $currentValue = $dailyData[$currentDate] ?? 0;
                    // 上周值
                    $lastValue = $dailyData[$lastDate] ?? 0;
                    $currentWeek[] = ['label' => $label, 'value' => $currentValue];
                    $lastWeek[] = ['label' => $label, 'value' => $lastValue];
                }

                $result = [
                    'current_week' => $currentWeek,
                    'last_week' => $lastWeek,
                ];
                break;

            case 'month':
                $year = $now->year;
                $start = Carbon::create($year, 1, 1)->startOfDay();
                $end = Carbon::create($year, 12, 31)->endOfDay();

                $records = OriginFlow::where('place_id', $placeId)
                    ->whereBetween('reportBeginTime', [$start, $end])
                    ->orderBy('reportBeginTime', 'asc')
                    ->get(['reportBeginTime', 'totalInCount']);

                $dailyData = $getDailyLatest($records);

                // 按月汇总
                $monthlyTotals = array_fill(1, 12, 0);
                foreach ($dailyData as $date => $value) {
                    $month = Carbon::parse($date)->month;
                    $monthlyTotals[$month] += $value;
                }

                $result = [];
                for ($m = 1; $m <= 12; $m++) {
                    $result[] = [
                        'label' => $m . '月',
                        'value' => $monthlyTotals[$m]
                    ];
                }
                break;

            case 'year':
                $currentYear = $now->year;
                // 获取最近三年，若数据更早则动态扩展
                $years = range($currentYear - 2, $currentYear);

                $minYear = OriginFlow::where('place_id', $placeId)
                    ->min(\DB::raw('YEAR(reportBeginTime)'));
                if ($minYear && $minYear < $years[0]) {
                    $years = range($minYear, $currentYear);
                }

                $start = Carbon::create($years[0], 1, 1)->startOfDay();
                $end = Carbon::create($currentYear, 12, 31)->endOfDay();

                $records = OriginFlow::where('place_id', $placeId)
                    ->whereBetween('reportBeginTime', [$start, $end])
                    ->orderBy('reportBeginTime', 'asc')
                    ->get(['reportBeginTime', 'totalInCount']);

                $dailyData = $getDailyLatest($records);

                $yearlyTotals = [];
                foreach ($dailyData as $date => $value) {
                    $year = Carbon::parse($date)->year;
                    if (!isset($yearlyTotals[$year])) $yearlyTotals[$year] = 0;
                    $yearlyTotals[$year] += $value;
                }

                $result = [];
                foreach ($years as $y) {
                    $result[] = [
                        'label' => $y . '年',
                        'value' => $yearlyTotals[$y] ?? 0
                    ];
                }
                break;
        }

        return jsonSuccessReturn($result);
    }

    /**
     * Notes:场地数据日统计
     * User: LJX
     * Date: 2026/9/5
     * Time: 15:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPlaceDailyStats(Request $request)
    {
        $placeIds = $request->input('place_ids');
        $date = $request->input('date');

        if (empty($placeIds)) {
            $placeIds = $this->placeList;
        }

        if (empty($date)) {
            $date = Carbon::now()->toDateString();
        }

        // 处理 place_ids 参数（支持数组或逗号分隔字符串）
        if (is_string($placeIds)) {
            $placeIds = array_map('trim', explode(',', $placeIds));
        }
        $placeIds = array_unique(array_filter($placeIds, 'is_numeric'));


        $queryDate = Carbon::parse($date);
        $today = Carbon::now()->toDateString();

        // 如果查询的是未来日期，直接返回每个场地数量为0
        if ($queryDate->gt(Carbon::today())) {
            $placeNames = Place::whereIn('id', $placeIds)->pluck('name', 'id')->toArray();
            $result = [];
            foreach ($placeIds as $placeId) {
                $result[] = [
                    'place_name' => $placeNames[$placeId] ?? ('场地' . $placeId),
                    'date' => $date,
                    'count' => 0,
                ];
            }
            return jsonSuccessReturn($result);
        }

        // 查询该日期所有符合条件的记录（同一场地可能有多条，如5分钟粒度）
        $records = OriginFlow::whereIn('place_id', $placeIds)
            ->whereDate('reportBeginTime', $date)
            ->orderBy('reportBeginTime', 'asc')
            ->get(['place_id', 'reportBeginTime', 'totalInCount']);

        // 按场地分组
        $grouped = $records->groupBy('place_id');

        // 获取场地名称
        $placeNames = Place::whereIn('id', $placeIds)->pluck('name', 'id')->toArray();

        $result = [];
        $now = Carbon::now();

        foreach ($placeIds as $placeId) {
            $items = $grouped->get($placeId);
            $count = 0;

            if ($items) {
                // 判断是否为今天且当前时间 < 18:00
                if ($date == $today && $now->hour < 18) {
                    // 取最新一条记录
                    $latest = $items->sortByDesc('reportBeginTime')->first();
                    $count = $latest->totalInCount;
                } else {
                    // 取当天 18:00:00 的记录
                    $target = $items->first(function ($item) {
                        $time = Carbon::parse($item->reportBeginTime);
                        return $time->hour == 18 && $time->minute == 0 && $time->second == 0;
                    });
                    $count = $target ? $target->totalInCount : 0;
                }
            }

            $result[] = [
                'place_name' => $placeNames[$placeId] ?? ('场地' . $placeId),
                'date' => $date,
                'count' => $count,
            ];
        }

        return jsonSuccessReturn($result);
    }


    /**
     * Notes:今日馆内客流变化和整馆人数
     * User: LJX
     * Date: 2026/8/31
     * Time: 15:49
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTodayAll(Request $request)
    {
        // 1. 固定场地 ID
        $placeId = 999;
        // 2. 日期参数，默认今天
        $date = $request->input('date', now()->toDateString());

        // 3. 查询今天该场地所有记录，按 reportBeginTime 升序取出
        $records = OriginFlow::where('place_id', $placeId)
            ->whereDate('reportBeginTime', $date)
            ->orderBy('reportBeginTime', 'asc')
            ->get(['reportBeginTime', 'totalInCount', 'totalOutCount']);

        // 4. 按小时分组，取每组最后一条记录（即该小时最晚时刻）
        $hourlyData = $records->groupBy(function ($item) {
            return Carbon::parse($item->reportBeginTime)->format('H:00');
        })->map(function ($group) {
            // 取该组最后一条（时间最晚）
            $last = $group->last();
            $diff = $last->totalInCount - $last->totalOutCount;
            return max(0, $diff); // 保证非负
        });

        // 5. 生成从 08:00 到 18:00 的完整时间轴，缺失的补 0
        $times = [];
        $values = [];
        for ($i = 8; $i < 18; $i++) {
            $hour = str_pad($i, 2, '0', STR_PAD_LEFT) . ':00';
            $times[] = $hour;
            $values[] = $hourlyData->get($hour, 0);
        }

        $list = [
            'times' => $times,
            'values' => $values,
        ];
        $totalInfo = OriginFlow::where('place_id', 999)->orderBy('reportBeginTime', 'desc')->first();
        if ($totalInfo) {
            $totalNow = max(0, $totalInfo['totalInCount'] - $totalInfo['totalOutCount']);
            $totalIn = $totalInfo['totalInCount'];
        } else {
            $totalNow = 0;
            $totalIn = 0;
        }

        return jsonSuccessReturn(['list' => $list, 'total' => $totalNow, 'totalIn' => $totalIn]);
    }


    /**
     * Notes:热力图查看接口
     * User: LJX
     * Date: 2025/6/27
     * Time: 11:31
     * @return \Illuminate\Http\JsonResponse
     */
    public function hotFlow(Request $request)
    {
        $id = $request->input('id', '');
        $Alarm = Heatmap::where('place_id', $id)->select('url', 'chid', 'x', 'y', 'radius')->get();
        if (!$Alarm->isEmpty()) {
            foreach ($Alarm as &$val) {
                if($val['chid'] != 0){
                    $url = $val['url'];
                    $data = [
                        'SystemCmd' => 'GetRealtimeStatisticsOfPeoples',
                        'ChannelID' => $val['chid'],
                        'RuleID' => 1,
                        'Token' => '9D716787-1503-4CF2-AA9E-ADDBF1F90BBB',
                    ];

                    $result = custom_flow_data($url, $data);
                    $cleanResult = trim($result);
                    $cleanResult = preg_replace('/\D/', '', $cleanResult);
                    $val['value'] = (int)$cleanResult;
                    $val['radius'] = (int)$cleanResult;

                }else{
                    $val['value'] = 0;
                    $val['radius'] =0;
                }
                unset($val['url'], $val['chid']);

            }
        }


        return jsonSuccessReturn($Alarm);


    }

    /**
     * Notes:场地列表
     * User: LJX
     * Date: 2026/7/27
     * Time: 16:14
     * @return \Illuminate\Http\JsonResponse
     */
    public function place()
    {
        $list = Place::whereIn('id', $this->placeList)->select(['id', 'name'])->orderBy('sort_flow', 'asc')->get();

        return jsonSuccessReturn($list);


    }

    /**
     * Notes:科展部模块实时客流
     * User: LJX
     * Date: 2026/8/30
     * Time: 14:44
     * @return \Illuminate\Http\JsonResponse
     */
    public function getKzbFlow()
    {
        $placeIds = config('sass.kzb_place', []);
        if (empty($placeIds)) {
            return jsonErrorReturn('fail', '场地不存在！');
        }

        // 1. 一次性获取所有场地的最新记录（子查询找每个 place_id 的最大 id）
        $latestFlows = OriginFlow::whereIn('place_id', $placeIds)
            ->whereIn('id', function ($query) use ($placeIds) {
                $query->selectRaw('MAX(id)')
                    ->from('origin_custom_flow')
                    ->whereIn('place_id', $placeIds)
                    ->groupBy('place_id');
            })
            ->get()
            ->keyBy('place_id');   // 以 place_id 为键，方便后续取值

        // 2. 一次性获取所有场地名称
        $placeNames = Place::whereIn('id', $placeIds)->pluck('name', 'id');

        $list = [];
        $total = 0;
        foreach ($placeIds as $placeId) {
            $flow = $latestFlows->get($placeId);
            $nowCount = $flow ? max(0, $flow->totalInCount - $flow->totalOutCount) : 0;
            $total += $nowCount;

            $list[] = [
                'name' => $placeNames[$placeId] ?? '未知场地',
                'value' => $nowCount,
            ];
        }

        return jsonSuccessReturn(['list' => $list, 'total' => $total]);
    }

    /**科展部模块展厅客流分析
     * Notes:
     * User: LJX
     * Date: 2026/8/31
     * Time: 16:46
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getKzbPlaceFlow(Request $request)
    {
        // 1. 参数解析
        $timeType = $request->input('timeType', 'all');
        $startInput = $request->input('startTime');
        $endInput = $request->input('endTime');
        $baseDate = $request->input('date', now()->toDateString());

        // 2. 计算查询起止日期（Carbon 对象，带完整时间）
        if ($startInput && $endInput) {
            $start = Carbon::parse($startInput)->startOfDay();
            $end = Carbon::parse($endInput)->endOfDay();
        } else {
            $base = Carbon::parse($baseDate);
            switch ($timeType) {
                case 'day':
                    $start = $base->copy()->startOfDay();
                    $end = $base->copy()->endOfDay();
                    break;
                case 'week':
                    $start = $base->copy()->startOfWeek()->startOfDay();
                    $end = $base->copy()->endOfDay();
                    break;
                case 'month':
                    $start = $base->copy()->firstOfMonth()->startOfDay();
                    $end = $base->copy()->endOfDay();
                    break;
                case 'year':
                    $start = $base->copy()->firstOfYear()->startOfDay();
                    $end = $base->copy()->endOfDay();
                    break;
                default: // all
                    $start = Carbon::create(2026, 1, 1)->startOfDay();
                    $end = $base->copy()->endOfDay();
                    break;
            }
        }

        $placeIds = config('sass.kzb_place', []);
        if (empty($placeIds)) {
            return jsonErrorReturn('fail', '场地不存在！');
        }

        // 3. 构造子查询：按场地和日期分组，取最大 reportBeginTime（但该时间需 ≤ 动态截止时间）
        // 动态截止时间：若当前时间 < 18:00，则用当前时间；否则用 18:00:00
        $now = Carbon::now();
        $cutoffTime = $now->hour < 18 ? $now->toDateTimeString() : $now->copy()->setTime(18, 0, 0)->toDateTimeString();

        $subQuery = OriginFlow::whereIn('place_id', $placeIds)
            ->whereBetween('reportBeginTime', [$start, $end])
            ->where('reportBeginTime', '<=', $cutoffTime)// 全局限制，确保不取到未来的记录
            ->select(
                'place_id',
                DB::raw('DATE(reportBeginTime) as date'),
                DB::raw('MAX(reportBeginTime) as max_time')
            )
            ->groupBy('place_id', DB::raw('DATE(reportBeginTime)'));

        // 4. 主查询：关联子查询取对应时间的 totalInCount，再按场地求和
        $stats = OriginFlow::from('origin_custom_flow as o')
            ->joinSub($subQuery, 'latest', function ($join) {
                $join->on('o.place_id', '=', 'latest.place_id')
                    ->on('o.reportBeginTime', '=', 'latest.max_time');
            })
            ->select('o.place_id', DB::raw('SUM(o.totalInCount) as total_sum'))
            ->groupBy('o.place_id')
            ->pluck('total_sum', 'o.place_id'); // 返回 [place_id => 总和]

        // 5. 构造返回数据
        $data = [];
        $total = 0;
        foreach ($placeIds as $placeId) {
            $value = (int)$stats->get($placeId, 0);
            $total += $value;
            $data[] = [
                'placeId' => $placeId,
                'placeName' => Place::where('id', $placeId)->value('name'),
                'value' => $value,
            ];
        }

        $data[] = [
            'placeId' => 0,
            'placeName' => "总计",
            'value' => $total,
        ];

        return jsonSuccessReturn($data);
    }


    /**
     * Notes:公服部馆内人数统计
     * User: LJX
     * Date: 2026/9/2
     * Time: 14:33
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
//    public function getGfbAll()
//    {
//        $placeId = 999;
//        $now = Carbon::now();
//
//        // 定义起始时间
//        $startWeek = $now->copy()->startOfWeek()->startOfDay();
//        $startMonth = $now->copy()->firstOfMonth()->startOfDay();
//        $startYear = $now->copy()->firstOfYear()->startOfDay();
//        $startTotal = Carbon::create(2026, 1, 1)->startOfDay(); // 可改为动态获取最早日期
//
//        $end = $now->copy()->endOfDay();
//
//        // 生成各维度 18:00 时间点（集合）
//        $weekPoints = $this->generateDaily18Points($startWeek, $end);
//        $monthPoints = $this->generateDaily18Points($startMonth, $end);
//        $yearPoints = $this->generateDaily18Points($startYear, $end);
//        $totalPoints = $this->generateDaily18Points($startTotal, $end);
//
//        // 合并去重（避免重复时间点，减少 IN 列表长度）
//        $allPoints = collect(array_merge($weekPoints, $monthPoints, $yearPoints, $totalPoints))
//            ->unique()
//            ->values()
//            ->toArray();
//
//        // 一次查询取出所有需要的记录（排序以便取最新一条）
//        $records = OriginFlow::where('place_id', $placeId)
//            ->whereIn('reportBeginTime', $allPoints)
//            ->orderBy('reportBeginTime', 'asc')
//            ->get(['reportBeginTime', 'totalInCount', 'totalOutCount']);
//
//        // 初始化累加器
//        $weekSum = $monthSum = $yearSum = $totalSum = 0;
//        $latestRecord = null;
//        $todayRecord = null;
//
//        // 构建时间点 -> 维度的映射（用于快速判断）
//        $weekSet = array_flip($weekPoints);
//        $monthSet = array_flip($monthPoints);
//        $yearSet = array_flip($yearPoints);
//        // $total 包含所有点，无需映射，直接累加即可
//
//        foreach ($records as $record) {
//            $timeStr = $record->reportBeginTime; // 假设是 Carbon 或字符串
//            // 累计总计（所有点）
//            $totalSum += $record->totalInCount;
//
//            // 按维度累加（通过时间点是否在对应集合中）
//            if (isset($weekSet[$timeStr])) {
//                $weekSum += $record->totalInCount;
//            }
//            if (isset($monthSet[$timeStr])) {
//                $monthSum += $record->totalInCount;
//            }
//            if (isset($yearSet[$timeStr])) {
//                $yearSum += $record->totalInCount;
//            }
//
//        }
//
//        $totalInfo = OriginFlow::where('place_id', $placeId)->orderBy('reportBeginTime', 'desc')->first();
//        if ($totalInfo) {
//            $totalNow = max(0, $totalInfo['totalInCount'] - $totalInfo['totalOutCount']);
//            $todayCount = $totalInfo['totalInCount'];
//        } else {
//            $totalNow = 0;
//            $todayCount = 0;
//        }
//
//        return jsonSuccessReturn([
//            'nowTotal' => $totalNow,
//            'todayCount' => $todayCount,
//            'weekCount' => $weekSum,
//            'monthCount' => $monthSum,
//            'yearCount' => $yearSum,
//            'total' => $totalSum,
//        ]);
//    }

    public function getGfbAll()
    {
        $placeId = 999;
        $now = Carbon::now();
        $today = $now->toDateString();

        $startWeek  = $now->copy()->startOfWeek()->startOfDay();
        $startMonth = $now->copy()->firstOfMonth()->startOfDay();
        $startYear  = $now->copy()->firstOfYear()->startOfDay();
        $startTotal = Carbon::create(2026, 1, 1)->startOfDay();

        $end = $now->copy()->endOfDay();

        $weekPoints  = $this->generateDaily18Points($startWeek, $end);
        $monthPoints = $this->generateDaily18Points($startMonth, $end);
        $yearPoints  = $this->generateDaily18Points($startYear, $end);
        $totalPoints = $this->generateDaily18Points($startTotal, $end);

        $allPoints = collect(array_merge($weekPoints, $monthPoints, $yearPoints, $totalPoints))
            ->unique()->values()->toArray();

        $records = OriginFlow::where('place_id', $placeId)
            ->whereIn('reportBeginTime', $allPoints)
            ->orderBy('reportBeginTime', 'asc')
            ->get(['reportBeginTime', 'totalInCount', 'totalOutCount']);

        $weekSum = $monthSum = $yearSum = $totalSum = 0;
        $weekSet  = array_flip($weekPoints);
        $monthSet = array_flip($monthPoints);
        $yearSet  = array_flip($yearPoints);

        foreach ($records as $record) {
            $timeStr = (string)$record->reportBeginTime;
            // 变更 B：今天统一走实时值，不再用 18:00 快照
            if (substr($timeStr, 0, 10) === $today) {
                continue;
            }
            $totalSum += $record->totalInCount;
            if (isset($weekSet[$timeStr]))  $weekSum  += $record->totalInCount;
            if (isset($monthSet[$timeStr])) $monthSum += $record->totalInCount;
            if (isset($yearSet[$timeStr]))  $yearSum  += $record->totalInCount;
        }

        // 变更 C：只取当天最新一条
        $totalInfo = OriginFlow::where('place_id', $placeId)
            ->where('reportBeginTime', '>=', $now->copy()->startOfDay()->toDateTimeString())
            ->orderBy('reportBeginTime', 'desc')
            ->first();
        if ($totalInfo) {
            $totalNow   = max(0, $totalInfo['totalInCount'] - $totalInfo['totalOutCount']);
            $todayCount = $totalInfo['totalInCount'];
        } else {
            $totalNow = 0;
            $todayCount = 0;
        }

        // 变更 A：今天的实时值计入所有周期
        $weekSum  += $todayCount;
        $monthSum += $todayCount;
        $yearSum  += $todayCount;
        $totalSum += $todayCount;

        return jsonSuccessReturn([
            'nowTotal'   => $totalNow,
            'todayCount' => $todayCount,
            'weekCount'  => $weekSum,
            'monthCount' => $monthSum,
            'yearCount'  => $yearSum,
            'total'      => $totalSum,
        ]);
    }



    /**
     * Notes:今日入馆人数分时统计
     * User: LJX
     * Date: 2026/9/2
     * Time: 17:38
     * @return \Illuminate\Http\JsonResponse
     */
    public function getGfbHourlyStats()
    {
        $placeId = 999;
        $today = Carbon::now()->toDateString();

        $start = Carbon::parse($today . ' 08:00:00');
        $end = Carbon::parse($today . ' 18:00:00');

        // 查询今天 08:00~18:00 的所有记录（升序）
        $records = OriginFlow::where('place_id', $placeId)
            ->whereBetween('reportBeginTime', [$start, $end])
            ->orderBy('reportBeginTime', 'asc')
            ->get(['reportBeginTime', 'totalInCount']);

        if ($records->isEmpty()) {
            return jsonSuccessReturn([]);
        }

        // 按整点小时分组，取每组最大 totalInCount（防同小时多条）
        $grouped = $records->groupBy(function ($item) {
            return Carbon::parse($item->reportBeginTime)->format('Y-m-d H:00:00');
        })->map(function ($group) {
            return $group->max('totalInCount');
        })->sortKeys(); // 按键（时间字符串）升序

        // 构建差值数组
        $hourlyData = [];
        $prevCount = 0; // 08:00 之前累计为 0

        foreach ($grouped as $time => $count) {
            $hour = Carbon::parse($time)->format('H:i');
            $diff = $count - $prevCount;
            $diff = max(0, $diff); // 防负数
            $hourlyData[] = [
                'hour' => $hour,
                'count' => $diff,
            ];
            $prevCount = $count;
        }

        return jsonSuccessReturn($hourlyData);
    }

    /**
     * Notes:日均接待量
     * User: LJX
     * Date: 2026/9/3
     * Time: 9:24
     * @return \Illuminate\Http\JsonResponse
     */

    public function getGfbStatsByDayType()
    {
        $placeId = 999;
        $startDate = '2026-08-28';
        $today = Carbon::now()->toDateString();

        // 查询历史数据（不含今天）
        $historyRecords = OriginFlow::where('place_id', $placeId)
            ->whereDate('reportBeginTime', '>=', $startDate)
            ->whereDate('reportBeginTime', '<', $today)
            ->whereTime('reportBeginTime', '18:00:00')
            ->get(['reportBeginTime', 'totalInCount']);

        // 查询今天最新数据
        $todayRecord = OriginFlow::where('place_id', $placeId)
            ->whereDate('reportBeginTime', $today)
            ->orderBy('reportBeginTime', 'desc')
            ->first(['reportBeginTime', 'totalInCount']);

        $dailyData = [];
        foreach ($historyRecords as $record) {
            $date = Carbon::parse($record->reportBeginTime)->toDateString();
            $dailyData[$date] = $record->totalInCount;
        }
        if ($todayRecord) {
            $dailyData[$today] = $todayRecord->totalInCount;
        }

        if (empty($dailyData)) {
            return jsonSuccessReturn(['weekday' => 0, 'weekend' => 0, 'holiday' => 0]);
        }

        $weekdayTotal = $weekendTotal = $holidayTotal = 0;

        foreach ($dailyData as $date => $count) {
            // 调用 API 判断是否为法定节假日
            if ($this->isHoliday($date)) {
                $holidayTotal += $count;
            } else {
                $dayOfWeek = Carbon::parse($date)->dayOfWeek;
                if ($dayOfWeek == 0 || $dayOfWeek == 6) {
                    $weekendTotal += $count;
                } else {
                    $weekdayTotal += $count;
                }
            }
        }

        return jsonSuccessReturn([
            'weekday' => $weekdayTotal,
            'weekend' => $weekendTotal,
            'holiday' => $holidayTotal,
        ]);
    }

    /**
     * Notes:场馆分日入馆偏好
     * User: LJX
     * Date: 2026/9/3
     * Time: 10:19
     * @return \Illuminate\Http\JsonResponse
     */
    public function getGfbWeekdayDistribution()
    {
        $placeId = 999; // 固定场地ID
        $startDate = '2026-08-28';
        $today = Carbon::now()->toDateString();

        // 1. 查询历史日期（不含今天）的18:00数据
        $historyRecords = OriginFlow::where('place_id', $placeId)
            ->whereDate('reportBeginTime', '>=', $startDate)
            ->whereDate('reportBeginTime', '<', $today)
            ->whereTime('reportBeginTime', '18:00:00')
            ->get(['reportBeginTime', 'totalInCount']);

        // 2. 查询今天最新一条数据
        $todayRecord = OriginFlow::where('place_id', $placeId)
            ->whereDate('reportBeginTime', $today)
            ->orderBy('reportBeginTime', 'desc')
            ->first(['reportBeginTime', 'totalInCount']);

        // 汇总每天的数据（日期 => 人数）
        $dailyData = [];
        foreach ($historyRecords as $record) {
            $date = Carbon::parse($record->reportBeginTime)->toDateString();
            $dailyData[$date] = $record->totalInCount;
        }
        if ($todayRecord) {
            $dailyData[$today] = $todayRecord->totalInCount;
        }

        if (empty($dailyData)) {
            return jsonSuccessReturn([]);
        }

        // 按星期几分组累加（周一=1, 周日=7）
        $weekdayMap = [
            1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0, 6 => 0, 7 => 0
        ];
        $total = 0;

        foreach ($dailyData as $date => $count) {
            $dayOfWeek = Carbon::parse($date)->dayOfWeek; // 0=周日, 1=周一 ... 6=周六
            // 转为 1~7 (周一=1, 周日=7)
            $weekdayIndex = $dayOfWeek == 0 ? 7 : $dayOfWeek;
            $weekdayMap[$weekdayIndex] += $count;
            $total += $count;
        }

        // 构建结果（按周一~周日顺序）
        $weekdayNames = [
            1 => '周一',
            2 => '周二',
            3 => '周三',
            4 => '周四',
            5 => '周五',
            6 => '周六',
            7 => '周日',
        ];

        $result = [];
        foreach ($weekdayMap as $index => $count) {
            $percent = $total > 0 ? round(($count / $total) * 100, 2) : 0;
            $result[] = [
                'weekday' => $weekdayNames[$index],
                'count' => $count,
                'percent' => number_format($percent, 2) . '%',
            ];
        }

        return jsonSuccessReturn($result);
    }


    /**
     * Notes:场馆分时入馆统计
     * User: LJX
     * Date: 2026/9/3
     * Time: 10:33
     * @return \Illuminate\Http\JsonResponse
     */
    public function getGbfHourlyPreference()
    {
        $placeId = 999;
        $startDate = '2026-08-28';
        $today = Carbon::now()->toDateString();

        $hourlyTimes = ['09:00:00', '10:00:00', '11:00:00', '12:00:00',
            '13:00:00', '14:00:00', '15:00:00', '16:00:00', '17:00:00'];

        $records = OriginFlow::where('place_id', $placeId)
            ->whereDate('reportBeginTime', '>=', $startDate)
            ->whereDate('reportBeginTime', '<=', $today)
            ->orderBy('reportBeginTime', 'asc')
            ->get(['reportBeginTime', 'totalInCount']);

        if ($records->isEmpty()) {
            return jsonSuccessReturn([]);
        }

        $groupedByDate = $records->groupBy(function ($item) {
            return Carbon::parse($item->reportBeginTime)->toDateString();
        });

        $periodTotals = [];
        $totalAll = 0;

        foreach ($groupedByDate as $date => $items) {
            $timeMap = [];
            foreach ($items as $item) {
                $timeKey = Carbon::parse($item->reportBeginTime)->format('H:i:s');
                $timeMap[$timeKey] = $item->totalInCount;
            }

            $prevValue = null;
            $prevTime = null;

            foreach ($hourlyTimes as $time) {
                if (!isset($timeMap[$time])) {
                    $prevValue = null;
                    $prevTime = null;
                    continue;
                }

                $currentValue = $timeMap[$time];

                if ($prevValue === null) {
                    $prevValue = $currentValue;
                    $prevTime = $time;
                    continue;
                }

                // 计算时段人数
                $periodCount = $currentValue - $prevValue;
                if ($periodCount < 0) $periodCount = 0;

                // 生成无前导零的标签
                $prevHour = (int)substr($prevTime, 0, 2);
                $currentHour = (int)substr($time, 0, 2);
                $periodLabel = $prevHour . '-' . $currentHour . '点';

                if (!isset($periodTotals[$periodLabel])) {
                    $periodTotals[$periodLabel] = 0;
                }
                $periodTotals[$periodLabel] += $periodCount;
                $totalAll += $periodCount;

                $prevValue = $currentValue;
                $prevTime = $time;
            }
        }

        if ($totalAll == 0) {
            return jsonSuccessReturn([]);
        }

        $orderedLabels = [
            '9-10点', '10-11点', '11-12点', '12-13点',
            '13-14点', '14-15点', '15-16点', '16-17点'
        ];

        $result = [];
        foreach ($orderedLabels as $label) {
            $count = $periodTotals[$label] ?? 0;
            $percent = round(($count / $totalAll) * 100, 2);
            $result[] = [
                'period' => $label,
                'count' => $count,
                'percent' => number_format($percent, 2) . '%',
            ];
        }

        return jsonSuccessReturn($result);
    }


    /**
     * 判断某天是否为法定节假日（含调休）
     */
    private function isHoliday($date)
    {
        $url = "https://publicapi.xiaoai.me/holiday/day?date={$date}";
        $response = Http::timeout(3)->get($url); // 设置超时防止阻塞

        if ($response->successful()) {
            $data = $response->json();
            // daytype = 1 表示法定节假日
            return isset($data['data']['daytype']) && $data['data']['daytype'] == 1;
        }

        // 接口异常时，降级为周末判断
        $dayOfWeek = Carbon::parse($date)->dayOfWeek;
        return $dayOfWeek == 0 || $dayOfWeek == 6;
    }


// 辅助方法：生成每日 18:00 时间点数组
    private function generateDaily18Points(Carbon $start, Carbon $end): array
    {
        return collect(CarbonPeriod::create($start, '1 day', $end))
            ->map(fn(Carbon $day) => $day->copy()->setTime(18, 0, 0)->toDateTimeString())
        ->values()
        ->toArray();
}


}
