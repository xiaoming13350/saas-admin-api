<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Daily extends Model
{
    use HasFactory,LogsModelChanges;

    // 定义与菜单表对应的数据表名称
    protected $table = 'daily';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
        'applicant',
        'status',
        'created_at',
        'updated_at',
        'approver',
        'step',
        'report_date',
        'weather',
        'tkdwc_worker',
        'czjyz_worker',
        'mlxjy_worker',
        'yjdsj_worker',
        'cxmgc_worker',
        'qmyy_worker',
        'fourdyy_worker',
        'devices',
        'device_broken',
        'device_intact',
        'safety',
        'hygiene',
        'place_desc',
        'edu_activity',
        'services',
        'promotions',
        'training',
        'flows',
        'flow_am',
        'flow_pm',
        'flow_all_place',
        'flow_all_cinema',
        'custom_all',
        'check_all',
        'check_all_in'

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
}
