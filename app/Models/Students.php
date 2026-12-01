<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Students extends Model
{
    use HasFactory;


    protected $table = 'students';
    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    protected $fillable = [
        'student_id',
        'name',
        'img_url',
        'identification_type',
        'identification_number',
        'birth_date',
        'sex',
        'grade',
        'status',
        'created_at',
        'updated_at'
    ];
    // 定义模型的可批量赋值属性

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
    ];

}
