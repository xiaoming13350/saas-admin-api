<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Place extends Model
{
    use HasFactory;
    use LogsModelChanges;
    protected $table = 'places';
    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    protected $fillable = [
        'name',
        'floor',
        'type',
        'area',
        'max_people',
        'is_open',
        'is_show',
        'price',
        'manager',
        'team_approver',
        'img_url',
        'description',
        'inner_manager',
        'public_manager',
        'inner_reservation',
        'inner_reservation_days',
        'inner_open_days' ,
        'status',
        'name_en',
        'description_en',
        'alarm_customer',
        'full_customer'
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s'
    ];

    // 定义与AdminUser模型的关联关系
    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class, 'manager', 'id');
    }
    // 定义与PlaceType模型的关联关系
    public function placeType()
    {
        return $this->belongsTo(PlaceType::class, 'type', 'id');
    }

    public function assets()
    {
        return $this->hasMany(Asset::class, 'place_id');
    }

    public function latestFlow()
    {
        return $this->hasOne(OriginFlow::class)->latest('reportBeginTime');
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
