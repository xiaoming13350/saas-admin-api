<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use App\Traits\LogsModelChanges;

class Department extends Model
{
    use HasFactory,LogsModelChanges;

    protected $table = 'departments';
    // 定义与菜单表对应的主键名称
    protected $primaryKey = 'id';
    protected $fillable = [
        'name',
        'type',
        'manager',
        'parent_id',
        'place_id',
        'status',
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
        return $this->belongsTo(Department::class, 'parent_id');
    }

    /**获取顶级父级id
     * Notes:
     * User: LJX
     * Date: 2024/1/5
     * Time: 11:13
     * @return mixed
     */
    public static function topParentId($sonId)
    {
        $ancestor = Department::find($sonId);

        while ($ancestor->parent_id) {
            $ancestor = self::topParentId($ancestor->parent_id);
        }
        return $ancestor;
    }

    /**
     * Notes:获取上级部门数组
     * User: LJX
     * Date: 2024/8/15
     * Time: 9:15
     * @param $sonId
     * @return array
     */
    public static function getParentIds($sonId)
    {
        $ids = [];
        $ancestor = Department::find($sonId);

        while ($ancestor) {
            $ids[] = $ancestor->id; // 添加当前部门 ID
            $ancestor = $ancestor->parent_id ? Department::find($ancestor->parent_id) : null; // 获取上级部门
        }

        return $ids; // 返回从近到远的部门 ID 数组
    }

    /**寻找上级部门的配置
     * Notes:
     * User: LJX
     * Date: 2024/8/15
     * Time: 9:27
     * @param $sonId
     */
    public static function getParentConfig($sonId, $type)
    {
        $ancestor = Department::find($sonId);

        while ($ancestor) {
            $parentConfigId = Approval::where(['department_id' => $ancestor->id, 'type' => $type, 'status' => 1])->value('id');

            if ($parentConfigId) {
                return $parentConfigId; // 找到配置，返回
            }

            // 获取上级部门
            $ancestor = $ancestor->parent_id ? Department::find($ancestor->parent_id) : null;
        }

        return 0; // 如果没有找到配置，返回 null
    }


    public function children()
    {
        return $this->hasMany(Department::class, 'parent_id','id')->select(['id', 'name', 'parent_id']);
    }
    public static function getAllCategories($parentId = 0,$type=0,$thirdDepartType=2,$month=1)
    {
        $categories = Department::where(['parent_id'=>$parentId,'status'=>1])->select(['id','name','parent_id','type'])->get();
        foreach($categories as $val){
            $val->is_third = (isset($val->type, $thirdDepartType) && $val->type === $thirdDepartType) ? 1 : 0;
        }
        if($type!=0){
            foreach ($categories as $val){
                if($type==2){
                    $userList = AdminUser::where(['department_id'=>$val->id,'status'=>1])->select(['id','username','schedule_id'])->get();
                    foreach ($userList as $item){
                        $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$item->id])
                            ->where('month', $month)
                            ->first();

                        if (!$schedule) {
                            $item->schedule_id = 0;
                            $item->schedule_name = '';
                        }else{
                            $item->schedule_id = $schedule->id;
                            $item->schedule_name = $schedule->name;
                        }
                    }
                }else{
                    $userList = AdminUser::where(['department_id'=>$val->id,'status'=>1])->select(['id','username'])->get();
                }
                $val->user_list = $userList;
            }
        }
        $categories->each(function ($category) use ($type,$thirdDepartType,$month) {
            $category->children = self::getAllCategories($category->id,$type,$thirdDepartType,$month);
        });

        return $categories;
    }

    public static function allChildrenIds($parentId)
    {
        $depart = Department::find($parentId);
        $childrenIds = [$depart->id];
        self::retrieveAllChildrenIds($depart, $childrenIds);
        return $childrenIds;
    }

    public static function retrieveAllChildrenIds($department, &$childrenIds)
    {
        $directChildrenIds = $department->children()->pluck('id')->toArray();
        $childrenIds = array_merge($childrenIds, $directChildrenIds);
        foreach ($department->children as $child) {
            self::retrieveAllChildrenIds($child, $childrenIds);
        }
    }

    // 定义与AdminUser模型的关联关系
    public function adminUser()
    {
        return $this->belongsTo(AdminUser::class, 'manager', 'id');
    }
    // 定义与DepartmentTyper模型的关联关系
    public function departmentType()
    {
        return $this->belongsTo(DepartmentType::class, 'type', 'id');
    }
}
