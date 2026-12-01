<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\Attendance;
use App\Models\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Carbon\Carbon;
use App\Services\ClockService;
use Illuminate\Support\Facades\Log;

class AttendanceService
{
    /**
     * @var \App\Services\ClockService
     */
    protected $clockService;

    /**
     * @param \App\Services\ClockService $clockService
     */
    public function __construct(ClockService $clockService)
    {
        $this->clockService = $clockService;
    }
    /**
     * Notes:更新记录
     * User: LJX
     * Date: 2024/3/4
     * Time: 14:42
     * @param $param
     * @return array|\Illuminate\Http\JsonResponse
     */
    public function updateAtt()
    {
        $today = now()->format('Y-m-d');
        $subMinute = now()->subMinute()->format('Y-m-d H:i');

        // 拉取设备的打卡记录 //每分钟一次
        $url = config('sass.Attendance_api')['record'] . '?' . http_build_query([
                'access_token' => config('sass.Attendance_access_token'),
                'pageNo'       => 1,
                'pageSize'     => 100,
                'startDate'    => "$subMinute:00",
                'endDate'      => "$subMinute:59",
            ]);
        $result = $this->sendDate('get', $url, []);
        $data=[
            'bool'=>false,
            'count'=>0
        ];
        if($result && isset($result['code']) && $result['code']==0){
            $data['bool'] = true;
            if(isset($result['data']) && $result['data']){
                foreach ($result['data'] as $val){//循环更新每个人的考勤记录
                    $eventTime = Carbon::parse($val['eventTime'])->format('H:i:s');
                    $userAtt = Attendance::where(['work_date'=>$today,'user_id'=>$val['pin']])->first();
                    if ($userAtt) {
                        //更新考勤Oa记录
                        $admin = AdminUser::find($val['pin']);
                        $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$admin->id])
                            ->where('month', Carbon::now()->month)
                            ->first();

                        $this->clockService->clockIn($userAtt,$schedule,$eventTime);
                    }
                    $data['count']++;
                }
            }
        }
        return $data;
    }


    /**
     * Notes:更新人员
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function updateAttUser($id,$name)
    {
        //更新考勤人员记录
        $url = config('sass.Attendance_api')['user_add'] . '?' . http_build_query([
                'access_token' => config('sass.Attendance_access_token'),
                'pin'       => $id,
                'name'     => $name
            ]);
        $params  = [
            'pin'       => $id,
            'name'     => $name
        ];
        $result = $this->sendDate('post', $url, $params);

        if($result && isset($result['code']) && $result['code']==0){
             //更新考勤人员区域
            $url2 = config('sass.Attendance_api')['area_set'] . '?' . http_build_query([
                    'access_token' => config('sass.Attendance_access_token'),
                    'code'       => config('sass.Attendance_area_id'),
                    'pins'     => [$id]
                ]);
            $params2  = [
                'code' => config('sass.Attendance_area_id'),
                'pins' => [$id]
            ];
            $result2 = $this->sendDate('post', $url2, $params2);

            if($result2 && isset($result2['code']) && $result2['code']==0){
                return true;
            }else{
                $sysn = [
                    'method'=>'post',
                    'url'=>$url2,
                    'info'=>$id,
                    'error_log'=>json_encode($result2),
                    'status'=>2,
                    'created_at'=>now(),
                    'updated_at'=>now(),
                ];
            }
        }else{
            $sysn = [
                'method'=>'post',
                'url'=>$url,
                'info'=>$id.$name,
                'error_log'=>json_encode($result),
                'status'=>2,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        Log::info('Sync Log Entry', $sysn);
        return false;


    }

    /**
     * Notes:删除人员
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function deleteAttUser($id)
    {
        //更新考勤人员区域
        $url = config('sass.Attendance_api')['area_delete'] . '?' . http_build_query([
                'access_token' => config('sass.Attendance_access_token')

            ]);
        $params  = [
            'code' => config('sass.Attendance_area_id'),
            'pins' => [$id]
        ];
        $result = $this->sendDate('post', $url, $params);

        if($result && isset($result['code']) && $result['code']==0){
            //更新考勤人员记录
            $url2 = config('sass.Attendance_api')['user_del'] .'/'.$id. '?' . http_build_query([
                    'access_token' => config('sass.Attendance_access_token')
                ]);
            $result2 = $this->sendDate('post', $url2, []);

            if($result2 && isset($result2['code']) && $result2['code']==0){
                return true;
            }else{
                $sysn = [
                    'method'=>'post',
                    'url'=>$url2,
                    'info'=>$id,
                    'error_log'=>json_encode($result2),
                    'status'=>2,
                    'created_at'=>now(),
                    'updated_at'=>now(),
                ];
            }
        }else{
            $sysn = [
                'method'=>'post',
                'url'=>$url,
                'info'=>$id,
                'error_log'=>json_encode($result),
                'status'=>2,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        Log::info('Sync Log Entry', $sysn);
        return false;


    }

    public function sendDate($method,$url,$data){
        try{
        // 推送数据
        $client =  Http::acceptJson()->withoutVerifying();

            switch ($method) {
            case 'get':
                $response = $client->get($url);
                break;
            case 'post':
                $response = $client->post($url, $data);
                break;
            case 'put':
                $response = $client->put($url, $data);
                break;
            case 'delete':
                $response = $client->delete($url.$data['ID']);
                break;
            // 可以根据需要添加其他请求方式，比如 delete、patch 等
            default:
                $response = $client->get($url);
                break;
        }
        // 解析响应获取 mobile
            return $response->json();
        } catch (\Exception $e) {
            return ['code'=>500,'msg'=>$e->getMessage()];
        }
    }
}
