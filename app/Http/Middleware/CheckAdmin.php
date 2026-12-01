<?php

namespace App\Http\Middleware;

use App\Models\Department;
use Closure;
use Illuminate\Http\Request;

class CheckAdmin
{
    public function handle(Request $request, Closure $next)
    {
        // 获取管理员信息
        $admin = auth('api')->user();
        // 判断管理员有没有登录
        if (!$admin) {
            // 获取管理员信息
            $teacher = auth('msk')->user();
            if(!$teacher){
                // 提示用户不存在
                return jsonErrorReturn('authError');
            }else{
                if ($teacher->status != 1) {
                    // 提示账户状态异常
                    return jsonErrorReturn('adminExpire');
                }
            }

        }else{
            if ($admin->status != 1) {
                // 提示账户状态异常
                return jsonErrorReturn('adminExpire');
            }else{
                if($admin->state == 1){
                    return jsonErrorReturn('fail','新注册账号尚在审核中，请耐心等待审核！');
                }
                $departStatus = Department::where('id',$admin->department_id)->value('status');
                if($departStatus!=1){
                    // 提示账户所属部门状态异常
                    return jsonErrorReturn('adminExpire2');
                }
            }
        }
        return $next($request);
    }
}
