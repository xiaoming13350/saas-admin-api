<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Auth;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

class Teachers extends Auth implements JWTSubject
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'id',
        'teacherId',
        'teacherName',
        'password',
        'open_id',
        'remember_token',
        'mobileNum',
        'dept_id',
        'birthDate',
        'inDate',
        'inComDate',
        'teacherState',
        'sex',
        'grandDegree',
        'status',
        'created_at',
        'updated_at'
    ];
    // 定义模型的可批量赋值属性

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
        'inDate' => 'date:Y-m-d',
        'inComDate' => 'date:Y-m-d',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            'id' => $this->id,
            'teacherName' => $this->teacherName
        ];
    }
}
