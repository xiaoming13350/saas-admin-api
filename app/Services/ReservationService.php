<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\ApprovalDetail;
use App\Models\CompleteOrder;
use App\Models\Reservation;
use App\Models\Place;
use App\Models\Approval;
use App\Models\Department;
use App\Models\ReservationConfig;
use App\Models\WorkOrder;
use Carbon\Carbon;

class ReservationService
{
    /**
     * Notes:待审批OAid
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:43
     * @param $userId
     * @return array[]
     */
    public function pending($userId)
    {
        $Ids = WorkOrder::where(['table_name' => 'reservation', 'status' => 1])->whereRaw("FIND_IN_SET('" . $userId . "', user_id)")->pluck('real_id')->toArray();;
        $data = [
            'Ids' => $Ids
        ];
        return $data;
    }


    /**
     * Notes:场地列表
     * User: LJX
     * Date: 2024/10/22
     * Time: 17:14
     * @param $param
     * @return \Illuminate\Http\JsonResponse|mixed[]
     */
    public function getPlace($type)
    {
        $query = Place::query();
        $list = $query->where(['type' => $type, 'inner_reservation'=>1,'status' => 1])
            ->select(['id', 'name', 'floor', 'area', 'max_people'])
            ->get()
            ->toArray();
        if ($list) {
            foreach ($list as &$item) {
                $item['floor_name'] = config('sass.floor')[$item['floor']]['value'];
                $todayReservation = Reservation::where('pre_date',date('Y-m-d'))
                    ->where('place_id', $item['id'])
                    ->where('started_at', '<=', date('H:i:s'))
                    ->where('end_at', '>=', date('H:i:s'))
                    ->where('status',2)
                    ->first();
                if($todayReservation){
                    $item['status'] = 2;
                    $item['started_at'] = \Carbon\Carbon::parse($todayReservation->started_at)->format('H:i');
                    $item['end_at']     = \Carbon\Carbon::parse($todayReservation->end_at)->format('H:i');
                }else{
                    $item['status'] = 1;
                    $item['started_at'] = '';
                    $item['end_at'] = '';
                }
                unset($item['floor']);
            }
        }

        return $list;
    }

    /**
     * Notes:场地详情
     * User: LJX
     * Date: 2024/10/22
     * Time: 17:31
     * @param $id
     * @return array|\Illuminate\Http\JsonResponse
     */
    public function placeInfo($id)
    {
        $Place = Place::find($id);
        $data = [];
        if ($Place) {
            $weekDays = ['一', '二', '三', '四', '五', '六', '日'];
            $today = Carbon::createFromFormat('Y-m-d', date('Y-m-d'));
//            if($Place->inner_reservation_days>0){
                $preWeekDays = explode(',',$Place->inner_open_days);//开放日数组
                for ($i = 0; $i <= $Place->inner_reservation_days; $i++) {
                    $data[] = [
                        'dateTmp' => $today->copy()->addDays($i)->format('Y-m-d'),
                        'date' => $today->copy()->addDays($i)->format('m-d'),
                        'day' => '周' .$weekDays[$today->copy()->addDays($i)->format('N')-1],
                        'state'=>in_array($today->copy()->addDays($i)->format('N'),$preWeekDays)?1:2
                    ];
                }
                foreach ($data as &$item) {
                    if($item['state']==1){
                        $timeIds = [];//已被预约的时段id数组
                        $timePre = Reservation::where(['place_id'=>$id,'pre_date'=>$item['dateTmp']])->whereIn('status',[1,2])->get();
                        if(!$timePre->isEmpty()){
                            foreach ($timePre as $val){
                                $preTimes = explode(',',$val->time_ids);
                                $timeIds =array_merge($timeIds, $preTimes);
                            }
                            $timeIds = array_unique($timeIds);
                        }
                        $timeArr = ReservationConfig::select(['id','type','start_at','end_at'])->get()->toArray();
                        foreach ($timeArr as &$v){
                            $v['status'] = in_array($v['id'],$timeIds)?2:1;
                        }
                    }else{
                        $timeArr = [];
                    }
                    $item['day_info'] = $timeArr;
                    unset($item['dateTmp']);
                }

//            }else{
//                return jsonErrorReturn('fail', '场地预约参数错误！');
//            }


        }

        return $data;
    }


