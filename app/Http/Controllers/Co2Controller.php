<?php
namespace App\Http\Controllers;

use App\Services\ModbusCo2Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class Co2Controller extends Controller
{
    public function index(Request $request, ModbusCo2Service $service)
    {
        $area = $request->input('area', 'b_mezzanine');

        try {
            // 缓存3秒，防止前端高频轮询打满设备TCP连接
            $data = Cache::remember("co2_data:{$area}", 3, fn() => $service->getAreaData($area));

             return jsonSuccessReturn($data);
        } catch (\Exception $e) {
            Log::error('CO2获取失败: ' . $e->getMessage());

            return jsonErrorReturn('fail', '设备通信异常！');
        }
    }

    public function areas()
    {

        $data = [
                ['key' => 'b_mezzanine', 'name' => 'B区夹层'],
                ['key' => 'a_floor4',    'name' => 'A区4层'],
                ['key' => 'floor6',      'name' => '6层'],
            ];
        return jsonSuccessReturn($data);
    }
}