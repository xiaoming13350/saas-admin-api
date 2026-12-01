<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Attendance;
use App\Models\Oa;
use Carbon\Carbon;
use Illuminate\Http\Request;
use App\Models\Schedule;
use App\Services\ScheduleService;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use DateTime;


class ScheduleController extends Controller
{



    protected $scheduleService;


    public function __construct(ScheduleService $scheduleService)
    {
        $this->scheduleService = $scheduleService;
    }
    /**
     * Notes: 列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $param = [
            'page' => $request->input('page', ''),
            'limit' => $request->input('limit', ''),
            'name' => $request->input('name', ''),
            'status' => $request->input('status', '')
        ];
        $data = $this->scheduleService->list($param);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 新增接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function create(Request $request)
    {
        $month = $request->input('month');

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('schedule')->where(function ($query) use ($month) {
                    return $query->where('month', $month)
                        ->where('status', 1);
                }),
            ],
            'start_at1' => 'required',
            'end_at1' => 'required',
            'month' => 'required',
            'status' => 'required',
        ], [
            'name.required' => '排班名称不能为空',
            'name.unique' => '该名称已存在',
            'start_at1.required' => '工作开始时间1不能为空',
            'end_at1.required' => '工作结束时间1不能为空',
            'month.required' => '月份不能为空',
            'status.required' => '状态值不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $monthForm = str_pad($month, 2, '0', STR_PAD_LEFT); // "11"、"09"
        $year = $request->input('year', date('Y'));
        $monthStr = $year . '-' . $monthForm; // "2026-11"
        if($monthStr < date('Y-m')){
            return jsonErrorReturn('fail', '月份必须是当前或者以后的月份！');
        }
        $workDays = $request->input('work_days', []); // 工作日数组
        if (empty($workDays)) {
            return jsonErrorReturn('fail', '工作日不能为空！');
        }

        $start_at1 = $request->input('start_at1');
        $end_at1 = $request->input('end_at1');
        $start_at2 = $request->input('start_at2');
        $end_at2 = $request->input('end_at2');
        if (hm_time_check($start_at1) && hm_time_check($end_at1)) {
            if($start_at1>$end_at1 || $start_at2>$end_at2){
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }
            $members = $request->input('member', []); // 成员数组
            $info = [
                'name' => $request->input('name'),
                'month' => $month,
                'work_days' => implode(',', $workDays),
                'member' => implode(',', $members),
                'start_at1' => $start_at1,
                'end_at1' => $end_at1,
                'start_at2' => $start_at2,
                'end_at2' => $end_at2,
                'status' => $request->input('status'),
                'created_at' => now(),
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                // 创建排班
                $Schedule = $this->scheduleService->createOrUpdate($info);
                if ($Schedule) {
                    //修改班次成员原班次成员组
                    if(!empty($members)){
                        foreach ($members as $member) {
                            $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$member])
                                ->where('month', $month)
                                ->where('id', '!=', $Schedule->id)    // ✅ 排除当前排班自己
                                ->first();

                            if ($schedule) {
                                $membersArr  = explode(',', $schedule->member);
                                $membersDiff = array_diff($membersArr, [$member]);
                                $membersNew  = implode(',', $membersDiff);

                                if ($membersNew !== $schedule->member) {
                                    $schedule->update([
                                        'member'     => $membersNew === '' ? null : $membersNew,
                                        'updated_at' => now(),
                                    ]);
                                }
                            }
                        }
                    }
                }
                $this->addAttendance($members,$month);
                DB::commit();
                return jsonSuccessReturn(['id' => $Schedule->id], '创建成功');
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }
        } else {
            return jsonErrorReturn('fail', '时间参数格式不正确！');
        }
    }


    /**
     * Notes:查看接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {
            $Schedule = $this->scheduleService->info($id);
            if ($Schedule) {
                return jsonSuccessReturn($Schedule);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }
    }

    /**
     * Notes: 更新接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        $id = $request->input('id', '');
        $Schedule = Schedule::find($id);
        if(!$Schedule){
            return jsonErrorReturn('fail', '排班不存在！');
        }
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('schedule')->where(function ($query) use ($request) {
                    return $query->whereIn('status', [1, 3]);
                })->ignore($id)
            ],
            'start_at1' => 'required',
            'end_at1' => 'required',
            'status' => 'required',
        ], [
            'name.required' => '排班名称不能为空',
            'name.unique' => '该名称已存在',
            'start_at1.required' => '工作开始时间1不能为空',
            'end_at1.required' => '工作结束时间1不能为空',
            'status.required' => '状态值不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $month = $request->input('month');
        $monthForm = str_pad($month, 2, '0', STR_PAD_LEFT); // "11"、"09"
        $year = $request->input('year', date('Y'));
        $monthStr = $year . '-' . $monthForm; // "2026-11"
        if($monthStr < date('Y-m')){
            return jsonErrorReturn('fail', '月份必须是当前或者以后的月份！');
        }
        $workDays = $request->input('work_days', []); // 工作日数组
        if (empty($workDays)) {
            return jsonErrorReturn('fail', '工作日不能为空！');
        }
        $start_at1 = $request->input('start_at1');
        $end_at1 = $request->input('end_at1');
        $start_at2 = $request->input('start_at2');
        $end_at2 = $request->input('end_at2');
        if (hm_time_check($start_at1) && hm_time_check($end_at1)) {
            $members = $request->input('member', []); // 成员数组
            $info = [
                'id'=>$id,
                'name' => $request->input('name'),
                'month' => $month,
                'work_days' => implode(',', $workDays),
                'member' => implode(',', $members),
                'start_at1' => $start_at1,
                'end_at1' => $end_at1,
                'start_at2' => $start_at2,
                'end_at2' => $end_at2,
                'status' => $request->input('status'),
                'updated_at' => now(),
            ];

            try {
                DB::beginTransaction();
                // 更新排班信息
                $membersOld = [];
                if ($Schedule->member) {
                    $membersOld = explode(',', $Schedule->member);
                }
                $bool = $this->scheduleService->createOrUpdate($info);
                if ($bool) {
                    //修改班次成员原班次成员组
                    $newMember = array_diff($members,$membersOld);//新增的成员
                    //修改班次成员原班次成员组
                    if(!empty($newMember)){
                        foreach ($members as $member) {
                            $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$member])
                                ->where('month', $month)
                                ->where('id', '!=', $Schedule->id ?? 0)   // ✅ 排除自己
                                ->first();

                            if ($schedule) {
                                $membersArr  = explode(',', $schedule->member);
                                $membersDiff = array_diff($membersArr, [$member]);
                                $membersNew  = implode(',', $membersDiff);

                                if ($membersNew !== $schedule->member) {
                                    $schedule->update([
                                        'member'     => $membersNew === '' ? null : $membersNew,
                                        'updated_at' => now(),
                                    ]);
                                }
                            }
                        }
                    }


                }
                $this->addAttendance($members,$month);
                DB::commit();
                return jsonSuccessReturn([], '更新成功');
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
            }
        } else {
            return jsonErrorReturn('fail', '时间参数格式不正确！');
        }

    }


    /**
     * Notes:删除接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request)
    {
        DB::beginTransaction();
        try {
            $id = $request->input('id', '');

            if ($id) {
                $Schedule = Schedule::find($id);
                if (!$Schedule) {
                    return jsonErrorReturn('fail', '排班不存在！');
                }
                if (!empty($Schedule->member)) {
                    return jsonErrorReturn('fail', '您现在无法删除该排班：已有若干人员关联该排班,请先删除这些人员或迁移至其它排班！');
                }
                $info = [
                    'status' => 2,
                    'updated_at' => now(),
                ];
                if ($Schedule->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } else {
                return jsonErrorReturn('fail', '排班id不能为空！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    public function calendar(Request $request){
        $startDate = $request->input('startDate', '');
        $endDate = $request->input('endDate', '');

        if (!$startDate || !$endDate) {
            return jsonErrorReturn('fail', '日期不能为空！');
        } else {
            if ($startDate > $endDate) {
                return jsonErrorReturn('fail', '开始日期不能大于结束日期！');
            }
        }

        // 初始化日期范围
        $start = new DateTime($startDate);
        $end = new DateTime($endDate);
        $end->modify('+1 day'); // 包含结束日期
        $month = (int) $start->format('n');
        $dates = [];
        $scheduleInfo = Schedule::where(['month'=>$month,'status'=>1])->select(['id','name','work_days','member'])->get();

        // 循环遍历日期
        for ($date = $start; $date < $end; $date->modify('+1 day')) {
            $dayOfWeek = $date->format('N'); // 获取星期几（1-7）
            $count=0;
            $schedule = [];
            if(!$scheduleInfo->isEmpty()){
                foreach ($scheduleInfo as $val){
                    $workdays = explode(',', $val->work_days);
                    if(in_array($dayOfWeek,$workdays)){
                        if($val->member){
                            $members =  explode(',', $val->member);
                        }else{
                            $members = [];
                        }
                        //判断下ab班调岗
                        $todayTo = Oa::where([
                            'started_day' => $date->format('Y-m-d'),
                            'type'        => 23,
                            'status'      => 2,
                        ])->pluck('user_id')->toArray();

                        $toToday = Oa::where([
                            'end_day' => $date->format('Y-m-d'),
                            'type'    => 23,
                            'status'  => 2,
                        ])->pluck('user_id')->toArray();

                        $members = collect($members)
                            ->diff($todayTo)
                            ->merge($toToday)
                            ->unique()
                            ->values()
                            ->toArray();

                        $count += count($members);
                        $schedule[]=[
                            'id'=>$val->id,
                            'name'=>$val->name,
                            'schedule_count'=>count($members),
                            'members'=>AdminUser::whereIn('id',$members)->where('status',1)->pluck('username')->toArray()
                        ];
                    }
                }
            }
            $dates[] = [
                'date' => $date->format('Y-m-d'),
//                'dayOfWeek' => $dayOfWeek, // 1 = Monday, ..., 7 = Sunday
                'count'=>$count,
                'schedule'=>$schedule
            ];
        }

        return jsonSuccessReturn($dates);

    }


    /**
     * Notes:查看考勤范围接口
     * User: LJX
     * Date: 2024/1/9
     * Time: 17:09
     * @return \Illuminate\Http\JsonResponse
     */
    public function range()
    {
        $range = DB::table('schedule_config')->find(1);
        if ($range) {
            return jsonSuccessReturn($range);
        } else {
            return jsonErrorReturn('fail', '配置不存在！');
        }

    }

