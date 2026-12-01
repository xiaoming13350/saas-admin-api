<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Auth;
use Illuminate\Notifications\Notifiable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;
use App\Traits\LogsModelChanges;

class AdminUser extends Auth implements JWTSubject
{
    use HasFactory, Notifiable,LogsModelChanges;

    protected $fillable = [
        'username',
        'mobile',
        'password',
        'department_id',
        'role_id',
        'third_auth',
        'birthday',
        'position',
        'email',
        'sex',
        'status',
        'state',
        'entry_time',
        'leave_time',
        'created_at',
        'updated_at',
        'open_id',
        'approve_status',
        'repair_approver',
        'inner_approver',
        'public_approver',
        'rest_time',
        'years_time',
        'schedule_id',
        'menu_ids',
        'wx__menu_ids',
        'regular',
    ];
    // 定义模型的可批量赋值属性

    protected $hidden = [
        'password', 'remember_token',
    ];

    protected $casts = [
        'created_at' => 'datetime:Y-m-d H:i:s',
        'updated_at' => 'datetime:Y-m-d H:i:s',
        'entry_time' => 'date:Y-m-d',
        'leave_time' => 'date:Y-m-d',
        'props' => 'object',
    ];

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            'id'=>$this->id,
            'username'=>$this->username
        ];
    }

    public function hasMenuPermission($menuId)
    {

        // 检查用户是否有访问该菜单的权限
        if ($this->menus()->where('id', $menuId)->exists()) {
            return true;
        } else {
            return false;
        }
    }

    public function hasWxMenuPermission($menuId)
    {

        // 检查用户是否有访问该菜单的权限
        if ($this->wxMenus()->where('id', $menuId)->exists()) {
            return true;
        } else {
            return false;
        }
    }

    // 定义与Department模型的关联关系
    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id', 'id');
    }

   // 定义与Role模型的关联关系
    public function role()
    {
        return $this->belongsTo(Role::class, 'role_id', 'id');
    }


    public function menus()
    {
        return $this->belongsToMany(Menu::class, 'admin_user_menus', 'user_id', 'menu_id');
    }

    public function wxMenus()
    {
        return $this->belongsToMany(WxMenu::class, 'admin_user_wx_menus', 'user_id', 'menu_id');
    }

    public function getMenuTree()
    {
        $menus = $this->menus()->where(['status'=>1]) ->with(['route' => function ($query) {
            $query->select(['id', 'name', 'route', 'alwaysShow', 'noCache']);
        }])
            ->select(['id', 'parent_id', 'path', 'title', 'icon', 'component','props'])
            ->orderBy('order', 'asc')->get()->toArray();
        foreach ($menus as &$val) {
            $val['name'] = $val['path'];
            $val['component_id']= $val['component'];
            if ($val['parent_id'] == 0) {
                $val['path'] = '/' . $val['path'];
            }
            $alwaysShow = false;
            $noCache = false;
            if ($val['component'] == 0) {
                $val['component'] = '#';
            } else {
                $val['component'] = isset($val['route']['route'])?$val['route']['route']:'';
                $alwaysShow = $val['route']['alwaysShow'] ? true :  false;
                $noCache = $val['route']['noCache'] ? true :  false;
            }

            $val['meta'] = [
                'title'=>$val['title'],
                'icon'=>$val['icon'],
                'alwaysShow'=> $alwaysShow,
                'noCache'=> $noCache
            ];
            // 确保 props 是数组或对象形式
            if (is_string($val['props'])) {
                $val['props'] = json_decode($val['props'], true);
            }
            unset($val['title'],$val['icon'],$val['route'],$val['pivot']);
        }
        return $this->buildMenuTree($menus);
    }

    public function getWxMenuTree()
    {
        $menus = $this->wxMenus()->where(['status'=>1])->select('id', 'parent_id','title', 'menu', 'path')->get()->toArray();
        return $this->buildMenuTree($menus);
    }

    private function buildMenuTree($menus, $parentId = null)
    {
        $tree = [];
        foreach ($menus as $menu) {
            if ($menu['parent_id'] == $parentId) {
                $children = $this->buildMenuTree($menus, $menu['id']);
                if ($children) {
                    $menu['children'] = $children;
                }
                $tree[] = $menu;
            }
        }
        return $tree;
    }
}
