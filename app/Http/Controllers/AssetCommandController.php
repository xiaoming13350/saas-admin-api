<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use Illuminate\Http\Request;
use App\Models\AssetCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class AssetCommandController extends Controller
{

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

        $AssetCommands = AssetCommand::where('status', 1)->orderBy('order','desc')->get(['id', 'name'])->toArray();
        $total = count($AssetCommands);
        $data = [
            'list' => $AssetCommands,
            'total' => $total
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
                Rule::unique('asset_commands')->where(function ($query) {
                    $query->where('status', 1);
                })],
            'asset_id' => 'required',
            'code' => 'required',
            'address' => 'required',
            'type' => 'required',
            'order' => 'required|unique:asset_commands,order,NULL,id,',
        ], [
            'name.required' => '命令名称不能为空',
            'name.unique' => '该名称已存在',
            'asset_id.required' => '资产id不能为空',
            'code.required' => '操作命令不能为空',
            'address.required' => '通讯地址不能为空',
            'type.required' => '协议类型不能为空',
            'order.required' => '排序不能为空',
            'order.unique' => '排序不能重复',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'code' => $request->input('code'),
            'asset_id' => $request->input('asset_id'),
            'address' =>$request->input('address'),
            'type' => $request->input('type'),
            'order' =>$request->input('order'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        try {
            DB::beginTransaction();
            $bool = AssetCommand::create($info);
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn(['id'=>$bool->id], '创建成功');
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
            $AssetCommand = AssetCommand::find($id);
            if ($AssetCommand) {
                return jsonSuccessReturn($AssetCommand);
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
        $AssetCommand = AssetCommand::find($id);
        if (!$AssetCommand) {
            return jsonErrorReturn('fail', '该命令不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('asset_commands')->where(function ($query) {
                    $query->where('status', 1);
                })->ignore($id),
            ],
            'asset_id' => 'required',
            'code' => 'required',
            'address' => 'required',
            'type' => 'required',
            'order' => 'required|unique:asset_commands,order,NULL,id,',
        ], [
            'name.required' => '命令名称不能为空',
            'name.unique' => '该名称已存在',
            'asset_id.required' => '资产id不能为空',
            'code.required' => '操作命令不能为空',
            'address.required' => '通讯地址不能为空',
            'type.required' => '协议类型不能为空',
            'order.required' => '排序不能为空',
            'order.unique' => '排序不能重复',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'name' => $request->input('name'),
            'asset_id' => $request->input('asset_id'),
            'code' => $request->input('code'),
            'address' =>$request->input('address'),
            'type' => $request->input('type'),
            'order' =>$request->input('order'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if ($AssetCommand->update($info)) {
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
        $id = $request->input('id', '');
        if ($id) {
            $AssetCommand = AssetCommand::find($id);
            if (!$AssetCommand) {
                return jsonErrorReturn('fail', '类型不存在！');
            }
            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($AssetCommand->update($info)) {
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


}
