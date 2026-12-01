<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserMenu extends Model
{
    use HasFactory;
    // 定义与菜单表对应的数据表名称
    protected $table = 'admin_user_menu';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';

    protected $fillable = [
        'user_id',
        'menu_id',
    ];
}
