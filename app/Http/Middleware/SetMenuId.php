<?php

// app/Http/Middleware/SetMenuId.php
namespace App\Http\Middleware;

use Closure;

class SetMenuId
{
    public function handle($request, Closure $next)
    {
        // 从前端请求中获取菜单ID（约定参数名为 menu_id）
        $menuId = $request->input('menu_id') ?? 0;
        // 存入请求属性，方便后续在模型事件中获取
        $request->attributes->set('menu_id', $menuId);
        return $next($request);
    }
}