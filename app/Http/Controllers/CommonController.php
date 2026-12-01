<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\AssetIntroduce;
use App\Models\Department;
use App\Models\Place;
use App\Models\PlaceType;
use App\Models\Role;
use App\Models\Asset;
use App\Models\Schedule;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\MenuService;
use App\Services\ReservationService;
use App\Models\MksUserType;
use App\Models\AssetType;
use App\Models\AssetSupplier;
use App\Models\AssetRepair;
use App\Models\OriginFlow;
use Illuminate\Support\Facades\Storage;
use OSS\OssClient;
use OSS\Core\OssException;

class CommonController extends Controller
{
    /**
     * @var \App\Services\MenuService
     */
    protected $menuService;
    protected $reservationService;

    /**
     * @param MenuService $menuService
     */
    public function __construct(ReservationService $reservationService, MenuService $menuService)
    {
        $this->menuService = $menuService;
        $this->reservationService = $reservationService;
    }

    /**
     * Notes: 负责人列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function adminUser(Request $request)
    {

        $department_id = $request->input('department_id', '');

        $query = AdminUser::query();

        if (!empty($department_id)) {
            $departArr = Department::allChildrenIds($department_id);
            $departArr[] = $department_id;
            $query->whereIn('department_id', $departArr);
        }

        $list = $query->with(['department' => function ($query) {
            $query->select(['id', 'name']);
        }, 'role' => function ($query) {
            $query->select(['id', 'name']);
        }])->where('status', 1)->orderBy('created_at', 'desc')->get()->toArray();
        $data = [];
        if (!empty($list)) {
            foreach ($list as &$val) {
                $data[] = [
                    'id' => $val['id'],
                    'username' => $val['username'],
                    'department_name' => isset($val['department']['name']) ? $val['department']['name'] : '',
                ];
            }
        }

        return jsonSuccessReturn($data);
    }


    /**
     * Notes: 部门列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function departments(Request $request)
    {
        $id = (int)$request->input('id', 0);
        $type = $request->input('type', 0);
        $month = $request->input('month', Carbon::now()->month);
        $thirdDepartType = config('sass.thirdAuthDepart');
        if ($id) {
            $parent = Department::find($id);
            if ($parent) {
                $info = Department::getAllCategories($id, $type, $thirdDepartType,$month);
                $data = [
                    'id' => $id,
                    'name' => $parent->name,
                    'parent_id' => $parent->parent_id,
                    'is_third' => (isset($parent->type, $thirdDepartType) && $parent->type === $thirdDepartType) ? 1 : 0,
                    'children' => $info
                ];
                if ($type != 0) {
                    $userList = AdminUser::where(['department_id' => $parent->id, 'status' => 1])->select(['id', 'username'])->get();
                    if ($type == 2) {
                        foreach ($userList as $item) {
                            $schedule = Schedule::whereRaw('FIND_IN_SET(?, member)', [$item->id])
                                ->where('month', Carbon::now()->month)
                                ->first();

                            if (!$schedule) {
                                $item->schedule_id = 0;
                                $item->schedule_name = '';
                            }else{
                                $item->schedule_id = $schedule->id;
                                $item->schedule_name = $schedule->name;
                            }
                        }
                    }
                    $data['user_list'] = $userList ?? [];
                }

            } else {
                return jsonErrorReturn('fail', '组织不存在！');
            }
            $data = [$data];
        } else {
            $data = Department::getAllCategories($id, $type, $thirdDepartType,$month);
        }

        return jsonSuccessReturn($data);
    }


    /**
     * Notes: 通讯录接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function addressBook()
    {
        $data = $this->getAllCategories();
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:场地类型列表
     * User: LJX
     * Date: 2024/10/28
     * Time: 17:36
     * @return \Illuminate\Http\JsonResponse
     */
    public function placeType(Request $request)
    {
        $placeTypes = PlaceType::where('status', 1)->get(['id', 'name'])->toArray();
        $total = count($placeTypes);
        $url = $request->url(); // 获取请求的完整URL
        // 检查URL中是否包含"v2"
        if (strpos($url, '/v2/') === false) {
            if ($total > 0) {
                foreach ($placeTypes as &$val) {
                    $val['place'] = Place::where(['type' => $val['id'], 'status' => 1])->get()->toArray();
                }
            }

        }
        $data = [
            'list' => $placeTypes,
            'total' => $total
        ];
        return jsonSuccessReturn($data);
    }


