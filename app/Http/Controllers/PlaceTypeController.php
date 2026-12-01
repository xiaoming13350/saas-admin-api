<?php

namespace App\Http\Controllers;

use App\Models\Place;
use Illuminate\Http\Request;
use App\Models\PlaceType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Services\PlaceTypeService;


class PlaceTypeController extends Controller
{
    protected $placeTypeService;

    public function __construct(PlaceTypeService $placeTypeService){
        $this->placeTypeService = $placeTypeService;
    }
    /**
     * Notes: 集中智能控制列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function typeList(Request $request)
    {

        $placeTypes = PlaceType::where('status', 1)->get(['id', 'name']);
        $total = count($placeTypes);
        if($total>0){
            foreach ($placeTypes as $val){
                $val->place = Place::where('type',$val->id)->pluck('name');
            }
        }
        $data = [
            'list' => $placeTypes,
            'total' => $total
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:场地类型列表
     * User: LJX
     * Date: 2024/10/28
     * Time: 17:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {

        $placeTypes = PlaceType::where('status', 1)->get(['id', 'name'])->toArray();
        $total = count($placeTypes);
        $data = [
            'list' => $placeTypes,
            'total' => $total
        ];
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
                Rule::unique('place_types')->where(function ($query) use ($request) {
                    return $query->where(['status'=> 1]);
                })
            ],
        ], [
            'name.required' => '类型名称不能为空',
            'name.unique' => '该名称已存在',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
            'is_delete'=>2
        ];
        try {
            DB::beginTransaction();
            $bool = $this->placeTypeService->createOrUpdate($info,$token);
            if ($bool) {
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
            $placeType = PlaceType::find($id);
            if ($placeType) {
                return jsonSuccessReturn($placeType);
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
        $PlaceType = PlaceType::find($id);
        if (!$PlaceType) {
            return jsonErrorReturn('fail', '类型不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('place_types')->where(function ($query) use ($request) {
                    return $query->where(['status'=> 1]);
                })->ignore($id)
            ],
        ], [
            'name.required' => '类型名称不能为空',
            'name.unique' => '该名称已存在',
        ]);


        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $info = [
            'id' => $id,
            'name' => $request->input('name'),
            'status' => 1,
            'updated_at' => now(),
            'is_delete'=>2
        ];

        try {
            DB::beginTransaction();
            $bool = $this->placeTypeService->createOrUpdate($info,$token);
            if ($bool) {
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
                $disDelete = config('sass.placeType_disDelete');
                if(in_array($id,$disDelete)){
                    return jsonErrorReturn('fail', '预设类型无法删除！');
                }
                $PlaceType = PlaceType::find($id);
                if (!$PlaceType) {
                    return jsonErrorReturn('fail', '场地类型不存在！');
                }
                $placeCount = Place::where(['type'=>$id,'status'=>1])->count();
                if($placeCount>0){
                    return jsonErrorReturn('fail', '您现在无法删除该类型：已有若干场地关联该类型,请先删除这些场地或迁移至其它类型！');
                }
                $info = [
                    'id' => $id,
                    'status' => 2,
                    'updated_at' => now(),
                    'is_delete'=>1
                ];
                $bool = $this->placeTypeService->createOrUpdate($info,$token);
                if ($bool) {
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


}
