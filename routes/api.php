<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\ApproveController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\ClockController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DepartmentTypeController;
use App\Http\Controllers\MenuController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PlaceTypeController;
use App\Http\Controllers\AssetController;
use App\Http\Controllers\AssetRepairController;
use App\Http\Controllers\AssetCommandController;
use App\Http\Controllers\AssetTypeController;
use App\Http\Controllers\AssetSupplierController;
use App\Http\Controllers\ActivityController;
use App\Http\Controllers\InfoController;
use App\Http\Controllers\OaController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\PlaceCheckController;
use App\Http\Controllers\TeamReservationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ScreenController;
use App\Http\Controllers\CommonController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\UploadController;
use App\Http\Middleware\CheckAdmin;
use App\Http\Middleware\CheckTeam;
use App\Http\Middleware\CheckMks;
use App\Http\Middleware\CheckMenuPermission;
use App\Http\Middleware\SetMenuId;
use App\Http\Middleware\CheckWxMenuPermission;
use App\Http\Controllers\AlarmController;
use App\Http\Controllers\CameraController;
use App\Http\Controllers\MksController;
use App\Http\Controllers\CustomFlowController;
use App\Http\Controllers\TanAoDataController;
use App\Http\Controllers\AssetLimitController;
use App\Http\Controllers\InspectionController;
use App\Http\Controllers\GuardController;
use App\Http\Controllers\DataViewController;
use App\Http\Controllers\VideoController;
use App\Http\Controllers\Co2Controller;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\LogsController;
use App\Http\Controllers\DailyController;


/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

//预警测试接口
Route::post('deeplearning/gather', [AlarmController::class, 'monitor']);

Route::post('monitor/upload', [AlarmController::class, 'upload']);
Route::post('monitor', [AlarmController::class, 'monitor']);

Route::get('/health', function () {
    return response()->json([ 'status' => 'ok' ]);
});
Route::prefix('api/v1')->name('api.v1.')->group(function () {
    Route::get('version', function () {
        return 'this is version v1';
    })->name('version');

    // 登录
    Route::post('screenLogin', [LoginController::class, 'screenLogin']);
    Route::post('login', [LoginController::class, 'index']);
    Route::get('getCaptcha', [LoginController::class, 'getCaptcha']);
    Route::post('getWxInfo', [LoginController::class, 'getUserInfo']);
    Route::post('getUserMobile', [LoginController::class, 'getUserMobile']);
    Route::post('wxLogin', [LoginController::class, 'wxLogin']);
    Route::post('register', [LoginController::class, 'create']);
    //大屏相关接口
    Route::get('screen/order', [ScreenController::class, 'order']);
    Route::get('screen/flow', [ScreenController::class, 'flow']);
    Route::get('screen/exhibits', [ScreenController::class, 'exhibits']);


    Route::get('screen/nowPeople', [ScreenController::class, 'nowPeople']);
    Route::get('screen/todayCustomer', [ScreenController::class, 'todayCustomer']);
    Route::get('screen/assetCount', [ScreenController::class, 'assetCount']);
    Route::get('screen/assetIntact', [ScreenController::class, 'assetIntact']);
    Route::get('screen/reservation', [ScreenController::class, 'reservation']);
    Route::get('screen/attendance', [ScreenController::class, 'attendance']);
    Route::get('screen/pendingOrder', [ScreenController::class, 'pendingOrder']);

    //通用列表接口
    Route::get('common/assetState', [CommonController::class, 'assetState']);
    Route::get('common/repairState', [CommonController::class, 'repairState']);
    Route::get('common/departments', [CommonController::class, 'departments']);
    Route::get('common/floor', [CommonController::class, 'floor']);
    Route::get('common/place', [CommonController::class, 'place']);
    Route::get('common/placeType', [CommonController::class, 'placeType']);
    Route::get('common/roles', [CommonController::class, 'roles']);
    Route::get('common/thirdAuth', [CommonController::class, 'thirdAuth']);
    Route::get('common/assets', [CommonController::class, 'assets']);
    Route::post('common/upload', [CommonController::class, 'upload']);
    Route::get('common/meetingRoom', [CommonController::class, 'meetingRoom']);//会议室场地申请表
    Route::get('common/exhibitState', [CommonController::class, 'exhibitState']);//展项状态分布统计
    Route::get('common/repairOrder', [CommonController::class, 'repairOrder']);//展待审批维修单
    Route::post('common/exhibitRate', [CommonController::class, 'exhibitRate']);


    //预警测试接口
    Route::get('upload', [AlarmController::class, 'upload']);

    //探奥大屏接口列表接口
    Route::get('taData/hotExhibit', [TanAoDataController::class, 'hotExhibit']);
    Route::get('taData/hotHall', [TanAoDataController::class, 'hotHall']);
    Route::get('taData/notice', [TanAoDataController::class, 'notice']);

    //展项游玩次数接口列表接口
    Route::get('assetLimit/limit', [AssetLimitController::class, 'limit']);

    //数据综合分析
    Route::get('dataView/departPercent', [DataViewController::class, 'departPercent']);
    Route::get('dataView/sexPercent', [DataViewController::class, 'sexPercent']);
    Route::get('dataView/todayWork', [DataViewController::class, 'todayWork']);
    Route::get('dataView/trainDepart', [DataViewController::class, 'trainDepart']);
    Route::get('dataView/customFlow', [DataViewController::class, 'customFlow']);
    Route::get('dataView/intact', [DataViewController::class, 'intact']);
    Route::get('dataView/playCount', [DataViewController::class, 'playCount']);

    Route::get('inspection/logs', [InspectionController::class, 'logList']);//巡检工单表

});

