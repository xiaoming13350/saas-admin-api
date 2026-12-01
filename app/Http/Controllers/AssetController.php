<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\AssetRepair;
use App\Models\AssetSupplier;
use App\Models\AssetType;
use App\Models\Department;
use App\Models\InspectionLog;
use App\Models\Place;
use Illuminate\Http\Request;
use App\Models\Asset;
use App\Models\AssetIntroduce;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;



class AssetController extends Controller
{

    /**
     * Notes:资产编码接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function code(Request $request)
    {
        $name = $request->input('name');
        if ($name) {
            $code = 'KR' . strtoupper(substr(md5(time()), 0, 6));
            if ($code) {
                return jsonSuccessReturn(['code' => $code]);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', '名称不能为空！');
        }

    }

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
        $type = $request->input('type', '');
        $place = $request->input('place', '');
        $state = $request->input('state', '');

        $query = Asset::query();
        if (!empty($name)) {
            $query->where('name', 'like', "%{$name}%");
        }
        if (!empty($type)) {
            $child = AssetType::where('parent_id',$type)->pluck('id');
            if($child){
                $child[]=$type;
                $query->whereIn('type',$child);
            }else{
                $query->where('type', $type);
            }
        }
        if (!empty($place)) {
            $query->where('place_id', $place);
        }
        if (!empty($state)) {
            $query->where('state', $state);
        }
        $total = $query->where('status', 1)->count();
        if(!empty($page) && !empty($limit)){
            $query->forPage($page, $limit);
        }
        $list = $query->where('status', 1)->orderBy('id', 'desc')->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                if($item['type']==1){
                    $item['parent_type'] = 1;
                }else{
                    $item['parent_type'] = AssetType::where('id',$item['type'])->value('parent_id');
                }

                $Support = AssetSupplier::find($item['supplier']);
                if ($Support) {
                    $item['supplier_name'] = $Support->name;
                    $item['supplier_mobile'] = $Support->mobile;
                } else {
                    $item['supplier_name'] = '';
                    $item['supplier_mobile'] = '';
                }
                if($item['place_id']){
                    $place = Place::find($item['place_id']);
                    $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
                    $item['place_name'] = $newFloor[$place['floor']] . $place['name'];
                }else{
                    $item['place_name']='';
                }

                $item['status_name'] = config('sass.asset_status')[$item['status']];
                //   $item['repair_count'] = AssetRepair::where('asset_id', $item['id'])->count();
                $typeInfo = AssetType::find($item['type']);
                if ($typeInfo) {
                    if ($typeInfo->parent_id == 0) {
                        $item['type_name'] = $typeInfo->name;
                    } else {
                        $parent = AssetType::where('id', $typeInfo->parent_id)->value('name');
                        $item['type_name'] = $typeInfo->name . '-' . $parent;
                    }
                }
                $img = DB::table('asset_annexes')->where(['asset_id' => $item['id'], 'type' => 1])->pluck('url')->toArray();
                $item['img_url'] = $img;
                $annex = DB::table('asset_annexes')->where(['asset_id' => $item['id'], 'type' => 2])->pluck('url')->toArray();
                $item['annex_url'] = $annex;
                $item['code'] = config('sass.code_url').'/qr/'.$item['id'] ;

            }
        }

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
                Rule::unique('assets')->where(function ($query) use($request) {
                    $query->where(['type'=>$request->input('type')])->whereIn('status' ,[1,3]);
                })],
            'type' => 'required|exists:asset_types,id',
//            'manager' => 'exists:admin_users,id',
            'state' => 'required',
        ], [
            'name.required' => '资产名称不能为空',
            'name.unique' => '该名称已存在',
            'type.required' => '资产类型不能为空',
            'state.required' => '资产状态不能为空',
            'type.exists' => '资产类型不存在',
//            'manager.exists' => '管理员不存在'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $lastAsset = Asset::orderBy('id', 'desc')->first();
        $lastCode = $lastAsset['code'];
        $lastCode = str_replace('SZSSNG-', '', $lastCode);
        $number = intval($lastCode);
        $number++;
        $code = (string)str_pad($number, 6, '0', STR_PAD_LEFT); // 将数字补齐为6位数，不足的部分在前面补0
        $code = config('sass.asset_code').'-'.$code;
        $info = [
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'code' => $code,
            'model' => $request->input('model'),
            'brand' => $request->input('brand'),
            'unit' => $request->input('unit'),
            'parameter' => $request->input('parameter'),
            'price' => $request->input('price'),
            'bought_at' => $request->input('bought_at'),
            'supplier' => $request->input('supplier'),
            'place_id' => $request->input('place_id'),
            'position' => $request->input('position'),
            'department_id' => $request->input('department_id'),
            'manager' => $request->input('manager', null),
            'started_at' => $request->input('started_at'),
            'status' => 1,
            'state' => $request->input('state', 1),
            'max_count' => $request->input('max_count', 0),
            'notes' => $request->input('notes'),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $img = $request->input('img_url');
        $annex = $request->input('annex_url');
        try {
            DB::beginTransaction();
            $asset = Asset::create($info);
            if ($asset) {
                if ($img) {
                    foreach ($img as $val) {
                        $annexInfo = [
                            'asset_id' => $asset->id,
                            'type' => 1,
                            'url' => $val,
//                            'name' => $val['name'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        DB::table('asset_annexes')->insert($annexInfo);
                    }
                }
                if ($annex) {
                    foreach ($annex as $val) {
                        $annexInfo = [
                            'asset_id' => $asset->id,
                            'type' => 2,
                            'url' => $val,
//                            'name' => $val['name'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        DB::table('asset_annexes')->insert($annexInfo);
                    }
                }
                DB::commit();
                // TODO...调用同步接口
                return jsonSuccessReturn(['id'=>$asset->id], '创建成功');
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
            if(is_numeric($id)){
                $Asset = Asset::find($id);
            }else{
                $Asset = Asset::where('code',$id)->first();
            }
            if ($Asset) {
                $img = DB::table('asset_annexes')->where(['asset_id' => $Asset->id, 'type' => 1])->select(['url', 'name'])->get()->toArray();
                $Asset->img_url = $img;
                $annex = DB::table('asset_annexes')->where(['asset_id' => $Asset->id, 'type' => 2])->select(['url', 'name'])->get()->toArray();
                $Asset->annex_url = $annex;
                $typeInfo = AssetType::find($Asset['type']);
                if ($typeInfo) {
                    if ($typeInfo->parent_id == 0) {
                        $Asset['type_name'] = $typeInfo->name;
                    } else {
                        $parent = AssetType::where('id', $typeInfo->parent_id)->value('name');
                        $Asset['type_name'] = $typeInfo->name . '-' . $parent;
                    }
                }
                $place = Place::find($Asset['place_id']);
                $newFloor = collect(config('sass.floor'))->pluck('value', 'id')->toArray();
                $Asset['place_name'] = $newFloor[$place['floor']] . $place['name'];
                $Support = AssetSupplier::find($Asset['supplier']);
                if ($Support) {
                    $Asset['supplier_name'] = $Support->name;
                    $Asset['supplier_mobile'] = $Support->mobile;
                } else {
                    $Asset['supplier_name'] = '';
                    $Asset['supplier_mobile'] = '';
                }
                $Asset['manager_name'] = AdminUser::where('id', $Asset['manager'])->value('username');
                $Asset['department_name'] = Department::where('id', $Asset['department_id'])->value('name');
                $InspectionStatus = InspectionLog::where('asset_id', $id)->latest()->value('status');
                $Asset['inspection_status'] = $InspectionStatus??0;
                return jsonSuccessReturn($Asset);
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
        $Asset = Asset::find($id);
        if (!$Asset) {
            return jsonErrorReturn('fail', '资产不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('assets')->where(function ($query) use ($request) {
                    return $query->where(['type'=>$request->input('type')])->whereIn('status',[1,3]);
                })->ignore($id)
            ],
            'type' => 'required|exists:asset_types,id',
//            'manager' => 'exists:admin_users,id',
            'state' => 'required',
        ], [
            'name.required' => '资产名称不能为空',
            'name.unique' => '该名称已存在',
            'type.required' => '资产类型不能为空',
            'state.required' => '资产状态不能为空',
            'type.exists' => '资产类型不存在',
//            'manager.exists' => '负责人不存在'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'model' => $request->input('model'),
            'brand' => $request->input('brand'),
            'unit' => $request->input('unit'),
            'parameter' => $request->input('parameter'),
            'price' => $request->input('price'),
            'bought_at' => $request->input('bought_at'),
            'supplier' => $request->input('supplier'),
            'place_id' => $request->input('place_id'),
            'position' => $request->input('position'),
            'department_id' => $request->input('department_id'),
            'manager' => $request->input('manager', null),
            'started_at' => $request->input('started_at'),
            'state' => $request->input('state', 1),
            'notes' => $request->input('notes'),
            'max_count' => $request->input('max_count', 0),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $img = $request->input('img_url');
        $annex = $request->input('annex_url');

        try {
            DB::beginTransaction();

            if ($Asset->update($info)) {
                if ($img) {
                    DB::table('asset_annexes')->where([['asset_id', $Asset->id], ['type', 1]])->delete();
                    foreach ($img as $val) {
                        $annexInfo = [
                            'asset_id' => $Asset->id,
                            'type' => 1,
                            'url' => $val,
//                            'name' => $val['name'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        DB::table('asset_annexes')->insert($annexInfo);
                    }
                }
                if ($annex) {
                    DB::table('asset_annexes')->where([['asset_id', $Asset->id], ['type', 2]])->delete();
                    foreach ($annex as $val) {
                        $annexInfo = [
                            'asset_id' => $Asset->id,
                            'type' => 2,
                            'url' => $val,
//                            'name' => $val['name'],
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                        DB::table('asset_annexes')->insert($annexInfo);
                    }
                }
                DB::commit();
                // TODO...调用同步接口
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
        DB::beginTransaction();
        try {
            $ids = $request->input('id', []);
            if (!is_array($ids)) {
                $ids = explode(',', $ids);
            }
            if (count($ids) > 0) {
                $Asset = Asset::whereIn('id', $ids)->get();
                if ($Asset->count() == 0) {
                    return jsonErrorReturn('fail', '资产不存在！');
                }
                $info = [
                    'status' => 2,
                    'updated_at' => now(),
                ];
                if (Asset::whereIn('id', $ids)->update($info)) {
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }
        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:编辑展项介绍
     * User: LJX
     * Date: 2025/4/23
     * Time: 20:04
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitUpdate(Request $request)
    {
        $id = $request->input('id', '');
        $Asset = Asset::find($id);
        if (!$Asset) {
            return jsonErrorReturn('fail', '资产不存在！');
        }

        $info = [
            'asset_id' => $id,
            'name_en' => $request->input('name_en')??'',
            'introduction' => $request->input('introduction')??'',
            'introduction_en' => $request->input('introduction_en')??'',
            'play' => $request->input('play')??'',
            'play_en' => $request->input('play_en')??'',
            'exhibit_url' => $request->input('exhibit_url')?implode(',',$request->input('exhibit_url')):'',
            'scene_url' => $request->input('scene_url')?implode(',',$request->input('scene_url')):'',
            'target' => $request->input('target')??'',
            'target_en' => $request->input('target_en')??'',
            'display' => $request->input('display')??'',
            'display_en' => $request->input('display_en')??'',
            'science' => $request->input('science')??'',
            'science_en' => $request->input('science_en')??'',
            'experience' => $request->input('experience')??'',
            'experience_en' => $request->input('experience_en')??'',
            'effect_url' => $request->input('effect_url')?implode(',',$request->input('effect_url')):'',
            'audio_url' => $request->input('audio_url')??'',
            'audio_en_url' => $request->input('audio_en_url')??''
        ];

        try {
            DB::beginTransaction();
            $AssetIntroduce = AssetIntroduce::where(['asset_id'=>$id])->first();
            if($AssetIntroduce){
                $bool = $AssetIntroduce->update($info);
            }else{
                $bool = AssetIntroduce::create($info);
            }
            if ($bool) {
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
     * Notes:查看接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitShow(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $Asset = Asset::find($id);
            if (!$Asset) {
                return jsonErrorReturn('fail', '资产不存在！');
            }
            $AssetIntroduce = AssetIntroduce::where(['asset_id'=>$id])->first();
            if ($AssetIntroduce) {
                $AssetIntroduce['exhibit_url'] = $AssetIntroduce['exhibit_url']?explode(',',$AssetIntroduce['exhibit_url']):[];
                $AssetIntroduce['scene_url'] = $AssetIntroduce['scene_url']?explode(',',$AssetIntroduce['scene_url']):[];
                $AssetIntroduce['effect_url'] = $AssetIntroduce['effect_url']?explode(',',$AssetIntroduce['effect_url']):[];

            }else{
                $AssetIntroduce = [];
            }
            return jsonSuccessReturn($AssetIntroduce);

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');

        }
    }

    /**
     * Notes:展项数据统计
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function assetCount()
    {
        $count = DB::table('assets')->where('status',  1)->count();
        $statusCounts = DB::table('assets')->where('status', 1)
            ->select(DB::raw('state, count(*) as count'))
            ->groupBy('state')
            ->get();
        foreach ($statusCounts as &$val) {
            $val->status_name = config('sass.asset_status')[$val->state];
        }
        $info = [
            'count' => $count,
            'status' => $statusCounts,
        ];

        return jsonSuccessReturn($info);

    }


    /**
     * Notes:展项数据统计
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibits()
    {
        $typeArr = DB::table('asset_types')->Where('parent_id', 1)->pluck('id');
        $count = DB::table('assets')->where([['status', '>', 0]])->whereIn('type', $typeArr)->count();
        $statusCounts = DB::table('assets')->whereIn('type', $typeArr)
            ->select(DB::raw('status, count(*) as count'))
            ->groupBy('status')
            ->get();
        foreach ($statusCounts as &$val) {
            $val->status_name = config('sass.asset_status')[$val->status];
        }
        $typeCounts = DB::table('assets')->where('status', '>', 0)->whereIn('type', $typeArr)
            ->select(DB::raw('type, count(*) as count'))
            ->groupBy('type')
            ->get();
        foreach ($typeCounts as &$val) {
            $val->type_name = AssetType::where('id', $val->type)->value('name');
        }

        if ($count > 0) {
            $Intact = DB::table('assets')->whereIn('state', [1, 2])->whereIn('type', $typeArr)->count();
            $percent = round($Intact / $count, 4) * 100;
        }
        $info = [
            'intact' => $percent . '%',
            'count' => $count,
            'status' => $statusCounts,
            'type' => $typeCounts
        ];

        return jsonSuccessReturn($info);

    }

    /**
     * Notes:展项概览统计
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitsWeb(Request $request)
    {
        $typeArr = DB::table('asset_types')->Where('parent_id', 1)->pluck('id');
        $combined = DB::table('assets')
            ->whereIn('type', $typeArr)
            ->whereIn('status', [1, 2, 3, 4, 5])
            ->select(DB::raw('place_id, status, count(*) as count'))
            ->groupBy('place_id', 'status')
            ->get();

        $exhibits = [];
        foreach ($combined as $item) {
            $placeId = $item->place_id;
            $status = $item->status;
            $count = $item->count;

            if (!isset($exhibits[$placeId])) {
                $exhibits[$placeId] = [
                    'place_id' => $placeId,
                    'place_name' => Place::where('id', $placeId)->value('name'),
                    'normal_count' => 0,
                    'abnormal_count' => 0,
                ];
            }

            if ($status == 1 || $status == 2) {
                $exhibits[$placeId]['normal_count'] += $count;
            } else {
                $exhibits[$placeId]['abnormal_count'] += $count;
            }
        }

// 将关联数组转换为索引数组
        $exhibits = array_values($exhibits);

        return jsonSuccessReturn($exhibits);

    }

    /**
     * Notes:首页客流统计
     * User: LJX
     * Date: 2023/10/18
     * Time: 9:54
     * @return \Illuminate\Http\JsonResponse
     */
    public function costomerCount(Request $request)
    {
        $type = $request->input('type', 1);
        if ($type == 1) {
            $now = date('H', time()) - 7;
            $info = DB::table('customer_hour')->where('id', '<', $now)->orderBy('id', 'asc')->get();


        } else {
            $now = date('d', time());
            $info = DB::table('customer_month')->where('id', '<', $now)->orderBy('id', 'asc')->get();
        }
        return jsonSuccessReturn($info);
    }


