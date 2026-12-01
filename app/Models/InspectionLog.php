<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class InspectionLog extends Model
{
    use HasFactory,LogsModelChanges;

    // 定义与菜单表对应的数据表名称
    protected $table = 'inspection_logs';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
            'user_id',
            'asset_name',
            'asset_id',
            'inspection_id',
            'inspection_name',
            'inspection_type',
            'asset_status',
            'content',
            'img_url',
            'created_at',
            'updated_at',
            'status'
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s'
    ];

    public function getCreatedAtAttribute($value)
    {
        return $this->asDateTime($value)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
    }
    public function getUpdatedAtAttribute($value)
    {
        return $this->asDateTime($value)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
    }
}