    /**
     * Notes:会议室会议列表
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:07
     * @param $param
     * @param $id
     * @return array
     */
    public function getMeetList($id)
    {
        $nowMeeting = Reservation::where(['place_id'=> $id,'status'=>2])
            ->where('pre_date',Carbon::today())
            ->whereTime('started_at', '<=', now())
            ->whereTime('end_at', '>=', now())->first();
        $nowMeet = [];
        $nextMeet = [];
        $list = [];
        $nextTimeAt = now()->format('H:i:s');
        if($nowMeeting){
            $nowMeet=[
                'theme' => $nowMeeting['theme'],
                'time_term' => $nowMeeting['started_at']->format('H:i').'-'. $nowMeeting['end_at']->format('H:i'),
                'applicant_name'=>AdminUser::where('id',$nowMeeting['applicant'])->value('username')
            ];
            $nextTimeAt = $nowMeeting['end_at'];
        }
        $nextMeeting = Reservation::where(['place_id'=> $id,'status'=>2])
            ->where('pre_date',Carbon::today())
            ->whereTime('started_at', '>=', $nextTimeAt)
            ->orderBy('started_at', 'asc')
            ->first();
        if($nextMeeting){
            $nextMeet=[
                'theme' => $nextMeeting['theme'],
                'time_term' => $nextMeeting['started_at']->format('H:i').'-'. $nextMeeting['end_at']->format('H:i'),
                'applicant_name'=>AdminUser::where('id',$nextMeeting['applicant'])->value('username')
            ];
            $list = Reservation::where(['place_id'=> $id,'status'=>2])
                ->where('pre_date',Carbon::today())
                ->whereTime('started_at', '>=', $nextMeeting['end_at'])
                ->orderBy('started_at', 'asc')
                ->select([ 'started_at', 'end_at', 'applicant', 'theme'])
                ->get()
                ->toArray();
            if($list){
                foreach ($list as &$val){
                    $val['applicant_name']=AdminUser::where('id',$val['applicant'])->value('username');
                }
            }
        }

        return ['list'=>$list,'now_meeting'=>$nowMeet,'next_meeting'=>$nextMeet];
    }