    /**
     * Notes:大屏展项概览统计
     * User: LJX
     * Date: 2023/10/18
     * Time: 17:22
     * @return \Illuminate\Http\JsonResponse
     */
    public function screen()
    {
        $latest = DB::table('screen')->where('create_time', date('Y-m-d'))->orderBy('id', 'desc')->first();
        $round = [
            1 => [180, 200],
            2 => [60, 80],
            3 => [80, 100],
            4 => [40, 60],
            5 => [60, 80],
            6 => [80, 100],
            7 => [20, 40],
            8 => [30, 40],
            9 => [40, 60],
            10 => [40, 50],
            11 => [40, 50],
            12 => [60, 80],
            13 => [80, 100],
            14 => [80, 100],
            15 => [40, 60],
        ];
        $placeInfo = Place::where('id', '<', 16)->get(['id', 'name']);
        $place = [];
        $people = 0;
        foreach ($placeInfo as $val) {
            $place[] = [
                'name' => $val->name,
                'value' => mt_rand($round[$val->id][0], $round[$val->id][1])
            ];

            $people += mt_rand($round[$val->id][0], $round[$val->id][1]);
        }

        $number = mt_rand(1, 5);
        if ($latest) {
            $today = $latest->today + $number;
            $week = $latest->week + $number;
            $month = $latest->month + $number;
            $year = $latest->year + $number;
            $all = $latest->all + $number;
        } else {
            $today = 1000 + $number;
            $week = 25300 + $number;
            $month = 144700 + $number;
            $year = 968600 + $number;
            $all = 2416600 + $number;
        }
        $data = [
            'today' => $today,
            'week' => $week,
            'month' => $month,
            'year' => $year,
            'all' => $all,
            'create_time' => date('Y-m-d'),
            'created_at' => now(),
        ];
        DB::table('screen')->insert($data);
        $info = [
            'place' => $place,
            'people' => $people,
            'today' => $today,
            'week' => $week,
            'month' => $month,
            'year' => $year,
            'all' => $all,
        ];
        return jsonSuccessReturn($info);
    }


