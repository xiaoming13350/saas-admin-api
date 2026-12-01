<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class WxMenu extends Model
{

    use HasFactory,LogsModelChanges;
    // 定义与菜单表对应的数据表名称
    protected $table = 'wx_menus';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';

    // 定义模型的可批量赋值属性
    protected $fillable = [
        'title',
        'url',
        'parent_id',
        // ...
    ];

    // 定义菜单模型的关联关系en ,
    public function parent()
    {
        return $this->belongsTo(WxMenu::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(WxMenu::class, 'parent_id')->select(['id', 'parent_id','title', 'menu', 'path']);
    }
    public static function getAllCategories($parentId = 0)
    {
        $categories = WxMenu::with('children')->where('parent_id', $parentId)->select(['id', 'parent_id','title', 'menu', 'path'])->get();

        $categories->each(function ($category) {
            $category->children = WxMenu::getAllCategories($category->id);
        });

        return $categories;
    }
    public function users()
    {
        return $this->belongsToMany(AdminUser::class, 'admin_user_wx_menus', 'menu_id', 'user_id');
    }
}
