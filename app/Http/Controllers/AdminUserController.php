<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Department;
use App\Models\Role;
use App\Models\Schedule;
use App\Models\RestTimeLog;
use Illuminate\Http\Request;
use App\Models\AdminUser;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Services\MenuService;
use App\Services\AttendanceService;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Illuminate\Support\Facades\Log;

class AdminUserController extends Controller
{
    /**
     * @var \App\Services\MenuService
     */
    protected $menuService;
    protected $attendanceService;

    /**
     * AdminUserController constructor.
     * @param MenuService $menuService
     * @param AttendanceService $attendanceService
     */
    public function __construct(MenuService $menuService,AttendanceService $attendanceService)
    {
        $this->menuService = $menuService;
        $this->attendanceService = $attendanceService;
    }

    /**
     * Notes:用户详情
     * User: LJX
     * Date: 2024/11/19
     * Time: 16:18
     * @return \Illuminate\Http\JsonResponse
     */
    public function info()
    {
        $info = auth('api')->user();
        if(!$info){
            $teacher = auth('msk')->user();
            $data=[
                'info'=>$teacher
            ];
        }else{
            $departAccess = Department::where('id',$info->department_id)->value('show');
            if($departAccess==2){
                $ancestor = Department::topParentId($info->department_id);
                $topId =$ancestor->id;
            }else{
                $topId = 0 ;
            }
            $info->department_root_id = $topId;
            $data = [
                'info' => $info,
                'userMenu' =>$info->getMenuTree(),
                'wxMenu' =>$info->getWxMenuTree()
            ];
        }

        return jsonSuccessReturn($data);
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
        $name = $request->input('username', '');
        $mobile = $request->input('mobile', '');
        $status = $request->input('status', '');
        $departments = $request->input('departments', []);

        $query = AdminUser::query();
        if (!empty($name)) {
            $query->where('username', 'like', "%{$name}%");
        }
        if (!empty($mobile)) {
            $query->where('mobile', 'like', "%{$mobile}%");
        }

        if($departments){
            if(!is_array($departments)){
                return jsonErrorReturn('fail', '机构参数格式错误，请传入数组！');
            }
            $query->whereIn('department_id', $departments);
        }

        if (!empty($status)) {
            $query->where('status', $status);
        }else{
            $query->whereIn('status',[1,3]);
        }
        $total = $query->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $list = $query->with([ 'department' => function ($query) {
            $query->select(['id', 'name']);
        }, 'role' => function ($query) {
            $query->select(['id', 'name']);
        },'menus' => function ($query) {
            $query->select(['id', 'title']);
        },'wxMenus' => function ($query) {
            $query->select(['id', 'title']);
        }])->orderBy('id', 'desc')->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$val) {
                $val['sex_name'] = $val['sex'] == 1 ? '男' : '女';
                $val['department_name'] = isset($val['department']['name']) ? $val['department']['name'] : '';
                unset($val['department']);
                $val['role_name'] = isset($val['role']['name']) ? $val['role']['name'] : '';
                unset($val['role']);
            }
        }
        $data = [
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit),
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:列表接口
     * User: LJX
     * Date: 2024/12/10
     * Time: 11:01
     * @return \Illuminate\Http\JsonResponse
     */
    public function manager()
    {

        $query = AdminUser::query();

        $total = $query->where('status', 1)->count();
        $list = $query->where('status', 1)->orderBy('created_at', 'asc')->select(['id','username'])->get()->toArray();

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
        $token = $request->header('x-token');
        $validator = Validator::make($request->all(), [
            'username' => 'required',
            'mobile' => [
                'required',
                'regex:/^1[3456789]\d{9}$/',
                Rule::unique('admin_users')->where(function ($query) {
                    $query->whereIn('status' ,[1,3]);
                })],
            'birthday' => 'required',
            'sex' => 'required',
            'department_id' => 'required|exists:departments,id',
            'role_id' => 'required|exists:admin_roles,id',
            'entry_time' => 'required',
            'status' => 'required',
        ], [
            'username.required' => '姓名不能为空',
            'mobile.required' => '手机号不能为空',
            'mobile.regex' => '手机号格式不正确',
            'mobile.unique' => '该手机号已存在',
            'birthday.required' => '出生日期不能为空',
            'sex.required' => '性别不能为空',
            'department_id.required' => '部门不能为空',
            'department_id.exists' => '部门不存在',
            'role_id.required' => '角色不能为空',
            'role_id.exists' => '角色不存在',
            'entry_time.required' => '入职时间不能为空',
            'status.required' => '用户状态不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $birthday = $request->input('birthday');
        $age = Carbon::parse($birthday)->age;

        $info = [
            'username' => $request->input('username'),
//            'name' => $request->input('name'),
            'mobile' => $request->input('mobile'),
            'department_id' => $request->input('department_id'),
            'role_id' => $request->input('role_id'),
            'regular' => $request->input('regular',1),//员工属性
            'position' => $request->input('position',''),
            'email' => $request->input('email',''),
            'sex' => $request->input('sex'),
            'age' => $age,
            'password' => bcrypt('666666'),
            'birthday' => $birthday,
            'entry_time' => $request->input('entry_time'),
            'leave_time' => $request->input('leave_time', null),
            'status' => $request->input('status'),
            'state' => 2,//后台新增未关联微信
            'approve_status' => 2,//默认通过
            'created_at' => now(),
            'updated_at' => now(),
        ];

        $departType = Department::where('id',$info['department_id'])->value('type');

        try {
            DB::beginTransaction();
            $bool = AdminUser::create($info);
            if ($bool) {
                $user = AdminUser::find($bool->id);
                $Role = Role::find($request->input('role_id'));
                if($Role){
                    $RoleMenus = $Role->menus()->pluck('id')->toArray();
                    $RoleWxMenus = $Role->wxMenus()->pluck('id')->toArray();

                    // 更新用户的菜单权限
                    $user->menus()->sync($RoleMenus);
                    // 更新用户的wx菜单权限
                    $user->wxMenus()->sync($RoleWxMenus);
                }
                //新增考勤记录
                if($info['status']==1){
                    $attendance=[
                        'user_id'=>$bool->id,
                        'work_date'=>Carbon::now()->toDateString(),
                        'dayType'=>2,
                        'created_at'=>now(),
                        'updated_at'=>now(),
                    ];
                    Attendance::insert($attendance);
                }

                //同步中控系统用户
                if(config('sass.CONTROL_SYNC')){
                    $params = [
                        'ID'=>$user->id,
                        'Username'=>$user->username,
                        'name'=>$user->username,
                        'Password'=>$user->password,
                        'Role'=>2,
                        'Status'=>1,
                        'Auth'=>json_encode(['place_ids' => [1, 3, 4, 5, 6, 7, 8, 9, 10, 11, 36, 42, 62, 70, 71, 72, 73, 74, 75, 76, 77, 78], 'asset_type_ids' => [1, 2, 3, 6]]),
                        'CreatedAt'=>now(),
                    ];
                    $result = $this->sendDate(2,$token,config('sass.ctrl_send_api')['ctrl_add']['method'],config('sass.ctrl_send_api')['ctrl_add']['url'], $params);
                    if($result['code']!=0){
                        return jsonErrorReturn('fail', '同步中控系统失败！');
                    }
                }
                //同步迈可硕
                if(config('sass.MKS_SYNC') && $departType==config('sass.thirdAuthDepart')){
                    $thirdAuth = $request->input('third_auth');
                    if(!$thirdAuth){
                        return jsonErrorReturn('fail', '用户类型不能为空');
                    }
                    $params = [
                        'type'=>1,
                        'nt'=>time(),
                        'userId'=>$user->id,
                        'userName'=>$user->username,
                        'mobile'=>$user->mobile,
                        'uTypeID'=>$user->third_auth,
                        'caid'=>$user->department_id,
                        'deptId'=>$user->department_id,
                        'userState'=>$user->status==1?1:2,
                        'sex'=>$user->sex,
                    ];
                    $appid = config('sass.mks_appid');
                    $key = config('sass.mks_appsecret');
                    $url = config('sass.mks_send_api')['user'];
                    $paramString = mks_aes_encrypt(json_encode($params), $key);
                    $result = mks_send_date($appid,$url,$paramString);
                    if($result['code']!=200){
                        return jsonErrorReturn('fail', '同步MKS数据失败！');
                    }
                }

                //同步考勤
                if(config('sass.Attendance_status') && $departType==1){
                    $result2 = $this ->attendanceService->updateAttUser($user->id,$user->username);
                    if(!$result2){
                        return jsonErrorReturn('fail', '同步考勤配置失败！');
                    }
                }

                DB::commit();
                return jsonSuccessReturn(['id'=>$bool->id], '创建成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '创建失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
        }
    }


    /**
     * Notes:用户菜单权限接口
     * User: LJX
     * Date: 2024/1/4
     * Time: 9:24
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function userMenu(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $adminUser = AdminUser::with(['menus' => function ($query) {
                $query->select(['id', 'title']);
            },'wxMenus' => function ($query) {
                $query->select(['id', 'title']);
            }])->find($id);
            if ($adminUser) {
                $menu = [
                    'menu'=>$adminUser->menus,
                    'wxMenus'=>$adminUser->wxMenus
                ];
                return jsonSuccessReturn($menu);
            } else {

                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');

        }
    }


    /**
     * Notes: 查看接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request)
    {

        $id = $request->input('id');
        if ($id) {
            $adminUser = AdminUser::with(['department' => function ($query) {
                $query->select(['id', 'name']);
            }, 'role' => function ($query) {
                $query->select(['id', 'name']);
            }])->find($id);
            if ($adminUser) {
                $adminUser->state = $adminUser->state == 1 ? '在职' : '离职';
                $adminUser->sex_name = $adminUser->sex == 1 ? '男' : '女';
                $adminUser->department_name = $adminUser->department ? $adminUser->department->name : '';
                $adminUser->role_name = $adminUser->role ? $adminUser->role->name : '';
                unset($adminUser->department, $adminUser->role);
                return jsonSuccessReturn($adminUser);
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
        $adminUser = AdminUser::find($id);
        if (!$adminUser) {
            return jsonErrorReturn('fail', '用户不存在！');
        }

        $validator = Validator::make($request->all(), [
            'username' => 'required',
            'mobile' => [
                'required',
                'regex:/^1[3456789]\d{9}$/',
                Rule::unique('admin_users')->where(function ($query) {
                    $query->whereIn('status' ,[1,3]);
                })->ignore($id),
            ],
            'birthday' => 'required',
            'sex' => 'required',
            'department_id' => 'required|exists:departments,id',
            'role_id' => 'required|exists:admin_roles,id',
            'entry_time' => 'required',
            'status' => 'required',
        ], [
            'username.required' => '姓名不能为空',
            'mobile.required' => '手机号不能为空',
            'mobile.regex' => '手机号格式不正确',
            'birthday.required' => '出生日期不能为空',
            'sex.required' => '性别不能为空',
            'department_id.required' => '部门不能为空',
            'department_id.exists' => '部门不存在',
            'role_id.required' => '角色不能为空',
            'role_id.exists' => '角色不存在',
            'entry_time.required' => '入职时间不能为空',
            'status.required' => '用户状态不能为空',
        ]);


        if($adminUser->state!=1){//审批微信用户不用验证字段
            if ($validator->fails()) {
                return jsonErrorReturn('fail', $validator->errors()->first());
            }
        }


        $birthday = $request->input('birthday');
        $age = Carbon::parse($birthday)->age;

        $info = [
            'username' => $request->input('username'),
            'mobile' => $request->input('mobile'),
            'department_id' => $request->input('department_id'),
            'role_id' => $request->input('role_id'),
            'third_auth' => $request->input('third_auth',1),
            'position' => $request->input('position',''),
            'regular' => $request->input('regular',1),//员工属性
            'email' => $request->input('email',''),
            'sex' => $request->input('sex'),
            'age' => $age,
            'birthday' => $birthday,
            'entry_time' => $request->input('entry_time'),
            'leave_time' => $request->input('leave_time', null),
            'status' => $request->input('status'),
            'updated_at' => now()
        ];
        $is_send = 0;
        if($adminUser->state==1){
            $is_send = 1;
            $status = '已拒绝';
            $info['approve_status'] =  $request->input('approve_status','');
            if(!$info['approve_status']){
                return jsonErrorReturn('fail', '审批状态不能为空！');
            }
            if ($info['approve_status']== 2 ) {
                $status = '已通过';
                $info['state'] = 2;
                $info['status'] = 1;
                //新增考勤记录
                $attendance=[
                    'user_id'=>$id,
                    'work_date'=>Carbon::now()->toDateString(),
                    'dayType'=>2,
                    'created_at'=>now(),
                    'updated_at'=>now(),
                ];
                Attendance::insert($attendance);
            }else{
                $adminUser->update(['status'=>2,'approve_status'=>3,'updated_at'=>now()]);
                return jsonSuccessReturn([], '已拒绝！');
            }
        }

        $departType = Department::where('id',$info['department_id'])->value('type');

        try {
            DB::beginTransaction();
            $oldRoleId = $adminUser->role_id;
            if ($adminUser->update($info)) {
                if($oldRoleId != $request->input('role_id')){
                    //获取原有角色所属菜单组
                    $oldRoleMenus = [];
                    //获取原有角色所属wx菜单组
                    $oldRoleWxMenus = [];

                    $oldRole = Role::find($oldRoleId);
                    if($oldRole){
                        $oldRoleMenus = $oldRole->menus()->pluck('id')->toArray();
                        $oldRoleWxMenus = $oldRole->wxMenus()->pluck('id')->toArray();
                    }

                    //获取新角色所属菜单组
                    $newRoleMenus = [];
                    //获取新角色所属wx菜单组
                    $newRoleWxMenus = [];

                    $newRole = Role::find($request->input('role_id'));
                    if($newRole){
                        $newRoleMenus = $newRole->menus()->pluck('id')->toArray();
                        $newRoleWxMenus = $newRole->wxMenus()->pluck('id')->toArray();
                    }

                    // 获取用户对应的菜单数组
                    $userMenus = $adminUser->menus()->pluck('id')->toArray();
                    //用户个人权限设置数组除外（去掉旧角色权限中和个人设置重复的部分）
                    $userPersonMenus = $adminUser->menu_ids;
                    if($userPersonMenus){
                        $oldRoleMenus =  array_diff($oldRoleMenus,explode(',',$userPersonMenus));
                    }

                    //去除用户原有角色菜单
                    $userMenusNew = array_diff($userMenus,$oldRoleMenus);
                    // 将用户未拥有的菜单与角色拥有的菜单合并
                    $allMenus = array_merge($newRoleMenus, $userMenusNew);
                    $allMenus = array_unique($allMenus);

                    // 更新用户的菜单权限
                    $adminUser->menus()->sync($allMenus);

                    // 获取用户对应的小程序菜单数组
                    $userWxMenus = $adminUser->wxMenus()->pluck('id')->toArray();
                    //用户个人权限设置数组除外（去掉旧角色权限中和个人设置重复的部分）
                    $userWxPersonMenus = $adminUser->wx_menu_ids;
                    if($userWxPersonMenus){
                        $oldRoleWxMenus =  array_diff($oldRoleWxMenus,explode(',',$userWxPersonMenus));
                    }
                    //去除用户原有角色菜单
                    $userWxMenusNew = array_diff($userWxMenus,$oldRoleWxMenus);
                    // 将用户未拥有的菜单与角色拥有的菜单合并
                    $allWxMenus = array_merge($newRoleWxMenus, $userWxMenusNew);
                    $allWxMenus = array_unique($allWxMenus);

                    // 更新用户的菜单权限
                    $adminUser->wxMenus()->sync($allWxMenus);
                }
                //同步迈可硕
                if(config('sass.MKS_SYNC') && $departType==config('sass.thirdAuthDepart')){
                    $thirdAuth = $request->input('third_auth');
                    if(!$thirdAuth){
                        return jsonErrorReturn('fail', '用户类型不能为空');
                    }
                    $params = [
                        'type'=>2,
                        'nt'=>time(),
                        'userId'=>$adminUser->id,
                        'userName'=>$adminUser->username,
                        'mobile'=>$adminUser->mobile,
                        'caid'=>$adminUser->department_id,
                        'deptId'=>$adminUser->department_id,
                        'userState'=>$adminUser->status==1?1:2,
                        'sex'=>$adminUser->sex,
                    ];
                    $appid = config('sass.mks_appid');
                    $key = config('sass.mks_appsecret');
                    $url = config('sass.mks_send_api')['user'];
                    $paramString = mks_aes_encrypt(json_encode($params), $key);
                    $result = mks_send_date($appid,$url,$paramString);
                    if($result['code']!=200){
                        return jsonErrorReturn('fail', '更新失败！');
                    }
                }
                //待开放
//                if($is_send==1){
//                    //推送通知
//                    $user = auth('api')->user();
//                    $openid = $adminUser->open_id;
//                    $name = $user->username;
//                    $result = $this->sendMsg($openid,$status,$name);
//                    if(isset( $result['errcode']) && $result['errcode']!=0){
//                        return jsonErrorReturn('fail', '推送信息失败！'.$result['errmsg']);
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
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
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
            $token = $request->header('x-token');
            $ids = $request->input('id', []);
            if (!is_array($ids)) {
                $ids = explode(',', $ids);
            }
            if (count($ids) > 0) {
                $adminUsers = AdminUser::whereIn('id', $ids)->get();
                if ($adminUsers->count() == 0) {
                    return jsonErrorReturn('fail', '用户不存在！');
                }
                foreach ($adminUsers as $val){
                    $info = [
                        'username' => $val->username.'-'.$val->mobile.'->'.$val->open_id,
                        'mobile' => '',
                        'open_id' => '',
                        'status' => 2,
                        'updated_at' => now(),
                    ];

                    if(AdminUser::where('id', $val->id)->update($info)) {
                        //删除关联项
                        //TODO...
                        //同步中控系统用户
                        if(config('sass.CONTROL_SYNC')) {
                            $result = $this->sendDate(2, $token, config('sass.ctrl_send_api')['ctrl_delete']['method'], config('sass.ctrl_send_api')['ctrl_delete']['url'], ['ID' => $val->id]);
                            if ($result['code'] != 0) {
                                return jsonErrorReturn('fail', '同步中控系统失败！');
                            }
                        }
                        //同步迈可硕
                        $departType = Department::where('id',$val->department_id)->value('type');
                        if(config('sass.MKS_SYNC')  && $departType==config('sass.thirdAuthDepart')){
                            $params = [
                                'type'=>4,
                                'nt'=>time(),
                                'userId'=>$val->id
                            ];
                            $appid = config('sass.mks_appid');
                            $key = config('sass.mks_appsecret');
                            $url = config('sass.mks_send_api')['user'];
                            $paramString = mks_aes_encrypt(json_encode($params), $key);
                            $result = mks_send_date($appid,$url,$paramString);
                            if($result['code']!=200){
                                return jsonErrorReturn('fail', '删除失败！');
                            }
                        }

                        //同步考勤
                        if(config('sass.Attendance_status') && $departType==1){
                            $bool = $this ->attendanceService->deleteAttUser($val->id);
                            if(!$bool){
                                return jsonErrorReturn('fail', '同步考勤配置失败！');
                            }
                        }
                        continue;
                    }else{
                        return jsonErrorReturn('fail', '删除失败！');
                    }
                }
                DB::commit();
                return jsonSuccessReturn([], '删除成功');

            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:禁用接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:30
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ban(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {
            $adminUser = AdminUser::find($id);
            if (!$adminUser) {
                return jsonErrorReturn('fail', '用户不存在！');
            }
            $info = [
                'status' => 3,
                'updated_at' => date('Y-m-d H:i:s')
            ];
            if ($adminUser->update($info)) {
                return jsonSuccessReturn([], '禁用成功!');
            } else {
                return jsonSuccessReturn([], '禁用失败!');
            }

        } else {
            return jsonSuccessReturn([], '无效的Id!');

        }

    }

    /**
     * Notes:个人权限设置接口
     * User: LJX
     * Date: 2024/1/2
     * Time: 17:09
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */

    public function setUserMenu(Request $request)
    {
        $userId = $request->input('id', ''); // 成员id
        $menus = $request->input('menu_group', []); // 菜单数组
        $wxMenus = $request->input('wx_menu_group', []); // 小程序数组

        if(!$userId){
            return jsonErrorReturn('fail','用户id不能为空');
        }
        if(!$menus){
            if(!is_array($menus)){
                return jsonErrorReturn('fail','菜单数组不能为空');
            }
        }
        if(!$wxMenus){
            if(!is_array($wxMenus)) {
                return jsonErrorReturn('fail', '微信菜单数组不能为空');
            }
        }
        try {
            DB::beginTransaction();
            $user = AdminUser::find($userId);
            if ($user) {
                //更新个人设置菜单
                $data = [
                    'menu_ids'=>implode(',',$menus),
                    'wx__menu_ids'=>implode(',',$wxMenus),
                    'updated_at'=>now()
                ];
                $user->update($data);
                // 更新用户的菜单权限
                $user->menus()->sync($menus);

                // 更新用户的wx菜单权限
                $user->wxMenus()->sync($wxMenus);

            }else{
                return jsonErrorReturn('authExistError');
            }

            DB::commit();
        return jsonSuccessReturn([], '编辑成功');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
        }
    }


    /**
     * Notes:个人排班设置接口
     * User: LJX
     * Date: 2024/1/3
     * Time: 17:09
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function setSchedule(Request $request)
    {
        $userId = $request->input('user_id', ''); // 成员id
        $scheduleId = $request->input('schedule_id', ''); // 班次id

        if(!$userId){
            return jsonErrorReturn('fail','用户id不能为空');
        }
        if(!$scheduleId){
            return jsonErrorReturn('fail','排班id不能为空');
        }
        $schedule = Schedule::find($scheduleId);
        if(!$schedule){
            return jsonErrorReturn('fail','班次不存在');
        }
        try {
            DB::beginTransaction();
            $user = AdminUser::find($userId);
            if ($user) {
                if($scheduleId!=$user->schedule_id){
                    $scheduleOld = Schedule::find($user->schedule_id);//旧班次
                    if($user->update(['schedule_id'=>$scheduleId])){
                        //更新排班表
                        if(!empty($schedule->member)){
                            $memberArr = explode(',',$schedule->member);
                            $memberArr[] = $userId;
                            $memberArr = array_unique($memberArr);
                            $members = implode(',',$memberArr);
                        }else{
                            $members=$userId;
                        }
                        $schedule->update(['member'=>$members,'updated_at'=>now()]);//更新新班次成员

                        if(!empty($scheduleOld->member)){
                            $memberOldArr = explode(',',$scheduleOld->member);
                            $memberOldArr = array_diff($memberOldArr, [$userId]);
                            $membersOld = implode(',',$memberOldArr);
                            $scheduleOld->update(['member'=>$membersOld,'updated_at'=>now()]);//更新旧班次成员
                        }

                        //更新当日考勤记录日期类型
                        $state = 2;
                        $dayOfWeek = Carbon::now()->dayOfWeek;
                        if($dayOfWeek==0){
                            $dayOfWeek=7;
                        }
                        if($schedule->work_days){
                            $workDays = explode(',',$schedule->work_days);
                            if(in_array($dayOfWeek,$workDays)){
                                $state=1;
                            }
                        }
                        Attendance::where(['user_id'=>$userId,'work_date'=>Carbon::now()->toDateString()])->update(['dayType'=>$state,'updated_at'=>now()]);
                    }
                }

            }else{
                return jsonErrorReturn('authExistError');
            }

            DB::commit();
            return jsonSuccessReturn([], '编辑成功');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
        }
    }


    /**
     * Notes:常用菜单设置接口
     * User: LJX
     * Date: 2024/1/2
     * Time: 17:09
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function setCommonMenu(Request $request)
    {
        $userId = $request->input('user_id', ''); // 成员id
        $menus = $request->input('menus', []); // 菜单id数组


        if(!$userId){
            return jsonErrorReturn('fail','用户id不能为空');
        }
        if(!empty($menus)){
            $menuArr = implode(',',$menus);
        }else{
            $menuArr = '';
        }
        try {
            DB::beginTransaction();
            $user = DB::table('admin_common_menus')->where('user_id',$userId)->first();
            if (!$user) {
                DB::table('admin_common_menus')->insert(['user_id'=>$userId,'menus'=>$menuArr,'created_at'=>now(),'updated_at'=>now()]);
            }else{
                DB::table('admin_common_menus')->where('user_id',$userId)->update(['menus'=>$menuArr]);
            }
            DB::commit();
            return jsonSuccessReturn([], '编辑成功');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
        }
    }



    /**
     * Notes:微信常用菜单设置接口
     * User: LJX
     * Date: 2024/1/2
     * Time: 17:09
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function setWxCommonMenu(Request $request)
    {
        $userId = $request->input('user_id', ''); // 成员id
        $menus = $request->input('menus', []); // 菜单id数组


        if(!$userId){
            return jsonErrorReturn('fail','用户id不能为空');
        }
        if(!empty($menus)){
            $menuArr = implode(',',$menus);
        }else{
            $menuArr = '';
        }
        try {
            DB::beginTransaction();
            $user = DB::table('admin_common_menus')->where('user_id',$userId)->first();
            if (!$user) {
                DB::table('admin_common_menus')->insert(['user_id'=>$userId,'wx_menus'=>$menuArr,'created_at'=>now(),'updated_at'=>now()]);
            }else{
                DB::table('admin_common_menus')->where('user_id',$userId)->update(['wx_menus'=>$menuArr,'updated_at'=>now()]);
            }
            DB::commit();
            return jsonSuccessReturn([], '编辑成功');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage().'->'.$e->getLine());
        }
    }



    /**
     * Notes:查看常用菜单接口
     * User: LJX
     * Date: 2024/1/9
     * Time: 17:09
     * @return \Illuminate\Http\JsonResponse
     */
    public function commonMenu(Request $request)
    {
        $userId = $request->input('id', ''); // 成员id

        if(!$userId){
            return jsonErrorReturn('fail','用户id不能为空');
        }
        $menus = DB::table('admin_common_menus')->where('user_id',$userId)->value('menus');
        if($menus){
            $data=[
                'menus'=>array_map('intval',explode(',',$menus))
            ];
        }else{
            $data=[
                'menus'=>[]
            ];
        }
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:查看微信常用菜单接口
     * User: LJX
     * Date: 2024/1/9
     * Time: 17:09
     * @return \Illuminate\Http\JsonResponse
     */
    public function wxCommonMenu(Request $request)
    {
        $userId = $request->input('id', ''); // 成员id

        if(!$userId){
            return jsonErrorReturn('fail','用户id不能为空');
        }
        $menus = DB::table('admin_common_menus')->where('user_id',$userId)->value('wx_menus');
        if($menus){
            $data=[
                'menus'=>explode(',',$menus)
            ];
        }else{
            $data=[
                'menus'=>[]
            ];
        }
        return jsonSuccessReturn($data);
    }


    public function sendMsg($openid,$status,$name){
        // 发送请求获取 access_token
        $response = Http::get('https://api.weixin.qq.com/cgi-bin/token', [
            'appid' =>  config('sass.wxConfig')['WECHAT_APPID'],
            'secret' => config('sass.wxConfig')['WECHAT_SECRET'],
            'grant_type' => 'client_credential',
        ]);

        // 解析响应获取 access_token
        $result = $response->json();
        if(!isset( $result['access_token'])){
            return jsonErrorReturn('fail', '获取access_token失败！'.$result['errmsg']);
        }

        // 推送消息
        $response = Http::POST('https://api.weixin.qq.com/cgi-bin/message/subscribe/send?access_token='.$result['access_token'], [
            'template_id' => config('sass.wxConfig')['TEMPLATE_ID_register'],
            'page' => '/pages/index',
            'touser' => $openid,
            'data' => [
                'phrase5'=>[
                    'value'=>'注册申请'
                ],
                'phrase34'=>[
                    'value'=>$status
                ],
                'thing57'=>[
                    'value'=>$name
                ],
                'time22'=>[
                    'value'=>date('Y-m-d H:i:s')
                ],
            ],
            'miniprogram_state' => 'trial',
            'lang' => 'zh_CN',
        ]);

        // 解析响应获取 mobile
       return $response->json();
    }


    /**
     * Notes:休假时间接口（回显）
     * User: LJX
     * Date: 2024/3/21
     * Time: 17:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function restTime(Request $request)
    {
        $id = $request->input('user_id', '');
        if ($id) {
            $adminUser = AdminUser::find($id);
            if (!$adminUser) {
                return jsonErrorReturn('fail', '用户不存在！');
            }
            $data = [
                'rest_time' => $adminUser->rest_time,
                'years_time' => (float) $adminUser->years_time
            ];
            return jsonSuccessReturn($data);

        } else {
            return jsonSuccessReturn([], '无效的Id!');

        }

    }

    /**
     * Notes:设置休假时间接口
     * User: LJX
     * Date: 2024/3/21
     * Time: 17:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */

    public function setRest(Request $request)
    {
        // 1. 参数校验
        $validator = Validator::make($request->all(), [
            'user_id'    => 'required|integer',
            'rest_time'  => 'required|numeric|min:0',
            'years_time' => 'required|numeric|min:0',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $id = $request->input('user_id'); // 被修改人 ID
        $rest_time = (float)$request->input('rest_time');
        $yearsTime = (float)$request->input('years_time');

        // 获取当前操作的管理员
        $admin = auth('api')->user();

        // 使用事务保证数据一致性
        DB::beginTransaction();
        try {
            $adminUser = AdminUser::find($id);
            if (!$adminUser) {
                throw new \Exception('用户不存在！');
            }

            $before_rest = (float)$adminUser->rest_time;
            $before_year = (float)$adminUser->years_time;

            // 浮点数安全比较：如果值没有变化，直接返回
            $isRestChanged = abs($before_rest - $rest_time) > 0.00001;
            $isYearChanged = abs($before_year - $yearsTime) > 0.00001;

            if (!$isRestChanged && !$isYearChanged) {
                return jsonSuccessReturn([], '设置成功（数据无变化）!');
            }

            // 更新用户表
            $adminUser->rest_time = $rest_time;
            $adminUser->years_time = $yearsTime;
            $adminUser->updated_at = now();
            if (!$adminUser->save()) {
                throw new \Exception('更新用户数据失败！');
            }

            // 处理调休日志
            if ($isRestChanged) {
                $logData = $this->buildLogData(
                    $id,           // 被修改人 ID
                    $admin->id,    // 操作人 ID
                    1,
                    $before_rest,
                    $rest_time,
                    '调休时间',
                    '小时',
                    $admin->username
                );
                RestTimeLog::create($logData);
            }

            // 处理年假日志
            if ($isYearChanged) {
                $logData = $this->buildLogData(
                    $id,           // 被修改人 ID
                    $admin->id,    // 操作人 ID
                    2,
                    $before_year,
                    $yearsTime,
                    '年假时间',
                    '天',
                    $admin->username
                );
                RestTimeLog::create($logData);
            }

            DB::commit();
            return jsonSuccessReturn([], '设置成功!');

        } catch (\Exception $e) {
            DB::rollBack();
            Log::error("设置调休/年假失败: " . $e->getMessage(), ['user_id' => $id, 'operator_id' => $admin->id ?? 0]);
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * 构建日志数据（抽离重复逻辑）
     */
    private function buildLogData($userId, $operatorId, $fieldType, $beforeValue, $afterValue, $fieldName, $unit, $operatorName)
    {
        $isIncrease = $afterValue > $beforeValue;
        $changeType = $isIncrease ? 1 : 2;
        $changeValue = $isIncrease ? ($afterValue - $beforeValue) : ($beforeValue - $afterValue);
        $note = $isIncrease ? '增加' : '减少';

        return [
            'user_id'      => $userId,       // 被修改人 ID
            'operator_id'  => $operatorId,   // 操作人 ID (新增字段)
            'oa_id'        => 0,
            'field_type'   => $fieldType,
            'change_type'  => $changeType,
            'change_value' => $changeValue,
            'before_value' => $beforeValue,
            'after_value'  => $afterValue,
            'remark'       => "管理员{$operatorName}{$note}{$fieldName}：{$changeValue}{$unit}",
            'created_at'   => now(),
            'updated_at'   => now()
        ];
    }

    /**
     * Notes:获取员工码
     * User: LJX
     * Date: 2026/8/6
     * Time: 15:30
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */

    public function getQrcode()
    {
        $info = auth('api')->user();

        // 构造原始数据（包含中文）
        $data = 'staff|' . md5($info->mobile) . '|' . time() . '|' . $info->username;

        // 生成二维码，指定 UTF-8 编码
        $qrImageData = QrCode::format('png')
            ->size(300)          // 尺寸
            ->margin(2)          // 边距
            ->encoding('UTF-8')  // ★ 关键：指定编码为 UTF-8
            ->generate($data);   // 生成图片二进制

        $base64Qr = base64_encode($qrImageData);
        return jsonSuccessReturn(['qrcode' => $base64Qr]);
    }


    /**
     * Notes:开门接口
     * User: LJX
     * Date: 2026/8/6
     * Time: 15:30
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */

    public function openDoor(Request $request)
    {
        $str = $request->input('code');
        $door = $request->input('door');
// 1. 分割字符串
        $parts = explode('|', $str);

// 2. 校验格式（必须有4个部分）
        if (count($parts) !== 4) {
            throw new \InvalidArgumentException('凭证格式错误');
        }

// 3. 解构赋值
        [$type, $token, $expireAt, $name] = $parts;

// 4. 校验 type 类型
        if ($type !== 'staff') {
            return jsonErrorReturn('fail', '类型错误：必须是 staff 类型！');
        }

// 5. 校验 expireAt 的有效性
        if (!is_numeric($expireAt)) {
            return jsonErrorReturn('fail', '过期时间格式非法！');
        }

// 6. 1分钟超时校验
        $currentTime = time();

// 如果当前时间 大于 过期时间，说明凭证已失效
        if (abs($currentTime - $expireAt) > 60) {
            return jsonErrorReturn('fail', '凭证已过期！');
        }

        $user = AdminUser::where(['username'=>$name,'status'=>1])->first();
        if(!$user){
            return jsonErrorReturn('fail', '非法用户！');
        }

        $sendinfo = [
            'door'=>$door
        ];
        $result = $this->sendDate(1,'1af8433b5637eca4e4e3a793509e981b02bde34dcb3ef3c9', 'post', 'http://10.254.10.5:8899/api/door/open', $sendinfo);
        if (!isset($result['code']) || $result['code'] != 0) {
            return jsonErrorReturn('fail', '门禁开启失败！' . $result['msg']);
        }
        return jsonSuccessReturn([],'开启成功！');
    }



    public function sendDate($type,$token, $method, $url,$data)
    {
        if($type==1){
            Log::info('调了开门接口',['time'=>now()]);
            $client = Http::withHeaders([
                'X-Door-Token' => $token
            ]);
        }else{
            Log::info('调了同步中控接口',['time'=>now()]);
            $client = Http::withHeaders([
                'x-token' => $token
            ]);
        }
        try {
            switch ($method) {
                case 'get':
                    $response = $client->get($url);
                    break;
                case 'post':
                    $response = $client->post($url, $data);
                    break;
                case 'put':
                    $response = $client->put($url, $data);
                    break;
                case 'delete':
                    $response = $client->delete($url . $data['ID']);
                    break;
                case 'patch':
                    $response = $client->patch($url, $data);
                    break;
                default:
                    $response = $client->get($url);
                    break;
            }

            return $response->json();
        } catch (\Exception $e) {
            return ['code' => 500, 'message' => $e->getMessage()];
        }
    }
}
