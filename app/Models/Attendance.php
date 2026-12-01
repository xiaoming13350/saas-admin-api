<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class Attendance extends Model
{
    use HasFactory,LogsModelChanges;

    // 定义与菜单表对应的数据表名称
    protected $table = 'attendance';

    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    // 定义模型的可批量赋值属性
    protected $fillable  = [
        'id',
        'user_id',
        'work_date',
        'clock_in',
        'clock_off',
        'work_hours',
        'leave_hours',
        'extra_hours',
        'late_minutes',
        'off_minutes',
        'work_hours_edit',
        'leave_hours_edit',
        'extra_hours_edit',
        'late_minutes_edit',
        'off_minutes_edit',
        'state',
        'created_at',
        'updated_at',
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s'
    ];
}
