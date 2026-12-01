<?php
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

if (!function_exists('get_chinese_number')) {
    function get_chinese_number($number): string
    {
        $chinese_number_arr = ["零", "一", "二", "三", "四", "五", "六", "七", "八", "九", "十"];
        return $chinese_number_arr[$number];
    }
}

//获取近一年月份
if (!function_exists('month_past')) {
    function month_past()
    {
        $str = array();
        for ($i = 0; $i < 12; $i++) {
            $str[$i] = date('Y-m', strtotime('-' . $i . 'month'));
        }
        return $str;
    }
}


//获取某年完整月份
if (!function_exists('year_months')) {
    function year_months($year)
    {
        return array_map(function ($v) use ($year) {
            return sprintf("%d-%02d-01", $year, $v);
        }, range(1, 12));
    }
}

//获取日期间的天数
if (!function_exists('days_count')) {
    function days_count($start, $end)
    {
        if ($start && $end) {
            $datetime_start = new DateTime($start);
            $datetime_end = new DateTime($end);
            $days = $datetime_start->diff($datetime_end)->days;
        } else {
            $days = 0;
        }

        return $days;
    }
}


//表格日期转化
if (!function_exists('excel_time')) {
    function excel_time($date)
    {
        //如果是数字则转化，如果是有 - 或者 /，视作文本格式不作处理
        $type1 = strpos($date, '/');
        $type2 = strpos($date, '-');
        if ($type1 || $type2) {
            $encode = mb_detect_encoding($date, array("ASCII", 'UTF-8', "GB2312", "GBK", 'BIG5'));
            $date = mb_convert_encoding($date, 'ASCII', $encode);
            $date = str_replace('?', ' ', $date);
            $return_date = date('Y-m-d', strtotime($date));
        } else {
            $return_date = date('Y-m-d', ($date - 25569) * 24 * 3600);
        }

        return $return_date;
    }
}

// 验证时间格式
if (!function_exists('hm_time_check')) {
    function hm_time_check($time)
    {
        $dateTime = DateTime::createFromFormat('H:i', $time);
        return $dateTime && $dateTime->format('H:i') === $time;
    }
}

// 验证时间差
if (!function_exists('time_diff')) {
    function time_diff($startTime,$endTime,$type=1)
    {
        // 假设这是你的两个时间点
        $startTime = Carbon::parse($startTime);
        $endTime = Carbon::parse($endTime);

        // 计算时间差
        if($type==1){
            $difference = $endTime->diffInHours($startTime);
        }elseif($type==2){
            $difference = $endTime->diffInMinutes($startTime);
        }else{
            $difference = $endTime->diffInSeconds($startTime);
        }
        return $difference;
    }
}

// 验证打卡范围
if (!function_exists('check_range')) {
    function check_range($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // 地球半径，单位米
        $latDiff = deg2rad(abs($lat2 - $lat1));
        $lonDiff = deg2rad(abs($lon2 - $lon1));

        $a = sin($latDiff/2) * sin($latDiff/2) + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($lonDiff/2) * sin($lonDiff/2);
        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        $distance = $earthRadius * $c;

        return $distance;
    }
}


// 验证打卡范围
if (!function_exists('split_time')) {
    function splitTime($start_time, $end_time) {
        $start = new DateTime($start_time);
        $end = new DateTime($end_time);

        // 创建一个空数组来存放时间段
        $timeSlots = [];

        // 循环每半小时
        while ($start < $end) {
            $slotEnd = clone $start; // 克隆当前时间
            $slotEnd->modify('+30 minutes'); // 增加30分钟

            // 确保不超过结束时间
            if ($slotEnd > $end) {
                break;
            }

            // 将时间段以关联数组的形式存入数组
            $timeSlots[] = [
                'start_at' => $start->format('Y-m-d H:i'),
                'end_at' => $slotEnd->format('Y-m-d H:i'),
            ];

            // 增加30分钟到下一个时间段
            $start->modify('+30 minutes');
        }

        return $timeSlots;
    }
}

//判断数字是否连续
if (!function_exists('is_array_continue')) {
    function is_array_continue($array)
    {
        // 遍历数组，检查相邻元素是否连续
        for ($i = 1; $i < count($array); $i++) {
            if ($array[$i] - $array[$i - 1] !== 1) {
                return false; // 如果不连续，返回 false
            }
        }
        return true; // 如果全部连续，返回 true
    }
}

//迈可硕接口参数加密
if (!function_exists('mks_aes_encrypt')) {
    function mks_aes_encrypt($data, $key)
    {
        $cipher = "aes-256-cbc"; // 选择AES-256-CBC加密算法
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($cipher)); // 生成随机IV
        $encrypted = openssl_encrypt($data, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        $encrypted_with_iv = $iv . $encrypted; // 拼接IV和密文
        return base64_encode($encrypted_with_iv); // base64编码
    }
}

//迈可硕接口参数加密
if (!function_exists('mks_aes_decrypt')) {
    function mks_aes_decrypt($data, $key)
    {
        $cipher = "aes-256-cbc";
        $data = base64_decode($data); // base64解码
        $iv_length = openssl_cipher_iv_length($cipher);
        $iv = substr($data, 0, $iv_length); // 获取IV
        $encrypted_data = substr($data, $iv_length); // 获取密文
        $decrypted = openssl_decrypt($encrypted_data, $cipher, $key, OPENSSL_RAW_DATA, $iv);
        return $decrypted;
    }
}

