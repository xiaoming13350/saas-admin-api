<?php

namespace App\Services;

use App\Models\Menu;
use App\Models\Route;

class MenuService
{
    /**
     * Notes:业务路由列表
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:13
     * @return array
     */
    public function routeList()
    {
        $list = Route::orderBy('id', 'asc')->get();
        $data = [
            'list' => $list,
            'total' => 0,
            'page' => 0,
            'limit' => 0,
        ];

        return $data;
    }

    /**
     * Notes:菜单列表
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:27
     * @return array
     */
    public function list()
    {
        $Menus = $this->getAllCategories();
        return $Menus;
    }


    /**
     * Notes:菜单详情
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:27
     * @return array
     */
    public function info($id)
    {
        $Menu = Menu::select(['id', 'parent_id', 'path', 'title', 'icon', 'component','props'])->find($id);
        return $Menu;
    }

    /**
     * Notes:新增/修改菜单
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function createOrUpdate($info)
    {
        if (isset($info['id']) && $info['id']) {
            $menu = Menu::find($info['id']);
            $bool = $menu->update($info);//编辑菜单
        } else {
            $bool = Menu::create($info); // 新增菜单
        }
        return (bool) $bool;

    }

    public function editOrder($menuOrder)
    {

        foreach ($menuOrder as $key => $menuId) {
            $bool = Menu::where('id', $menuId)->update(['order' => $key + 1]);
            if (!$bool) {
                return false;
            }
        }
        return true;
    }

    /**
     * Notes:获取下级菜单
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:51
     * @param $parentId
     * @return mixed
     */
    private function getAllCategories($parentId = 0)
    {
        $categories = Menu::where(['parent_id' => $parentId, 'status' => 1])
            ->with(['route' => function ($query) {
                $query->select(['id', 'name', 'route', 'alwaysShow', 'noCache']);
            }])
            ->select(['id', 'parent_id', 'path', 'title', 'icon', 'component','props'])
            ->orderBy('order', 'asc')
            ->get();

        foreach ($categories as &$val) {
            $val->name = $val->path;
            $val->component_id = $val->component;
            if ($val->parent_id == 0) {
                $val->path = '/' . $val->path;
            }
            $alwaysShow = false;
            $noCache = false;
            if ($val->component == 0) {
                $val->component = '#';
            } else {
                $val->component = $val->route->route;
                $alwaysShow = $val['route']['alwaysShow'] ? true :  false;
                $noCache = $val['route']['noCache'] ? true :  false;
            }

            $val['meta'] = [
                'title'=>$val['title'],
                'icon'=>$val['icon'],
                'alwaysShow'=> $alwaysShow,
                'noCache'=> $noCache
            ];
            unset($val['title'],$val['icon'],$val['route']);
        }

        $categories->each(function ($category) {
            $category->children = $this->getAllCategories($category->id);
        });

        return $categories;
    }
}
