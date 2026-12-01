<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Schedule;
use Illuminate\Support\Facades\DB;
use DateTime;

class ScheduleService
{
    /**
     * Notes:排班列表
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:07
     * @param $param
     * @return array
     */
    public function list($param)
    {
        $query = Schedule::query();
        if (!empty($param['name'])) {
            $query->where('name', 'like', "%{$param['name']}%");
        }
        if (!empty($param['status'])) {
            $query->where('status', $param['status']);
        } else {
            $query->whereIn('status', [1, 3]);
        }
        $total = $query->count();
        if (!empty($param['page']) && !empty($param['limit'])) {
            $query->forPage($param['page'], $param['limit']);
        }
        $list = $query->orderBy('updated_at', 'desc')->get();
        if ($total > 0) {
            foreach ($list as &$item) {
                if($item->member){
                    $item->member = explode(',', $item->member);
                    $item->user_count = count($item->member);
                }else{
                    $item->member = [];
                    $item->user_count = 0;
                }
                if ($item->work_days) {
                    $item->work_days = array_map('intval', explode(',', $item->work_days));
                } else {
                    $item->work_days = [];
                }
            }
        }

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => intval($param['page']),
            'limit' => intval($param['limit'])
        ];
        return $data;
    }

    /**
     * Notes:内部预约详情
     * User: LJX
     * Date: 2024/3/12
     * Time: 14:11
     * @param $id
     * @return mixed
     */
    public function info($id)
    {
        $Schedule = Schedule::find($id);
        if ($Schedule) {
            if ($Schedule->work_days) {
                $Schedule->work_days = explode(',', $Schedule->work_days);
            } else {
                $Schedule->work_days = [];
            }
            if ($Schedule->member) {
                $Schedule->member = explode(',', $Schedule->member);
            } else {
                $Schedule->member = [];
            }
        }
        return $Schedule;

    }


    public function createOrUpdate($info)
    {
        if (isset($info['id']) && $info['id']) {
            $Schedule = Schedule::find($info['id']);
            $bool = $Schedule->update($info);//编辑菜单
        } else {
            $bool = Schedule::create($info); // 新增菜单
        }
        return $bool;

    }
}
