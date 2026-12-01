<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Feedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;


class FeedbackController extends Controller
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
        $name = $request->input('username', '');
        $mobile = $request->input('mobile', '');
        $title = $request->input('title', '');

        $query = Feedback::query();
        if (!empty($title)) {
            $query->where('title', 'like', "%{$title}%");
        }
         if (!empty($name)) {
            $query->where('username', 'like', "%{$name}%");
        }
        if (!empty($mobile)) {
            $query->where('mobile', 'like', "%{$mobile}%");
        }
        $total = $query->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $list = $query->orderBy('created_at', 'desc')->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$val) {
                if($val['user_id']){
                    $val['handler'] = AdminUser::where('id', $val['user_id'])->value('username');
                }else{
                    $val['handler'] = '';
                }
            }
        }
        $data = [
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit),
        ];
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
            'title' => 'required',
            'content' => 'required'

        ], [
            'title.required' => '标题不能为空',
            'content.required' => '问题内容不能为空'

        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'title' => $request->input('title'),
            'content' => $request->input('content'),
            'username' => $request->input('username'),
            'mobile' =>$request->input('mobile'),
            'img_url' => $request->input('img_url'),
            'status' => 1,
            'created_at' => now()
        ];
        try {
            DB::beginTransaction();
            $bool = Feedback::create($info);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn(['id'=>$bool->id], '感谢您的建议');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '提交失败！');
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
            $Device = Feedback::find($id);
            if ($Device) {
                return jsonSuccessReturn($Device);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

    }

    /**
     * Notes: 处理接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function deal(Request $request)
    {
        $id = $request->input('id', '');
        $feedback = Feedback::find($id);
        if (!$feedback) {
            return jsonErrorReturn('fail', '该信息不存在！');
        }

        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $info = [
            'user_id' => $admin->id,
            'status' => 2,
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if ($feedback->update($info)) {
                DB::commit();
                return jsonSuccessReturn([], '处理成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '处理失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }



}
