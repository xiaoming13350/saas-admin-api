<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Menu extends Model
{

    use HasFactory,LogsModelChanges;
    // 定义与菜单表对应的数据表名称
    protected $table = 'admin_menus';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';

    // 定义模型的可批量赋值属性
    protected $fillable = [
        'title',
        'parent_id',
        'order',
        'title',
        'path',
        'component',
        'icon',
        'uri',
        'props',
        'created_at',
        'updated_at',
        'status'
        // ...
    ];

    // 定义菜单模型的关联关系en ,
    public function parent()
    {
        return $this->belongsTo(Menu::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(Menu::class, 'parent_id')->select(['id', 'parent_id', 'menu', 'path','title','icon','component','props']);
    }

    public function users()
    {
        return $this->belongsToMany(AdminUser::class, 'admin_user_menus', 'menu_id', 'user_id');
    }

    // 定义与AdminUser模型的关联关系
    public function route()
    {
        return $this->belongsTo(Route::class, 'component', 'id');
    }
}
