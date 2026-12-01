<?php

namespace App\Traits;

use App\Services\AdminLogsService;
use Illuminate\Support\Facades\Request;

trait LogsModelChanges
{
    public static function bootLogsModelChanges()
    {
        // 新增
        static::created(function ($model) {
            self::logChange($model, 1, '新增');
        });

        // 更新
        static::updated(function ($model) {
            // 只记录有变化的字段
            $dirty = $model->getDirty();
            if (empty($dirty)) return;

            $original = $model->getOriginal();
            $detailParts = [];
            foreach ($dirty as $field => $newVal) {
                $oldVal = $original[$field] ?? '(空)';
                $detailParts[] = "{$field}: {$oldVal} -> {$newVal}";
            }
            $detail = implode('；', $detailParts);
            self::logChange($model, 2, $detail);
        });

        // 删除
        static::deleted(function ($model) {
            // 删除时仅记录主键和名称等关键信息，可自行构造
            $detail = '删除记录：' . $model->getTable() . ' ID=' . $model->getKey();
            self::logChange($model, 3, $detail);
        });
    }

    protected static function logChange($model, $type, $detail)
    {
        // 从当前请求中获取菜单ID
        $menuId = Request::instance()->attributes->get('menu_id', 0);
        // 获取请求参数（可选）
        $params = Request::all();

        AdminLogsService::record($type, $menuId, $detail, $params);
    }
}