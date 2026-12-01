<?php

namespace App\Http\Controllers;

use App\Models\Place;
use Illuminate\Http\Request;
use App\Models\Guard;
use Illuminate\Support\Facades\DB;


class GuardController extends Controller
{
    /**
     * Notes: 列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $username = $request->input('username', '');
        $started_at = $request->input('started_at');
        $end_at = $request->input('end_at');

        $query = Guard::query();
        if (!empty($username)) {
            $query->where('username', 'like', "%{$username}%");
        }
        if ($started_at > $end_at) {
            return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
        }
        if (!empty($started_at)) {
            $query->where('created_at', '>=', $started_at);
        }
        if (!empty($end_at)) {
            $query->where('created_at', '<=', $end_at);
        }
        if (!empty($page) && !empty($limit)) {
            $query->forPage($page, $limit);
        }
        $Guard = $query->orderBy('created_at','desc')->get()->toArray();
        foreach ($Guard as &$val){
            $val['place_name'] = Place::where('id',$val['place_id'])->value('name');
        }
        $total = count($Guard);

        $data = [
            'list' => $Guard,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:巡检接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function check(Request $request)
    {
        $placeId = $request->input('place_id', '');
        if ($placeId) {
            $Place = Place::find($placeId);
            if (!$Place) {
                return jsonErrorReturn('fail', '场地不存在！');
            }
            $userInfo = auth('api')->user();
            $info = [
                'user_id' => $userInfo->id,
                'username' => $userInfo->username,
                'place_id' => $placeId,
                'created_at' => now()
            ];
            try {
                DB::beginTransaction();
                if (Guard::create($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '巡检完成');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '提交失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '场地id不能为空！');
        }
    }


}
