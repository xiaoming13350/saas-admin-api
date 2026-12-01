<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use Illuminate\Http\Request;
use App\Models\Department;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;


class DepartmentController extends Controller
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
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $name = $request->input('name', '');
        $type = $request->input('type');
        $status = $request->input('status', '');

        $query = Department::query();
        $info = auth('api')->user();
        $departAccess = Department::where('id',$info->department_id)->value('show');
        if($departAccess==2){
            $topId = Department::topParentId($info->department_id);
            $allDepart = Department::allChildrenIds($topId->id);
            $query->whereIn('id', $allDepart);
        }
        if (!empty($name)) {
            $query->where('name', 'like', "%{$name}%");
        }

        if(isset($type)) {
            if (!is_array($type)) {
                return jsonErrorReturn('fail', '类型参数格式错误，请传入数组！');
            }
            $query->whereIn('type', $type);
        }
        if(!empty($status)){
            $query->where('status',$status);
        }else{
            $query->whereIn('status',[1,3]);
        }
        $total = $query->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $list = $query->with(['adminUser' => function ($query) {
            $query->select(['id', 'username','mobile']);
        }, 'departmentType' => function ($query) {
            $query->select(['id', 'name']);
        }])->orderBy('created_at', 'desc')->get()->toArray();
        if($total>0){
            foreach ($list as &$item) {
                $item['manager_name'] = isset($item['admin_user']['username']) ? $item['admin_user']['username'] : '';
                $item['manager_mobile'] = isset($item['admin_user']['mobile']) ? $item['admin_user']['mobile'] : '';
                unset($item['admin_user']);
                $item['type_name'] = isset($item['department_type']['name']) ? $item['department_type']['name'] : '';
                unset($item['department_type']);
                if($item['parent_id']){
                    $item['parent_name'] = Department::where('id',$item['parent_id'])->value('name');
                }else{
                    $item['parent_name']='-';
                }
                $item['place_id'] = $item['place_id'] ?  array_map('intval',explode(',',$item['place_id'])) : [];
                $item['user_count'] = AdminUser::where(['department_id'=>$item['id'],'status'=>1])->count();
            }
        }

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @return \Illuminate\Http\JsonResponse
     */
    public function parent()
    {

        $query = Department::query();

        $total = $query->where('status', 1)->count();
        $list = $query->where('status', 1)->orderBy('created_at', 'asc')->select(['id','name'])->get()->toArray();

        $data = [
            'list' => $list,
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
                Rule::unique('departments')->where(function ($query) use($request) {
                    $query->where(['type'=>$request->input('type')])->whereIn('status' ,[1,3]);
                })],
            'type' => 'required|exists:department_types,id',
            'status' => 'required',
        ], [
            'name.required' => '机构名称不能为空',
            'name.unique' => '该名称已存在',
            'type.required' => '机构类型不能为空',
            'type.exists' => '机构类型不存在',
            'status.required' => '状态值不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $place_id = $request->input('place_id',[]);
        $info = [
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'parent_id' => $request->input('parent_id',0)??0,
            'place_id' => $place_id?implode(',',$place_id):'',
            'manager' => $request->input('manager',0)??0,
            'status' => $request->input('status'),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();
            $bool = Department::create($info);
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
            $Department = Department::with(['departmentType' => function ($query) {
                $query->select(['id', 'name']);
            }, 'adminUser' => function ($query) {
                $query->select(['id', 'username']);
            }])->find($id);
            if ($Department) {
                $Department->type_name = $Department->departmentType ? $Department->departmentType->name : '';
                $Department->manager_name = $Department->adminUser ? $Department->adminUser->username : '';
                $Department->place_id = $Department->place_id ? array_map('intval', explode(',', $Department->place_id)) : [];
                unset($Department->departmentType, $Department->adminUser);
                return jsonSuccessReturn($Department);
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
        $Department = Department::find($id);
        if (!$Department) {
            return jsonErrorReturn('fail', '部门不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' =>  [
                'required',
                Rule::unique('departments')->where(function ($query) use ($request) {
                    return $query->where(['type'=>$request->input('type')])->whereIn('status' ,[1,3]);
                })->ignore($id)
            ],
            'type' => 'required|exists:department_types,id',
            'status' => 'required',
        ], [
            'name.required' => '机构名称不能为空',
            'status.required' => '状态值不能为空',
            'name.unique' => '该名称已存在',
            'type.required' => '机构类型不能为空',
            'type.exists' => '机构类型不存在'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $place_id = $request->input('place_id',[]);
        $info = [
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'parent_id' => $request->input('parent_id',0)??0,
            'place_id' => $place_id?implode(',',$place_id):'',
            'manager' => $request->input('manager',null),
            'status' => $request->input('status'),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if ($Department->update($info)) {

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
        DB::beginTransaction();
        try {
            $id = $request->input('id', '');

            if ($id) {
                $Department = Department::find($id);
                if (!$Department) {
                    return jsonErrorReturn('fail', '组织不存在！');
                }
                $DepartmentUsers = AdminUser::where('department_id',$id)->whereIn('status',[1])->count();
                if($DepartmentUsers>0){
                    return jsonErrorReturn('fail', '您现在无法删除该组织：已有若干人员关联该组织,请先删除这些人员或迁移至其它组织！');
                }
                $children = Department::where('parent_id',$id)->whereIn('status',[1])->count();
                if($children>0){
                    return jsonErrorReturn('fail', '您现在无法删除该组织：已有下级组织关联该组织,请先删除这些组织或迁移至其它组织！');
                }
                $info = [
                    'status' => 2,
                    'updated_at' => now(),
                ];
                if ($Department->update($info)) {
                    AdminUser::where('department_id',$id)->whereIn('status',[3])->update(['status'=>2,'updated_at' => date('Y-m-d H:i:s')]);

                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } else {
                return jsonErrorReturn('fail', '组织id不能为空！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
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
    public function ban(Request $request)
    {
        DB::beginTransaction();
        try {
            $ids = $request->input('id', []);
            if (is_string($ids)) {
                $ids = explode(',', $ids);
            }
            if (count($ids) > 0) {
                $Department = Department::whereIn('id', $ids)->get();
                if ($Department->count() == 0) {
                    return jsonErrorReturn('fail', '部门不存在！');
                }
                $info = [
                    'status' => 3,
                    'updated_at' => now(),
                ];
                if (Department::whereIn('id', $ids)->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '禁用成功');
                } else {
                    return jsonErrorReturn('fail', '禁用失败！');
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
