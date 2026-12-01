<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\WxMenu;

class CheckWxMenuPermission
{
    public function handle(Request $request, Closure $next)
    {
        // 获取管理员信息
        $admin = auth('api')->user();

        // 获取菜单
        $path = $request->path();
        $menuId = 0;
        $menu = '';
        $menuArr = ['menu','assetType','placeType','assetSupplier','departmentType','upload','clock']; //菜单验证白名单
        if(!empty($path)){
            $pathArr = explode('/', $path);
            $menu = $pathArr[2];
            $menuId = WxMenu::where(['uri'=>$menu])->value('id');
        }
       if(!in_array($menu,$menuArr)){

           // 验证用户是否有访问该菜单的权限
           if (!$admin->hasWxMenuPermission($menuId)) {

               return jsonErrorReturn('authorityError');
           }
       }

        return $next($request);
    }
}

