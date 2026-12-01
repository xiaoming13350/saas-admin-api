<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\AdminLogs;



class LogsController extends Controller
{
    /**
     * Notes:操作日志列表
     * User: LJX
     * Date: 2026/9/4
     * Time: 15:03
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);
        $userId = $request->input('user_id', '');
        $menuId = $request->input('menu_id', '');
        $type = $request->input('type', '');
        $startTime = $request->input('startTime', '');
        $endTime = $request->input('endTime', '');
        $query = AdminLogs::query();
        if ($userId) {
            $query->where('id', $userId);
        }

        if($menuId){
            $query->where('module', $menuId);
        }
        if($type){
            $query->where('type', $type);
        }

        // 时间范围：只有同时传入开始和结束才生效
        if ($startTime && $endTime) {
            // 可增加格式校验（可选）
            if ($startTime > $endTime) {
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }
            $query->whereBetween('created_at', [$startTime, $endTime]);
        }

        $total = $query->whereNot('module',0)->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $list = $query->whereNot('module',0)->orderBy('created_at','desc')->get();
        $data = [
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];
        return jsonSuccessReturn($data);

    }

    public function create(Request $request){
        $user_id = $request->input('user_id', '');
        $module = $request->input('module', '');
        $type = $request->input('type', '');
        $params = $request->input('params', '');
        $ip = $request->input('ip', '');
        $sys_id = $request->input('sys_id', 2);
        $info = [
            'user_id'=>$user_id,
            'module'=>$module,
            'type'=>$type,
            'params'=>$params,
            'ip'=>$ip,
            'sys_id'=>$sys_id,
            'created_at'=>now(),
            'updated_at'=>now()
        ];
        try {
            DB::beginTransaction();
            if (AdminLogs::create($info)) {
                DB::commit();
                return jsonSuccessReturn([], '添加成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '添加失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

}
