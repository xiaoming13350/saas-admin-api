<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Asset extends Model
{
    use HasFactory,LogsModelChanges;

    protected $table = 'assets';
    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    protected $fillable = [
        'name',
        'type',
        'code',
        'model',
        'brand',
        'unit',
        'parameter',
        'price',
        'bought_at',
        'supplier',
        'supplier_mobile',
        'place_id',
        'position',
        'department_id',
        'repair_num',
        'manager',
        'started_at',
        'status',
        'state',
        'notes',
        'max_count',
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

    // 定义与AdminUser模型的关联关系
    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class, 'manager', 'id');
    }
    // 定义与PlaceType模型的关联关系
    public function assetType()
    {
        return $this->belongsTo(PlaceType::class, 'type', 'id');
    }

}
