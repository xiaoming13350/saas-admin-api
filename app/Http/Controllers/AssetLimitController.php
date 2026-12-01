<?php

namespace App\Http\Controllers;

use App\Models\Place;
use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class AssetLimitController extends Controller
{
    /**
     * Notes:最受欢迎展项
     * User: LJX
     * Date: 2025/7/8
     * Time: 9:33
     * @param
     * @return \Illuminate\Http\JsonResponse
     */
    public function limit(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $count = Asset::where('id', $id)->value('max_count');
            $data = [
                'max_count'=>$count
            ];

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }


        return jsonSuccessReturn($data);
    }

}
