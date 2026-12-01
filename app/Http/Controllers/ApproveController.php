<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Approval;
use App\Models\ApprovalOa;
use App\Models\Department;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Services\ApproveService;


class ApproveController extends Controller
{

    /**
     * @var \App\Services\ApproveService
     */
    protected $approveService;

    /**
     * @param \App\Services\ApproveService $approveService
     */
    public function __construct(ApproveService $approveService)
    {
        $this->approveService = $approveService;
    }

    /**
     * Notes:业务类型列表接口
     * User: LJX
     * Date: 2026/9/11
     * Time: 15:36
     * @return \Illuminate\Http\JsonResponse
     */
    public function types(Request $request)
    {
        $type = $request->input('type',3);
        $data = $this->approveService->types($type);
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:查看考勤审批列表接口
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function oaList(Request $request)
    {
        $type = $request->input('type');
        if ($type) {
            $approval = $this->approveService->getOaList($type);
            return jsonSuccessReturn($approval);

        } else {
            return jsonErrorReturn('fail', '类型id不存在！');
        }

    }

    /**
     * Notes:考勤审批新增接口
     * User: LJX
     * Date: 2024/3/5
     * Time: 14:27
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function oaCreate(Request $request)
    {
        $user = auth('api')->user();
        $type = $request->input('type');
        $term = $request->input('term');
        if (!$type) {
            return jsonErrorReturn('fail', '流程类型不能为空！');
        }else{
            if($type == 19 || $type == 21 ){
                $term = 2;
            }
        }
        $ids = $request->input('ids');
        if( $type == 21){
            $Ids = '';
        }else{
            if (!$ids) {
                return jsonErrorReturn('fail', '请选择发起人员！');
            } else {
                if (!is_array($ids)) {
                    return jsonErrorReturn('fail', '请传入ID数组！');
                }
                $Ids = implode(',', $ids);
            }
        }

        if($term==1){
            $start_at = $request->input('start_at');
            $end_at = $request->input('end_at');
            if($start_at >$end_at ){
                return jsonErrorReturn('fail', '审批区间配置错误！');
            }
        }else{
            $start_at = 0;
            $end_at = 0;
        }
        $way = $request->input('way');
        $userGroup = $request->input('user_group',[]);
        if (!$type) {
            return jsonErrorReturn('fail', '流程类型不能为空！');
        }
        if (!$way) {
            return jsonErrorReturn('fail', '是否需要审批不能为空！');
        }
        if($way == 1){
            if (!$userGroup) {
                return jsonErrorReturn('fail', '审批链不能为空！');
            }
            $userGroup = $request->input('user_group', []);
            $userGroup = collect($userGroup)
                ->map(fn($item) => implode('-', $item))
                ->implode(',');

        }else{
            $userGroup = '';
        }
        $copy_for = $request->input('copy_for', []);

        if ($copy_for) {
            if (!is_array($copy_for)) {
                return jsonErrorReturn('fail', '请传入抄送人ID数组！');
            }
        }
        $copyFor = implode(',', $copy_for);

        if( $type == 21){
            $approval = ApprovalOa::where(['type'=>21,'status' => 1])->first();
            if ($approval) {
                return jsonErrorReturn('fail', '已有团队预约的审批配置！');
            }
        }else{
            foreach ($ids as $val){
                //判断发起人是否已有该条件审批流程
                if($term==1){
                    $approval = ApprovalOa::where(['type' => $type, 'start_at'=>$start_at,'status' => 1])->whereRaw('FIND_IN_SET(?, user_id)', [$val])->first();
                }else{
                    $approval = ApprovalOa::where(['type' => $type, 'term'=>2,'status' => 1])->whereRaw('FIND_IN_SET(?, user_id)', [$val])->first();
                }

                if ($approval) {
                    $username = AdminUser::where('id',$val)->value('username');
                    return jsonErrorReturn('fail', '发起人'.$username.'已有对应的审批配置！');
                }
            }
        }


        try {
            DB::beginTransaction();
            $info = [
                'type' => $type,
                'creator' => $user->id,
                'user_id' => $Ids,
                'copy_for' => $copyFor,
                'start_at' => $start_at,
                'end_at' => $end_at,
                'way' => $way,
                'term' => $term,
                'step' => 1,
                'user_group' => $userGroup,
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ];
            $bool = ApprovalOa::create($info);

            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '创建成功');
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
     * Notes: 考勤审批更新接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @param int $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function oaUpdate(Request $request)
    {
        $id = $request->input('id');
        $config = ApprovalOa::find($id);
        if(!$config){
            return jsonErrorReturn('fail', '审批流不存在！');
        }
        $user = auth('api')->user();
        $type = $request->input('type');
        $term = $request->input('term');
        if (!$type) {
            return jsonErrorReturn('fail', '流程类型不能为空！');
        }else{
            if($type == 19 || $type == 21 ){
                $term = 2;
            }
        }

        if( $type == 21){
            $Ids = '';
        }else{
            $ids = $request->input('ids');
            if (!$ids) {
                return jsonErrorReturn('fail', '请选择发起人员！');
            } else {
                if (!is_array($ids)) {
                    return jsonErrorReturn('fail', '请传入ID数组！');
                }
                $Ids = implode(',', $ids);
            }
        }

        if($term==1){
            $start_at = $request->input('start_at');
            $end_at = $request->input('end_at');
            if($start_at >$end_at){
                return jsonErrorReturn('fail', '审批区间配置错误！');
            }
        }else{
            $start_at = 0;
            $end_at = 0;
        }
        $way = $request->input('way');
        $userGroup = $request->input('user_group',[]);
        if (!$type) {
            return jsonErrorReturn('fail', '流程类型不能为空！');
        }
        if (!$way) {
            return jsonErrorReturn('fail', '是否需要审批不能为空！');
        }
        if($way == 1){
            if (!$userGroup) {
                return jsonErrorReturn('fail', '审批链不能为空！');
            }
            $userGroup = $request->input('user_group', []);
            $userGroup = collect($userGroup)
                ->map(fn($item) => implode('-', $item))
                ->implode(',');

        }else{
            $userGroup = '';
        }
        $copy_for = $request->input('copy_for', []);

        if ($copy_for) {
            if (!is_array($copy_for)) {
                return jsonErrorReturn('fail', '请传入抄送人ID数组！');
            }
        }
        $copyFor = implode(',', $copy_for);

        If($type != 21 ) {
            foreach ($ids as $val) {
                //判断发起人是否已有该条件审批流程
                if ($term == 1) {
                    $approval = ApprovalOa::where(['type' => $type, 'start_at' => $start_at, 'status' => 1])->whereRaw('FIND_IN_SET(?, user_id)', [$val])->whereNot('id', $id)->first();
                } else {
                    $approval = ApprovalOa::where(['type' => $type, 'term' => 2, 'status' => 1])->whereRaw('FIND_IN_SET(?, user_id)', [$val])->whereNot('id', $id)->first();
                }

                if ($approval) {
                    $username = AdminUser::where('id', $val)->value('username');
                    return jsonErrorReturn('fail', '发起人' . $username . '已有对应的审批配置！');
                }
            }
        }

        try {
            DB::beginTransaction();
            $info = [
                'type' => $type,
                'creator' => $user->id,
                'user_id' => $Ids,
                'copy_for' => $copyFor,
                'start_at' => $start_at,
                'end_at' => $end_at,
                'term' => $term,
                'way' => $way,
                'step' => 1,
                'user_group' => $userGroup,
                'status' => 1,
                'updated_at' => now(),
            ];
            $bool = $config->update($info);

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
     * Notes:考勤审批流删除
     * User: LJX
     * Date: 2026/9/13
     * Time: 15:55
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function oaDestroy(Request $request)
    {
        $id = $request->input('id');

        $config = ApprovalOa::find($id);
        if (!$config) {
            return jsonErrorReturn('fail', '该审批设置不存在！');
        }

        try {
            DB::beginTransaction();

            $bool = $config->delete($id);
            if ($bool) {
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
    }


    /**
     * Notes:查看审批列表接口（除了考勤）
     * User: LJX
     * Date: 2023/7/3
     * Time: 9:51
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
        $type = $request->input('type');
        if ($type) {
            $approval = $this->approveService->getList($type);
            return jsonSuccessReturn($approval);

        } else {
            return jsonErrorReturn('fail', '类型id不存在！');
        }

    }

    /**
     * Notes:新增接口
     * User: LJX
     * Date: 2024/3/5
     * Time: 14:27
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function create(Request $request)
    {
        $user = auth('api')->user();
        $ids = $request->input('category_ids');
        $category = $request->input('category');
        $term = $request->input('term');
        $type = $request->input('type');
        if (!$ids) {
            return jsonErrorReturn('fail', '请选择部门或者个人！');
        } else {
            if (!is_array($ids)) {
                return jsonErrorReturn('fail', '请传入ID数组！');
            }
        }

        if (!$term) {
            return jsonErrorReturn('fail', '审批条件不能为空！');
        }

        try {
            DB::beginTransaction();
            foreach ($ids as $val) {
                $info = [
                    'type' => $type,
                    'creator' => $user->id,
                    'status' => 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                if ($category == 1) {
                    $info['department_id'] = $val;
                    $approval = Approval::where(['department_id' => $val, 'type' => $type, 'status' => 1])->first();
                } else {
                    $info['user_id'] = $val;
                    $approval = Approval::where(['user_id' => $val, 'type' => $type, 'status' => 1])->first();
                }

                if ($approval) {
                    return jsonErrorReturn('fail', '该审批配置已存在！');
                }
                $bool = $this->approveService->create($info);
                if (!$bool) {
                    DB::rollback();
                    return jsonErrorReturn('fail', '创建失败！');
                }

                //根据step分割数组
                $result = [];

                foreach ($term as $item) {
                    $step = $item['step'];
                    if (!isset($result[$step])) {
                        $result[$step] = [];
                    }
                    $result[$step][] = $item;
                }
                $term1 = isset($result[1]) ? $result[1] : [];

                if ($term1) {
                    usort($term1, function ($a, $b) {
                        return $a['end_at'] - $b['end_at'];
                    });
                    for ($i = 0; $i < count($term1) - 1; $i++) {
                        $currentEnd = $term1[$i]['end_at'];
                        $nextStart = $term1[$i + 1]['start_at'];
                        // 检查当前的 end_at 是否大于或等于下一个的 start_at
                        if (in_array($type, [1, 2, 3, 4]) && $currentEnd > $nextStart) {
                            return jsonErrorReturn('fail', '条件区间不能交叉！');
                        }
                    }
                }

                if ($type == 4) {
                    if (isset($result[2])) {
                        $term2 = $result[2];
                        if (count($term2) > 1) {
                            return jsonErrorReturn('fail', '接单维修步骤不能有多个！');
                        }
                        if (!isset($term2[0]['way']) || $term2[0]['way'] != 1) {
                            return jsonErrorReturn('fail', '维修接单不能自动通过！');
                        }
                        if (!isset($term2[0]['user_group']) || !$term2[0]['user_group']) {
                            return jsonErrorReturn('fail', '维修接单人不能为空！');
                        }
                    } else {
                        return jsonErrorReturn('fail', '接单维修步骤不能为空！');
                    }
                    $term = array_merge($term1, $term2);
                } else {
                    $term = $term1;
                }
                foreach ($term as $item) {
                    $endAt = empty($item['end_at']) ? null : $item['end_at'];
                    if ($endAt === 0) {
                        $endAt = 0;
                    }

                    $detail = [
                        'config_id' => $bool->id,
                        'start_at' => $item['start_at'],
                        'end_at' => $endAt,
                        'way' => isset($item['step']) && $item['step'] == 2 ? 1 : $item['way'],
                        'step' => isset($item['step']) ? $item['step'] : 1,
                        'user_group' => $item['way'] == 1 ? implode(',', $item['user_group']) : '',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                    $bool2 = $this->approveService->createDetail($detail);
                    if (!$bool2) {
                        DB::rollback();
                        return jsonErrorReturn('fail', '编辑失败！');
                    }
                }

            }

            if ($bool2) {
                DB::commit();
                return jsonSuccessReturn([], '创建成功');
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
        $id = $request->input('id');
        $term = $request->input('term');
        if (!$term) {
            return jsonErrorReturn('fail', '审批条件不能为空！');
        }
        $config = Approval::find($id);
        if (!$config) {
            return jsonErrorReturn('fail', '该审批设置不存在！');
        }

        try {
            DB::beginTransaction();
            $config->update(['updated_at' => now()]);
            $this->approveService->delete($id);
            //根据step分割数组
            $result = [];

            foreach ($term as $item) {
                $step = $item['step'];
                if (!isset($result[$step])) {
                    $result[$step] = [];
                }
                $result[$step][] = $item;
            }
            $term1 = isset($result[1]) ? $result[1] : [];
            if ($term1) {
                usort($term1, function ($a, $b) {
                    return $a['end_at'] - $b['end_at'];
                });
                for ($i = 0; $i < count($term1) - 1; $i++) {
                    $currentEnd = $term1[$i]['end_at'];
                    $nextStart = $term1[$i + 1]['start_at'];
                    // 检查当前的 end_at 是否大于或等于下一个的 start_at
                    if (in_array($config['type'], [1, 2, 3, 4]) && $currentEnd > $nextStart) {
                        return jsonErrorReturn('fail', '条件区间不能交叉！');
                    }
                }
            }

            if ($config['type'] == 4) {
                if (isset($result[2])) {
                    $term2 = $result[2];
                    if (count($term2) > 1) {
                        return jsonErrorReturn('fail', '接单维修步骤不能有多个！');
                    }
                    if (!isset($term2[0]['way']) || $term2[0]['way'] != 1) {
                        return jsonErrorReturn('fail', '维修接单不能自动通过！');
                    }
                    if (!isset($term2[0]['user_group']) || !$term2[0]['user_group']) {
                        return jsonErrorReturn('fail', '维修接单人不能为空！');
                    }
                } else {
                    return jsonErrorReturn('fail', '接单维修步骤不能为空！');
                }
                $term = array_merge($term1, $term2);
            } else {
                $term = $term1;
            }

            foreach ($term as $item) {
                $endAt = empty($item['end_at']) ? null : $item['end_at'];
                if ($endAt === 0) {
                    $endAt = 0;
                }

                $detail = [
                    'config_id' => $id,
                    'start_at' => $item['start_at'],
                    'end_at' => $endAt,
                    'way' => isset($item['step']) && $item['step'] == 2 ? 1 : $item['way'],
                    'step' => isset($item['step']) ? $item['step'] : 1,
                    'user_group' => $item['way'] == 1 ? implode(',', $item['user_group']) : '',
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $bool = $this->approveService->createDetail($detail);
                if (!$bool) {
                    DB::rollback();
                    return jsonErrorReturn('fail', '编辑失败！');
                }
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
     * Notes:删除接口
     * User: LJX
     * Date: 2023/6/30
     * Time: 11:29
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy(Request $request)
    {
        $id = $request->input('id');

        $config = Approval::find($id);
        if (!$config) {
            return jsonErrorReturn('fail', '该审批设置不存在！');
        }

        try {
            DB::beginTransaction();

            $bool = $this->approveService->update(['id' => $id, 'status' => 2, 'updated_at' => now()]);
            if ($bool) {
                $bool2 = $this->approveService->delete($id);
                if ($bool2) {
                    DB::commit();
                    return jsonSuccessReturn([], '删除成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '删除失败！');
                }
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '删除失败！');
            }

        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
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
        $type = $request->input('type', 1);
        $departs = Approval::where(['type' => $type, 'status' => 1])->whereNull('user_id')->pluck('department_id')->toArray();
        $ids = Approval::where(['type' => $type, 'status' => 1])->whereNull('department_id')->pluck('user_id')->toArray();

        if ($id) {
            $parent = Department::find($id);
            if ($parent) {
                $info = $this->getAllCategories($id, $departs, $ids);
                $data = [
                    'id' => $id,
                    'name' => $parent->name,
                    'parent_id' => $parent->parent_id,
                    'children' => $info
                ];
                if (in_array($id, $departs)) {
                    $data['is_set'] = 1;
                } else {
                    $data['is_set'] = 2;
                }
                $userList = AdminUser::where(['department_id' => $parent->id, 'status' => 1])->select(['id', 'username'])->get();

                foreach ($userList as &$item) {
                    if (in_array($item->id, $ids)) {
                        $item->is_set = 1;
                    } else {
                        $item->is_set = 2;
                    }
                }

                $data['user_list'] = $userList ? $userList : [];


            } else {
                return jsonErrorReturn('fail', '组织不存在！');
            }
            $data = [$data];
        } else {
            $data = $this->getAllCategories($id, $departs, $ids);
        }

        return jsonSuccessReturn($data);
    }

    public function getAllCategories($parentId = 0, $departs, $ids)
    {
        $categories = Department::where(['parent_id' => $parentId, 'status' => 1])->select(['id', 'name', 'parent_id'])->get();

        foreach ($categories as &$val) {
            if (in_array($val->id, $departs)) {
                $val->is_set = 1;
            } else {
                $val->is_set = 2;
            }
            $userList = AdminUser::where(['department_id' => $val->id, 'status' => 1])->select(['id', 'username',])->get();
            foreach ($userList as &$item) {
                if (in_array($item->id, $ids)) {
                    $item->is_set = 1;
                } else {
                    $item->is_set = 2;
                }
            }

            $val->user_list = $userList;
        }

        $categories->each(function ($category) use ($departs, $ids) {
            $category->children = self::getAllCategories($category->id, $departs, $ids);
        });

        return $categories;
    }


}
