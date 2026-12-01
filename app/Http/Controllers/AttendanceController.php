<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\DepartmentType;
use App\Models\Schedule;
use Illuminate\Http\Request;
use App\Models\AdminUser;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Services\AttendanceService;


class AttendanceController extends Controller
{

    protected $attendanceService;

    public function __construct(AttendanceService $attendanceService)
    {
        $this->attendanceService = $attendanceService;
    }

    /**
     * Notes:
     * User: LJX
     * Date: 2024/1/24
     * Time: 9:56
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function info(Request $request)
    {
        $attendance = Attendance::where('work_date',date('Y-m-d'))->whereNotNull('clock_in')->count();//今日出勤人数
        $attendanceAll = Attendance::where('work_date',date('Y-m-d'))->count();//今日应出勤人数
        $leave = Attendance::where('work_date',date('Y-m-d'))->whereNot('leave_hours_edit',0)->count();//今日请假人数
        $late = Attendance::where('work_date',date('Y-m-d'))->whereNot('late_minutes_edit',0)->count();//今日迟到人数
        $early = Attendance::where('work_date',date('Y-m-d'))->whereNot('off_minutes_edit',0)->count();//今日早退人数
        $data = [
            'attendance' => $attendance,
            'attendanceAll' => $attendanceAll,
            'leave' =>$leave,
            'late_early' =>$late+$early
        ];

        return jsonSuccessReturn($data);
    }


    /**
     * Notes: 考勤表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 50);
        $username = $request->input('username', '');
        $departments = $request->input('departments', '');
        $startDate = $request->input('startDate', '');
        $endDate = $request->input('endDate', '');
        $state = $request->input('state', '');

        $query = AdminUser::query();
        if ($username) {
            $userArr = AdminUser::where('username', 'like', "%{$username}%")->pluck('id')->toArray();
            $query->whereIn('id', $userArr);
        }

        if($departments){
            $query->whereIn('department_id', $departments);
        }

        if(!$startDate || !$endDate){
            // 获取本月第一天的日期
            $startDate = Carbon::now()->firstOfMonth()->toDateString();
            $endDate = date('Y-m-d');
        }else{
            if($startDate > $endDate){
                return jsonErrorReturn('fail', '开始日期不能大于结束日期！');
            }
        }

        $start = Carbon::parse($startDate)->startOfMonth();
        $end   = Carbon::parse($endDate)->startOfMonth();

        $months = [];
        while ($start <= $end) {
            $months[] = (int) $start->format('n'); // 'n' → 1~12，转为整数
            $start->addMonth();
        }
        $schedules = Schedule::whereIn('month', $months)->get();

        $userIds = $schedules->pluck('member')
            ->flatMap(fn ($item) => explode(',', (string) $item)) // 拆分逗号字符串
            ->map(fn ($id) => trim($id))                           // 去除可能的空格
            ->filter(fn ($id) => $id !== '')                       // 过滤空值
            ->unique()
            ->values()
            ->toArray();

        $info = [];
        $userArr = $query->whereIn('id', $userIds)->where('status',1)->select(['id','username','department_id','schedule_id'])->get();
        if(!$userArr->isEmpty()){
            foreach ($userArr as $val){
                $department = Department::find($val->department_id);//部门名称
                if($department){
                    $departmentName = $department->name;
                    $departmentTypeName = DepartmentType::where('id',$department->type)->value('name');
                }else{
                    $departmentName='';
                    $departmentTypeName='';
                }
                $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$val->id])
                    ->where('month', Carbon::now()->month)
                    ->first();

                if (!$schedule) {
                    $schedule = '';
                } else {
                    $schedule = $schedule->name;
                }

                $realWorkDay = Attendance::where('user_id',$val->id)->whereNot('work_hours_edit',0)->whereBetween('work_date',[$startDate,$endDate])->count();//出勤天数
                $workDays = Attendance::where(['user_id'=>$val->id,'dayType'=>1])->whereBetween('work_date',[$startDate,$endDate])->count();//应出勤天数
                $leaveHours = Attendance::where('user_id',$val->id)->whereBetween('work_date',[$startDate,$endDate])->sum('leave_hours_edit');//请假时间
                $extraHours = Attendance::where('user_id',$val->id)->whereBetween('work_date',[$startDate,$endDate])->sum('extra_hours_edit');//加班时间
                $lateMinutes = Attendance::where('user_id',$val->id)->whereBetween('work_date',[$startDate,$endDate])->sum('late_minutes_edit');//迟到时间
                $offMinutes = Attendance::where('user_id',$val->id)->whereBetween('work_date',[$startDate,$endDate])->sum('off_minutes_edit');//早退时间
                $info[]=[
                    'username'=>$val->username,
                    'user_id'=>$val->id,
                    'department'=>$departmentName,
                    'department_type'=>$departmentTypeName,
                    'schedule'=>$schedule??'',
                    'work_days'=>$workDays,
                    'real_work_days'=>$realWorkDay,
                    'leave_hours'=>floatval($leaveHours),
                    'extra_hours'=>floatval($extraHours),
                    'late_minutes'=>intval($lateMinutes),
                    'off_minutes'=>intval($offMinutes),
                ];
            }
            $info = collect($info);
            if (!empty($state)) {
                $info = $info->filter(function ($item) use ($state) {
                    if($state==1){
                        return $item['leave_hours'] == 0 && $item['late_minutes'] == 0 && $item['off_minutes'] == 0;
                    }else if($state==2){
                        return  $item['leave_hours'] > 0;
                    }else if($state==3){
                        return  $item['extra_hours'] > 0;
                    }else if($state==4){
                        return  $item['late_minutes'] > 0;
                    }else if($state==5){
                        return  $item['off_minutes'] > 0;
                    }
                    return $item;
                });
            }
            $info = $info->map(function ($item, $key) {
                $item['id'] = $key + 1;
                return $item;
            });
            $total = $info->count();
            $list = $info->forPage($page, $limit);
            $list = $list->toArray();
            $data = [
                'list'=>$list,
                'total'=>$total,
                'page' => intval($page),
                'limit' => intval($limit)
            ];
        }else{
            $data=[];
        }
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:个人考勤统计接口
     * User: LJX
     * Date: 2024/1/23
     * Time: 15:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function person(Request $request)
    {
        $startDate = $request->input('startDate', '');
        $endDate = $request->input('endDate', '');
        $user_id = $request->input('user_id', '');
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 50);
        if(!$user_id){
            return jsonErrorReturn('fail', 'user_id不能为空！');
        }

        if(!$startDate || !$endDate){
            return jsonErrorReturn('fail', '日期不能为空！');
        }else{
            if($startDate > $endDate){
                return jsonErrorReturn('fail', '开始日期不能大于结束日期！');
            }
        }

        $admin =AdminUser::find($user_id);
        if(!$admin){
            return jsonErrorReturn('fail', '用户不存在！');
        }
        $query = Attendance::where('user_id',$user_id)->whereBetween('work_date',[$startDate,$endDate])->orderBy('work_date','desc');
        $total = $query->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $listNew=[];
        $list = $query->get();
        if ($total>0) {
            foreach ($list as &$val) {
                $listNew[]=[
                    'id' => $val->id,
                    'work_date' => $val->work_date,
                    'clock_in' => $val->clock_in ?? '',
                    'clock_off' => $val->clock_off ?? '',
                    'work_hours' => floatval($val->work_hours_edit),
                    'leave_hours' => floatval($val->leave_hours_edit),
                    'extra_hours' => floatval($val->extra_hours_edit),
                    'late_minutes' => intval($val->late_minutes_edit),
                    'off_minutes' => intval($val->off_minutes_edit),
                    'dayType' => $val->dayType,
                ];
            }
        }
        $data = [
            'list'=>$listNew,
            'total'=>$total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:个人考勤修改接口
     * User: LJX
     * Date: 2024/1/23
     * Time: 15:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function personUpdate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:admin_users,id',
            'work_date' => 'required',
        ], [
            'user_id.required' => '用户id不能为空',
            'work_date.required' => '工作日期不能为空',
            'user_id.exists' => '用户不存在',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $user_id = $request->input('user_id');
        $work_date = $request->input('work_date');
        $info = [
            'updated_at' => now(),
        ];

        // 添加其他字段仅当输入存在时
        if ($request->filled('work_hours')) {
            $info['work_hours_edit'] = $request->input('work_hours');
        }

        if ($request->filled('leave_hours')) {
            $info['leave_hours_edit'] = $request->input('leave_hours');
        }

        if ($request->filled('extra_hours')) {
            $info['extra_hours_edit'] = $request->input('extra_hours');
            $extra_hours_edit = Attendance::where(['user_id'=>$user_id,'work_date'=>$work_date])->value('extra_hours_edit');
            $rest_time = AdminUser::where('id',$user_id)->value('rest_time');
            $diff = $info['extra_hours_edit'] - $extra_hours_edit;
            $new_rest = $rest_time + $diff;
        }

        if ($request->filled('late_minutes')) {
            $info['late_minutes_edit'] = $request->input('late_minutes');
        }

        if ($request->filled('off_minutes')) {
            $info['off_minutes_edit'] = $request->input('off_minutes');
        }

        try {
            DB::beginTransaction();
            $bool = Attendance::where(['user_id'=>$user_id,'work_date'=>$work_date])->update($info);
            if ($bool) {
                AdminUser::where('id',$user_id)->update(['rest_time'=>$new_rest,'updated_at'=>now()]);
                DB::commit();
                return jsonSuccessReturn([], '编辑成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '编辑失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
        }

    }

}