//迈可硕接口调用
if (!function_exists('mks_send_date')) {
    function mks_send_date($appid, $url, $data)
    {
        Log::info('调了mksc菜单接口');
        try {
            // 推送数据
            $client = Http::withHeaders([
                'appid' => $appid
            ]);

            $response = $client->post($url, $data);
            // 解析响应获取
            return $response->json();
        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => $e->getMessage()];
        }
    }
}


//人流计数接口调用
if (!function_exists('custom_flow_data')) {
    function custom_flow_data($url, $data)
    {
        Log::info('调了custom_flow接口');
        try {

            $response = Http::withHeaders([
                'Accept' => 'application/json',
                 'Accept-Charset' => 'utf-8' // 有时加上这个能解决乱码
            ])->get($url, $data);
            return $response->body();
        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => $e->getMessage()];
        }
    }
}



//大华接口调用-publickey
if (!function_exists('dahua_public_key')) {
    function dahua_public_key($url, $data = [])
    {
        Log::info('调了dahua_public_key接口');
        try {
            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Accept-Charset' => 'utf-8'
            ])->get($url, $data);

            if ($response->successful()) {
                $json = $response->json(); // 自动解析为数组
                // 根据大华接口实际返回结构提取数据，这里假设返回格式如：
                // {"success":true,"data":{"publicKey":"..."},"code":"0","errMsg":""}
                if (isset($json['success']) && $json['success'] === true) {
                    return [
                        'success'   => true,
                        'publicKey' => $json['data']['publicKey'] ?? ''
                    ];
                } else {
                    // 即便 success 为 false，也返回错误信息
                    return [
                        'success' => false,
                        'msg'     => $json['errMsg'] ?? '接口返回失败'
                    ];
                }
            } else {
                return [
                    'success' => false,
                    'msg'     => 'HTTP请求失败，状态码：' . $response->status()
                ];
            }
        } catch (\Exception $e) {
            return [
                'success' => false,
                'msg'     => $e->getMessage()
            ];
        }
    }
}
//大华token获取
if (!function_exists('dahua_token')) {
    function dahua_token($url, $data)
    {
        Log::info('dahua_token');
        try {

            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Accept-Charset' => 'utf-8' // 有时加上这个能解决乱码
            ])->post($url, $data);
            return $response->json();
        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => $e->getMessage()];
        }
    }
}


//大华客流获取
if (!function_exists('dahua_flow')) {
    function dahua_flow($token,$url, $data)
    {
        Log::info('dahua_token');
        try {

            $response = Http::withHeaders([
                'Authorization' => 'bearer '.$token,
                'Accept' => 'application/json',
                'Accept-Charset' => 'utf-8' // 有时加上这个能解决乱码
            ])->get($url, $data);
            return $response->json();
        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => $e->getMessage()];
        }
    }
}


//大华token获取
if (!function_exists('imformation_warn')) {
    function imformation_warn($url, $data)
    {
        Log::info('imformation_warn');
        try {

            $response = Http::withHeaders([
                'Accept' => 'application/json',
                'Accept-Charset' => 'utf-8' // 有时加上这个能解决乱码
            ])->post($url, $data);
            return $response->json();
        } catch (\Exception $e) {
            return ['code' => 500, 'msg' => $e->getMessage()];
        }
    }
}

//成功提示
if (!function_exists('jsonSuccessReturn')) {
    function jsonSuccessReturn($data=[], $msg = 'success')
    {

        $data = [
            'code' => 0,
            "msg"  => $msg,
            "data" => $data
        ];

        return response()->json($data);
    }
}


//错误码提示
if (!function_exists('jsonErrorReturn')) {
    function jsonErrorReturn($codeName, $msg = '')
    {

        $codeArr = [
            'fail' => [
                'code' => 220201,
                'msg' => '操作失败'
            ],
            'pramsError' => [
                'code' => 220202,
                'msg' => '参数缺失'
            ],
            'authError' => [
                'code' => 210101,
                'msg' => '认证失败，请先登录！'
            ],
            'adminExpire' => [
                'code' => 210102,
                'msg' => '此账号无法登录！'
            ],
            'adminExpire2' => [
                'code' => 210107,
                'msg' => '您的所属部门已被禁用，请联系管理员！'
            ],
            'authorityError' => [
                'code' => 210103,
                'msg' => '你没有此权限！'
            ],
            'authRegisterError' => [
                'code' => 210104,
                'msg' => '此账号未注册，请先注册！'
            ],
            'authExistError' => [
                'code' => 210105,
                'msg' => '用户不存在！'
            ],
            'authRegisterError2' => [
                'code' => 210106,
                'msg' => '用户未绑定openid！'
            ],

        ];

        $codeMsg = [
            'code' => -100,
            'msg' => ''
        ];
        if (isset($codeArr[$codeName]) && isset($codeArr[$codeName]['code'])) {
            $codeMsg['code'] = $codeArr[$codeName]['code'];
            $codeMsg['msg'] = $msg ? $msg : (isset($codeArr[$codeName]['msg']) ? $codeArr[$codeName]['msg'] : '');
        }
        return response()->json($codeMsg);
    }
}


