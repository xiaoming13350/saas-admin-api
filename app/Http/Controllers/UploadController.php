<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class UploadController extends Controller
{

    /**
     * Notes:图片上传接口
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
        $module = $request->input('module');
        $name = $request->input('name');
        if(!$module){
            return jsonErrorReturn('fail', '模块不能为空！');
        }
        if($module!='oa'){
            if(!$name){
                return jsonErrorReturn('fail', 'name不能为空！');
            }
            $name = $name. '_';
        }else{
            $name = 'oa';
        }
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
