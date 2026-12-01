<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class ReservationConfig extends Model
{
    use HasFactory,LogsModelChanges;

    // 定义与菜单表对应的数据表名称
    protected $table = 'reservation_config';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
        'id',
        'type',
        'start_at',
        'end_at',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'start_at' => 'datetime:H:i',
        'end_at' => 'datetime:H:i',
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s'
    ];
}
