<?php

namespace App\Services;

use App\Models\AdminLogs;
use Illuminate\Support\Facades\Log;


class AdminLogsService
{

    public static function record($type, $menuId, $detail, $params = [], $sysId = 1)
    {
        try {
            $admin = auth('api')->user();
            AdminLogs::create([
                'user_id'    => $admin->id,
                'module'     => $menuId,
                'type'       => $type,
                'detail'     => $detail,
                'params'     => json_encode($params, JSON_UNESCAPED_UNICODE),
                'ip'         => request()->getClientIp(),
                'sys_id'     => $sysId,
            ]);
        } catch (\Exception $e) {
            Log::error('AdminLogs record failed: ' . $e->getMessage());
        }
    }
}
