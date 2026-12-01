<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use Illuminate\Http\Request;
use App\Models\Role;
use App\Models\RoleUser;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;


class RoleController extends Controller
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
        $status = $request->input('status', '');

        $query = Role::query();
        if (!empty($name)) {
            $query->where('name', 'like', "%{$name}%");
        }
        if (!empty($status)) {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', [1, 3]);
        }
        $total = $query->count();
        if (!empty($page) && !empty($limit)) {
            $query->forPage($page, $limit);
        }
        $list = $query->orderBy('created_at', 'desc')->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                $item['user_count'] = AdminUser::where(['role_id' => $item['id'], 'status' => 1])->count();
                $item['menu_group'] = DB::table('admin_role_menus')->where(['role_id' => $item['id']])->pluck('menu_id');
                $item['user_group'] = AdminUser::where(['role_id' => $item['id'], 'status' => 1])->pluck('id');
                $item['wx_menu_group'] = DB::table('wx_role_menus')->where(['role_id' => $item['id']])->pluck('menu_id');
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
                Rule::unique('admin_roles')->where(function ($query) use ($request) {
                    return $query->whereIn('status' ,[1,3]);
                })
            ],
            'status' => 'required',
        ], [
            'name.required' => '角色名称不能为空',
            'name.unique' => '该角色已存在',
            'status.required' => '状态值不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $menus = $request->input('menu_group', []); // 菜单数组
        $managers = $request->input('user_group', []); // 成员数组
        $wxMenus = $request->input('wx_menu_group', []); // 小程序数组
        $info = [
            'name' => $request->input('name'),
            'description' => $request->input('description', ''),
            'status' => $request->input('status'),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        try {
            DB::beginTransaction();

            // 创建角色
            $role = Role::create($info);
            $roleId = $role->id;

            // 建立角色和菜单的关联关系
                $role->menus()->sync($menus);
            // 建立角色和小程序菜单的关联关系

                $role->wxMenus()->sync($wxMenus);


            // 建立角色和用户的关联关系
            if (count($managers) > 0) {
                foreach ($managers as $managerId) {

                    if($info['status']==1){//正常角色建立菜单关联
                        $user = AdminUser::find($managerId);
                        if ($user) {
                            //获取原有角色所属菜单组
                            $oldRoleMenus = [];
                            //获取原有角色所属wx菜单组
                            $oldRoleWxMenus = [];

                            $oldRole = Role::find($user->role_id);
                            if($oldRole){
                                $oldRoleMenus = $oldRole->menus()->pluck('id')->toArray();
                                $oldRoleWxMenus = $oldRole->wxMenus()->pluck('id')->toArray();
                            }
                            // 获取用户对应的菜单数组
                            $userMenus = $user->menus()->pluck('id')->toArray();
                            //用户个人权限设置数组除外（去掉旧角色权限中和个人设置重复的部分）
                            $userPersonMenus = $user->menu_ids;
                            if($userPersonMenus){
                                $oldRoleMenus =  array_diff($oldRoleMenus,explode(',',$userPersonMenus));
                            }
                            //去除用户原有角色菜单
                            $userMenusNew = array_diff($userMenus,$oldRoleMenus);
                            // 将用户未拥有的菜单与角色拥有的菜单合并
                            $allMenus = array_merge($menus, $userMenusNew);
                            $allMenus = array_unique($allMenus);

                            // 更新用户的菜单权限
                            $user->menus()->sync($allMenus);

                            // 获取用户对应的小程序菜单数组
                            $userWxMenus = $user->wxMenus()->pluck('id')->toArray();

                            //用户个人权限设置数组除外（去掉旧角色权限中和个人设置重复的部分）
                            $userWxPersonMenus = $user->wx_menu_ids;
                            if($userPersonMenus){
                                $oldRoleWxMenus =  array_diff($oldRoleWxMenus,explode(',',$userWxPersonMenus));
                            }
                            //去除用户原有角色菜单
                            $userWxMenusNew = array_diff($userWxMenus,$oldRoleWxMenus);
                            // 将用户未拥有的菜单与角色拥有的菜单合并
                            $allWxMenus = array_merge($wxMenus, $userWxMenusNew);
                            $allWxMenus = array_unique($allWxMenus);

                            // 更新用户的wx菜单权限
                            $user->wxMenus()->sync($allWxMenus);
                            //修改用户表角色
                            $user->update(['role_id' => $roleId, 'updated_at' => now()]);
                        }
                    }

                }
            }

            DB::commit();
            return jsonSuccessReturn(['id' => $roleId], '创建成功');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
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
            $Role = Role::find($id);
            if ($Role) {
                $Role['user_count'] = AdminUser::where(['role_id' => $Role['id'], 'status' => 1])->count();
                $Role['menu_group'] = DB::table('admin_role_menus')->where(['role_id' => $Role['id']])->pluck('menu_id');
                $Role['user_group'] = DB::table('admin_role_users')->where(['role_id' => $Role['id']])->pluck('user_id');
                $Role['wx_menu_group'] = DB::table('wx_role_menus')->where(['role_id' => $Role['id']])->pluck('menu_id');
                return jsonSuccessReturn($Role);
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
        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('admin_roles')->where(function ($query) use ($request) {
                    return $query->whereIn('status' ,[1,3]);
                })->ignore($id)
            ],
            'status' => 'required',
        ], [
            'name.required' => '角色名称不能为空',
            'name.unique' => '该角色已存在',
            'status.required' => '状态值不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $menus = $request->input('menu_group', []); // 菜单数组
        $wxMenus = $request->input('wx_menu_group', []); // 小程序数组
        $managers = $request->input('user_group', []); // 成员数组
        $info = [
            'name' => $request->input('name'),
            'description' => $request->input('description'),
            'status' => $request->input('status'),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            // 更新角色信息
            $role = Role::find($id);
            $role->update($info);

            //清除旧成员角色和绑定的角色菜单
            $memberOld = AdminUser::where('role_id',$id)->pluck('id')->toArray();
            $memberOldArr = array_diff($memberOld, $managers);
            if(!empty($memberOldArr)){
                AdminUser::whereIn('id', $memberOldArr)->update(['role_id' => 0, 'updated_at' => now()]);//更新旧成员角色为0
                $menusOld = DB::table('admin_role_menus')->where('role_id', $id)->pluck('menu_id');//当前角色所有菜单组
                $wxMenusOld = DB::table('wx_role_menus')->where('role_id', $id)->pluck('menu_id');//当前角色所有wx菜单组
                DB::table('admin_user_menus')->whereIn('user_id', $memberOldArr)->whereIn('menu_id', $menusOld)->delete();
                DB::table('admin_user_wx_menus')->whereIn('user_id', $memberOldArr)->whereIn('menu_id', $wxMenusOld)->delete();
            }

            // 建立角色和用户的关联关系
            if (count($managers) > 0) {

                foreach ($managers as $managerId) {
                    $user = AdminUser::find($managerId);
                    if ($user) {
                        if($info['status']!=2) {//正常角色建立用户菜单关联
                            //获取原有角色所属菜单组
                            $oldRoleMenus = [];
                            //获取原有角色所属wx菜单组
                            $oldRoleWxMenus = [];

                            $oldRole = Role::find($user->role_id);
                            if($oldRole){
                                $oldRoleMenus = $oldRole->menus()->pluck('id')->toArray();
                                $oldRoleWxMenus = $oldRole->wxMenus()->pluck('id')->toArray();
                            }
                            // 获取用户对应的菜单数组
                            $userMenus = $user->menus()->pluck('id')->toArray();
                            //用户个人权限设置数组除外（去掉旧角色权限中和个人设置重复的部分）
                            $userPersonMenus = $user->menu_ids;
                            if($userPersonMenus){
                                $oldRoleMenus =  array_diff($oldRoleMenus,explode(',',$userPersonMenus));
                            }
                            //去除用户原有角色菜单
                            $userMenusNew = array_diff($userMenus,$oldRoleMenus);
                            // 将用户未拥有的菜单与角色拥有的菜单合并
                            $allMenus = array_merge($menus, $userMenusNew);
                            $allMenus = array_unique($allMenus);

                            // 更新用户的菜单权限
                            $user->menus()->sync($allMenus);

                            // 获取用户对应的小程序菜单数组
                            $userWxMenus = $user->wxMenus()->pluck('id')->toArray();

                            //用户个人权限设置数组除外（去掉旧角色权限中和个人设置重复的部分）
                            $userWxPersonMenus = $user->wx_menu_ids;
                            if($userPersonMenus){
                                $oldRoleWxMenus =  array_diff($oldRoleWxMenus,explode(',',$userWxPersonMenus));
                            }
                            //去除用户原有角色菜单
                            $userWxMenusNew = array_diff($userWxMenus,$oldRoleWxMenus);
                            // 将用户未拥有的菜单与角色拥有的菜单合并
                            $allWxMenus = array_merge($wxMenus, $userWxMenusNew);
                            $allWxMenus = array_unique($allWxMenus);

                            // 更新用户的wx菜单权限
                            $user->wxMenus()->sync($allWxMenus);
                            //修改用户表角色
                            $user->update(['role_id' => $id, 'updated_at' => now()]);
                        }else{//禁用角色删除用户菜单关联
                            $menus = DB::table('admin_role_menus')->where('role_id', $id)->pluck('menu_id');//当前角色所有菜单组
                            $wxMenus = DB::table('wx_role_menus')->where('role_id', $id)->pluck('menu_id');//当前角色所有wx菜单组
                            DB::table('admin_user_menus')->where('user_id', $managerId)->whereIn('menu_id', $menus)->delete();
                            DB::table('admin_user_wx_menus')->where('user_id', $managerId)->whereIn('menu_id', $wxMenus)->delete();
                        }
                    }
                }
                //修改用户表角色
                AdminUser::whereIn('id', $managers)->update(['role_id' => $id, 'updated_at' => now()]);
//                $role->users()->sync($managers);
            }
            // 建立角色和菜单的关联关系
                $role->menus()->sync($menus);
            // 建立角色和小程序菜单的关联关系
                $role->wxMenus()->sync($wxMenus);
            DB::commit();
            return jsonSuccessReturn([], '更新成功');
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
                $Role = Role::find($id);
                if (!$Role) {
                    return jsonErrorReturn('fail', '角色不存在！');
                }
                $RoleUsers = AdminUser::where('role_id', $id)->whereIn('status', [1, 3])->count();
                if ($RoleUsers > 0) {
                    return jsonErrorReturn('fail', '您现在无法删除该角色：已有若干人员关联该角色,请先删除这些人员或迁移至其它角色！');
                }
                $info = [
                    'status' => 2,
                    'updated_at' => now(),
                ];
                if ($Role->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } else {
                return jsonErrorReturn('fail', '角色id不能为空！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:禁用接口
     * User: LJX
     * Date: 2024/1/2
     * Time: 19:55
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ban(Request $request)
    {
        DB::beginTransaction();
        try {
            $id = $request->input('id', '');

            if ($id) {
                $Role = Role::find($id);
                if (!$Role) {
                    return jsonErrorReturn('fail', '角色不存在！');
                }
                $users = AdminUser::where('role_id', $id)->pluck('id');//当前角色所有用户组
                $menus = DB::table('admin_role_menus')->where('role_id', $id)->pluck('menu_id');//当前角色所有菜单组
                $wxMenus = DB::table('wx_role_menus')->where('role_id', $id)->pluck('menu_id');//当前角色所有wx菜单组
                $bool1 = DB::table('admin_user_menus')->whereIn('user_id', $users)->whereIn('menu_id', $menus)->delete();
                $bool2 = DB::table('admin_user_wx_menus')->whereIn('user_id', $users)->whereIn('menu_id', $wxMenus)->delete();

                if ($bool1 && $bool2) {
                    $info = [
                        'status' => 3,
                        'updated_at' => now(),
                    ];
                    if ($Role->update($info)) {
                        DB::commit();
                        return jsonSuccessReturn([], '禁用成功');
                    } else {
                        return jsonErrorReturn('fail', '禁用失败！');
                    }
                } else {
                    return jsonErrorReturn('fail', '禁用失败！');
                }
            } else {
                return jsonErrorReturn('fail', '角色id不能为空！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

}