    /**
     * Notes:禁用接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 18:28
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function ban(Request $request)
    {
        $id = $request->input('id', '');
        if ($id) {
            $Asset = Asset::find($id);
            if ($Asset) {
                $info = [
                    'state' => 7,
                    'updated_at' => now(),
                ];
                if ($Asset->update($info)) {
                    return jsonSuccessReturn([], '报废成功');
                } else {
                    return jsonErrorReturn('fail', '报废失败！');
                }
            } else {
                return jsonErrorReturn('fail', '无效的ID！');
            }
        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }
    }

    /**
     * Notes:恢复接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 18:28
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function restore(Request $request)
    {
        $id = $request->input('id', '');
        $status = $request->input('status', '');
        if ($id) {
            if(!$status){
                return jsonErrorReturn('fail', 'status不能为空！');
            }
            if(!in_array($status,[1,2])){
                return jsonErrorReturn('fail', 'status不在参数范围内！');
            }
            $state = $status==1? 1:2;
            $Asset = Asset::find($id);
            if ($Asset) {
                $info = [
                    'state' => $state,
                    'updated_at' => now(),
                ];
                if ($Asset->update($info)) {
                    return jsonSuccessReturn([], '恢复成功');
                } else {
                    return jsonErrorReturn('fail', '恢复失败！');
                }
            } else {
                return jsonErrorReturn('fail', '无效的ID！');
            }
        } else {
            return jsonErrorReturn('fail', 'Id不能为空！');
        }
    }
    /**
     * Notes:修改展项状态接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function editAsset(Request $request)
    {
        DB::beginTransaction();
        try {
            $id = $request->input('id');
            $status = $request->input('status');

            $Asset = Asset::find($id);
            if (!$Asset) {
                return jsonErrorReturn('fail', '资产不存在！');
            }
            $info = [
                'state' => $status,
                'updated_at' => now(),
            ];
            if ($Asset->update($info)) {
                DB::commit();
                return jsonSuccessReturn([], '修改成功');
            } else {
                return jsonErrorReturn('fail', '修改失败！');
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }



    /**
     * Notes:展厅分类数据
     * User: LJX
     * Date: 2026/6/30
     * Time: 11:29
     * @return \Illuminate\Http\JsonResponse
     */
    public function placeData()
    {
        $places = Place::where(['status' => 1, 'type' => 1])
            ->whereIn('id',config('sass.kzb_place'))
            ->withCount([
                'assets as normal_count' => function ($query) {
                    $query->where('status', 1);
                },
                'assets as repair_count' => function ($query) {
                    $query->where('status', '!=', 1);
                }
            ])
            ->get();

        $data = [];
        $totalNormal = 0;
        $totalRepair = 0;

        foreach ($places as $place) {
            $normal = $place->normal_count;
            $repair = $place->repair_count;

            $data[] = [
                'id'     => $place->id,
                'place'  => $place->name,
                'normal' => $normal,
                'repair' => $repair,
            ];

            $totalNormal += $normal;
            $totalRepair += $repair;
        }

        // 即使没有展厅，也返回合计行（值均为0）
        $data[] = [
            'id'     => 0,
            'place'  => '合计',
            'normal' => $totalNormal,
            'repair' => $totalRepair,
        ];

        return jsonSuccessReturn($data);
    }






