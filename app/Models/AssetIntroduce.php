<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\LogsModelChanges;

class AssetIntroduce extends Model
{
    use HasFactory,LogsModelChanges;

    protected $table = 'assets_introduce';
    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    protected $fillable = [
        'asset_id',
        'created_at',
        'updated_at',
        'name_en',
        'introduction',
        'introduction_en',
        'play',
        'play_en',
        'exhibit_url',
        'scene_url',
        'target',
        'target_en',
        'display',
        'display_en',
        'science',
        'science_en',
        'experience',
        'experience_en',
        'effect_url',
        'audio_url',
        'audio_en_url'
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
