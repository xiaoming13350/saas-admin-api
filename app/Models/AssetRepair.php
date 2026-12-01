<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class AssetRepair extends Model
{
    use HasFactory,LogsModelChanges;
    // 定义与菜单表对应的数据表名称
    protected $table = 'asset_repairs';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable = [
        'asset_name',
        'asset_id',
        'applicant',
        'report_content',
        'cost',
        'report_img',
        'repairer',
        'repair_content',
        'real_cost',
        'broken',
        'level',
        'type',
        'interact',
        'unit',
        'approver',
        'approved_at',
        'repair_start_at',
        'repair_end_at',
        'refuse',
        'status',
        'state',
        'step',
        'created_at',
        'updated_at',
        'is_approve'
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'approved_at' => 'datetime:Y-m-d H:i:s',
        'repair_start_at' => 'datetime:Y-m-d H:i:s',
        'repair_end_at' => 'datetime:Y-m-d H:i:s',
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
