<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use App\Models\Attendance;
use App\Models\Department;
use App\Models\DepartmentType;
use App\Models\Place;
use App\Models\Asset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;


class DataViewController extends Controller
{
    /**
     * Notes:工作人员所属单位及数量
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:26
     * @return \Illuminate\Http\JsonResponse
     */
    public function departPercent()
    {
        $data = [];
        $departmentType = DepartmentType::where('status', 1)->get();

        if (!$departmentType->isEmpty()) {
            foreach ($departmentType as $val) {
                $departmentIds = [];
                $departments = Department::where('type', $val['id'])->get();

                foreach ($departments as $department) {
                    // 修正：将 array_merge 的结果赋值给 $departmentIds
                    $departmentIds = array_merge($departmentIds, Department::allChildrenIds($department['id']));
                }

                $data[] = [
                    'name' => $val['name'],
                    'value' => AdminUser::whereIn('department_id', $departmentIds)->count()
                ];
            }
        }

        return jsonSuccessReturn($data);
    }

    /**
     * Notes:人员性别比
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:28
     * @return \Illuminate\Http\JsonResponse
     */
    public function sexPercent()
    {

        $data = [
            ['name'=>'男','value'=>AdminUser::where(['sex'=>1,'status'=>1])->count()],
            ['name'=>'女','value'=>AdminUser::where(['sex'=>2,'status'=>1])->count()]
        ];
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:今日员工出勤
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:28
     * @return \Illuminate\Http\JsonResponse
     */
    public function todayWork()
    {
        $workerIds = Attendance::where(['work_date'=>date('Y-m-d'),'dayType'=>1])->whereNotNull('clock_in')->pluck('user_id')->toArray();//今日出勤人id数组
        $unWorkerIds = Attendance::where(['work_date'=>date('Y-m-d'),'dayType'=>1])->whereNull('clock_in')->pluck('user_id')->toArray();//今日缺勤人id数组
        $departments = Department::where(['parent_id'=>1,'status'=>1])->get();
        $data = [];
        foreach ($departments as $department) {
            // 统计该部门总人数
//            $totalCount = AdminUser::where('department_id', $department->id)->count();

            // 统计该部门出勤人数
            $attendanceCount = AdminUser::where('department_id', $department->id)
                ->whereIn('id', $workerIds)
                ->count();

            // 统计该部门缺勤人数
            $absenceCount = AdminUser::where('department_id', $department->id)
                ->whereIn('id', $unWorkerIds)
                ->count();

            $data[] = [
                'name' => $department->name,
                'value' => $attendanceCount,  // 出勤人数
                'value2' => $absenceCount     // 缺勤人数
            ];
        }
        return jsonSuccessReturn($data);
    }

    /**
     * Notes:培训机构工作人员统计
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:26
     * @return \Illuminate\Http\JsonResponse
     */
    public function trainDepart()
    {
        $data = [];
        $departments = Department::where(['parent_id'=>0,'type'=>2,'status'=>1])->get();

        if(!$departments->isEmpty()){
            foreach ($departments as $val){
                $data[]=[
                    'name'=>$val['name'],
                    'value'=>AdminUser::whereIn('department_id',Department::allChildrenIds($val['id']))->count()
                ];
            }
        }

        return jsonSuccessReturn($data);
    }


    /**
     * Notes:各展厅实时人数
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:26
     * @return \Illuminate\Http\JsonResponse
     */
    public function customFlow()
    {
        $data = [];
        $places = Place::where('type', 1)->where('status', 1)->get();

        if (!$places->isEmpty()) {
            foreach ($places as $val) {
                // 这里可以根据需要计算实际的value值
             //   $actualValue = $this->calculateValue($val); // 假设的计算方法

                $data[] = [
                    'name' => $val['name'],
                  //  'value' => $actualValue
                    'value' => 0
                ];
            }
        }

        // 排序并取前10
        usort($data, function($a, $b) {
            return $b['value'] - $a['value'];
        });

        $topTen = array_slice($data, 0, 10);

        return jsonSuccessReturn($topTen);
    }


    /**
     * Notes:各展项互动次数
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:26
     * @return \Illuminate\Http\JsonResponse
     */
    public function playCount()
    {
        $data = [];
        $assets = Asset::where(['state' => 1, 'status' => 1])->get();

        if (!$assets->isEmpty()) {
            foreach ($assets as $val) {
                // 这里可以根据需要计算实际的value值
                //   $playCount = $this->calculateValue($val); // 假设的计算方法

                $data[] = [
                    'name' => $val['name'],
                    //  'value' => $playCount
                    'value' => 0
                ];
            }
        }

        // 排序并取前10
        usort($data, function($a, $b) {
            return $b['value'] - $a['value'];
        });

        $topTen = array_slice($data, 0, 10);

        return jsonSuccessReturn($topTen);
    }

    /**
     * Notes:展项完好率
     * User: LJX
     * Date: 2025/10/31
     * Time: 17:28
     * @return \Illuminate\Http\JsonResponse
     */
    public function intact()
    {
        $intact = Asset::where(['state' => 1, 'status' => 1])->count();
        $all = Asset::where(['status' => 1])->count();

// 计算百分比并保留两位小数
        $percentage = $all > 0 ? number_format(($intact / $all) * 100, 2, '.', '').'%' : 0;

        $data = [
            'intact_count' => $intact,
            'total_count' => $all,
            'percent' => $percentage
        ];

        return jsonSuccessReturn($data);
    }

}