    /**
     * Notes: 导入接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     */
//    public function trans(Request $request)
//    {
//        $info = DB::table('exhibits')->get();
//        foreach ($info as $val) {
//            $place_id = Place::where('name', Str::after(($val->place), '层'))->value('id');
//            $type = AssetType::where('name', $val->type2)->value('id');
//            $statusArr = ['删除','运行中','闲置','待维修','维修中','报废'];
//            $statusArr = array_flip($statusArr);
//            $status =$statusArr[$val->status];
//            $info = [
//                'name' => $val->name,
//                'type' => $type,
//                'code' => 'KR' . strtoupper(substr(md5(time()), 0, 6)),
//                'model' => '',
//                'brand' => '',
//                'unit' => '',
//                'parameter' => '',
//                'price' => 0,
//                'bought_at' => now(),
//                'supplier' => 1,
//                'supplier_mobile' => $val->mobile,
//                'place_id' => $place_id,
//                'position' => '',
//                'department_id' => 1,
//                'manager' => 1,
//                'started_at' => now(),
//                'status' => $status,
//                'notes' => '',
//                'created_at' => now(),
//                'updated_at' => now(),
//            ];
//            try {
//                DB::beginTransaction();
//
//                if (Asset::create($info)) {
//
//                    DB::commit();
//                    // TODO...调用同步接口
//                } else {
//                    DB::rollback();
//                    return jsonErrorReturn('fail', '创建失败！');
//                }
//            } catch (\Exception $e) {
//                DB::rollback();
//                return jsonErrorReturn('fail', $e->getMessage());
//            }
//        }
//
//        return jsonSuccessReturn([], '创建成功');
//
//    }


}
