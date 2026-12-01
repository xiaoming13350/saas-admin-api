<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use PHPOpenSourceSaver\JWTAuth\Facades\JWTAuth;
use PHPOpenSourceSaver\JWTAuth\Exceptions\JWTException;
class CheckTeam
{
    public function handle(Request $request, Closure $next)
    {
        try {
            // 获取请求中的 token
            $token = $request->bearerToken();

            if (!$token) {
                return response()->json(['error' => '缺少 Token'], 401);
            }

            // 设置 token
            $jwtToken = JWTAuth::setToken($token);

            // 解码 token，忽略声明
            $payload = $jwtToken->getPayload();

            return $next($request);
        } catch (JWTException $e) {
            return response()->json(['error' => 'Token 解析失败: ' . $e->getMessage()], 401);
        }

    }
}
