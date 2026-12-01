<?php

namespace App\Http\Controllers;

use App\Models\Menu;
use App\Models\WxMenu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Services\MenuService;

class MenuController extends Controller
{

    /**
     * @var \App\Services\MenuService
     */
    protected $menuService;

    /**
     * @param \App\Services\MenuService $menuService
     */
    public function __construct(MenuService $menuService)
    {
        $this->menuService = $menuService;
    }

    /**
     * Notes:小程序列表接口
     * User: LJX
     * Date: 2024/12/25
     * Time: 16:11
     * @return \Illuminate\Http\JsonResponse
     */
    public function wxList()
    {
        $Menus = WxMenu::getAllCategories();

        return jsonSuccessReturn($Menus);
    }


    /**
     * Notes:菜单列表
     * User: LJX
     * Date: 2024/12/25
     * Time: 15:26
     * @return \Illuminate\Http\JsonResponse
     */
    public function index()
    {
        $data = $this->menuService->list();
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 新增接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function create(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required'
        ], [
            'title.required' => '名称不能为空'
        ]);


        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'title' => $request->input('title'),
            'parent_id' => $request->input('parent_id'),
            'path' => $request->input('path'),
            'component' => $request->input('component'),
            'props' => $request->input('props'),
            'icon' => $request->input('icon'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        try {
            DB::beginTransaction();
            $bool = $this->menuService->createOrUpdate($info);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '创建成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '创建失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:查看接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function show(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $Menu = $this->menuService->info($id);
            if ($Menu) {
                return jsonSuccessReturn($Menu);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

    }

    /**
     * Notes: 更新接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function update(Request $request)
    {
        $id = $request->input('id', '');
        $Menu = Menu::find($id);
        if (!$Menu) {
            return jsonErrorReturn('fail', '菜单不存在！');
        }

        $validator = Validator::make($request->all(), [
            'title' => 'required'
        ], [
            'title.required' => '名称不能为空'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $info = [
            'id' => $id,
            'title' => $request->input('title'),
            'parent_id' => $request->input('parent_id'),
            'path' => $request->input('path'),
            'component' => $request->input('component'),
            'props' => $request->input('props'),
            'icon' => $request->input('icon'),
            'status' => 1,
            'updated_at' => now()
        ];

        try {
            DB::beginTransaction();
            $bool = $this->menuService->createOrUpdate($info);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '编辑成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '编辑失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:删除接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {
            $Menu = Menu::find($id);
            if (!$Menu) {
                return jsonErrorReturn('fail', '菜单不存在！');
            }
            $info = [
                'id' => $id,
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();
                $bool = $this->menuService->createOrUpdate($info);
                if ($bool) {
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }

    /**
     * Notes:排序编辑
     * User: LJX
     * Date: 2024/3/4
     * Time: 10:08
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function editOrder(Request $request)
    {
        $menuOrder = $request->input('menu_order');
        if(!is_array($menuOrder)){
            return jsonErrorReturn('fail', '请传入数组！');
        }
        try {
            DB::beginTransaction();
            $bool = $this->menuService->editOrder($menuOrder);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '编辑成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '编辑失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:临时测试迈可硕菜单
     * User: LJX
     * Date: 2024/12/10
     * Time: 10:29
     * @return \Illuminate\Http\JsonResponse
     */

    public function mksMenu()
    {
        $params = [
            'nt'=>time(),
            'uid'=>1,
        ];

        $appid = config('sass.mks_appid');
        $key = config('sass.mks_appsecret');
        $url = config('sass.mks_send_api')['menu'];
        $paramString = mks_aes_encrypt(json_encode($params), $key);
        $result = mks_send_date($appid,$url,$paramString);
        $data = json_decode(mks_aes_decrypt($result['mval'],$key),true) ;
        return jsonSuccessReturn($data);
    }

}
