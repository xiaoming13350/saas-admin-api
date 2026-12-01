<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Camera;
use App\Models\CameraAlarm;
use App\Models\CameraRecord;
use App\Models\Place;
use App\Models\PlaceType;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class CameraController extends Controller
{

    public function placeType()
    {
        $placeList = $this->getAllCategories();

        return jsonSuccessReturn($placeList);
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
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $name = $request->input('name', '');
        $place_id = $request->input('place_id', '');
        $state = $request->input('state', '');
        $query = Camera::query();
        if (!empty($name)) {
            $query->where('username', 'like', "%{$name}%");
        }
        if (!empty($place_id)) {
            $query->where('place_id', $place_id);
        }
        if (!empty($state)) {
            $query->where('state', $state);
        }
        $total = $query->where('status', 1)->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $Cameras = $query->where('status', 1)->orderBy('created_at','desc')->get()->toArray();
        foreach ($Cameras as &$val){
            $val['place_name'] = Place::where('id',$val['place_id'])->value('name');
        }
        $data = [
            'list' => $Cameras,
            'total' => $total
        ];
        return jsonSuccessReturn($data);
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
        $id = $request->input('id');
        if ($id) {
            $Camera = Camera::find($id);
            if ($Camera) {
                $Camera['place_name'] = Place::where('id',$Camera['place_id'])->value('name');
                return jsonSuccessReturn($Camera);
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
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        $id = $request->input('id', '');
        $Camera = Camera::find($id);
        if (!$Camera) {
            return jsonErrorReturn('fail', '摄像头不存在！');
        }

        $info = [
            'serial_number' => $request->input('serial_number'),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if ($Camera->update($info)) {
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
     * Notes:删除接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {
            $Camera = Camera::find($id);
            if (!$Camera) {
                return jsonErrorReturn('fail', '设备不存在！');
            }
            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($Camera->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }

    /**
     * Notes:
     * User: LJX
     * Date: 2024/11/14
     * Time: 10:15
     * @return \Illuminate\Http\JsonResponse
     */
    public function warnType()
    {
        $warnType = DB::table('warning_type')->get();

        return jsonSuccessReturn($warnType);
    }

    /**
     * Notes: 告警列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function warnList(Request $request)
    {
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $start_at = $request->input('start_at', '');
        $end_at = $request->input('end_at', '');
        $type = $request->input('type', '');
        $status = $request->input('status', '');
        $query = CameraAlarm::query();

        if (!empty($type)) {
            $query->where('type', $type);
        }
        if (!empty($status)) {
            $query->where('status', $status);
        }
        if (!empty($start_at) && !empty($end_at)) {
            if ($start_at > $end_at) {
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }
            $query->whereDate('created_at', '>=', $start_at)
                ->whereDate('created_at', '<=', $end_at);
        }
        $total = $query->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $alarms = $query->orderBy('created_at','desc')->get()->toArray();
        foreach ($alarms as &$val){
            $val['img_url'] = explode(',',$val['img_url']);
            $val['username'] = AdminUser::where('id',$val['user_id'])->value('username');
            $val['type_name'] = DB::table('warning_type')->where('id',$val['type'])->value('name');
        }
        $data = [
            'list' => $alarms,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit),
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:处理告警
     * User: LJX
     * Date: 2024/11/11
     * Time: 19:30
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function dealWarning(Request $request)
    {
        $id = $request->input('id', '');
        $note = $request->input('note', '');
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }

        if ($id) {
            $alarm = CameraAlarm::find($id);
            if (!$alarm) {
                return jsonErrorReturn('fail', '告警不存在！');
            }
            $info = [
                'note' => $note,
                'user_id' => $admin->id,
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($alarm->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '处理成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '处理失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }

    /**
     * Notes:监控录像列表接口
     * User: LJX
     * Date: 2024/11/12
     * Time: 10:07
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function record(Request $request)
    {
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $start_at = $request->input('start_at', '');
        $end_at = $request->input('end_at', '');
        $camera_id = $request->input('camera_id', '');
        $query = CameraRecord::query();

        if (!empty($camera_id)) {
            $query->where('camera_id', $camera_id);
        }
        if (!empty($start_at) && !empty($end_at)) {
            if ($start_at > $end_at) {
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }
            $query->where(function($q) use ($start_at, $end_at) {
                $q->where('started_at', '<=', $end_at)
                    ->where('end_at', '>=', $start_at);
            });
        }
        $total = $query->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $record = $query->orderBy('created_at','desc')->get()->toArray();
        $data = [
            'list' => $record,
            'total' => $total
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:设置告警人
     * User: LJX
     * Date: 2024/11/11
     * Time: 19:30
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function setNotifier(Request $request)
    {
        $userIds = $request->input('userIds', []);
        if ($userIds) {
            try {
                DB::beginTransaction();
                // 批量插入
                $dataToInsert = [];
                foreach ($userIds as $userId) {
                    $dataToInsert[] = ['user_id' => $userId, 'created_at' => now()];
                }
                DB::table('warning_notifier')->insert($dataToInsert);
                DB::commit();
                return jsonSuccessReturn([], '处理成功');

            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '通知人id不能为空！');
        }
    }


    public function getAllCategories()
    {
        $categories = PlaceType::where(['status' => 1])->select(['id', 'name'])->get()->toArray();

        foreach ($categories as &$val) {
            $placeList = Place::where(['type' => $val['id'], 'status' => 1])->select(['id', 'name'])->get()->toArray();
            foreach ($placeList as &$v){
                $v['count'] = Camera::where(['place_id'=>$v['id'],'status' => 1])->count();
                $v['camera_info'] = Camera::where(['place_id'=>$v['id'],'status' => 1])->select(['id','name'])->get()->toArray();
            }
            $val['place_list'] = $placeList;
        }

        return $categories;
    }

}
