<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use App\Models\Notice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Models\OriginFlow;
use App\Models\Place;

class TanAoDataController extends Controller
{
    /**
     * Notes:最受欢迎展项
     * User: LJX
     * Date: 2025/7/8
     * Time: 9:33
     * @param
     * @return \Illuminate\Http\JsonResponse
     */
    public function hotExhibit()
    {

        $today = date('Y-m-d');

        $apiUrl = 'http://10.254.10.5:9999/lot/api/v1/collect_play';
        $params = [
            'begin_time' => $today,
            'end_time' => $today,
            'max'       => 10
        ];


        $fullUrl = $apiUrl . '?' . http_build_query($params);


        $resultData = [];

        try {

            $response = file_get_contents($fullUrl);

            if ($response === false) {
                throw new \Exception("无法连接到远程接口");
            }


            $jsonObj = json_decode($response, true);


            if (isset($jsonObj['code']) && $jsonObj['code'] == 0 && !empty($jsonObj['data'])) {
                foreach ($jsonObj['data'] as $item) {

                    $resultData[] = [
                        'name'  => isset($item['Name']) ? $item['Name'] : '未知项目',
                        'value' => isset($item['Total']) ? intval($item['Total']) : 0
                    ];
                }
            } else {

                 Log::warning("HotExhibit API Error: " . ($jsonObj['msg'] ?? 'Unknown'));
            }

        } catch (\Exception $e) {
             Log::error("HotExhibit Request Failed: " . $e->getMessage());
        }


        return jsonSuccessReturn($resultData);
    }


    /**
     * Notes:当前热门展厅
     * User: LJX
     * Date: 2025/7/8
     * Time: 9:33
     * @param
     * @return \Illuminate\Http\JsonResponse
     */
    public function hotHall()
    {
        $place = config('sass.dahua_place', []);
        if (empty($place)) {
            return jsonSuccessReturn([]);
        }

        $data = [];
        foreach ($place as $val) {
            if($val['id']==999){
                continue;
            }
            $nowCount = 0;
            $placeFlow = OriginFlow::where('place_id', $val['id'])->orderBy('id', 'desc')->first();
            if ($placeFlow) {
                $nowCount = max(0, $placeFlow['totalInCount'] - $placeFlow['totalOutCount']);
            }

            $data[] = [
                'name'       => Place::where('id', $val['id'])->value('name'),
                'value'      => $nowCount,
                'max_people' => Place::where('id', $val['id'])->value('max_people')
            ];
        }

        // 按 value 降序排序（从高到低）
        usort($data, function ($a, $b) {
            return $b['value'] - $a['value'];  // 降序；若升序则 $a['value'] - $b['value']
        });

        return jsonSuccessReturn($data);
    }

    /**
     * Notes:大屏公告
     * User: LJX
     * Date: 2026/7/20
     * Time: 14:07
     * @return \Illuminate\Http\JsonResponse
     */
    public function notice()
    {
        $data = Notice::select(['content','status'])->find(1);
        return jsonSuccessReturn($data);
    }

}
