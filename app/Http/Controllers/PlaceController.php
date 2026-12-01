<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\PlaceType;
use Illuminate\Http\Request;
use App\Models\Place;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Services\PlaceService;
use Illuminate\Support\Facades\Log;


class PlaceController extends Controller
{

    protected $placeService;

    public function __construct(PlaceService $placeService)
    {
        $this->placeService = $placeService;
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
            'floor' => $request->input('floor', ''),
            'type' => $request->input('type'),
            'status' => $request->input('status', '')
        ];

        $data = $this->placeService->list($param);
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
        $token = $request->header('x-token');
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('places')->where(function ($query) use ($request) {
                    return $query->where(['type' => $request->input('type')])->whereIn('status', [1, 3]);
                })
            ],
            'type' => 'required|exists:place_types,id',
//            'manager' => 'exists:admin_users,id',
            'floor' => 'required',
        ], [
            'name.required' => '场地名称不能为空',
            'name.unique' => '该名称已存在',
            'type.required' => '场地类型不能为空',
            'type.exists' => '场地类型不存在',
//            'manager.exists' => '负责人不存在',
            'floor.required' => '所在楼层不能为空'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'name_en' => $request->input('name_en'),
            'type' => $request->input('type'),
            'area' => $request->input('area'),
            'floor' => $request->input('floor'),
            'is_open' => $request->input('is_open', 1),
            'price' => $request->input('price'),
            'max_people' => $request->input('max_people'),
            'manager' => $request->input('manager', null),
            'description' => $request->input('description'),
            'description_en' => $request->input('description_en'),
            'img_url' => $request->input('img_url',[]),
            'is_show' => $request->input('is_show', 2),
            'status' => $request->input('status', 1),
            'created_at' => now(),
            'updated_at' => now(),
            'is_delete' => 2
        ];

        try {
            DB::beginTransaction();
            $id = $this->placeService->createOrUpdate($info, $token);
            if ($id) {
                //同步迈可硕
//                if(config('sass.MKS_SYNC') && $info['type']==4){
//                    $params = [
//                        'type'=>1,
//                        'nt'=>time(),
//                        'crid'=>$id,
//                        'roomName'=>$info['name']
//                    ];
//                    $appid = config('sass.mks_appid');
//                    $key = config('sass.mks_appsecret');
//                    $url = config('sass.mks_send_api')['room'];
//                    $paramString = mks_aes_encrypt(json_encode($params), $key);
//                    $result = mks_send_date($appid,$url,$paramString);
//                    if (!is_array($result) || !isset($result['code']) || $result['code'] != 200) {
//                        Log::error('同步迈克硕场地失败', [
//                            'appid'=>$appid,
//                            'url' => $url,
//                            'key' => $key,
//                            'paramString'=>$paramString,
//                            'created_at'=>now(),
//                        ]);
//                        return jsonErrorReturn('fail', '创建失败！');
//                    }
//                }
                DB::commit();
                return jsonSuccessReturn([], '创建成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '创建失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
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
        $id = $request->input('id');
        if ($id) {
            $Place = $this->placeService->info($id);
            if ($Place) {
                return jsonSuccessReturn($Place);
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
        $token = $request->header('x-token');
        $id = $request->input('id', '');
        $Place = Place::find($id);
        if (!$Place) {
            return jsonErrorReturn('fail', '场地不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('places')->where(function ($query) use ($request) {
                    return $query->where(['type' => $request->input('type')])->whereIn('status', [1, 3]);
                })->ignore($id)
            ],
            'type' => 'required|exists:place_types,id',
//            'manager' => 'exists:admin_roles,id',
            'floor' => 'required',
        ], [
            'name.required' => '场地名称不能为空',
            'name.unique' => '该名称已存在',
            'type.required' => '场地类型不能为空',
            'type.exists' => '场地类型不存在',
//            'manager.exists' => '负责人不存在',
            'floor.required' => '所在楼层不能为空'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'id' => $id,
            'name' => $request->input('name'),
            'name_en' => $request->input('name_en'),
            'type' => $request->input('type'),
            'manager' => $request->input('manager', null),
            'area' => floatval($request->input('area')),
            'floor' => $request->input('floor'),
            'is_open' => $request->input('is_open', 1),
            'price' => floatval($request->input('price')),
            'max_people' => $request->input('max_people'),
            'description' => $request->input('description'),
            'description_en' => $request->input('description_en'),
            'img_url' => $request->input('img_url',[]),
            'is_show' => $request->input('is_show', 2),
            'status' => $request->input('status', 1),
            'updated_at' => now(),
            'is_delete' => 2
        ];

        try {
            DB::beginTransaction();
            $bool = $this->placeService->createOrUpdate($info, $token);
            if ($bool) {
                //同步迈可硕
//                if(config('sass.MKS_SYNC') && $info['type']==4){
//                    $params = [
//                        'type'=>2,
//                        'nt'=>time(),
//                        'crid'=>$id,
//                        'roomName'=>$info['name']
//                    ];
//                    $appid = config('sass.mks_appid');
//                    $key = config('sass.mks_appsecret');
//                    $url = config('sass.mks_send_api')['room'];
//                    $paramString = mks_aes_encrypt(json_encode($params), $key);
//                    $result = mks_send_date($appid,$url,$paramString);
//                    if (!is_array($result) || !isset($result['code']) || $result['code'] != 200) {
//                        Log::error('同步迈克硕场地失败', [
//                            'appid'=>$appid,
//                            'url' => $url,
//                            'key' => $key,
//                            'paramString'=>$paramString,
//                            'created_at'=>now(),
//                        ]);
//                        return jsonErrorReturn('fail', '编辑失败！');
//                    }
//                }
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
        $token = $request->header('x-token');
        DB::beginTransaction();
        try {
            $id = $request->input('id');
            if ($id) {
                $Place = Place::find($id);
                if (!$Place) {
                    return jsonErrorReturn('fail', '场地不存在！');
                }
                $info = [
                    'id' => $id,
                    'is_show' => $Place->is_show,
                    'img_url'=>[],
                    'status' => 2,
                    'updated_at' => now(),
                    'is_delete' => 1
                ];
                $bool = $this->placeService->createOrUpdate($info, $token);
                if ($bool) {
                    //同步迈可硕
//                    if(config('sass.MKS_SYNC') && $Place->type==4){
//                        $params = [
//                            'type'=>4,
//                            'nt'=>time(),
//                            'crid'=>$id
//                        ];
//                        $appid = config('sass.mks_appid');
//                        $key = config('sass.mks_appsecret');
//                        $url = config('sass.mks_send_api')['room'];
//                        $paramString = mks_aes_encrypt(json_encode($params), $key);
//                        $result = mks_send_date($appid,$url,$paramString);
//                        if($result['code']!=200){
//                            return jsonErrorReturn('fail', '编辑失败！');
//                        }
//                    }
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:场地预约配置回显
     * User: LJX
     * Date: 2024/1/4
     * Time: 14:04
     * @param Request $request
     */
    public function reservation()
    {
        $data = PlaceType::where('status', 1)->where('id', '>', 2)->select(['id', 'name'])->get()->toArray();

        if ($data) {
            foreach ($data as &$val) {
                $val['info'] = [];
                $place = Place::where(['type' => $val['id'], 'status' => 1])->get();
                if (!$place->isEmpty()) {
                    foreach ($place as $v) {
                        $openDays = [];
                        if ($v->inner_open_days) {
                            $openDays = explode(',', $v->inner_open_days);
                        }
                        $val['info'][] = [
                            'id' => $v->id,
                            'name' => $v->name,
                            'type' => $v->inner_reservation,
                            'pre_days' => $v->inner_reservation_days,
                            'open_days' => $openDays
                        ];
                    }
                }
            }
        }

        return jsonSuccessReturn($data);
    }

    /**
     * Notes:场地预约设置接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function setReservation(Request $request)
    {
        $id = $request->input('id', '');
        $inner_reservation = $request->input('inner_reservation', '');
        $inner_reservation_days = $request->input('inner_reservation_days', 0);
        $inner_open_days = $request->input('inner_open_days', []);
        $validator = Validator::make($request->all(), [
            'inner_reservation' => 'required'
        ], [
            'inner_reservation.required' => '接受内部预约类型不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        if (!empty($inner_open_days)) {
            foreach ($inner_open_days as $val) {
                if (!in_array($val, [1, 2, 3, 4, 5, 6, 7])) {
                    return jsonErrorReturn('fail', '请传入周一到周日1-7天的值！');
                }
            }
        }
        $info = [
            'inner_reservation' => $inner_reservation,
            'inner_reservation_days' => $inner_reservation_days,
            'inner_open_days' => !empty($inner_open_days)?implode(',', $inner_open_days) :'',
            'updated_at' => now(),
        ];
        if ($id) {
            $Place = Place::find($id);
            if (!$Place) {
                return jsonErrorReturn('fail', '场地不存在！');
            }
            try {
                DB::beginTransaction();
                if ($Place->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '保存成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '保存失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }

    }


    public function teamApproverList()
    {
        $Place = Place::where('status',1)->select(['id','name','team_approver'])->get();
        if (!$Place) {
            return jsonErrorReturn('fail', '暂无场地数据！');
        }
        foreach ($Place as $val){
            $val->team_approver = array_map('intval', explode(',', $val->team_approver));
        }
        return jsonSuccessReturn($Place);
    }


    public function setTeamApprover(Request $request)
    {
        $id = $request->input('id', '');
        $userId = $request->input('user_id', []);

        if (!$id) {
            return jsonErrorReturn('fail', '场地id不能为空！');
        }
        $Place = Place::find($id);
        if (!$Place) {
            return jsonErrorReturn('fail', '场地不存在！');
        }
        if (!$userId) {
            return jsonErrorReturn('fail', '审批人id不能为空！');
        }
        if (!is_array($userId)) {
            return jsonErrorReturn('fail', '审批人id格式错误！');
        }
        foreach ($userId as $val){
            $teamApprover = AdminUser::where(['id'=>$val,'status'=>1])->first();
            if(!$teamApprover){
                return jsonErrorReturn('fail', '审批人ID'.$val.'不存在！');
            }
        }

        try {
            DB::beginTransaction();
            if ($Place->update(['team_approver' => implode(',',$userId)])) {
                DB::commit();
                return jsonSuccessReturn([], '设置成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '设置失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }


    }
    /**
     * Notes:图片上传接口
     * User: LJX
     * Date: 2023/3/7
     * Time: 14:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        set_time_limit(0);
        ini_set("memory_limit", "-1");
        $module = $request->input('module');
        $name = $request->input('name');
        if(!$module){
            return jsonErrorReturn('fail', '模块不能为空！');
        }
        if($module!='oa'){
            if(!$name){
                return jsonErrorReturn('fail', 'name不能为空！');
            }
            $name = $name. '_';
        }else{
            $name = 'oa';
        }
        $directory = date('Y_m_d');
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = $file->getClientOriginalExtension();
            $filename = $name . time() . '.' . $ext;
            $path = $file->storeAs($module.'/'.$directory, $filename, 'admin');
            $url = config('sass.domain').'/uploads/'.$path;
            if ($path) {
                return jsonSuccessReturn(['name'=>$filename,'url' => $url],'上传成功！');
            } else {
                return jsonErrorReturn('fail', '上传失败！');
            }
        } else {
            return jsonErrorReturn('fail', '上传失败！');
        }
    }

}
