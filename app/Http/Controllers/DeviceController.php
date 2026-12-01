<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;


class DeviceController extends Controller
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

        $Devices = Device::where('status', 1)->orderBy('created_at','desc')->get(['id', 'name'])->toArray();
        $total = count($Devices);
        $data = [
            'list' => $Devices,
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
                Rule::unique('devices')->where(function ($query) {
                    $query->where('status', 1);
                })],
            'asset_id' => 'required',
            'type' => 'required',
            'ip' => 'required',

        ], [
            'name.required' => '设备名称不能为空',
            'name.unique' => '该名称已存在',
            'asset_id.required' => '资产id不能为空',
            'type.required' => '类型不能为空',
            'ip.required' => 'ip地址不能为空',

        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'asset_id' => $request->input('asset_id'),
            'name' => $request->input('name'),
            'ip' => $request->input('ip'),
            'port' =>$request->input('port'),
            'type' => $request->input('type'),
            'mac_address' => $request->input('mac_address'),
            'get_status' => $request->input('get_status'),
            'open_code' => $request->input('open_code'),
            'close_code' => $request->input('close_code'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        try {
            DB::beginTransaction();
            $bool = Device::create($info);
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
            $Device = Device::find($id);
            if ($Device) {
                return jsonSuccessReturn($Device);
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
        $Device = Device::find($id);
        if (!$Device) {
            return jsonErrorReturn('fail', '该设备不存在！');
        }

        $validator = Validator::make($request->all(), [
            'name' => [
                'required',
                Rule::unique('devices')->where(function ($query) {
                    $query->where('status', 1);
                })->ignore($id)],
            'asset_id' => 'required',
            'type' => 'required',
            'ip' => 'required',

        ], [
            'name.required' => '设备名称不能为空',
            'name.unique' => '该名称已存在',
            'asset_id.required' => '资产id不能为空',
            'type.required' => '类型不能为空',
            'ip.required' => 'ip地址不能为空',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $info = [
            'asset_id' => $request->input('asset_id'),
            'name' => $request->input('name'),
            'ip' => $request->input('ip'),
            'port' =>$request->input('port'),
            'type' => $request->input('type'),
            'mac_address' => $request->input('mac_address'),
            'get_status' => $request->input('get_status'),
            'open_code' => $request->input('open_code'),
            'close_code' => $request->input('close_code'),
            'order' =>$request->input('order'),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        try {
            DB::beginTransaction();

            if ($Device->update($info)) {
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
            $Device = Device::find($id);
            if (!$Device) {
                return jsonErrorReturn('fail', '设备不存在！');
            }
            $info = [
                'status' => 2,
                'updated_at' => now(),
            ];
            try {
                DB::beginTransaction();

                if ($Device->update($info)) {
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
