<?php

namespace App\Http\Controllers;

use App\Models\Department;
use Illuminate\Http\Request;
use App\Models\DepartmentType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class DepartmentTypeController extends Controller
{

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

        $departmentTypes = DepartmentType::where('status', 1)->get()->toArray();
        $total = count($departmentTypes);

        $data = [
            'list' => $departmentTypes,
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
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('department_types')->where(function ($query) use($request) {
                    $query->where(['status'=> 1]);
                })],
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
        ];
        try {
            DB::beginTransaction();
            $bool = DepartmentType::create($info);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn(['id'=>$bool->id], '创建成功');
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
            $DepartmentType = DepartmentType::find($id);
            if ($DepartmentType) {
                return jsonSuccessReturn($DepartmentType);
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
        $DepartmentType = DepartmentType::find($id);
        if (!$DepartmentType) {
            return jsonErrorReturn('fail', '类型标签不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('department_types')->where(function ($query) use ($request) {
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
            'name' => $request->input('name'),
            'status' => 1,
            'updated_at' => now()
        ];

        try {
            DB::beginTransaction();

            if ($DepartmentType->update($info)) {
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
            $DepartmentType = DepartmentType::find($id);
            if (!$DepartmentType) {
                return jsonErrorReturn('fail', '类型标签不存在！');
            }
            $disDelete = config('sass.departmentType_disDelete');
            if(in_array($id,$disDelete)){
                return jsonErrorReturn('fail', '预设类型无法删除！');
            }
            $departCount = Department::where(['type'=>$id,'status'=>1])->count();
            if($departCount>0){
                return jsonErrorReturn('fail', '您现在无法删除该类型：已有若干机构关联该类型,请先删除这些机构或迁移至其它类型！');
            }
            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($DepartmentType->update($info)) {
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


}
