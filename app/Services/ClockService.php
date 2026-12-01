<?php
namespace App\Services;

use App\Models\Attendance;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ClockService
{

    /**
     * Notes:打卡信息
     * User: LJX
     * Date: 2024/2/21
     * Time: 16:30
     * @param $userId
     * @param $scheduleId
     * @return array
     */
    public function clockInfo($userId,$scheduleId)
    {
        $schedule = Schedule::find($scheduleId);
        if ($schedule) {
            $start_at = $schedule->start_at1;
            if ($schedule->end_at2) {
                $end_at = $schedule->end_at2;
            } else {
                $end_at = $schedule->end_at1;
            }
        } else {
            $start_at = '暂无排班';
            $end_at = '暂无排班';
        }
        $data = [];
        $attendance = Attendance::where(['user_id' => $userId, 'work_date' => date('Y-m-d')])->first();
        if ($attendance) {
            $config = DB::table('schedule_config')->where('id', 1)->select(['name', 'longitude', 'latitude', 'range'])->first();
            $data = [
                'start_at' => $start_at,
                'end_at' => $end_at,
                'clock_in' => $attendance->clock_in ?? '',
                'clock_off' => $attendance->clock_off ?? '',
                'late_time' => $attendance->late_minutes_edit,
                'off_time' => $attendance->off_minutes_edit,
                'clock' => $config,
            ];
        }
        return $data;
    }
    /**
     * Notes:打卡
     * User: LJX
     * Date: 2024/2/21
     * Time: 16:26
     * @param $attendance
     * @param $schedule
     * @param $clock
     * @return true
     */
    public function clockIn($attendance, $schedule, $clock)
    {
        if (!$attendance->clock_in) {//上班打卡
            if ($schedule) {//无排班情况
                //计算是否迟到
                if ($schedule->end_at2) { // 两个班次
                    if ($clock >= $schedule->end_at2) {
                        $late = time_diff($schedule->start_at1, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);
                    } elseif ($clock < $schedule->end_at2 && $clock > $schedule->start_at2) {
                        $late = time_diff($schedule->start_at1, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $clock, 2);
                    } elseif ($clock >= $schedule->end_at1 && $clock < $schedule->start_at2) {
                        $late = time_diff($schedule->start_at1, $schedule->end_at1, 2);
                    } elseif ($clock < $schedule->end_at1 && $clock > $schedule->start_at1) {
                        $late = time_diff($schedule->start_at1, $clock, 2);
                    } else {
                        $late = 0;
                    }

                } else { // 一个班次
                    if ($clock >= $schedule->end_at1) {
                        $late = time_diff($schedule->start_at1, $schedule->end_at1, 2);
                    } elseif ($clock < $schedule->end_at1 && $clock > $schedule->start_at1) {
                        $late = time_diff($schedule->start_at1, $clock, 2);
                    } else {
                        $late = 0;
                    }
                }
                $attendance->update(['clock_in' => $clock, 'late_minutes' => $late, 'late_minutes_edit' => $late, 'updated_at' => now()]);
            }
        } else {//下班打卡
            if ($schedule) {
                if ($schedule->end_at2) { // 两个班次
                    $workHours = time_diff($schedule->start_at1, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);//应出勤时间
                } else {
                    $workHours = time_diff($schedule->start_at1, $schedule->end_at1, 2);//应出勤时间

                }
                //判断是否已经打卡
                if ($attendance->clock_off) {
                    if ($attendance->off_minutes > 0) {
                        //计算是否早退
                        if ($schedule->end_at2) { // 两个班次
                            if ($clock <= $schedule->start_at1) {
                                $leave = time_diff($schedule->start_at1, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);
                            } elseif ($clock < $schedule->end_at1 && $clock > $schedule->start_at1) {
                                $leave = time_diff($clock, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);
                            } elseif ($clock >= $schedule->end_at1 && $clock <= $schedule->start_at2) {
                                $leave = time_diff($schedule->start_at2, $schedule->end_at2, 2);
                            } elseif ($clock < $schedule->end_at2 && $clock > $schedule->start_at2) {
                                $leave = time_diff($clock, $schedule->end_at2, 2);
                            } else {
                                $leave = 0;
                            }
                        } else { // 一个班次
                            if ($clock <= $schedule->start_at1) {
                                $leave = time_diff($schedule->start_at1, $schedule->end_at1, 2);
                            } elseif ($clock < $schedule->end_at1 && $clock > $schedule->start_at1) {
                                $leave = time_diff($clock, $schedule->end_at1, 2);
                            } else {
                                $leave = 0;
                            }
                        }
                    } else {
                        $leave = 0;
                    }
                } else {
                    //计算是否早退
                    if ($schedule->end_at2) { // 两个班次
                        if ($clock <= $schedule->start_at1) {
                            $leave = time_diff($schedule->start_at1, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);
                        } elseif ($clock < $schedule->end_at1 && $clock > $schedule->start_at1) {
                            $leave = time_diff($clock, $schedule->end_at1, 2) + time_diff($schedule->start_at2, $schedule->end_at2, 2);
                        } elseif ($clock >= $schedule->end_at1 && $clock <= $schedule->start_at2) {
                            $leave = time_diff($schedule->start_at2, $schedule->end_at2, 2);
                        } elseif ($clock < $schedule->end_at2 && $clock > $schedule->start_at2) {
                            $leave = time_diff($clock, $schedule->end_at2, 2);
                        } else {
                            $leave = 0;
                        }

                    } else { // 一个班次
                        if ($clock <= $schedule->start_at1) {
                            $leave = time_diff($schedule->start_at1, $schedule->end_at1, 2);
                        } elseif ($clock < $schedule->end_at1 && $clock > $schedule->start_at1) {
                            $leave = time_diff($clock, $schedule->end_at1, 2);
                        } else {
                            $leave = 0;
                        }
                    }
                }

                $realHours = $workHours-$leave-$attendance->leave_hours_edit*60-$attendance->late_minutes_edit;
                $realHours = round($realHours / 60, 2);
                $attendance->update(['clock_off' => $clock, 'work_hours' => $realHours, 'work_hours_edit' => $realHours,'off_minutes' => $leave, 'off_minutes_edit' => $leave, 'updated_at' => now()]);
            }
        }
        return true;
    }


    /**
     * Notes:考勤统计列表
     * User: LJX
     * Date: 2024/2/23
     * Time: 16:00
     * @param $startDate
     * @param $endDate
     * @param $userId
     * @return array
     */
    public function list($startDate,$endDate,$userId)
    {
        $data = [];
        $list = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->orderBy('id', 'asc')->get();
        if (!$list->isEmpty()) {
            foreach ($list as $val) {
                if($val->leave_hours_edit > 0 || $val->extra_hours_edit>0){
                    $status = 3;
                }else{
                    if($val->off_minutes_edit>0 || $val->late_minutes_edit>0 ||!$val->clock_in ||!$val->clock_off){
                        $status = 2;
                    }else{
                        if($val->work_date > date('Y-m-d')){
                            if($val->dayType==1){
                                $status = 4;
                            }else{
                                $status = 5;
                            }
                        }else{
                            $status = 1;

                        }
                    }
                }
                $data[] = [
                    'work_date' => $val->work_date,
                    'clock_in' => $val->clock_in ?? '',
                    'clock_off' => $val->clock_off ?? '',
                    'work_hours' => $val->work_hours_edit,
                    'leave_hours' => $val->leave_hours_edit,
                    'extra_hours' => $val->extra_hours_edit,
                    'late_minutes' => $val->late_minutes_edit,
                    'off_minutes' => $val->off_minutes_edit,
                    'dayType' => $val->dayType,
                    'status' => $status,
                ];
            }
        }
        return $data;
    }

    /**
     * Notes:当月考勤
     * User: LJX
     * Date: 2024/2/23
     * Time: 16:01
     * @param $month
     * @param $userId
     * @return array
     */
    public function month($month,$userId,$schedule_id)
    {
        $carbonDate = Carbon::createFromFormat('Y-m', $month);

        $startDate = $carbonDate->startOfMonth()->toDateString();
        $endDate = $carbonDate->endOfMonth()->toDateString();

        $workHours = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->sum('work_hours_edit');//出勤时间
        $realWorkDay = Attendance::where('user_id', $userId)->whereNot('work_hours_edit', 0)->whereBetween('work_date', [$startDate, $endDate])->count();//出勤天数
        $workDays = Attendance::where(['user_id' => $userId, 'dayType' => 2])->whereBetween('work_date', [$startDate, $endDate])->count();//应出勤天数
        $leaveHours = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->sum('leave_hours_edit');//请假时间
        $extraHours = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->sum('extra_hours_edit');//加班时间
        $lateMinutes = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->sum('late_minutes_edit');//迟到时间
        $offMinutes = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->sum('off_minutes_edit');//早退时间

        if($carbonDate->isCurrentMonth()){
            $current_time = Carbon::now();
            $yesterday = Carbon::yesterday();
            $schedule = Schedule::find($schedule_id);
            if($schedule){
                if($current_time->toTimeString()>$schedule->start_at1){
                    $startClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->whereNull('clock_in')->count();//上班未打卡次数
                }else{
                    $startClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $yesterday->toDateString()])->whereNull('clock_in')->count();//上班未打卡次数
                }
                if($current_time->toTimeString()>$schedule->end_at2){
                    $endClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->whereNull('clock_off')->count();//下班未打卡次数
                }else{
                    $endClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $yesterday->toDateString()])->whereNull('clock_off')->count();//下班未打卡次数
                }
            }else{
                $startClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->whereNull('clock_in')->count();//上班未打卡次数
                $endClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->whereNull('clock_off')->count();//下班未打卡次数
            }
        }else{
            $startClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->whereNull('clock_in')->count();//上班未打卡次数
            $endClock = Attendance::where('user_id', $userId)->whereBetween('work_date', [$startDate, $endDate])->whereNull('clock_off')->count();//下班未打卡次数
        }

        $noClock = $startClock + $endClock;//未打卡次数
        $reClock = 0;//补卡次数
        $data = [
            'workHours' => $workHours,
            'realWorkDay' => $realWorkDay,
            'workDays' => $workDays,
            'leave_hours' => $leaveHours,
            'extra_hours' => $extraHours,
            'late_minutes' => $lateMinutes,
            'off_minutes' => $offMinutes,
            'no_clock' => $noClock,
            're_clock' => $reClock,
        ];
        return $data;
    }
}
