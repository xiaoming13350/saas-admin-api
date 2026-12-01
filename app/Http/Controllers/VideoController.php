<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use App\Models\Video;



class VideoController extends Controller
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
        $name = $request->input('name', '');

        $query = Video::query();
        if (!empty($name)) {
            $query->where('name', 'like', "%{$name}%");
        }
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $list = $query->where('status', 1)->orderBy('created_at','desc')->get(['id', 'name','url','updated_at'])->toArray();
        $total = count($list);
        $data = [
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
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
            'name' => [
                'required',
                Rule::unique('edu_video')->where(function ($query) {
                    $query->where('status', 1);
                })],
            'url' => 'required'

        ], [
            'name.required' => '名称不能为空',
            'name.unique' => '该名称已存在',
            'url.required' => '视频地址不能为空'

        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'url' => $request->input('url'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        try {
            DB::beginTransaction();
            $bool = Video::create($info);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn(['id'=>$bool->id], '创建成功');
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
            $Device = Video::find($id);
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
        $Video = Video::find($id);
        if (!$Video) {
            return jsonErrorReturn('fail', '该视频不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('edu_video')->where(function ($query) {
                    $query->where('status', 1);
                })->ignore($id)],
            'url' => 'required'

        ], [
            'name.required' => '名称不能为空',
            'name.unique' => '该名称已存在',
            'url.required' => '视频地址不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'url' => $request->input('url'),
            'status' => 1,
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if ($Video->update($info)) {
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
            $Video = Video::find($id);
            if (!$Video) {
                return jsonErrorReturn('fail', '视频不存在！');
            }

            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];

            try {
                DB::beginTransaction();

                if ($Video->update($info)) {
                    // 数据库状态更新成功后，开始删除对应的物理文件
                    if (!empty($Video->url)) {
                        $path = $Video->url;
                        // 因为 'admin' 磁盘的根目录已经是 uploads 了
                        $path = str_replace('/uploads', '', $path);
                        // 检查文件是否存在于 storage/app/public/uploads/place/... 目录下
                        if (Storage::disk('admin')->exists($path)) {
                            // 删除文件
                            Storage::disk('admin')->delete($path);
                        }
                    }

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
     * Notes:视频上传接口
     * User: LJX
     * Date: 2023/3/7
     * Time: 14:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        set_time_limit(0);
        ini_set("memory_limit", "-1");
        $module = 'Video';
        $name = 'video';

        $directory = date('Y_m_d');
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $ext = $file->getClientOriginalExtension();
            $filename = $name . time() . '.' . $ext;
            $path = $file->storeAs($module.'/'.$directory, $filename, 'admin');
            $url = '/uploads/'.$path;
            if ($path) {
                return jsonSuccessReturn(['name'=>$filename,'url' => $url],'上传成功！');
            } else {
                return jsonErrorReturn('fail', '上传失败！');
            }
        } else {
            return jsonErrorReturn('fail', '上传失败！');
        }
    }

}
