<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Models\CameraAlarm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;


class AlarmController extends Controller
{

    /**
     * Notes:监控异常图片上传接口
     * User: LJX
     * Date: 2024/11/6
     * Time: 17:28
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        $count = DB::table('alarm_request')->whereNotNull('url')->count();
        if ($count > 20) {
            return response()->json([
                "code" => 500,
                "msg" => '请稍后重试',
                "data" => '',
                "success" => false
            ]);
        }

        $domain = $request->getHost();
        $name = 'alarm'; // 根据需要更改文件名前缀
        $module = 'Alarm'; // 根据需要更改模块名
        $directory = date('Y_m');

        // 检查是否有文件上传
        if ($request->hasFile('file')) {
            $files = $request->file('file');
            if(is_array($files)){
                $urls = [];
                foreach ($files as $file) {
                    // 检查文件类型
                    $ext = $file->getClientOriginalExtension();
                    $filename = $name . '_' . time() . '_' . uniqid() . '.' . $ext; // 确保文件名唯一
                    // 存储文件
                    $path = Storage::disk('admin')->put($module . '/' . $directory . '/' . $filename, file_get_contents($file));
                    $url = 'http://' . $domain . '/uploads/' . $module . '/' . $directory . '/' . $filename;

                    if ($path) {
                        $urls[] = $url; // 将每个文件的 URL 添加到数组中
                    } else {
                        return response()->json([
                            "code" => 500,
                            "msg" => '上传失败',
                            "data" => '',
                            "success" => false
                        ]);
                    }
                }
                // 将 URLs 以逗号分隔的字符串形式存入数据库
                $urlString = implode(',', $urls);
            }else{
                // 检查文件类型
                $ext = $files->getClientOriginalExtension();
                $filename = $name . '_' . time() . '_' . uniqid() . '.' . $ext; // 确保文件名唯一
                // 存储文件
                $path = Storage::disk('admin')->put($module . '/' . $directory . '/' . $filename, file_get_contents($files));
                $url = 'http://' . $domain . '/uploads/' . $module . '/' . $directory . '/' . $filename;

                if ($path) {
                    $urlString = $url; // 将每个文件的 URL 添加到数组中
                } else {
                    return response()->json([
                        "code" => 500,
                        "msg" => '上传失败',
                        "data" => '',
                        "success" => false
                    ]);
                }
            }

            DB::table('alarm_request')->insert(['url' => $urlString, 'request_ip' => request()->ip(), 'created_at' => date('Y-m-d H:i:s')]);

            return response()->json([
                "code" => 200,
                "msg" => '上传成功',
                "data" => $urlString,
                "success" => true
            ]);
        } else {
            return response()->json([
                "code" => 500,
                "msg" => '请选择要上传的文件',
                "data" => '',
                "success" => false
            ]);
        }
    }



    /**
     * Notes:接收预警信息
     * User: LJX
     * Date: 2024/11/6
     * Time: 18:33
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function monitor(Request $request)
    {
        $data = $request->all();
        $id = $request->input('Id');
        $ChnId = $request->input('ChnId');
        $RuleId = $request->input('RuleId');
        $ruleType = $request->input('RuleType');
        $typeName = DB::table('warning_type')->where('id',$ruleType)->value('name');
        if(!$typeName){
            return response()->json([
                "code" => 502,
                "msg" => '人数不计入告警！',
                "data" => '',
                "success" => false
            ]);
        }
        $now = Carbon::now();
        $startOfCurrentMinute =  $now->copy()->startOfMinute();
        $warningOld = DB::table('alarm_request')->where(['ChnId'=>$ChnId,'RuleId'=>$RuleId])
        ->where('created_at', '>=',  $startOfCurrentMinute)
        ->count();
        if($warningOld>0){
            return response()->json([
                "code" => 501,
                "msg" => '告警已推送！',
                "data" => '',
                "success" => false
            ]);
        }

        $placeName = $request->input('ChnName');
        $pic1 = $request->input('Pic1_base64');
        $pic2 = $request->input('Pic2_base64');
        $pic3 = $request->input('Pic3_base64');

        // 存储新图片路径
        $savedPaths = [];

        // 处理每张图
        foreach ([$pic1, $pic2, $pic3] as $index => $base64) {
            if (empty($base64)) continue;

            // 验证是否为 base64 图片（简单判断）
                $imageData = $base64;
                $extension = 'jpg';

            // 解码 base64
            $binary = base64_decode($imageData);
            if ($binary === false) {
                continue; // 无效 base64
            }

            // 生成文件名和路径
            $dateDir = Carbon::now()->format('Y-m-d'); // 如 2026-01-16
            $fileName = 'alarm_' . time() . '_' . $index . '.' . $extension;
            $relativePath = "uploads/Alarm/{$dateDir}/{$fileName}";

            // 确保目录存在（Laravel public disk 默认指向 storage/app/public，但我们想存到 public_path）
            // 注意：这里我们直接使用 public_path，不通过 Storage disk，因为你要存到 public/
            $fullDir = public_path("uploads/Alarm/{$dateDir}");
            if (!is_dir($fullDir)) {
                mkdir($fullDir, 0755, true);
            }

            // 保存文件
            file_put_contents(public_path($relativePath), $binary);

            // 记录相对 URL 路径（用于前端访问）
            $savedPaths[] = config('sass.alarm_front_url') . $relativePath;
        }
        unset($data['Pic1_base64'],$data['Pic2_base64'],$data['Pic3_base64']);
        $data['Pic'] = implode(',',$savedPaths);
        $info = [
            'warning_id'=>$id,
            'type'=>$ruleType,
            'place_name'=>$placeName,
            'img_url'=>implode(',',$savedPaths),
            'status'=>1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        DB::table('alarm_request')->insert(['ChnId'=>$ChnId,'RuleId'=>$RuleId,'content' => json_encode($data), 'request_ip' => request()->ip(), 'created_at' => now()]);
        CameraAlarm::create($info);
        return response()->json([
            "code" => 200,
            "msg" => '接收成功',
            "data" => '',
            "success" => true
        ]);
    }

}