    /**
     * Notes:我发起的审批列表
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:07
     * @param $param
     * @param $id
     * @return array
     */
    public function getMyList($id)
    {
        $query = Reservation::query();

        $total = $query->where('applicant', $id)->count();
        $list = $query->where('applicant', $id)->orderBy('created_at', 'desc')->select(['id', 'place_id', 'pre_date', 'started_at', 'end_at', 'theme', 'created_at', 'status'])->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                $place = Place::find($item['place_id']);
                $item['place_name'] = $place['name'];
                unset($item['place_id']);
            }
        }
        return $list;
    }

    /**
     * Notes:oa详情
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:11
     * @param $id
     * @return mixed
     */
    public function info($id)
    {
        $data = [];
        $Reservation = Reservation::find($id);
        if ($Reservation) {
            $data['id'] = $Reservation->id;
            $place = Place::find($Reservation->place_id);
            $data['place_name'] = $place->name;
            $data['floor_name'] = config('sass.floor')[$place['floor']]['value'];
            $data['area'] =  $place->area;
            $data['max_people'] =  $place->max_people;
            $data['applicant_name'] = AdminUser::where('id', $Reservation->applicant)->value('username');
            $data['applicant_mobile'] = AdminUser::where('id', $Reservation->applicant)->value('mobile');
            $data['pre_date'] = $Reservation->pre_date;
            $data['started_at'] = $Reservation->started_at->format('H:i');
            $data['end_at'] = $Reservation->end_at->format('H:i');
            $data['host_name'] = AdminUser::where('id', $Reservation->host_id)->value('username');
            $participant_name = AdminUser::whereIn('id', explode(',',$Reservation->participant))->pluck('username')->toArray();
            $data['participant_name'] = implode(',',$participant_name);
            $data['theme'] = $Reservation->theme;
            $data['content'] = $Reservation->content;
            $data['status'] = $Reservation->status;

            $flowArr = [];
            $flow = CompleteOrder::where(['real_id' => $id, 'step' => 1,'table_name' => 'reservation'])->select(['user_id', 'updated_at', 'status'])->get();
            if (!$flow->isEmpty()) {
                foreach ($flow as $v) {
                    $approver = AdminUser::where('id', $v['user_id'])->value('username');
                    if ($v['status'] == 2) {
                        $state = $approver ? '通过' : '自动通过';
                        $status = $approver ? 2 : 4;
                        $approver = $approver ? $approver : '系统自动审批';
                    } else {
                        $state = '未通过';
                        $status = 3;
                    }

                    $flowArr[] = [
                        'approver' => $approver ?? '',
                        'approver_at' => $v['updated_at'],
                        'status' => $state,
                        'state' => $status,
                        'refuse' => $v['status'] == 2 ? '' : $Reservation['refuse'],
                    ];
                }
            }
            if($Reservation->status==1){
                $incomplete = [];
                $approvers = json_decode($Reservation['approver'], true);
                if($approvers){
                    foreach ($approvers as $key=>$val){
                        if($key+1>=$Reservation['step']){
                            $appoversInfo = explode('-', $val);
                            $approverId = explode(',',$appoversInfo[0]);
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
            $data['flow'] = $flowArr;
        }
        return $data;

    }

    /**
     * Notes:内部预约详情（后台）
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:11
     * @param $id
     * @return mixed
     */
    public function show($id)
    {
        $Reservation = Reservation::find($id);
        if ($Reservation) {
            $applicant = AdminUser::find($Reservation['applicant']);
            $Reservation['applicant_name'] = $applicant ? $applicant['username'] : '';
            $Reservation['applicant_mobile'] = $applicant ? $applicant['mobile'] : '';
            $startM = date('H:i', strtotime($Reservation['started_at']));
            $endM = date('H:i', strtotime($Reservation['end_at']));
            $Reservation['time_range'] = $Reservation['pre_date'] . ' ' . $startM . '-' . $endM;
            $Reservation['host_name'] = AdminUser::where('id', $Reservation['host_id'])->value('username');
            $userIds = explode(',', $Reservation['participant']);
            $usernameArr = AdminUser::whereIn('id', $userIds)->pluck('username')->toArray();
            $Reservation['participant_name'] = !empty($usernameArr)? implode('、',$usernameArr):'';
            $place = Place::find($Reservation['place_id']);
            $Reservation['place_name'] = $place['name'];
            $Reservation['floor_name'] = config('sass.floor')[$place['floor']];
            $flowArr = [];
            $flow = CompleteOrder::where(['real_id' => $id, 'table_name' => 'reservation'])->select(['user_id', 'updated_at', 'status'])->get();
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
                        'refuse' => $v['status'] == 2 ? '' : $Reservation['refuse'],
                    ];
                }
            }
            $Reservation['flow'] = $flowArr;
        }
        return $Reservation;

    }


    /**获取后台审批列表
     * Notes:
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:19
     * @param $param
     * @return array
     */
    public function getList($param)
    {
        $query = Reservation::query();
        if ($param['name']) {
            $userId = AdminUser::where('username', 'like', "%{$param['name']}%")->pluck('id');
            if ($userId) {
                $query->whereIn('applicant', $userId);
            } else {
                $userId = AdminUser::where(['mobile' => $param['name']])->pluck('id');
                if ($userId) {
                    $query->whereIn('applicant', $userId);
                }
            }
        }
        if (!empty($param['place_id'])) {
            $query->where('place_id', $param['place_id']);
        }
        if (!empty($param['is_approve'])) {
            $query->where('is_approve', $param['is_approve']);
        }
        if ($param['status']) {
            $query->where('status', $param['status']);
        }

        $total = $query->count();
        if (!empty($param['page']) && !empty($param['limit'])) {
            $query->forPage($param['page'], $param['limit']);
        }
        $list = $query->orderBy('created_at', 'desc')->get();
        if ($total > 0) {
            foreach ($list as &$item) {
                $applicant = AdminUser::find($item['applicant']);
                $item['applicant_name'] = $applicant ? $applicant['username'] : '';
                $item['applicant_mobile'] = $applicant ? $applicant['mobile'] : '';
                $place = Place::find($item['place_id']);
                $item['place_name'] = $place['name'];
                $item['floor_name'] = config('sass.floor')[$place['floor']];
                $item['host_name'] = AdminUser::where('id', $item['host_id'])->value('username');
                $userIds = explode(',', $item['participant']);
                $usernameArr = AdminUser::whereIn('id', $userIds)->pluck('username')->toArray();
                $item['participant_name'] = !empty($usernameArr)? implode('、',$usernameArr):'';
                $startM = date('H:i', strtotime($item['started_at']));
                $endM = date('H:i', strtotime($item['end_at']));
                $item['time_range'] = $item['pre_date'] . ' ' . $startM . '-' . $endM;
                $flowArr = [];
                $flow = CompleteOrder::where(['real_id' => $item->id, 'table_name' => 'reservation'])->select(['user_id', 'updated_at', 'status'])->get();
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
                            'refuse' => $v['status'] == 2 ? '' : $item['refuse'],
                        ];
                    }
                }
                $item->flow = $flowArr;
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
        $Reservation = Reservation::find($realId);
        if ($status == 3) {
            $bool = $Reservation->update(['status' => $status, 'refuse' => $refuse, 'updated_at' => now()]);
        } else {
            $step = $Reservation['step'];
            $approvers = json_decode($Reservation['approver'], true);
            if ($step == count($approvers)) {
                $bool = $Reservation->update(['status' => $status, 'updated_at' => now()]);
            } else {
                $appoversInfo = explode('-', $approvers[$step]);
                $nextApprover = $appoversInfo[0];
                $nextStep = $appoversInfo[1];
                $bool = $Reservation->update(['step' => $step + 1, 'updated_at' => now()]);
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
    public function getApprover($userId, $type, $department)
    {
        $configId = Approval::where(['user_id' => $userId, 'type' => $type, 'status' => 1])->value('id');
        if (!$configId) {//若无个人配置，则搜索部门配置
            $configId = Department::getParentConfig($department, $type);
        }

        $info = ApprovalDetail::where(['config_id' => $configId])
//            ->where('way', 1)
            ->select('user_group', 'step')
            ->get();

        if (!$info->isEmpty()) {
            $data = $info->map(function ($item) {
                return $item->user_group . '-' . $item->step;
            })->toArray();
        } else {
            $data = [];
        }
        return $data;
    }


    public function create($info)
    {
        $bool = Reservation::create($info);
        return $bool;
    }


}
