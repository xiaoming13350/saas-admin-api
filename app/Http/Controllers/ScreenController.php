<?php

namespace App\Http\Controllers;


use App\Models\AssetType;
use App\Models\Place;
use Illuminate\Http\Request;
use App\Models\WorkOrder;
use App\Models\AdminUser;
use Illuminate\Support\Facades\DB;


class ScreenController extends Controller
{

    /**
     * Notes: 工单列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function order(Request $request)
    {
        $page = $request->input('page', 1);
        $limit = $request->input('limit', 10);
        $query = WorkOrder::query();
        $total = $query->where('status', 1)->count();
        $list = $query->where('status', 1)->orderBy('created_at', 'desc')->select(['id', 'real_id', 'table_name'])->forPage($page, $limit)->get()->toArray();
        if ($total > 0) {
            foreach ($list as &$item) {
                $itemInfo = DB::table($item['table_name'])->where('id', $item['real_id'])->first();
                $itemInfo = (array)$itemInfo;
                if ($item['table_name'] == 'oas') {
                    if ($itemInfo['type'] == 1) {
                        $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['order_type'] = '加班';
                    } elseif (in_array($itemInfo['type'], [11, 12])) {
                        $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['order_type'] = config('sass.oaType')[$itemInfo['type'] - 1]['value'];;
                    } elseif (in_array($itemInfo['type'], [2, 3, 4, 5, 6, 7, 8, 9, 10])) {
                        $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                        $item['created_at'] = $itemInfo['created_at'];
                        $item['username'] = $username;
                        $item['order_type'] = config('sass.oaType')[$itemInfo['type'] - 1]['value'];;
                    }

                } elseif ($item['table_name'] == 'asset_repairs') {
                    $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                    $item['created_at'] = $itemInfo['created_at'];
                    $item['username'] = $username;
                    $item['order_type'] = '展项维修';;
                }
                unset($item['real_id'], $item['table_name']);
            }
        }

        $order = [
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];


        $statusAll = DB::table('work_orders')->count();
        $incomplete = DB::table('work_orders')->where('status', 1)->count();
        $completed = DB::table('work_orders')->where('status', 2)->count();
        $statusCounts = [
            'all' => $statusAll,
            'incomplete' => $incomplete,
            'completed' => $completed,
        ];

        $oaType = config('sass.oaType');
        foreach ($oaType as &$value) {
            $value['count'] = DB::table('oas')->where('type', $value['id'])->count();
        }

        $repair = DB::table('asset_repairs')->count();
        $oaType[] = [
            'id' => 0,
            'count' => $repair,
            'value' => '维修'
        ];
        $info = [
            'orderStatus' => $statusCounts,
            'type' => $oaType
        ];

        $data = [
            'info' => $info,
            'order' => $order,
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:大屏客流统计
     * User: LJX
     * Date: 2023/10/18
     * Time: 17:22
     * @return \Illuminate\Http\JsonResponse
     */
    public function flow()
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
     * Notes:展项数据统计
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibits(Request $request)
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
            $Intact = DB::table('assets')->whereIn('status', [1, 2])->whereIn('type', $typeArr)->count();
            $percent = round($Intact / $count, 2) * 100;
        }

        $floor = [7, 6, 5, 4, 3];
        $floorInfo = [];
        foreach ($floor as $val) {
            $placeArr = DB::table('places')->where('floor', $val)->where('id', '<', 16)->select(['id', 'name'])->get();

            $floorInfo[] = [
                'name' => ($val - 2) . 'F',
                'count' => DB::table('assets')->whereIn('place_id', $placeArr->pluck('id'))->where('status', 1)->count(),
                'place' => $placeArr->pluck('name')
            ];
        }
        $info = [
            'intact' => $percent . '%',
            'count' => $count,
            'status' => $statusCounts,
            'type' => $typeCounts,
            'floor' => $floorInfo
        ];

        return jsonSuccessReturn($info);

    }

    /**
     * Notes:当前管内人数
     * User: LJX
     * Date: 2024/12/12
     * Time: 16:51
     * @return \Illuminate\Http\JsonResponse
     */
    public function nowPeople()
    {
        $a = [
            'status' => 0,
            'msg' => '',
            'data' => 33685
        ];
        return response()->json($a);
    }

    /**
     * Notes:今日分时客流统计
     * User: LJX
     * Date: 2024/12/12
     * Time: 16:51
     * @return \Illuminate\Http\JsonResponse
     */
    public function todayCustomer()
    {
        $a = [
            'status' => 0,
            'msg' => '',
            'data' => [
                "categories" => [
                    "08:00",
                    "09:00",
                    "10:00",
                    "11:00",
                    "12:00",
                    "13:00",
                    "14:00",
                    "15:00",
                    "16:00",
                    "17:00"
                ],
                "series" => [
                    ["name" => "今日",
                    "data" => [
                        4319,
                        6505,
                        2210,
                        3352,
                        2294,
                        1537,
                        9452,
                        7249,
                        5041,
                        2325
                    ]
                        ]
                ]
            ]
        ];
        return response()->json($a);
    }


    /**
     * Notes:展项完好率
     * User: LJX
     * Date: 2024/12/13
     * Time: 14:56
     * @return \Illuminate\Http\JsonResponse
     */
    public function assetIntact()
    {
        $assetCount = DB::table('assets')->where('status', 1)->count();
        $assetBroken = DB::table('asset_repairs')->whereNotIn('state', ['4,6,7'])->get();
        $brokenPercent = 0;
        foreach ($assetBroken as $val) {
            $brokenPercent += $val->broken;
        }
        $percent = round(1 - $brokenPercent / 100 / $assetCount, 4) * 100;
        $data = [
            'status' => 0,
            'msg' => '',
            'data' => $percent
        ];
        return response()->json($data);

    }

    /**
     * Notes:展项数据统计
     * User: LJX
     * Date: 2024/12/13
     * Time: 14:56
     * @return \Illuminate\Http\JsonResponse
     */
    public function assetCount()
    {
        $statusCounts = DB::table('assets')->where('status', '>', 0)
            ->select(DB::raw('state, count(*) as value'))
            ->groupBy('state')
            ->get();
        foreach ($statusCounts as &$val) {
            $val->name = config('sass.asset_status')[$val->state];
            unset($val->state);
        }
        $data = [
            'status' => 0,
            'msg' => '',
            'data' => $statusCounts
        ];
        return response()->json($data);

    }

    /**
     * Notes:预约参观人数
     * User: LJX
     * Date: 2024/12/13
     * Time: 16:08
     * @return \Illuminate\Http\JsonResponse
     */
    public function reservation()
    {
        $a = [
            'status' => 0,
            'msg' => '',
            'data' => [
                'categories' =>
                    [
                        "周一",
                        "周二",
                        "周三",
                        "周四",
                        "周五",
                        "周六",
                        "周日"
                    ],
                'series' =>
                    [
                        [
                            "name" => "上周",
                            "data" => [
                                2726,
                                1223,
                                1492,
                                4769,
                                4510,
                                4291,
                                2002
                            ]
                        ],
                        [
                            "name" => "本周",
                            "data" => [
                                17917,
                                14118,
                                6391,
                                8538
                            ]
                        ]
                    ],
            ],
        ];
        return response()->json($a);
    }

    /**
     * Notes:出勤人数分析
     * User: LJX
     * Date: 2024/12/13
     * Time: 16:08
     * @return \Illuminate\Http\JsonResponse
     */
    public function attendance()
    {
        $data = [
            'status' => 0,
            'msg' => '',
            'data' =>
                [
                    "categories" => [
                        "主任室",
                        "新媒体",
                        "综合部",
                        "科技展览部",
                        "教育活动部",
                        "公共服务部"
                    ],
                    "series" => [
                        [
                            "name" => "出勤人数",
                            "data" => [
                                4,
                                2,
                                15,
                                8,
                                9,
                                6
                            ]
                        ]
                    ]
                ]

        ];
        return response()->json($data);
    }

    /**
     * Notes:待处理工单
     * User: LJX
     * Date: 2024/12/13
     * Time: 16:08
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingOrder()
    {
        $order = [];
        $query = WorkOrder::query();
        $total = $query->where('status', 1)->count();
        $list = $query->where('status', 1)->orderBy('created_at', 'desc')->select(['id', 'real_id', 'table_name'])->forPage(1, 10)->get()->toArray();
        if ($total > 0) {
            foreach ($list as $item) {
                $itemInfo = DB::table($item['table_name'])->where('id', $item['real_id'])->first();
                if($itemInfo){
                    $itemInfo = (array)$itemInfo;
                    if ($item['table_name'] == 'oas') {
                        if ($itemInfo['type'] == 1) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $name = $username . '的加班申请';
                        } elseif (in_array($itemInfo['type'], [11, 12])) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $name = $username . '的外出申请';
                        } elseif (in_array($itemInfo['type'], [2, 3, 4, 5, 6, 7, 8, 9, 10])) {
                            $username = AdminUser::where('id', $itemInfo['user_id'])->value('username');
                            $name = $username . '的请假申请';
                        }
                    } elseif ($item['table_name'] == 'activity') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $name = $username . '的活动申请';
                    } elseif ($item['table_name'] == 'information') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $name = $username . '的信息发布申请';
                    }elseif ($item['table_name'] == 'asset_repairs') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $name = $username . '的报修申请';
                    } elseif ($item['table_name'] == 'reservation') {
                        $username = AdminUser::where('id', $itemInfo['applicant'])->value('username');
                        $name = $username . '的场地预约申请';
                    }elseif ($item['table_name'] == 'team_reservation') {
                        $name = '待处理的团队预约申请';;
                    }
                    $order[]=[
                        'name'=>$name,
                        'time'=>$itemInfo['created_at']
                    ];
                }
            }
        }

        $data=[
            'status' => 0,
            'msg' => '',
            'data' =>[
                'total'=>$total,
                'columns'=>[
                    [
                        'name'=>'待处理工单',
                        'id'=>'name',
                    ],
                    [
                        'name'=>'时间',
                        'id'=>'time',
                    ],
                ],
                'rows'=>$order
            ]
        ];
        return response()->json($data);
    }
}
