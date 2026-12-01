<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RoleUser extends Model
{
    use HasFactory;

    // 定义与菜单表对应的数据表名称
    protected $table = 'admin_role_users';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';

    protected $fillable = [
        'role_id',
        'user_id',
    ];
}