    /**
     * Notes:角色列表接口
     * User: LJX
     * Date: 2024/1/8
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function roles(Request $request)
    {
        $id = $request->input('id', 0);
        $query = Role::where('status', 1);
        $isSuper = Role::where('id', $id)->value('super');
        if ($isSuper != 1) {
            $query->whereNot('super', 1);
        }
        $data = $query->select(['id', 'name'])->orderBy('created_at', 'desc')->get();
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:场地列表接口
     * User: LJX
     * Date: 2024/1/8
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function place(Request $request)
    {
        $type = $request->input('type', '');
        $query = Place::where('status', 1);
        if ($type) {
            $query->where('type', $type);
        }
        $data = $query->select(['id', 'name'])->orderBy('created_at', 'desc')->get();
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 申请列表接口（电子班牌）
     * User: LJX
     * Date: 2025/12/20
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function meetingRoom(Request $request)
    {
        $name = $request->input('id', '');

        $data = $this->reservationService->getMeetList($name);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:展厅介绍接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function placeShow(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $Place = Place::find($id);
            if (!$Place) {
                return jsonErrorReturn('fail', '展厅不存在！');
            }
            $img = $Place->img_url ? explode(',', $Place->img_url)[0] : '';
            $info = [
                'id' => $id,
                'name' => $Place->name,
                'name_en' => $Place->name_en,
                'img_url' => $img,
                'description' => $Place->description,
                'description_en' => $Place->description_en
            ];
            return jsonSuccessReturn($info);

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');

        }
    }

    /**
     * Notes:展项介绍接口(公众小程序)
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
            $Asset = Asset::where('id', $id)->first();
            if (!$Asset) {
                return jsonErrorReturn('fail', '资产不存在！');
            }
            $img = DB::table('asset_annexes')->where(['asset_id' => $Asset->id, 'type' => 1])->pluck('url');
            $AssetIntroduce = AssetIntroduce::where(['asset_id' => $id])->first();
            if ($AssetIntroduce) {
                $AssetIntroduce['name'] = $Asset['name'];
                $AssetIntroduce['img_url'] = !$img->isEmpty() ? $img[0] : '';
                $AssetIntroduce['place_id'] = $Asset['place_id'];
                $AssetIntroduce['place_name'] = Place::where('id', $Asset['place_id'])->value('name');
                $AssetIntroduce['place_name_en'] = Place::where('id', $Asset['place_id'])->value('name_en');
                $AssetIntroduce['exhibit_url'] = $AssetIntroduce['exhibit_url'] ? explode(',', $AssetIntroduce['exhibit_url']) : [];
                $AssetIntroduce['scene_url'] = $AssetIntroduce['scene_url'] ? explode(',', $AssetIntroduce['scene_url']) : [];
                $AssetIntroduce['effect_url'] = $AssetIntroduce['effect_url'] ? explode(',', $AssetIntroduce['effect_url']) : [];

            } else {
                $AssetIntroduce = [];
            }
            return jsonSuccessReturn($AssetIntroduce);

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');

        }
    }

    /**
     * Notes:用户类型mks列表接口
     * User: LJX
     * Date: 2025/3/22
     * Time: 10:00
     * @return \Illuminate\Http\JsonResponse
     */
    public function thirdAuth()
    {
        $data = MksUserType::where('status', 1)->select(['id', 'name'])->get();
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:楼层列表接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 15:45
     * @return \Illuminate\Http\JsonResponse
     *
     */
    public function floor()
    {
        $data = config('sass.floor');
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:通用资产查询
     * User: LJX
     * Date: 2025/3/26
     * Time: 14:57
     * @return \Illuminate\Http\JsonResponse
     */

    public function assets()
    {
        $data = Asset::where('status', 1)->select(['id', 'name', 'state'])->get();
        foreach ($data as &$val) {
            $val['status'] = $val['state'] == 1 ? 1 : 2;
            unset($val['state']);
        }
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:资产状态码
     * User: LJX
     * Date: 2023/7/3
     * Time: 15:45
     * @return \Illuminate\Http\JsonResponse
     *
     */
    public function assetState()
    {
        $info = config('sass.asset_status');
        $data = array_map(function ($key, $value) {
            return ['id' => $key, 'value' => $value];
        }, array_keys($info), $info);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:员工数据统计//馆长助手使用
     * User: LJX
     * Date: 2026/1/12
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function worker()
    {

        $all = DB::table('admin_users')->where(['status' => 1])->where('username', '<>', 'admin')->count();
        $formal = DB::table('admin_users')->where(['status' => 1, 'regular' => 1])->where('username', '<>', 'admin')->count();
        $informal = DB::table('admin_users')->where(['status' => 1, 'regular' => 0])->where('username', '<>', 'admin')->count();

        $info = [
            'all' => $all,
            'formal' => $formal,
            'informal' => $informal
        ];

        return jsonSuccessReturn($info);

    }

    /**
     * Notes:展项数据统计//馆长助手使用
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitsData()
    {
        $allCount = DB::table('assets')->where([['status', '>', 0]])->count();//资产总数
        $normal = DB::table('assets')->where('state', 1)->count();
        $typeArr = DB::table('asset_types')->Where('parent_id', 1)->pluck('id')->toArray();
        array_unshift($typeArr, 1);
        $count = DB::table('assets')->where([['status', '>', 0]])->whereIn('type', $typeArr)->count();
        $broken = DB::table('assets')->where('state', '>', 2)->whereIn('type', $typeArr)->count();
        if ($allCount > 0) {
            $percent = round($normal / $allCount, 4) * 100;
        } else {
            $percent = 0;
        }
        $info = [
            'intact' => $percent . '%',
            'assetCount' => $allCount,
            'exhibitCount' => $count,
            'brokenCount' => $broken,
        ];

        return jsonSuccessReturn($info);

    }

    /**
     * Notes:展项数据统计//馆长助手使用
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitsList(Request $request)
    {
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $name = $request->input('name', '');
        $state = $request->input('state', '');
        $allCount = DB::table('assets')->where([['status', '>', 0]])->count();//资产总数
        $typeArr = DB::table('asset_types')->Where('parent_id', 1)->pluck('id')->toArray();
        array_unshift($typeArr, 1);
        $count = DB::table('assets')->where([['status', '>', 0]])->whereIn('type', $typeArr)->count();

        $normal = DB::table('assets')->where('state', 1)->count();
        $repair = DB::table('assets')->where('state', 5)->count();
        $broken = DB::table('assets')->where('state', '>', 2)->whereIn('type', $typeArr)->count();

        $query = Asset::query();
        if (!empty($name)) {
            $query->where('name', 'like', "%{$name}%");
        }
        if (!empty($state)) {
            if ($state == 2) {
                $query->whereIn('type', $typeArr);
            } elseif ($state == 3) {
                $query->where('state', 1);
            } elseif ($state == 4) {
                $query->where('state', 5);
            }
        }
        if (!empty($page) && !empty($limit)) {
            $query->forPage($page, $limit);
        }

        $list = $query->select(['id', 'name', 'state'])->get()->toArray();
        $total = count($list);
        if ($total > 0) {
            foreach ($list as &$val) {
                $val['status'] = $val['state'];
                $val['state'] = config('sass.asset_status')[$val['state']];
            }
        }
        if ($allCount > 0) {
            $percent = round($normal / $allCount, 4) * 100;
        } else {
            $percent = 0;
        }
        $info = [
            'data' => [
                'intact' => $percent . '%',
                'asset' => $allCount,
                'exhibit' => $count,
                'normal' => $normal,
                'repair' => $repair,
                'broken' => $broken
            ],
            'list' => $list,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];

        return jsonSuccessReturn($info);

    }

    /**
     * Notes:查看接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function assetShow(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $data = [];
            $Asset = Asset::find($id);
            if ($Asset) {
                $data['name'] = $Asset['name'];
                $typeInfo = AssetType::find($Asset['type']);
                if ($typeInfo) {
                    if ($typeInfo->parent_id == 0) {
                        $data['typeName'] = $typeInfo->name;
                    } else {
                        $parent = AssetType::where('id', $typeInfo->parent_id)->value('name');
                        $data['typeName'] = $typeInfo->name . '-' . $parent;
                    }
                }
                $data['status'] = $Asset['state'];
                $data['state'] = config('sass.asset_status')[$Asset['state']];
                $data['price'] = $Asset['price'];
                $data['position'] = $Asset['position'];
                $Support = AssetSupplier::find($Asset['supplier']);
                if ($Support) {
                    $data['supplierName'] = $Support->name;
                    $data['supplierMobile'] = $Support->mobile;
                } else {
                    $data['supplierName'] = '';
                    $data['supplierMobile'] = '';
                }
                $data['museum'] = config('sass.name');
                $data['departmentName'] = Department::where('id', $Asset['department_id'])->value('name');

                return jsonSuccessReturn($data);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');

        }
    }

    /**
     * Notes:展项状态分布统计
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitState()
    {
        $typeArr = DB::table('asset_types')->Where('parent_id', 1)->pluck('id')->push(1);
        $count = DB::table('assets')->where([['status', '>', 0]])->whereIn('type', $typeArr)->count();
        $statusCounts = DB::table('assets')->whereIn('type', $typeArr)
            ->select(DB::raw('state, count(*) as count'))
            ->groupBy('state')
            ->get();
        foreach ($statusCounts as &$val) {
            $val->status_name = config('sass.asset_status')[$val->state];
        }

        $info = [
            'count' => $count,
            'status' => $statusCounts
        ];

        return jsonSuccessReturn($info);

    }

    /**
     * Notes:资产维修状态码
     * User: LJX
     * Date: 2023/7/3
     * Time: 15:45
     * @return \Illuminate\Http\JsonResponse
     *
     */
    public function repairState()
    {
        $info = config('sass.repair_status');
        $data = array_map(function ($key, $value) {
            return ['id' => $key, 'value' => $value];
        }, array_keys($info), $info);
        return jsonSuccessReturn($data);
    }


    /**
     * Notes: 待处理维修单
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function repairOrder()
    {
        $total = AssetRepair::where('state', 1)->count();

        return jsonSuccessReturn(['count' => $total]);
    }

    /**
     * Notes: 业务路由列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function routeList()
    {
        $data = $this->menuService->routeList();
        return jsonSuccessReturn($data);
    }

    public function getAllCategories($parentId = 0)
    {
        $categories = Department::where(['parent_id' => $parentId, 'status' => 1])->select(['id', 'name', 'parent_id'])->get();

        foreach ($categories as $val) {
            $userList = AdminUser::where(['department_id' => $val->id, 'status' => 1])->select(['id', 'username', 'mobile'])->get();
            $val->user_list = $userList;
        }

        $categories->each(function ($category) {
            $category->children = $this->getAllCategories($category->id);
        });

        return $categories;
    }

    /**
     * Notes: 人事接口（助手用）
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function workerInfo()
    {
        $data = $this->getAllCategories2();
        return jsonSuccessReturn($data);
    }

    public function getAllCategories2($parentId = 0)
    {
        $categories = Department::where(['parent_id' => $parentId, 'status' => 1])->select(['id', 'name', 'parent_id'])->get();

        foreach ($categories as &$val) {
            $val['parentId'] = $val['parent_id'];
            unset($val['parent_id']);
            $userList = AdminUser::where(['department_id' => $val->id, 'status' => 1])->select(['id', 'username', 'mobile', 'regular'])->get();
            foreach ($userList as &$value) {
                if ($value['regular'] == 0) {
                    $value['username'] = $value['username'] . '(临)';
                }
                unset($value['regular']);
            }
            $val->userCount = count($userList);
            $val->userList = $userList;
        }

        $categories->each(function ($category) {
            $category->children = $this->getAllCategories($category->id);
        });

        return $categories;
    }

    /**
     * Notes:图片上传接口
     * User: LJX
     * Date: 2023/3/7
     * Time: 14:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function upload(Request $request)
    {
        set_time_limit(0);
        ini_set("memory_limit", "-1");

        $name = $request->input('name', 'sng');
        $directory = date('Y_m_d');

        if (!$request->hasFile('file')) {
            return jsonErrorReturn('fail', '请选择文件');
        }

        $file = $request->file('file');
        $ext = $file->getClientOriginalExtension();
        $filename = $name . time() . '.' . $ext;
        $object = 'zhucezhan/' . $directory . '/' . $filename;

        $accessKeyId = env('OSS_ACCESS_KEY_ID');
        $accessKeySecret = env('OSS_ACCESS_KEY_SECRET');
        $endpoint = env('OSS_ENDPOINT'); // 例如 oss-cn-hangzhou.aliyuncs.com
        $bucket = env('OSS_BUCKET', 'saas-zcz');

        try {
            $ossClient = new OssClient($accessKeyId, $accessKeySecret, $endpoint);
            $ossClient->uploadFile($bucket, $object, $file->getRealPath());

            // 生成公共读的干净 URL
            $url = "https://{$bucket}.{$endpoint}/{$object}";

            // 如果你有自定义域名，比如 cdn.example.com，且 CNAME 绑定到该 Bucket，可以替换为：
            // $url = "https://cdn.example.com/{$object}";

            return jsonSuccessReturn([
                'name' => $filename,
                'url' => $url
            ], '上传成功！');
        } catch (OssException $e) {
            return jsonErrorReturn('fail', 'OSS上传失败：' . $e->getMessage());
        }
    }

    /**
     * Notes:展项完好率统计//quz
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function exhibitRate()
    {
        $typeArr = DB::table('asset_types')->Where('parent_id', 1)->pluck('id')->toArray();
        array_unshift($typeArr, 1);
        $count = DB::table('assets')->where([['status', '>', 0]])->whereIn('type', $typeArr)->count();
        $normal = DB::table('assets')->where('state', 1)->whereIn('type', $typeArr)->count();

        $info = [
            'exhibitCount' => $count,
            'normalCount' => $normal,
        ];

        return jsonSuccessReturn($info);

    }


    /**
     * Notes:常设展厅接口
     * User: LJX
     * Date: 2023/2/16
     * Time: 17:27
     * @return \Illuminate\Http\JsonResponse
     */
    public function normalPlace()
    {
        $place = Place::where('is_show',1)->get(['id','name',['img_url']]);
        if(!$place->isEmpty()){
            foreach ($place as &$val){
                $val['img_url']= $Place->img_url ? explode(',', $Place->img_url)[0] : '';
            }
        }
        return jsonSuccessReturn($place);

    }


    /**
     * Notes:
     * User: LJX
     * Date: 2026/8/8
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function encrypt(Request $request)
    {
        $regionId = $request->input('regionId', 21);
        $pageNum = $request->input('pageNum', 1);
        $pageSize = $request->input('pageSize', 200);
        $prams = [
            'regionId'=>$regionId,
            'pageNum'=>$pageNum,
            'pageSize'=>$pageSize
        ];
        $publickeyResult = dahua_public_key(config('sass.dahua')['publickey_url']);
        if (isset($publickeyResult['success']) && $publickeyResult['success']) {
            $publickey = $publickeyResult['publicKey'];
        } else {
            return jsonErrorReturn('fail', '获取公钥失败');
        }
        // 拼接PEM格式公钥（与厂家方案完全一致）
        $rsaPublic = "-----BEGIN PUBLIC KEY-----\n"
            . $publickey . "\n-----END PUBLIC KEY-----";
        $key = openssl_pkey_get_public($rsaPublic);
        if (!$key) {
            return jsonErrorReturn('fail', '公钥不可用');
        }

        // RSA加密（与厂家方案完全一致，使用默认PKCS1填充）
        $returnEn = openssl_public_encrypt(config('sass.dahua')['password'], $crypted, $key);
        if (!$returnEn) {
            return jsonErrorReturn('fail', '加密失败，请检查RSA秘钥');
        }
        $info = [
            "grant_type" => 'password',
            "username" => config('sass.dahua')['username'],
            "client_id" => config('sass.dahua')['client_id'],
            "client_secret" => config('sass.dahua')['client_secret'],
            'public_key' => $publickey,
            'password' => base64_encode($crypted)
        ];
        $tokenResult = dahua_token(config('sass.dahua')['token_url'],$info);
        if (isset($tokenResult['success']) && $tokenResult['success']) {
            $accessToken = $tokenResult['data']['access_token'];
        } else {
            return jsonErrorReturn('fail', '获取token失败');
        }


        $dataResult = dahua_flow($accessToken,config('sass.dahua')['now_flow_url'],$prams);
        if (isset($dataResult['success']) && $dataResult['success']) {
            $data = data_get($dataResult, 'data.data.pageData', []);
        } else {
            return jsonErrorReturn('fail', '获取token失败');
        }
        try {
            if (empty($data)) {
                return jsonErrorReturn('fail', '没有可写入的数据');
            }

            DB::beginTransaction();
            $placeIds = config('sass.dahua_place');
            $insertData = [];
            $data = array_reverse($data);
            foreach ($data as $val) {
                $place = collect($placeIds)->firstWhere('id_icc', $regionId);
                $insertData[] = [
                    'reportBeginTime' => $val['reportBeginTime'],
                    'reportEndTime'   => $val['reportEndTime'],
                    'inCount'         => $val['inCount'],
                    'outCount'        => $val['outCount'],
                    'totalInCount'    => $val['totalInCount'],
                    'totalOutCount'   => $val['totalOutCount'],
                    'place_id'        => $place['id'],
                    'place_icc'       => $regionId,
                    'created_at'      => now(),
                    'updated_at'      => now()
                ];
            }

            $inserted = OriginFlow::insert($insertData);

            if ($inserted) {
                DB::commit();
                return jsonSuccessReturn([], '写入成功！');
            } else {
                DB::rollBack();
                return jsonErrorReturn('fail', '写入失败！');
            }

        } catch (\Exception $e) {
            DB::rollBack();
            return jsonErrorReturn('fail', $e->getMessage());
        }

//        $publickeyResult = dahua_public_key(config('sass.dahua')['publickey_url']);
//        if (isset($publickeyResult['success']) && $publickeyResult['success']) {
//            $publickey = $publickeyResult['publicKey'];
//        } else {
//            return jsonErrorReturn('fail', '获取公钥失败');
//        }
//        // 拼接PEM格式公钥（与厂家方案完全一致）
//        $rsaPublic = "-----BEGIN PUBLIC KEY-----\n"
//            . $publickey . "\n-----END PUBLIC KEY-----";
//        $key = openssl_pkey_get_public($rsaPublic);
//        if (!$key) {
//            return jsonErrorReturn('fail', '公钥不可用');
//        }
//
//        // RSA加密（与厂家方案完全一致，使用默认PKCS1填充）
//        $returnEn = openssl_public_encrypt(config('sass.dahua')['password'], $crypted, $key);
//        if (!$returnEn) {
//            return jsonErrorReturn('fail', '加密失败，请检查RSA秘钥');
//        }
//        $info = [
//            "grant_type" => 'password',
//            "username" => config('sass.dahua')['username'],
//            "client_id" => config('sass.dahua')['client_id'],
//            "client_secret" => config('sass.dahua')['client_secret'],
//            'public_key' => $publickey,
//            'password' => base64_encode($crypted)
//        ];
//        $tokenResult = dahua_token(config('sass.dahua')['token_url'], $info);
//        if (isset($tokenResult['success']) && $tokenResult['success']) {
//            $accessToken = $tokenResult['data']['access_token'];
//        } else {
//            return jsonErrorReturn('fail', '获取token失败');
//        }
//
//        try {
//            DB::beginTransaction();
//            $insertData = [];
//            $placeIds = config('sass.dahua_place');
//
//            foreach ($placeIds as $val) {
//                $prams = [
//                    'regionId' => $val['id_icc'],
//                    'pageNum' => 1,
//                    'pageSize' => 1
//                ];
//                $dataResult = dahua_flow($accessToken, config('sass.dahua')['now_flow_url'], $prams);
//                if (!isset($dataResult['success']) || !$dataResult['success']) {
//                    // 接口调用失败，抛出异常回滚
//                    throw new \Exception('获取客流数据失败');
//                }
//                $data = data_get($dataResult, 'data.data.pageData', []);
//                if (empty($data)) {
//                    // 如果某场地没有数据，可以跳过或抛出异常，根据业务决定
//                    continue; // 跳过该场地
//                }
//
//                $reportBeginTime = $data[0]['reportBeginTime'];
//                $placeId = $val['id']; // 使用配置中的 id，而不是接口数据中的 id
//
//                // 检查是否已存在相同 reportBeginTime 和 place_id 的记录
//                $exists = OriginFlow::where('reportBeginTime', $reportBeginTime)
//                    ->where('place_id', $placeId)
//                    ->exists();
//
//                if ($exists) {
//                    // 已存在，跳过
//                    continue;
//                }
//
//                // 不存在，加入待插入数组
//                $insertData[] = [
//                    'reportBeginTime' => $reportBeginTime,
//                    'reportEndTime'   => $data[0]['reportEndTime'],
//                    'inCount'         => $data[0]['inCount'],
//                    'outCount'        => $data[0]['outCount'],
//                    'totalInCount'    => $data[0]['totalInCount'],
//                    'totalOutCount'   => $data[0]['totalOutCount'],
//                    'place_id'        => $placeId,
//                    'place_icc'       => $val['id_icc'],
//                    'created_at'      => now(),
//                    'updated_at'      => now()
//                ];
//            }
//
//            // 如果没有新数据需要插入
//            if (empty($insertData)) {
//                DB::commit(); // 或者直接返回成功，因为没有需要回滚的内容
//                return jsonSuccessReturn([], '没有新数据需要写入');
//            }
//
//            $inserted = OriginFlow::insert($insertData);
//            if ($inserted) {
//                DB::commit();
//                return jsonSuccessReturn([], '写入成功！');
//            } else {
//                DB::rollBack();
//                return jsonErrorReturn('fail', '写入失败！');
//            }
//        } catch (\Exception $e) {
//            DB::rollBack();
//            return jsonErrorReturn('fail', $e->getMessage());
//        }
    }
}