    /**
     * Notes:设置考勤范围接口
     * User: LJX
     * Date: 2024/1/9
     * Time: 17:09
     * @return \Illuminate\Http\JsonResponse
     */
    public function setRange(Request $request)
    {
        $validator = Validator::make($request->all(), [
//            'name' => 'required',
            'longitude' => 'required',
            'latitude' => 'required',
            'range' => 'required',
        ], [
//            'name.required' => '名称不能为空',
            'longitude.required' => '经度不能为空',
            'latitude.required' => '维度不能为空',
            'range.required' => '范围不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }


        $info = [
//            'name' => $request->input('name'),
            'longitude' => $request->input('longitude'),
            'latitude' => $request->input('latitude'),
            'range' => $request->input('range'),
            'updated_at' => now(),
        ];
        try {
            DB::beginTransaction();
            DB::table('schedule_config')->where('id', 1)->update($info);
            DB::commit();
            return jsonSuccessReturn([], '保存成功');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }

    }


    public function addAttendance($members,$month)
    {
        $dates = [];
        if ($month != Carbon::now()->month) {//如果不是本月的月份获取传入月份的日期数组
            $dates = [];
            $date = Carbon::createFromDate(Carbon::now()->year, $month, 1);
            while ($date->month == $month) {
                $dates[] = $date->copy();
                $date->addDay();
            }
            $start = Carbon::createFromDate(Carbon::now()->year, $month, 1)->startOfMonth();
            $end   = $start->copy()->endOfMonth();
            Attendance::whereIn('user_id', $members)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])->delete();
        }else{//根据传入的月份$month，获取今天之后本月的日期数组
            // 从明天开始，不包含今天
            $date = Carbon::now()->addDay()->startOfDay();
            $endOfMonth = Carbon::now()->copy()->endOfMonth();

            while ($date->lte($endOfMonth)) {
                $dates[] = $date->copy();
                $date->addDay();
            }

            // 只删除本月的未来日期（不含今天）
            if (!empty($dates)) {
                Attendance::whereIn('user_id', $members)->whereBetween('work_date', [
                    $dates[0]->toDateString(),
                    end($dates)->toDateString(),
                ])->delete();
            }
        }

        foreach ($dates as $v){
            $dayOfWeek = $v->dayOfWeek;
            if($dayOfWeek==0){
                $dayOfWeek=7;
            }
            $day = $v->toDateString();
            $data = [];
            if($members){
                foreach($members as $val){
                    $state=2;
                    $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$val])
                        ->where('month', $month)
                        ->first();
                    if($schedule){
                        if($schedule->work_days){
                            $workDays = explode(',',$schedule->work_days);
                            if(in_array($dayOfWeek,$workDays)){
                                $state=1;
                            }
                        }
                    }

                    if($state == 1){
                        $exists = Oa::where([
                            'user_id'  => $val,
                            'type'     => 23,
                            'status'   => 2,
                            'started_day'  => $day,
                        ])->exists();

                        $state = $exists ? 2 : $state;
                    }else{
                        $exists = Oa::where([
                            'user_id'  => $val,
                            'type'     => 23,
                            'status'   => 2,
                            'end_day'  => $day,
                        ])->exists();

                        $state = $exists ? 1 : $state;
                    }

                    //判断下考勤表oas是否有今天请假加班的记录，然后赋值给请假时间字段leave_hours_edit 和 加班时间字段extra_hours_edit

                    $leaveHours = $this->getDayLeaveHours($val, $day);
                    $extraHours = $this->getDayExtraHours($val, $day);

                    $data[]=[
                        'user_id'=>$val,
                        'work_date'=>$day,
                        'dayType'=>$state,
                        'created_at'=>now(),
                        'updated_at'=>now(),
                        'leave_hours'=>$leaveHours,
                        'leave_hours_edit'=>$leaveHours,
                        'extra_hours'=>$extraHours,
                        'extra_hours_edit'=>$extraHours,
                    ];
                }
            }

