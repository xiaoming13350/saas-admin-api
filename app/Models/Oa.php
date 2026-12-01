<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Oa extends Model
{
    use HasFactory,LogsModelChanges;

    // 定义与菜单表对应的数据表名称
    protected $table = 'oas';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
        'user_id',
        'type',
        'started_at',
        'end_at',
        'duration',
        'notes',
        'img_url',
        'tool',
        'created_at',
        'updated_at',
        'status',
        'from',
        'to',
        'mate',
        'started_day',
        'end_day',
        'refuse',
        'approver',
        'step',
        'is_approve',
        'apm1',
        'apm2'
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
