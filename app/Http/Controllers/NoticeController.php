<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\Notice;



class NoticeController extends Controller
{
    /**
     * Notes:详情接口
     * User: LJX
     * Date: 2026/7/20
     * Time: 14:35
     * @return \Illuminate\Http\JsonResponse
     */
    public function show()
    {
        $data = Notice::find(1);
        if ($data) {
            return jsonSuccessReturn($data);
        } else {
            return jsonErrorReturn('fail', '配置不存在！！！');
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
        $notice = Notice::find(1);
        $validator = Validator::make($request->all(), [
            'content' => 'required',
            'status' => 'required'

        ], [
            'content.required' => '通知不能为空',
            'status.required' => '状态不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'content' => $request->input('content'),
            'status' => $request->input('status'),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();
            if ($notice->update($info)) {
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
}
