<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Teachers;
use App\Models\Students;
use App\Models\MksUserType;
use Illuminate\Support\Facades\DB;

class MksController extends Controller
{
    /**
     * Notes: 教师增删改接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function teacherEdit(Request $request)
    {
        $params = $request->all();
        if (!isset($params['type'])) {
            return jsonErrorReturn('fail', '操作类型不能为空！');
        }

        try {
            DB::beginTransaction();

            // 验证必填字段
            $requiredFields = ['teacherId', 'teacherName', 'mobileNum', 'dept_id', 'birthDate', 'inDate', 'inComDate', 'teacherState', 'sex', 'grandDegree'];
            if ($params['type'] == 1 && !$this->validateRequiredFields($params, $requiredFields)) {
                return jsonErrorReturn('fail', '必填字段缺失！');
            }

            switch ($params['type']) {
                case 1: // 创建教师
                    if (Teachers::where('teacherId', $params['teacherId'])->exists()) {
                        return jsonErrorReturn('fail', '教师id已存在！');
                    }
                    $teacherData = array_merge($params, [
                        'password' => bcrypt('666666'),
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);
                    $bool = Teachers::create($teacherData);
                    break;

                case 2: // 更新教师信息
                    if (!isset($params['teacherId'])) {
                        return jsonErrorReturn('fail', '教师id不能为空！');
                    }
                    $teacher = Teachers::where('teacherId', $params['teacherId'])->first();
                    if (!$teacher) {
                        return jsonErrorReturn('fail', '教师不存在！');
                    }
                    $updateData = [];
                    foreach ($requiredFields as $field) {
                        if (isset($params[$field])) {
                            $updateData[$field] = $params[$field];
                        }
                    }
                    $updateData['updated_at'] = now();
                    $bool = $teacher->update($updateData);
                    break;

                default: // 删除教师（假设默认为删除）
                    if (!isset($params['teacherId'])) {
                        return jsonErrorReturn('fail', '教师id不能为空！');
                    }
                    $teacher = Teachers::where('teacherId', $params['teacherId'])->first();
                    if (!$teacher) {
                        return jsonErrorReturn('fail', '教师不存在！');
                    }
                    $bool = $teacher->update([
                        'status' => 2,
                        'updated_at' => now()
                    ]);
                    break;
            }

            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '操作成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '操作失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage() . '->' . $e->getLine());
        }
    }

    private function validateRequiredFields($params, $fields)
    {
        foreach ($fields as $field) {
            if (!isset($params[$field])) {
                return false;
            }
        }
        return true;
    }


    /**
     * Notes: 学员增删改接口
     * User: LJX
     * Date: 2023/6/29
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function studentEdit(Request $request)
    {
        $params = $request->all();
        if (!isset($params['type'])) {
            return jsonErrorReturn('fail', '操作类型不能为空！');
        }

        try {
            DB::beginTransaction();

            // 验证必填字段
            $requiredFields = ['student_id','name','img_url','identification_type', 'identification_number','birth_date','sex','grade'];
            if ($params['type'] == 1 && !$this->validateRequiredFields($params, $requiredFields)) {
                return jsonErrorReturn('fail', '必填字段缺失！');
            }

            switch ($params['type']) {
                case 1: // 创建学生
                    if (Students::where('student_id', $params['student_id'])->exists()) {
                        return jsonErrorReturn('fail', '学号已存在！');
                    }
                    $studentData = array_merge($params, [
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);
                    $bool = Students::create($studentData);
                    break;

                case 2: // 更新学生信息
                    if (!isset($params['student_id'])) {
                        return jsonErrorReturn('fail', '学号不能为空！');
                    }
                    $student = Students::where('student_id', $params['student_id'])->first();
                    if (!$student) {
                        return jsonErrorReturn('fail', '学员不存在！');
                    }
                    $updateData = [];
                    foreach ($requiredFields as $field) {
                        if (isset($params[$field])) {
                            $updateData[$field] = $params[$field];
                        }
                    }
                    $updateData['updated_at'] = now();
                    $bool = $student->update($updateData);
                    break;

                default: // 删除学生（假设默认为删除）
                    if (!isset($params['student_id'])) {
                        return jsonErrorReturn('fail', '学号不能为空！');
                    }
                    $student = Students::where('student_id', $params['student_id'])->first();
                    if (!$student) {
                        return jsonErrorReturn('fail', '学员不存在！');
                    }
                    $bool = $student->update([
                        'status' => 2,
                        'updated_at' => now()
                    ]);
                    break;
            }

            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '操作成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '操作失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage() . '->' . $e->getLine());
        }
    }


    /**
     * Notes:用户类型增删改
     * User: LJX
     * Date: 2024/11/25
     * Time: 13:52
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function userType(Request $request){
        $params = $request->all();
        if (!isset($params['type'])) {
            return jsonErrorReturn('fail', '操作类型不能为空！');
        }

        try {
            DB::beginTransaction();

            // 验证必填字段
            $requiredFields = ['id', 'name'];
            if ($params['type'] == 1 && !$this->validateRequiredFields($params, $requiredFields)) {
                return jsonErrorReturn('fail', '必填字段缺失！');
            }

            switch ($params['type']) {
                case 1: // 创建类型
                    if (MksUserType::where('id', $params['id'])->exists()) {
                        return jsonErrorReturn('fail', '用户类型id已存在！');
                    }
                    $userTypeData = array_merge($params, [
                        'status' => 1,
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);
                    $bool = MksUserType::create($userTypeData);
                    break;

                case 2: // 更新类型信息
                    if (!isset($params['id'])) {
                        return jsonErrorReturn('fail', '用户类型id不能为空！');
                    }
                    $userType = MksUserType::where('id', $params['id'])->first();
                    if (!$userType) {
                        return jsonErrorReturn('fail', '用户类型不存在！');
                    }
                    $updateData = [];
                    foreach ($requiredFields as $field) {
                        if (isset($params[$field])) {
                            $updateData[$field] = $params[$field];
                        }
                    }
                    $updateData['updated_at'] = now();
                    $bool = $userType->update($updateData);
                    break;

                default: // 删除类型（假设默认为删除）
                    if (!isset($params['id'])) {
                        return jsonErrorReturn('fail', '用户类型id不能为空！');
                    }
                    $userType = MksUserType::where('id', $params['id'])->first();
                    if (!$userType) {
                        return jsonErrorReturn('fail', '用户类型不存在！');
                    }
                    $bool = $userType->update([
                        'status' => 2,
                        'updated_at' => now()
                    ]);
                    break;
            }

            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '操作成功');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '操作失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage() . '->' . $e->getLine());
        }
    }

}