// 使用登录中间件，必须要登录
Route::middleware([CheckAdmin::class])->prefix('api/v1')->name('api.v1.')->group(function () {
    Route::get('test', [LoginController::class, 'test']);
    Route::post('login/update', [LoginController::class, 'update']);
    Route::post('login/loginOut', [LoginController::class, 'loginOut']);
});

// 使用登录中间件，必须要登录，必须要有对应的菜单路由
Route::middleware([CheckAdmin::class, CheckMenuPermission::class,SetMenuId::class])->prefix('api/v1')->name('api.v1.')->group(function () {
    //通用接口
    Route::get('common/adminUser', [CommonController::class, 'adminUser']);
    Route::get('common/route', [CommonController::class, 'routeList']);



    //管理员相关接口
    Route::get('adminUser/info', [AdminUserController::class, 'info']);
    Route::get('adminUser/list', [AdminUserController::class, 'index']);
    Route::get('adminUser/manager', [AdminUserController::class, 'manager']);
    Route::get('adminUser/show', [AdminUserController::class, 'show']);
    Route::get('adminUser/userMenu', [AdminUserController::class, 'userMenu']);
    Route::get('adminUser/commonMenu', [AdminUserController::class, 'commonMenu']);
    Route::get('adminUser/clockInfo', [AdminUserController::class, 'clockInfo']);
    Route::get('adminUser/restTime', [AdminUserController::class, 'restTime']);

    Route::post('adminUser/create', [AdminUserController::class, 'create']);
    Route::post('adminUser/update', [AdminUserController::class, 'update']);
    Route::post('adminUser/delete', [AdminUserController::class, 'destroy']);
    Route::post('adminUser/ban', [AdminUserController::class, 'ban']);
    Route::post('adminUser/setUserMenu', [AdminUserController::class, 'setUserMenu']);
    Route::post('adminUser/setSchedule', [AdminUserController::class, 'setSchedule']);
    Route::post('adminUser/setCommonMenu', [AdminUserController::class, 'setCommonMenu']);
    Route::post('adminUser/clockIn', [AdminUserController::class, 'clockIn']);
    Route::post('adminUser/setRest', [AdminUserController::class, 'setRest']);

    //部门相关接口
    Route::get('department/list', [DepartmentController::class, 'index']);
    Route::get('department/parent', [DepartmentController::class, 'parent']);
    Route::get('department/show', [DepartmentController::class, 'show']);
    Route::post('department/create', [DepartmentController::class, 'create']);
    Route::post('department/update', [DepartmentController::class, 'update']);
    Route::post('department/delete', [DepartmentController::class, 'destroy']);

    Route::get('departmentType/list', [DepartmentTypeController::class, 'index']);
    Route::get('departmentType/show', [DepartmentTypeController::class, 'show']);
    Route::get('departmentType/types', [DepartmentTypeController::class, 'types']);
    Route::post('departmentType/create', [DepartmentTypeController::class, 'create']);
    Route::post('departmentType/update', [DepartmentTypeController::class, 'update']);
    Route::post('departmentType/delete', [DepartmentTypeController::class, 'destroy']);

    //菜单相关接口
    Route::get('menu/list', [MenuController::class, 'index']);
    Route::get('menu/show', [MenuController::class, 'show']);
    Route::get('menu/wxList', [MenuController::class, 'wxList']);
    Route::post('menu/create', [MenuController::class, 'create']);
    Route::get('menu/mksList', [MenuController::class, 'mksMenu']);
    Route::post('menu/update', [MenuController::class, 'update']);
    Route::post('menu/delete', [MenuController::class, 'destroy']);
    Route::post('menu/editOrder', [MenuController::class, 'editOrder']);

    //角色相关接口
    Route::get('role/list', [RoleController::class, 'index']);
    Route::get('role/show', [RoleController::class, 'show']);

    Route::post('role/create', [RoleController::class, 'create']);
    Route::post('role/update', [RoleController::class, 'update']);
    Route::post('role/delete', [RoleController::class, 'destroy']);
    Route::post('role/ban', [RoleController::class, 'ban']);


    //审批设置
    Route::get('approve/types', [ApproveController::class, 'types']);
    Route::get('approve/list', [ApproveController::class, 'index']);
    Route::get('approve/oaList', [ApproveController::class, 'oaList']);
    Route::get('approve/departments', [ApproveController::class, 'departments']);
    Route::post('approve/create', [ApproveController::class, 'create']);
    Route::post('approve/update', [ApproveController::class, 'update']);
    Route::post('approve/delete', [ApproveController::class, 'destroy']);

    Route::post('approve/oaCreate', [ApproveController::class, 'oaCreate']);
    Route::post('approve/oaUpdate', [ApproveController::class, 'oaUpdate']);
    Route::post('approve/oaDelete', [ApproveController::class, 'oaDestroy']);


    //排班相关接口
    Route::get('schedule/list', [ScheduleController::class, 'index']);
    Route::get('schedule/show', [ScheduleController::class, 'show']);
    Route::get('schedule/range', [ScheduleController::class, 'range']);
    Route::get('schedule/calendar', [ScheduleController::class, 'calendar']);

    Route::post('schedule/create', [ScheduleController::class, 'create']);
    Route::post('schedule/update', [ScheduleController::class, 'update']);
    Route::post('schedule/delete', [ScheduleController::class, 'destroy']);
    Route::post('schedule/setRange', [ScheduleController::class, 'setRange']);

    //考勤相关接口

    Route::get('attendance/list', [AttendanceController::class, 'index']);
    Route::get('attendance/info', [AttendanceController::class, 'info']);
    Route::get('attendance/person/list', [AttendanceController::class, 'person']);

    Route::post('attendance/person/update', [AttendanceController::class, 'personUpdate']);
    //场地相关接口
    Route::get('place/list', [PlaceController::class, 'index']);
    Route::get('place/parent', [PlaceController::class, 'parent']);
    Route::get('place/show', [PlaceController::class, 'show']);
    Route::get('place/reservation', [PlaceController::class, 'reservation']);
    Route::get('place/teamApproverList', [PlaceController::class, 'teamApproverList']);

    Route::post('place/create', [PlaceController::class, 'create']);
    Route::post('place/update', [PlaceController::class, 'update']);
    Route::post('place/delete', [PlaceController::class, 'destroy']);
    Route::post('place/setReservation', [PlaceController::class, 'setReservation']);
    Route::post('place/setTeamApprover', [PlaceController::class, 'setTeamApprover']);
    //场地介绍文件上传接口
    Route::post('place/upload', [PlaceController::class, 'upload']);

    Route::get('placeType/typeList', [PlaceTypeController::class, 'typeList']);
    Route::get('placeType/list', [PlaceTypeController::class, 'index']);
    Route::get('placeType/show', [PlaceTypeController::class, 'show']);
    Route::post('placeType/create', [PlaceTypeController::class, 'create']);
    Route::post('placeType/update', [PlaceTypeController::class, 'update']);
    Route::post('placeType/delete', [PlaceTypeController::class, 'destroy']);


    //资产相关接口
    Route::get('asset/screen', [AssetController::class, 'screen']);//大屏展项概览
    Route::get('asset/list', [AssetController::class, 'index']);
    Route::get('asset/parent', [AssetController::class, 'parent']);
    Route::get('asset/show', [AssetController::class, 'show']);
    Route::get('asset/exhibitShow', [AssetController::class, 'exhibitShow']);
    Route::get('asset/assetCount', [AssetController::class, 'assetCount']);
    Route::get('asset/exhibits', [AssetController::class, 'exhibits']);
    Route::get('asset/exhibitsWeb', [AssetController::class, 'exhibitsWeb']);
    Route::get('asset/costomerCount', [AssetController::class, 'costomerCount']);
    Route::get('asset/code', [AssetController::class, 'code']);
    Route::get('asset/placeData', [AssetController::class, 'placeData']);

    Route::post('asset/create', [AssetController::class, 'create']);
    Route::post('asset/update', [AssetController::class, 'update']);
    Route::post('asset/exhibitUpdate', [AssetController::class, 'exhibitUpdate']);
    Route::post('asset/delete', [AssetController::class, 'destroy']);
    Route::post('asset/ban', [AssetController::class, 'ban']);
    Route::post('asset/restore', [AssetController::class, 'restore']);
    Route::post('asset/setReservation', [AssetController::class, 'setReservation']);
    Route::post('asset/approve', [AssetController::class, 'setReservation']);

    //资产类型
    Route::get('assetType/list', [AssetTypeController::class, 'index']);
    Route::get('assetType/show', [AssetTypeController::class, 'show']);
    Route::post('assetType/create', [AssetTypeController::class, 'create']);
    Route::post('assetType/update', [AssetTypeController::class, 'update']);
    Route::post('assetType/delete', [AssetTypeController::class, 'destroy']);

    //资产供应商
    Route::get('assetSupplier/list', [AssetSupplierController::class, 'index']);
    Route::get('assetSupplier/show', [AssetSupplierController::class, 'show']);
    Route::post('assetSupplier/create', [AssetSupplierController::class, 'create']);
    Route::post('assetSupplier/update', [AssetSupplierController::class, 'update']);
    Route::post('assetSupplier/delete', [AssetSupplierController::class, 'destroy']);


    //资产报修
    Route::get('assetRepair/list', [AssetRepairController::class, 'index']);
    Route::get('assetRepair/show', [AssetRepairController::class, 'show']);
    Route::get('assetRepair/pendingId', [AssetRepairController::class, 'pendingId']);
    Route::get('assetRepair/receiver', [AssetRepairController::class, 'receiver']);
    Route::get('assetRepair/brokenType', [AssetRepairController::class, 'brokenType']);
    Route::get('assetRepair/onRepairList', [AssetRepairController::class, 'onRepairList']);
    Route::post('assetRepair/create', [AssetRepairController::class, 'create']);
    Route::post('assetRepair/approve', [AssetRepairController::class, 'approve']);
    Route::post('assetRepair/receive', [AssetRepairController::class, 'receive']);
    Route::post('assetRepair/finish', [AssetRepairController::class, 'finish']);
    Route::post('assetRepair/approveSet', [AssetRepairController::class, 'approveSet']);
    Route::post('assetRepair/cancel', [AssetRepairController::class, 'cancel']);


    //OA审批相关接口
    Route::get('oa/checkOa', [OaController::class, 'checkOa']);
    Route::get('oa/type', [OaController::class, 'types']);
    Route::get('oa/calculate', [OaController::class, 'calculate']);
    Route::get('oa/screen', [OaController::class, 'screen']);
    Route::get('oa/oaList', [OaController::class, 'index']);
    Route::get('oa/list', [OaController::class, 'oaList']);//后台审批表
    Route::get('oa/show', [OaController::class, 'show']);
    Route::get('oa/pendingId', [OaController::class, 'pendingId']);
    Route::post('oa/create', [OaController::class, 'create']);
//    Route::post('oa/update', [DepartmentController::class, 'update']);
//    Route::post('oa/delete', [DepartmentController::class, 'destroy']);
    Route::post('oa/approve', [OaController::class, 'approve']);
    Route::post('oa/approveSet', [OaController::class, 'approveSet']);
    Route::get('oa/approveSetList', [OaController::class, 'approveSetList']);

    //内部预约审批相关接口
    Route::get('reservation/list', [ReservationController::class, 'list']);//后台审批表
    Route::get('reservation/show', [ReservationController::class, 'show']);
    Route::get('reservation/placeList', [ReservationController::class, 'placeList']);
    Route::get('reservation/pendingId', [ReservationController::class, 'pendingId']);
    Route::post('reservation/create', [ReservationController::class, 'create']);
    Route::post('reservation/approve', [ReservationController::class, 'approve']);

    //场地申请审批相关接口
    Route::get('placeCheck/list', [PlaceCheckController::class, 'list']);//后台审批表
    Route::get('placeCheck/show', [PlaceCheckController::class, 'show']);
    Route::get('placeCheck/pendingId', [PlaceCheckController::class, 'pendingId']);
    Route::post('placeCheck/create', [PlaceCheckController::class, 'create']);
    Route::post('placeCheck/approve', [PlaceCheckController::class, 'approve']);

    //工单相关接口
    Route::get('order/list', [OrderController::class, 'adminOrder']);
    Route::get('order/info', [OrderController::class, 'info']);
    Route::post('order/approve', [OrderController::class, 'approve']);

    //活动审批相关接口
    Route::get('activity/check', [ActivityController::class, 'check']);
    Route::get('activity/pendingId', [ActivityController::class, 'pendingId']);
    Route::get('activity/show', [ActivityController::class, 'info']);
    Route::post('activity/create', [ActivityController::class, 'create']);
    Route::post('activity/approve', [ActivityController::class, 'approve']);


    //团队预约审批相关接口
    Route::get('team/pendingId', [TeamReservationController::class, 'pendingId']);
    Route::get('team/show', [TeamReservationController::class, 'info']);
//    Route::post('team/create', [TeamReservationController::class, 'create']);
    Route::post('team/approve', [TeamReservationController::class, 'approve']);

    //信息发布审批相关接口
    Route::get('information/check', [InfoController::class, 'check']);
    Route::get('information/pendingId', [InfoController::class, 'pendingId']);
    Route::get('information/show', [InfoController::class, 'info']);
    Route::post('information/create', [InfoController::class, 'create']);
    Route::post('information/approve', [InfoController::class, 'approve']);


    //视频安全分析相关接口
    Route::get('camera/placeType', [CameraController::class, 'placeType']);
    Route::get('camera/list', [CameraController::class, 'index']);
    Route::get('camera/show', [CameraController::class, 'show']);
    Route::get('camera/recordList', [CameraController::class, 'record']);
    Route::get('camera/warnType', [CameraController::class, 'warnType']);
    Route::get('camera/warn/list', [CameraController::class, 'warnList']);
    Route::post('camera/update', [CameraController::class, 'update']);
    Route::post('camera/delete', [CameraController::class, 'destroy']);
    Route::post('camera/dealWarning', [CameraController::class, 'dealWarning']);
    Route::post('camera/setNotifier', [CameraController::class, 'setNotifier']);


    //文件上传接口
    Route::post('upload/upload', [UploadController::class, 'upload']);

    //文件管理接口
    Route::get('document/list', [DocumentController::class, 'list']);
    Route::get('document/folderTree', [DocumentController::class, 'folderTree']);
    Route::post('document/fileUpload', [DocumentController::class, 'fileUpload']);
    Route::post('document/fileRename', [DocumentController::class, 'fileRename']);
    Route::post('document/fileDestroy', [DocumentController::class, 'fileDestroy']);
    Route::post('document/folderCreate', [DocumentController::class, 'folderCreate']);
    Route::post('document/folderRename', [DocumentController::class, 'folderRename']);
    Route::post('document/folderDestroy', [DocumentController::class, 'folderDestroy']);

    //视频安全-客流分析
    Route::get('customFlow/place', [CustomFlowController::class, 'place']);
    Route::get('customFlow/hotFlow', [CustomFlowController::class, 'hotFlow']);
    Route::get('customFlow/overFlow', [CustomFlowController::class, 'overFlow']);
    Route::get('customFlow/overAlarm', [CustomFlowController::class, 'overAlarm']);
    Route::post('customFlow/overFlowSet', [CustomFlowController::class, 'overFlowSet']);
    Route::post('customFlow/overAlarmSet', [CustomFlowController::class, 'overAlarmSet']);

    //总包客流分析
    Route::get('customFlow/getTodayAll', [CustomFlowController::class, 'getTodayAll']);
    Route::get('customFlow/getFlowStatistics', [CustomFlowController::class, 'getFlowStatistics']);
    Route::get('customFlow/getPlaceDailyStats', [CustomFlowController::class, 'getPlaceDailyStats']);
    Route::get('customFlow/getKzbFlow', [CustomFlowController::class, 'getKzbFlow']);
    Route::get('customFlow/getKzbPlaceFlow', [CustomFlowController::class, 'getKzbPlaceFlow']);

    Route::get('customFlow/getGfbAll', [CustomFlowController::class, 'getGfbAll']);
    Route::get('customFlow/getGfbHourlyStats', [CustomFlowController::class, 'getGfbHourlyStats']);
    Route::get('customFlow/getGfbStatsByDayType', [CustomFlowController::class, 'getGfbStatsByDayType']);
    Route::get('customFlow/getGfbWeekdayDistribution', [CustomFlowController::class, 'getGfbWeekdayDistribution']);
    Route::get('customFlow/getGbfHourlyPreference', [CustomFlowController::class, 'getGbfHourlyPreference']);




    //巡检
    Route::get('inspection/list', [InspectionController::class, 'index']);//巡检计划表
//    Route::get('inspection/logs', [InspectionController::class, 'logList']);//巡检工单表
    Route::get('inspection/placeAsset', [InspectionController::class, 'placeAsset']);//巡检计划详情
    Route::get('inspection/show', [InspectionController::class, 'show']);//巡检计划详情
    Route::post('inspection/create', [InspectionController::class, 'create']);
    Route::post('inspection/update', [InspectionController::class, 'update']);
    Route::post('inspection/delete', [InspectionController::class, 'destroy']);

    //保安巡检
    Route::get('guard/list', [GuardController::class, 'index']);//保安巡检表


    //投诉建议
    Route::get('feedback/list', [FeedbackController::class, 'index']);//投诉建议列表
    Route::post('feedback/deal', [FeedbackController::class, 'deal']);//处理建议

    //远程教育视频
    Route::get('video/list', [VideoController::class, 'index']);
    Route::get('video/show', [VideoController::class, 'show']);

    Route::post('video/create', [VideoController::class, 'create']);
    Route::post('video/update', [VideoController::class, 'update']);
    Route::post('video/delete', [VideoController::class, 'destroy']);
    Route::post('video/upload', [VideoController::class, 'upload']);

    //二氧化碳
    Route::get('co2/list', [Co2Controller::class, 'index']);
    Route::get('co2/areas', [Co2Controller::class, 'areas']);

    //水晶石大厅公告
    Route::get('notice/show', [NoticeController::class, 'show']);
    Route::post('notice/update', [NoticeController::class, 'update']);

    //系统日志
    Route::get('logs/list', [LogsController::class, 'index']);

    //运营日报
    Route::get('daily/pendingId', [DailyController::class, 'pendingId']);
    Route::get('daily/report', [DailyController::class, 'report']);
    Route::get('daily/dailyList', [DailyController::class, 'index']);
    Route::get('daily/dailyData', [DailyController::class, 'dailyData']);
    Route::get('daily/info', [DailyController::class, 'info']);

    Route::post('daily/create', [DailyController::class, 'create']);
    Route::post('daily/update', [DailyController::class, 'update']);
    Route::post('daily/approve', [DailyController::class, 'approve']);

});
Route::middleware([CheckMks::class])->prefix('api/v1')->name('api.v1.')->group(function () {
    //迈可硕教师增删改接口
    Route::post('teacher/edit', [MksController::class, 'teacherEdit']);
    Route::post('student/edit', [MksController::class, 'studentEdit']);
    Route::post('user/type', [MksController::class, 'userType']);
});
Route::middleware([CheckTeam::class])->prefix('api/v1')->name('api.v1.')->group(function () {
    Route::post('team/create', [TeamReservationController::class, 'create']);
    Route::post('team/cancel', [TeamReservationController::class, 'cancel']);
    Route::get('common/workerInfo', [CommonController::class, 'workerInfo']);
    Route::get('common/worker', [CommonController::class, 'worker']);//馆长助手使用
    Route::get('common/exhibitsData', [CommonController::class, 'exhibitsData']);//馆长助手使用
    Route::get('common/exhibitsList', [CommonController::class, 'exhibitsList']);//馆长助手使用
    Route::get('common/assetShow', [CommonController::class, 'assetShow']);
    Route::post('asset/editAsset', [AssetController::class, 'editAsset']);
    Route::post('logs/create', [LogsController::class, 'create']);
    Route::post('adminUser/openDoor', [AdminUserController::class, 'openDoor']);
});
//小程序登录相关接口
Route::prefix('api/v2')->name('api.v2.')->group(function () {
    Route::get('version', function () {
        return 'this is version v2';
    })->name('version');

    // 登录
    Route::post('getWxInfo', [LoginController::class, 'getUserInfo']);
    Route::post('getUserMobile', [LoginController::class, 'getUserMobile']);
    Route::post('wxLogin', [LoginController::class, 'wxLogin']);
    Route::post('register', [LoginController::class, 'create']);

    //通用列表接口
    Route::get('common/assetState', [CommonController::class, 'assetState']);
    Route::get('common/repairState', [CommonController::class, 'repairState']);
    Route::get('common/departments', [CommonController::class, 'departments']);
    Route::get('common/addressBook', [CommonController::class, 'addressBook']);
    Route::get('common/floor', [CommonController::class, 'floor']);
    Route::get('common/adminUser', [CommonController::class, 'adminUser']);
    Route::get('common/place', [CommonController::class, 'place']);
    Route::get('common/placeShow', [CommonController::class, 'placeShow']);
    Route::get('common/exhibitShow', [CommonController::class, 'exhibitShow']);
    Route::get('common/placeType', [CommonController::class, 'placeType']);
    Route::get('common/encrypt', [CommonController::class, 'encrypt']);

    //文件上传接口
    Route::post('upload/upload', [UploadController::class, 'upload']);
    //投诉建议
    Route::post('feedback/create', [FeedbackController::class, 'create']);


});
Route::middleware([CheckTeam::class])->prefix('api/v2')->name('api.v2.')->group(function () {

});
// 使用登录中间件，必须要登录，必须要有对应的菜单路由--小程序端
//Route::middleware([CheckAdmin::class,CheckWxMenuPermission::class])->prefix('v2')->name('api.v2.')->group(function () {
Route::middleware([CheckAdmin::class])->prefix('api/v2')->name('api.v2.')->group(function () {

    //管理员相关接口
    Route::get('adminUser/info', [AdminUserController::class, 'info']);
    Route::get('adminUser/list', [AdminUserController::class, 'index']);
    Route::get('adminUser/manager', [AdminUserController::class, 'manager']);
    Route::get('adminUser/show', [AdminUserController::class, 'show']);
    Route::get('adminUser/userMenu', [AdminUserController::class, 'userMenu']);
    Route::get('adminUser/wxCommonMenu', [AdminUserController::class, 'wxCommonMenu']);
    Route::get('adminUser/getQrcode', [AdminUserController::class, 'getQrcode']);//获取员工码

    Route::post('adminUser/create', [AdminUserController::class, 'create']);
    Route::post('adminUser/update', [AdminUserController::class, 'update']);
    Route::post('adminUser/delete', [AdminUserController::class, 'destroy']);
    Route::post('adminUser/ban', [AdminUserController::class, 'ban']);
    Route::post('adminUser/setUserMenu', [AdminUserController::class, 'setUserMenu']);
    Route::post('adminUser/setSchedule', [AdminUserController::class, 'setSchedule']);
    Route::post('adminUser/setWxCommonMenu', [AdminUserController::class, 'setWxCommonMenu']);


    //考勤打卡接口
    Route::get('clock/clockInfo', [ClockController::class, 'clockInfo']);
    Route::get('clock/list', [ClockController::class, 'index']);
    Route::get('clock/month', [ClockController::class, 'month']);

    Route::post('clock/clockIn', [ClockController::class, 'clockIn']);
    //部门相关接口
    Route::get('department/list', [DepartmentController::class, 'index']);
    Route::get('department/parent', [DepartmentController::class, 'parent']);
    Route::get('department/show', [DepartmentController::class, 'show']);
    Route::post('department/create', [DepartmentController::class, 'create']);
    Route::post('department/update', [DepartmentController::class, 'update']);
    Route::post('department/delete', [DepartmentController::class, 'destroy']);

    Route::get('departmentType/list', [DepartmentTypeController::class, 'index']);
    Route::get('departmentType/show', [DepartmentTypeController::class, 'show']);
    Route::post('departmentType/create', [DepartmentTypeController::class, 'create']);
    Route::post('departmentType/update', [DepartmentTypeController::class, 'update']);
    Route::post('departmentType/delete', [DepartmentTypeController::class, 'destroy']);
    Route::get('departmentType/types', [DepartmentTypeController::class, 'types']);

    //排班相关接口
    Route::get('schedule/list', [ScheduleController::class, 'index']);
    Route::get('schedule/show', [ScheduleController::class, 'show']);
    Route::get('schedule/range', [ScheduleController::class, 'range']);

    Route::post('schedule/create', [ScheduleController::class, 'create']);
    Route::post('schedule/update', [ScheduleController::class, 'update']);
    Route::post('schedule/delete', [ScheduleController::class, 'destroy']);
    Route::post('schedule/setRange', [ScheduleController::class, 'setRange  ']);

    //场地相关接口
    Route::get('place/list', [PlaceController::class, 'index']);
    Route::get('place/parent', [PlaceController::class, 'parent']);
    Route::get('place/show', [PlaceController::class, 'show']);
    Route::get('place/reservation', [PlaceController::class, 'reservation']);
    Route::get('place/approveInfo', [PlaceController::class, 'approveInfo']);

    Route::post('place/create', [PlaceController::class, 'create']);
    Route::post('place/update', [PlaceController::class, 'update']);
    Route::post('place/delete', [PlaceController::class, 'destroy']);
    Route::post('place/setReservation', [PlaceController::class, 'setReservation']);
    Route::post('place/approve', [PlaceController::class, 'approve']);

    Route::get('placeType/typeList', [PlaceTypeController::class, 'typeList']);
    Route::get('placeType/list', [PlaceTypeController::class, 'index']);
    Route::get('placeType/show', [PlaceTypeController::class, 'show']);
    Route::post('placeType/create', [PlaceTypeController::class, 'create']);
    Route::post('placeType/update', [PlaceTypeController::class, 'update']);
    Route::post('placeType/delete', [PlaceTypeController::class, 'destroy']);


    //资产相关接口
    Route::get('asset/screen', [AssetController::class, 'screen']);//大屏展项概览
    Route::get('asset/list', [AssetController::class, 'index']);
    Route::get('asset/parent', [AssetController::class, 'parent']);
    Route::get('asset/show', [AssetController::class, 'show']);
    Route::get('asset/assetCount', [AssetController::class, 'assetCount']);
    Route::get('asset/exhibits', [AssetController::class, 'exhibits']);
    Route::get('asset/exhibitsWeb', [AssetController::class, 'exhibitsWeb']);
    Route::get('asset/costomerCount', [AssetController::class, 'costomerCount']);
    Route::get('asset/code', [AssetController::class, 'code']);
    Route::post('asset/create', [AssetController::class, 'create']);
    Route::post('asset/update', [AssetController::class, 'update']);
    Route::post('asset/delete', [AssetController::class, 'destroy']);
    Route::post('asset/ban', [AssetController::class, 'ban']);
    Route::post('asset/restore', [AssetController::class, 'restore']);
    Route::post('asset/setReservation', [AssetController::class, 'setReservation']);
    Route::post('asset/approve', [AssetController::class, 'setReservation']);

    //资产类型
    Route::get('assetType/list', [AssetTypeController::class, 'index']);
    Route::get('assetType/show', [AssetTypeController::class, 'show']);
    Route::post('assetType/create', [AssetTypeController::class, 'create']);
    Route::post('assetType/update', [AssetTypeController::class, 'update']);
    Route::post('assetType/delete', [AssetTypeController::class, 'destroy']);

    //资产供应商
    Route::get('assetSupplier/list', [AssetSupplierController::class, 'index']);
    Route::get('assetSupplier/show', [AssetSupplierController::class, 'show']);
    Route::post('assetSupplier/create', [AssetSupplierController::class, 'create']);
    Route::post('assetSupplier/update', [AssetSupplierController::class, 'update']);
    Route::post('assetSupplier/delete', [AssetSupplierController::class, 'destroy']);


    //资产报修
    Route::get('assetRepair/list', [AssetRepairController::class, 'index']);
    Route::get('assetRepair/show', [AssetRepairController::class, 'show']);
    Route::get('assetRepair/receiver', [AssetRepairController::class, 'receiver']);
    Route::get('assetRepair/brokenType', [AssetRepairController::class, 'brokenType']);
    Route::get('assetRepair/onRepairList', [AssetRepairController::class, 'onRepairList']);
    Route::post('assetRepair/create', [AssetRepairController::class, 'create']);
    Route::post('assetRepair/approve', [AssetRepairController::class, 'approve']);
    Route::post('assetRepair/receive', [AssetRepairController::class, 'receive']);
    Route::post('assetRepair/finish', [AssetRepairController::class, 'finish']);
    Route::post('assetRepair/approveSet', [AssetRepairController::class, 'approveSet']);
    Route::post('assetRepair/cancel', [AssetRepairController::class, 'cancel']);


    //OA审批相关接口
    Route::get('oa/checkOa', [OaController::class, 'checkOa']);
    Route::get('oa/type', [OaController::class, 'types']);
    Route::get('oa/calculate', [OaController::class, 'calculate']);
    Route::get('oa/screen', [OaController::class, 'screen']);
    Route::get('oa/list', [OaController::class, 'index']);
    Route::get('oa/show', [OaController::class, 'show']);
    Route::get('oa/restTime', [OaController::class, 'restTime']);

    Route::post('oa/create', [OaController::class, 'create']);
    Route::post('oa/cancel', [OaController::class, 'cancel']);

    //内部预约审批相关接口
    Route::get('reservation/place', [ReservationController::class, 'place']);
    Route::get('reservation/placeInfo', [ReservationController::class, 'placeInfo']);
    Route::get('reservation/list', [ReservationController::class, 'index']);
    Route::get('reservation/info', [ReservationController::class, 'info']);
    Route::post('reservation/create', [ReservationController::class, 'create']);
    Route::post('reservation/cancel', [ReservationController::class, 'cancel']);

    //场地申请审批相关接口
    Route::get('placeCheck/place', [PlaceCheckController::class, 'place']);
    Route::get('placeCheck/placeInfo', [PlaceCheckController::class, 'placeInfo']);
    Route::get('placeCheck/list', [PlaceCheckController::class, 'index']);
    Route::get('placeCheck/info', [PlaceCheckController::class, 'info']);
    Route::post('placeCheck/create', [PlaceCheckController::class, 'create']);
    Route::post('placeCheck/cancel', [PlaceCheckController::class, 'cancel']);

    //工单相关接口
    Route::get('order/order', [OrderController::class, 'order']);
    Route::get('order/info', [OrderController::class, 'info']);
    Route::post('order/approve', [OrderController::class, 'approve']);


    //客流分析
    Route::get('assetRepair/list', [AssetRepairController::class, 'index']);
    Route::get('assetRepair/show', [AssetRepairController::class, 'show']);
    Route::post('assetRepair/create', [AssetRepairController::class, 'create']);
    Route::post('assetRepair/approve', [AssetRepairController::class, 'approve']);
    Route::post('assetRepair/receive', [AssetRepairController::class, 'receive']);

    //巡检
    Route::get('inspection/logs', [InspectionController::class, 'logList']);//巡检工单表
    Route::post('inspection/check', [InspectionController::class, 'check']);

    //保安巡检
    Route::post('guard/check', [GuardController::class, 'check']);//巡检




});



