<?php

namespace App\Services;

use App\Models\AdminUser;
use App\Models\PlaceType;
use Illuminate\Http\Request;
use App\Models\Place;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class PlaceTypeService
{
    /**
     * Notes:列表
     * User: LJX
     * Date: 2024/3/4
     * Time: 14:42
     * @param $param
     * @return array|\Illuminate\Http\JsonResponse
     */
    public function list($param)
    {
        $query = Place::query();
        if (!empty($param['name'])) {
            $query->where('name', 'like', "%{$param['name']}%");
        }

        if (!empty($param['floor'])) {
            $query->where('floor', $param['floor']);
        }

        if(isset($param['type'])) {
            if (!is_array($param['type'])) {
                return jsonErrorReturn('fail', '类型参数格式错误，请传入数组！');
            }
            $query->whereIn('type', $param['type']);
        }
        if(!empty($param['status'])){
            $query->where('status',$param['status']);
        }else{
            $query->whereIn('status',[1,3]);
        }
        $total = $query->count();
        if(!empty($param['page']) && !empty($param['limit'])){
            $query->forPage($param['page'], $param['limit']);
        }
        $list = $query->with(['placeType' => function ($query) {
            $query->select(['id', 'name']);
        }])->orderBy('created_at', 'desc')->get()->toArray();
        if($total>0){
            foreach ($list as $key => &$item) {
                $item['floor_name'] = config('sass.floor')[$item['floor']];
                $item['type_name'] = isset($item['place_type']['name']) ? $item['place_type']['name'] : '';
                unset($item['place_type']);
            }
        }

        $data = [
            'list' => $list,
            'total' => $total,
            'page' => $param['page'],
            'limit' => $param['limit'],
        ];
        return $data;
    }


    /**
     * Notes:详情
     * User: LJX
     * Date: 2024/2/29
     * Time: 15:27
     * @return array
     */
    public function info($id)
    {
        $Place = Place::find($id);
        if ($Place) {
            $img = explode(',',$Place->img_url);
            $imgArr = [];
            if($img){
                foreach ($img as $val){
                    $imgArr[]=['url'=>$val]  ;
                }
            }
            $Place->img_url = $imgArr;
        }
        return $Place;
    }

    /**
     * Notes:新增/修改
     * User: LJX
     * Date: 2024/2/29
     * Time: 16:43
     * @param $info
     * @return bool
     */
    public function createOrUpdate($info,$token)
    {
        if (isset($info['id']) && $info['id']) {
            $place = PlaceType::find($info['id']);
            $place->update($info);//编辑菜单
            $info['ID'] = $info['id'];
            unset($info['id']);
            if($info['is_delete']==1){
                $url =  config('sass.send_api')['placeType_delete']['url'];
                $method = config('sass.send_api')['placeType_delete']['method'];
            }else{
                $url =  config('sass.send_api')['placeType_edit']['url'];
                $method = config('sass.send_api')['placeType_edit']['method'];
            }
        } else {
            $bool = PlaceType::create($info); // 新增菜单
            $info['ID'] = $bool->id;
            $url =  config('sass.send_api')['placeType_add']['url'];
            $method = config('sass.send_api')['placeType_add']['method'];
            unset($info['created_at']);
        }

        unset($info['is_delete'],$info['updated_at']);
        $result = $this->sendDate($token,$method,$url,$info);

        if (!isset($result['code']) || $result['code']!=0) {
            if($result['code']==500){
                $msg = $result['msg'];
            }else{
                $msg = $result['message'];
            }
            $sysn = [
                'token'=>$token,
                'method'=>$method,
                'url'=>$url,
                'info'=>json_encode($info),
                'error_log'=>$msg,
                'status'=>2,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
            DB::table('sysn_log')->insert($sysn);
        }

        return true;

    }


    public function sendDate($token,$method,$url,$data){

        try{
        // 推送数据
        $client = Http::withHeaders([
            'x-token' => $token
        ]);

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
