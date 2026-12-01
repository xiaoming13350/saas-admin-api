<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Schedule;
use Illuminate\Http\Request;
use App\Services\ClockService;
use Carbon\Carbon;

class ClockController extends Controller
{
    /**
     * @var \App\Services\ClockService
     */
    protected $clockService;

    /**
     * @param \App\Services\ClockService $clockService
     */
    public function __construct(ClockService $clockService)
    {
        $this->clockService = $clockService;
    }

    /**
     * Notes:考勤统计接口
     * User: LJX
     * Date: 2024/1/23
     * Time: 15:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $startDate = $request->input('startDate', '');
        $endDate = $request->input('endDate', '');
        if (!$startDate || !$endDate) {
            return jsonErrorReturn('fail', '日期不能为空！');
        } else {
            if ($startDate > $endDate) {
                return jsonErrorReturn('fail', '开始日期不能大于结束日期！');
            }
        }
        $admin = auth('api')->user();

        $data = $this->clockService->list($startDate,$endDate,$admin->id);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:当月考勤接口
     * User: LJX
     * Date: 2024/1/23
     * Time: 15:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function month(Request $request)
    {
        $month = $request->input('month', '');
        if (!$month) {
            return jsonErrorReturn('fail', '月份不能为空！');
        }

        $admin = auth('api')->user();
        $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$admin->id])
            ->where('month', Carbon::now()->month)
            ->first();

        if (!$schedule) {
            return jsonErrorReturn('fail', '请先添加考勤排班！');
        }

        $scheduleId = $schedule->id;
        $data = $this->clockService->month($month,$admin->id,$scheduleId);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:打卡信息接口
     * User: LJX
     * Date: 2024/2/21
     * Time: 16:28
     * @return \Illuminate\Http\JsonResponse
     */
    public function clockInfo()
    {
        $admin = auth('api')->user();
        $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$admin->id])
            ->where('month', Carbon::now()->month)
            ->first();

        if (!$schedule) {
            return jsonErrorReturn('fail', '请先添加考勤排班！');
        }
        $data = $this->clockService->clockInfo($admin->id,$schedule->id);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:打卡接口
     * User: LJX
     * Date: 2024/1/18
     * Time: 15:27
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function clockIn(Request $request)
    {
//        $lon1 = $request->input('longitude', ''); // 位置经度
//        $lat1= $request->input('latitude', ''); // 位置纬度
//        $clock= $request->input('clock', ''); // 打卡时间
//        if(!$lon1){
//            return jsonErrorReturn('fail','经度不能为空');
//        }
//        if(!$lat1){
//            return jsonErrorReturn('fail','纬度不能为空');
//        }
//        if(!$clock){
//            return jsonErrorReturn('fail','打卡时间不能为空');
//        }
//        $config = DB::table('schedule_config')->where('id',1)->first();
//        $distance = check_range($lat1,$lon1,$config->latitude,$config->longitude);
//        if($distance>$config->range){
//            return jsonErrorReturn('fail','不在打卡范围！');
//        }
        return jsonSuccessReturn([], '请通过考勤机打卡！');
        $clock = date('H:i:s');

        $admin = auth('api')->user();
        $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$admin->id])
            ->where('month', Carbon::now()->month)
            ->first();

        if (!$schedule) {
            return jsonErrorReturn('fail', '请先添加考勤排班！');
        }

        $scheduleId = $schedule->id;
        $schedule = Schedule::find($scheduleId);
        $attendance = Attendance::where(['user_id' => $admin->id, 'work_date' => date('Y-m-d')])->first();
        if ($attendance) {
            $this->clockService->clockIn($attendance,$schedule,$clock);
            return jsonSuccessReturn([], '打卡成功！');
        } else {
            return jsonSuccessReturn([], '系统异常，请稍后重试！');
        }

    }

}
