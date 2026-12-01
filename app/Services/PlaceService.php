<?php

namespace App\Services;

use App\Models\Place;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PlaceService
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
                $item['img_url'] = $item['img_url']?explode(',',$item['img_url']):[];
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
        $img = $info['img_url'];
        $imgArr = $info['img_url'];
        if(is_array($imgArr)){
            foreach ($imgArr as &$val){
                $val = config('sass.domain').$val;
            }
        }

        $info['img_url'] = $info['img_url']?implode(',',$info['img_url']):'';
        $info['isShow'] = $info['is_show'];
        if (isset($info['id']) && $info['id']) {
            $place = Place::find($info['id']);
            $place->update($info);//编辑菜单
            $info['ID'] = $info['id'];
            unset($info['id']);
            if($info['is_delete']==1){
                $url =  config('sass.send_api')['place_delete']['url'];
                $method = config('sass.send_api')['place_delete']['method'];
            }else{
                $url =  config('sass.send_api')['place_edit']['url'];
                $method = config('sass.send_api')['place_edit']['method'];
            }
        } else {
            $bool = Place::create($info); // 新增菜单
            $info['img_url'] = $imgArr?implode(',',$imgArr):'';
            $info['ID'] = $bool->id;
            $url =  config('sass.send_api')['place_add']['url'];
            $method = config('sass.send_api')['place_add']['method'];
            unset($info['created_at']);
        }
        if($info['is_delete']!=1){
            $info['isOpen'] = $info['is_open'];
            $info['maxPeople'] = $info['max_people'];

            if($img){
                $info['imgUrl'] = $imgArr?$imgArr[0]:'';
            }else{
                $info['imgUrl'] = '';
            }
            unset($info['is_open'],$info['max_people'],$info['img_url'],$info['is_delete'],$info['updated_at']);
        }

        $result = $this->sendDate($token,$method,$url,$info);

        if (!is_array($result) || !isset($result['code']) || $result['code'] != 0) {
            Log::error('同步public场地失败', [
                'token'=>$token,
                'method'=>$method,
                'url' => $url,
                'info' => $info,
                'result' => $result,
                'created_at'=>now(),
            ]);

            return false;
        }

        return $info['ID'];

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
