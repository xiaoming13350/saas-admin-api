<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class AssetType extends Model
{
    use HasFactory,LogsModelChanges;
    // 定义与菜单表对应的数据表名称
    protected $table = 'asset_types';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
        'name',
        'status',
        'parent_id',
        'created_at',
        'updated_at'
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

    public function parent()
    {
        return $this->belongsTo(AssetType::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(AssetType::class, 'parent_id')->select(['id','name','parent_id']);
    }
    public static function getAllCategories($parentId = 0)
    {
        $categories = AssetType::where(['parent_id'=>$parentId,'status'=>1])->select(['id','name','parent_id'])->get();

        $categories->each(function ($category) {
            $category->children = AssetType::getAllCategories($category->id);
        });

        return $categories;
    }
}
