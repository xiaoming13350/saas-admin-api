<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Role extends Model
{
    use HasFactory,LogsModelChanges;
    // 定义与菜单表对应的数据表名称
    protected $table = 'admin_roles';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    protected $fillable = [
        'name',
        'description',
        'status',
        'super',
        'created_at',
        'updated_at'
    ];
    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s'
    ];


    public function menus()
    {
        return $this->belongsToMany(Menu::class,'admin_role_menus','role_id','menu_id');
    }

    public function wxMenus()
    {
        return $this->belongsToMany(WxMenu::class,'wx_role_menus','role_id','menu_id');
    }

    public function users()
    {
        return $this->belongsToMany(AdminUser::class,'admin_role_users','role_id','user_id');
    }
    public function getCreatedAtAttribute($value)
    {
        return $this->asDateTime($value)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
    }
    public function getUpdatedAtAttribute($value)
    {
        return $this->asDateTime($value)->setTimezone('Asia/Shanghai')->format('Y-m-d H:i:s');
    }
}
