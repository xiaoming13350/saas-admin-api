<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RepairConfig extends Model
{
    use HasFactory;

    // 定义与菜单表对应的数据表名称
    protected $table = 'repair_configs';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
        'id',
        'type',
        'manager',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s'
    ];
}
