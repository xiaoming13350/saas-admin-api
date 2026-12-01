<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Asset;
use App\Models\Department;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use Illuminate\Http\Request;

use App\Models\AssetRepair;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Services\RepairService;


class AssetRepairController extends Controller
{
    protected $repairService;

    protected $workOrderService;


    public function __construct(RepairService $repairService , WorkOrderService $workOrderService)
    {
        $this->repairService = $repairService;
        $this->workOrderService = $workOrderService;
    }

    /**
     * Notes:损坏分类
     * User: LJX
     * Date: 2026/11/07
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function brokenType()
    {
        $configData = config('sass.broken_type');

        $data = [];
        foreach ($configData as $key => $value) {
            $data[] = [
                'value' => $key,
                'label' => $value,
            ];
        }

        return jsonSuccessReturn($data);
    }

    /**
     * Notes: 进行中的维修单接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function onRepairList(Request $request)
    {
        $id = $request->input('id');
        if ($id) {
            $info = AssetRepair::where('asset_id',$id)->whereIn('state',[1,2,3])->get(['id','report_content','created_at','level', 'type', 'interact', 'unit',]);
            return jsonSuccessReturn($info);
        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }
    }

    /**
     * Notes:待审批维修id接口
     * User: LJX
     * Date: 2024/5/29
     * Time: 10:34
     * @return \Illuminate\Http\JsonResponse
     */
    public function pendingId()
    {
        $user = auth('api')->user();
        $data = $this->repairService->pending($user->id);
        return jsonSuccessReturn($data);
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
        $param=[
            'page' => $request->input('page', ''),
            'limit' => $request->input('limit', ''),
            'name' => $request->input('name', ''),
            'state' => $request->input('state', ''),
            'start_time' => $request->input('start_time', ''),
            'end_time' => $request->input('end_time', ''),
            'applicant' => $request->input('applicant', ''),
            'repairer' => $request->input('repairer', ''),
            'is_approve' => $request->input('is_approve'),
        ];

        if ($param['start_time'] > $param['end_time'] ) {
            return jsonErrorReturn('fail', '开始时间不能大于结束时间！');
        }

        $data = $this->repairService->list($param);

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
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        $validator = Validator::make($request->all(), [
            'asset_id' => 'required',
            'level' => 'required',
            'type' => 'required',
            'interact' => 'required',
            'unit' => 'required',
            'broken' => 'required'
        ], [
            'asset_id.required' => '资产id不能为空',
            'broken.required' => '损坏比不能为零'
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $asset = Asset::find($request->input('asset_id'));
        if(!$asset){
            return jsonErrorReturn('fail', '该资产不存在！');
        }/*else{
            if(in_array($asset->state,[3,4,5])){
                return jsonErrorReturn('fail', '维修中！');
            }
        }*/
        $info = [
            'asset_id' => $request->input('asset_id'),
            'asset_name' => Asset::where('id',$request->input('asset_id'))->value('name'),
            'applicant' => $request->input('applicant',''),
            'report_content' => $request->input('report_content'),
            'cost' => $request->input('cost',0),
            'report_img' => $request->input('report_img',''),
            'broken' => $request->input('broken',0),
            'level' => $request->input('level',0),
            'type' => $request->input('type',0),
            'interact' => $request->input('interact',0),
            'unit' => $request->input('unit',0),
            'status' => 1,
            'state' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if(!$info['applicant']){
            $info['applicant'] = $admin ->id;
        }

        if(!$info['cost']){
            $info['cost'] = 0;
        }

        //获取审批人
        $approval = $this->repairService->getApprover($admin->id,$admin->department_id,$info['cost']);
        if(!$approval){
            return jsonErrorReturn('fail', '暂无对应审批流程，请等待管理员设置后重新提交！');
        }

        try {
            DB::beginTransaction();
            $info['approver'] = json_encode($approval);
            $AssetRepair = $this->repairService->create($info);
            if ($AssetRepair) {
                $isApprove = 2;
                $stepCount = 1;
                foreach($approval as $val){
                    $appoversInfo = explode('-',$val);
                    $appovers = $appoversInfo[0];
                    $step = $appoversInfo[1];
                    if(!$appovers){
                        $completeOrder = [
                            'user_id' => 0,
                            'applicant' =>$admin->id,
                            'real_id' => $AssetRepair->id,
                            'table_name' => 'asset_repairs',
                            'created_at' => now(),
                            'updated_at' => now(),
                            'step' => $step,
                            'status' => 2,
                        ];
                        $this->workOrderService->createComplete($completeOrder);
                        $stepCount++;
                    }else{
                        if($step==1){
                            $isApprove = 1;
                        }
                        break;
                    }
                }

                $assetRepair = AssetRepair::find($AssetRepair->id);
                if($isApprove==2){
                    $assetState = 4;
                    $assetRepair->update(['updated_at'=>now(),'state'=>2,'step'=>count($approval),'is_approve'=>2]);
                }else{
                    $assetState = 3;
                    $assetRepair->update(['updated_at'=>now(),'step'=>$stepCount]);
                }
                //修改资产状态--202261107 报修以后资产状态只有维修中
                Asset::where('id',$request->input('asset_id'))->update(['state'=>5]);
                //生成工单
                $order = [
                    'user_id' => $appovers,
                    'applicant' => $info['applicant'],
                    'real_id' => $AssetRepair->id,
                    'table_name' => 'asset_repairs',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'status' => 1,
                    'step' => $step,
                ];
                $bool = $this->workOrderService->createOrUpdate($order);
                if ($bool) {
                    DB::commit();
                    return jsonSuccessReturn(['repair_id'=>$AssetRepair->id,'work_id'=>$bool->id], '创建成功');
                } else {
                    DB::rollback();
                    return jsonErrorReturn('fail', '工单生成失败，创建失败！');
                }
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
            $info = $this->repairService->info($id);
            if ($info) {
                return jsonSuccessReturn($info);
            } else {
                return jsonErrorReturn('fail', '无效的Id！');
            }

        } else {
            return jsonErrorReturn('fail', 'Id不存在！');
        }

    }

    /**
     * Notes:获取维修人接口
     * User: LJX
     * Date: 2024/8/13
     * Time: 19:10
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function receiver(Request $request)
    {
        $id = $request->input('user_id');
        $user = AdminUser::find($id);
        if (!$user) {
            return jsonErrorReturn('fail', '发起人不存在！');
        }

        $receiver = $this->repairService->getReceiver($user->id,$user->department_id);
        if ($receiver) {
           return jsonSuccessReturn($receiver);

        } else {
            return jsonErrorReturn('fail', '维修人不存在！');
        }

    }


    /**
     * Notes:维修审批
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function approve(Request $request)
    {
        $id = $request->input('id', '');
        $status = $request->input('status', '');
        $refuse = $request->input('refuse', '');
        $repair = AssetRepair::where(['id' => $id,'state'=>1])->first();
        if (!$repair) {
            return jsonErrorReturn('fail', '该维修单不存在！');
        }
        if (!$status) {
            return jsonErrorReturn('fail', '审批状态不能为空！');
        }
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }


        try {
            DB::beginTransaction();

            $data = $this->repairService->approve($id, $status, $refuse);
            $bool = $data['bool'];
            $nextApprover = $data['nextApprover'];
            $nextStep = $data['nextStep'];

            if ($bool) {

                $order = WorkOrder::where(['real_id'=>$id,'table_name'=>'asset_repairs','status'=>1])->first();
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $order->applicant,
                    'real_id' => $order->real_id,
                    'table_name' => $order->table_name,
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => $order->step,
                    'status' => $status,
                ];
                $this->workOrderService->createComplete($completeOrder);
                if (!$nextApprover) {
                    do {
                        $data = $this->repairService->approve($id, $status, '');
                        $nextApprover = $data['nextApprover'];
                        $nextStep = $data['nextStep'];
                        $completeOrder = [
                            'user_id' => 0,
                            'applicant' => $order->applicant,
                            'real_id' => $id,
                            'table_name' => $order->table_name,
                            'created_at' => now(),
                            'updated_at' => now(),
                            'step' => $order->step,
                            'status' => $status,
                        ];
                        $this->workOrderService->createComplete($completeOrder);
                    } while (!$nextApprover && $nextApprover !=='over'); // 继续循环，直到 $nextApprover 不为空或者等于over
                    if($nextApprover=='over'){
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                    }else{
                        $info = [
                            'id' => $order->id,
                            'user_id' => $nextApprover,
                            'step' => $nextStep,
                            'updated_at' => now(),
                        ];
                    }
                } else {
                    if($nextApprover == 'over'){
                        $info = [
                            'id' => $order->id,
                            'status' => 2,
                            'updated_at' => now(),
                        ];
                    }else{
                        $info = [
                            'id' => $order->id,
                            'user_id' => $nextApprover,
                            'step' => $nextStep,
                            'updated_at' => now(),
                        ];
                    }
                }
                $bool2 = $this->workOrderService->createOrUpdate($info);
                if ($bool2) {
                    DB::commit();
                    return jsonSuccessReturn([], '审批成功');
                }
            }

            DB::rollback();
            return jsonErrorReturn('fail', '审批失败！');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:接单维修
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function receive(Request $request)
    {
        $id = $request->input('id', '');

        $repairer = $request->input('repairer', '');
        $repair_content = $request->input('repair_content', '');
        $repair_img = $request->input('repair_img', '');
        $repair = AssetRepair::find($id);
        if (!$repair) {
            return jsonErrorReturn('fail', '该维修单不存在！');
        }


        if (!$repairer) {
            return jsonErrorReturn('fail', '维修人不能为空！');
        }


        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        try {
            DB::beginTransaction();
            // 修改维修审批人
            if ($repair->update(['repairer' => $repairer,'state'=>3,'repair_content'=>$repair_content,'repair_img'=>$repair_img,'repair_start_at'=>now(),'updated_at'=>now()])) {
//                Asset::where('id',$repair->asset_id)->update(['state'=>5,'updated_at' => now()]);

                $order = WorkOrder::where(['real_id'=>$id,'table_name'=>'asset_repairs','status'=>1])->first();
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $order->applicant,
                    'real_id' => $order->real_id,
                    'table_name' => 'asset_repairs',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => $order->step,
                    'status' => 2,
                ];

                $info = [
                    'id' => $order->id,
                    'user_id' => $repairer,
                    'step' => 2,
                    'updated_at' => now(),
                ];

                $bool2 = $this->workOrderService->createOrUpdate($info);
                $bool3 = $this->workOrderService->createComplete($completeOrder);
                if ($bool2 && $bool3) {
                    DB::commit();
                    return jsonSuccessReturn([], '提交成功');
                }
            }

            DB::rollback();
            return jsonErrorReturn('fail', '提交失败！');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:维修完成
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function finish(Request $request)
    {
        $id = $request->input('id', '');
        $status = $request->input('status', '');
        $real_cost = $request->input('real_cost', 0);

        $AssetRepair = AssetRepair::find($id);
        if (!$AssetRepair) {
            return jsonErrorReturn('fail', '该维修单不存在！');
        }
        if (!$status) {
            return jsonErrorReturn('fail', '维修结果不能为空！');
        }
        $admin = auth('api')->user();
        if (!$admin) {
            return jsonErrorReturn('authExistError');
        }
        try {
            DB::beginTransaction();
            // 修改维修审批人
            if ($AssetRepair->update(['state'=>$status,'real_cost'=>$real_cost,'repair_end_at'=>now(),'updated_at'=>now()])) {
                if($status==4){//已修复
                    Asset::where('id',$AssetRepair->asset_id)->increment('repair_num');//增加维修次数
                   $brokenCount = $AssetRepair::where('asset_id',$AssetRepair->asset_id)->whereNotIn('state',[4,6,7])->count();//检查是否还有未修复的维修单
                    if($brokenCount==0){
                        Asset::where('id',$AssetRepair->asset_id)->update(['state'=>1,'updated_at' => now()]);
                    }
                }else{//未修复
                    Asset::where('id',$AssetRepair->asset_id)->update(['state'=>6,'updated_at' => now()]);
                }

                $order = WorkOrder::where(['real_id'=>$id,'table_name'=>'asset_repairs','status'=>1])->first();
                //修改工单表状态
                $completeOrder = [
                    'user_id' => $admin->id,
                    'applicant' => $order->applicant,
                    'real_id' => $order->real_id,
                    'table_name' => 'asset_repairs',
                    'created_at' => now(),
                    'updated_at' => now(),
                    'step' => 2,
                    'status' => $status,
                ];

                $info = [
                    'id' => $order->id,
                    'status' => 2,
                    'updated_at' => now(),
                ];

                $bool2 = $this->workOrderService->createOrUpdate($info);
                $bool3 = $this->workOrderService->createComplete($completeOrder);
                if ($bool2 && $bool3) {
                    DB::commit();
                    return jsonSuccessReturn([], '提交成功');
                }
                DB::commit();
                return jsonSuccessReturn([], '提交成功');
            }

            DB::rollback();
            return jsonErrorReturn('fail', '提交失败！');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }

    /**
     * Notes:撤销接口
     * User: LJX
     * Date: 2023/9/27
     * Time: 14:02
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function cancel(Request $request)
    {
        $id = $request->input('id', '');
        $admin = auth('api')->user();
        $AssetRepair = AssetRepair::find($id);
        if (!$AssetRepair) {
            return jsonErrorReturn('fail', '该维修单不存在！');
        }
        if ($AssetRepair->applicant!=$admin->id) {
            return jsonErrorReturn('fail', '无法撤销他人维修单！');
        }
        if (!$AssetRepair->state>3) {
            return jsonErrorReturn('fail', '流程已完结，无法撤销！');
        }

        try {
            DB::beginTransaction();
            // 修改维修审批人
            if ($AssetRepair->update(['state'=>7,'updated_at'=>now()])) {

                Asset::where('id',$AssetRepair->asset_id)->update(['state'=>1,'updated_at' => now()]);
                WorkOrder::where(['real_id'=>$id,'table_name'=>'asset_repairs'])->update(['status'=>3,'updated_at' => now()]);
                DB::commit();
                return jsonSuccessReturn([], '撤销成功');
            }

            DB::rollback();
            return jsonErrorReturn('fail', '撤销失败！');
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }
}
