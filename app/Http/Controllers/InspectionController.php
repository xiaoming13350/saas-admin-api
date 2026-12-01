<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Asset;
use App\Models\Place;
use Illuminate\Http\Request;
use App\Models\Inspection;
use App\Models\InspectionLog;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\DB;


class InspectionController extends Controller
{

    /**
     * Notes: 场地资产列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function placeAsset(Request $request)
    {
        $place = Place::where('status', 1)->select(['id', 'name'])->get()->toArray();

        if ($place) {
            // 先转换父级：id/name → value/label
            $place = array_map(function ($item) {
                return [
                    'value' => $item['id'],
                    'label' => $item['name'],
                    'children' => []
                ];
            }, $place);

            // 再处理 children
            foreach ($place as &$val) {
                $children = Asset::where('place_id', $val['value']) // 注意：现在主键是 value
                ->where('status', 1)
                    ->select(['id', 'name'])
                    ->get()
                    ->toArray();

                // 转换子项：id/name → value/label
                $val['children'] = array_map(function ($child) {
                    return [
                        'value' => $child['id'],
                        'label' => $child['name']
                    ];
                }, $children);
            }
        }

        return jsonSuccessReturn($place);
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

        $query = Inspection::query();
        if (!empty($name)) {
            $query->where('name', 'like', "%{$name}%");
        }
        if (!empty($type)) {
            $query->where('type', $type);
        }
        if (!empty($page) && !empty($limit)) {
            $query->forPage($page, $limit);
        }
        $Inspections = $query->where('status', 1)->get()->toArray();
        $total = count($Inspections);

        $data = [
            'list' => $Inspections,
            'total' => $total,
            'page' => intval($page),
            'limit' => intval($limit)
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 巡检记录列表接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logList(Request $request)
    {
        $page = $request->input('page', '');
        $limit = $request->input('limit', '');
        $name = $request->input('name', '');
        $type = $request->input('type', '');
        $username = $request->input('username', '');
        $asset_status = $request->input('asset_status', '');
        $status = $request->input('status', '');
        $started_at = $request->input('started_at');
        $end_at = $request->input('end_at');

        if ($started_at > $end_at) {
            return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
        }

        $query = InspectionLog::query();
        if (!empty($name)) {
            $query->where('inspection_name', 'like', "%{$name}%");
        }
        if (!empty($type)) {
            $query->where('inspection_type', $type);
        }
        if (!empty($username)) {
            $users = AdminUser::where('username', 'like', "%{$username}%")->pluck('id')->toArray();
            $query->whereIn('user_id', $users);
        }
        if (!empty($asset_status)) {
            $query->where('asset_status', $asset_status);
        }
        if (!empty($started_at)) {
            $query->where('created_at', '>=', $started_at);
        }
        if (!empty($end_at)) {
            $query->where('created_at', '<=', $end_at);
        }
        if (!empty($status)) {
            $query->where('status', $status);
        }
        if (!empty($page) && !empty($limit)) {
            $query->forPage($page, $limit);
        }
        $Inspections = $query->get()->toArray();
        foreach ($Inspections as &$val) {
            $place_id = Asset::where('id', $val['asset_id'])->value('id');
            $val['place_name'] = Place::where('id', $place_id)->value('name');
            $val['started_at'] = Inspection::where('id', $val['inspection_id'])->value('started_at');
            $val['end_at'] = Inspection::where('id', $val['inspection_id'])->value('end_at');
        }
        $total = count($Inspections);

        $data = [
            'list' => $Inspections,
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
            'name' => 'required',
            'type' => 'required',
            'started_at' => 'required',
            'end_at' => 'required',
            'assets' => 'required|array|min:1',
            'content' => 'required',
        ], [
            'name.required' => '计划名称不能为空',
            'type.required' => '巡检类型不能为空',
            'started_at.required' => '计划开始时间不能为空',
            'end_at.required' => '计划结束时间不能为空',
            'assets.required' => '巡检展项不能为空',
            'assets.array' => '巡检展项必须是数组',
            'assets.min' => '至少选择一个巡检展项',
            'content.required' => '巡检项设置不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }
        $assets = $request->input('assets');
        if (!is_array($assets)) {
            return jsonErrorReturn('fail', 'assets参数格式错误！');
        }
        $assetsCount = count($assets);
        $info = [
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'started_at' => $request->input('started_at'),
            'end_at' => $request->input('end_at'),
            'asset_Ids' => implode(',', $assets),
            'type_term' => $request->input('type_term'),
            'content' => $request->input('content'),
            'asset_count' => $assetsCount,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (!empty($info['started_at']) && !empty($info['end_at'])) {
            if ($info['started_at'] > $info['end_at']) {
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }
        } else {
            return jsonErrorReturn('fail', '巡检计划起止时间不能为空！');
        }
        try {
            DB::beginTransaction();

            // 创建主计划
            $inspection = Inspection::create($info);
            if (!$inspection) {
                DB::rollback();
                return jsonErrorReturn('fail', '创建失败！');
            }

            // 获取资产信息（只取需要的字段）
            $assetsData = Asset::whereIn('id', $assets)
                ->select('id', 'name')
                ->get()
                ->keyBy('id'); // 转为 id => [name, id] 的 map，便于快速查找

            // 构建批量插入数据
            $inspectionLogs = [];
            foreach ($assets as $assetId) {
                if (!isset($assetsData[$assetId])) {
                    continue; // 跳过无效 ID（可选：也可提前校验）
                }
                $asset = $assetsData[$assetId];
                $inspectionLogs[] = [
                    'asset_name' => $asset['name'],
                    'asset_id' => $asset['id'],
                    'inspection_id' => $inspection->id,
                    'inspection_name' => $info['name'],
                    'inspection_type' => $info['type'],
                    'asset_status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // 批量插入（1 次 SQL）
            if (!empty($inspectionLogs)) {
                $inserted = DB::table('inspection_logs')->insert($inspectionLogs);
                if (!$inserted) {
                    DB::rollback();
                    return jsonErrorReturn('fail', '创建巡检日志失败！');
                }
            }

            DB::commit();
            return jsonSuccessReturn(['id' => $inspection->id], '创建成功');

        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', '系统异常，请稍后重试');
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
            $Inspection = Inspection::find($id);
            if ($Inspection) {
                return jsonSuccessReturn($Inspection);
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
        // 查找原记录
        $inspection = Inspection::find($id);
        if (!$inspection) {
            return jsonErrorReturn('fail', '巡检计划不存在');
        }
        $validator = Validator::make($request->all(), [
            'name' => 'required',
            'type' => 'required',
            'started_at' => 'required',
            'end_at' => 'required',
            'assets' => 'required',
            'content' => 'required',
        ], [
            'name.required' => '计划名称不能为空',
            'type.required' => '巡检类型不能为空',
            'started_at.required' => '计划开始时间不能为空',
            'end_at.required' => '计划结束时间不能为空',
            'assets.required' => '巡检展项不能为空',
            'content.required' => '巡检项设置不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $assets = $request->input('assets');
        if (!is_array($assets)) {
            return jsonErrorReturn('fail', 'assets参数格式错误！');
        }
        $assetsCount = count($assets);
        // 准备更新数据
        $updateData = [
            'name' => $request->input('name'),
            'type' => $request->input('type'),
            'started_at' => $request->input('started_at'),
            'end_at' => $request->input('end_at'),
            'asset_Ids' => implode(',', $assets),
            'asset_count' => $assetsCount,
            'type_term' => $request->input('type_term'),
            'content' => $request->input('content'),
            'updated_at' => now(),
        ];
        if (!empty($updateData['started_at']) && !empty($updateData['end_at'])) {
            if ($updateData['started_at'] > $updateData['end_at']) {
                return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
            }
        } else {
            return jsonErrorReturn('fail', '巡检计划起止时间不能为空！');
        }
        try {
            DB::beginTransaction();

            // 更新主表
            $updated = $inspection->update($updateData);
            if (!$updated) {
                DB::rollback();
                return jsonErrorReturn('fail', '更新失败');
            }

            // 删除旧的 inspection_logs
            DB::table('inspection_logs')->where('inspection_id', $id)->delete();

            // 获取新的资产信息
            $assetsData = Asset::whereIn('id', $assets)
                ->select('id', 'name')
                ->get()
                ->keyBy('id');

            // 构建新的日志数据
            $inspectionLogs = [];
            foreach ($assets as $assetId) {
                if (!isset($assetsData[$assetId])) continue;

                $asset = $assetsData[$assetId];
                $inspectionLogs[] = [
                    'asset_name' => $asset['name'],
                    'asset_id' => $asset['id'],
                    'inspection_id' => $id,
                    'inspection_name' => $updateData['name'],
                    'inspection_type' => $updateData['type'],
                    'asset_status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            // 批量插入新日志
            if (!empty($inspectionLogs)) {
                $inserted = DB::table('inspection_logs')->insert($inspectionLogs);
                if (!$inserted) {
                    DB::rollback();
                    return jsonErrorReturn('fail', '更新巡检展项日志失败');
                }
            }

            DB::commit();
            return jsonSuccessReturn([], '更新成功');

        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', '系统异常，请稍后重试');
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
        $id = $request->input('id', '');
        if ($id) {
            $Inspection = Inspection::find($id);
            if (!$Inspection) {
                return jsonErrorReturn('fail', '巡检计划不存在！');
            }

            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($Inspection->update($info)) {
                    // 删除旧的 inspection_logs
                    DB::table('inspection_logs')->where('inspection_id', $id)->delete();
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }

    /**
     * Notes:巡检接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function check(Request $request)
    {
        $id = $request->input('id', '');
        $content = $request->input('content', '');
        $img_url = $request->input('img_url', '');
        $asset_status = $request->input('asset_status', '');
        if ($id) {
            $InspectionLog = InspectionLog::find($id);
            if (!$InspectionLog) {
                return jsonErrorReturn('fail', '巡检工单不存在！');
            }

            $info = [
                'img_url' => $img_url,
                'content' => $content,
                'asset_status' => $asset_status,
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($InspectionLog->update($info)) {

                    DB::commit();
                    return jsonSuccessReturn([], '提交成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '提交失败！');
                }
            } catch (\Exception $e) {
                DB::rollback();
                return jsonErrorReturn('fail', $e->getMessage());
            }

        } else {
            return jsonErrorReturn('fail', '无效的Id！');
        }
    }


}
