<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Route extends Model
{

    use HasFactory;
    // 定义与菜单表对应的数据表名称
    protected $table = 'admin_routes';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';

    // 定义模型的可批量赋值属性
    protected $fillable = [
        'name',
        'route',
        'alwaysShow',
        'noCache'
        // ...
    ];

}