            Attendance::insert($data);
        }
        return true;
    }


    /**
     * 获取某用户某天的请假时长（小时）
     *
     * @param int    $userId 用户ID
     * @param string $day    日期，如 "2026-09-22"
     * @return float
     */
    public function getDayLeaveHours($userId, $day)
    {
        $targetDay = Carbon::parse($day)->toDateString();

        // 查询：已通过 + 请假类型 + 日期区间覆盖目标日
        $oas = Oa::where('user_id', $userId)
            ->where('status', 2)                                     // 已通过
            ->whereIn('type', [3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 24, 25, 26])
            ->where('started_day', '<=', $targetDay)
            ->where('end_day', '>=', $targetDay)
            ->get();

        $leaveHours = 0;

        foreach ($oas as $oa) {
            $leaveHours += $this->calcLeaveHoursInDay($oa, $targetDay);
        }

        return round($leaveHours, 1);
    }

    /**
     * 计算单条请假记录在指定日期上的时长（小时）
     */
    protected function calcLeaveHoursInDay($oa, $targetDay)
    {
        // 当天起始偏移：起始日看 apm1，其他日从上午开始（0）
        $startOffset = ($targetDay == $oa->started_day)
            ? ($oa->apm1 == 1 ? 0 : 1)
            : 0;

        // 当天结束偏移：结束日看 apm2，其他日到下午末（2）
        $endOffset = ($targetDay == $oa->end_day)
            ? ($oa->apm2 == 1 ? 1 : 2)
            : 2;

        return max(0, ($endOffset - $startOffset) * 3.5);
    }


    /**
     * 获取某用户某天的加班时长（小时）
     *
     * @param int    $userId 用户ID
     * @param string $day    日期，如 "2026-09-22"
     * @return float
     */
    public function getDayExtraHours($userId, $day)
    {
        $targetDay = Carbon::parse($day)->toDateString();

        $extraHours = Oa::where('user_id', $userId)
            ->where('status', 2)              // 已通过
            ->where('type', 2)                // 加班
            ->where('started_day', $targetDay)
            ->sum('duration');                // 累加时长

        return round((float) $extraHours, 1);
    }


}
