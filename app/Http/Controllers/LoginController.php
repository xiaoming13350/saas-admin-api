<?php

namespace App\Http\Controllers;

use App\Models\AdminUser;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Gregwar\Captcha\CaptchaBuilder;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;

class LoginController extends Controller
{

    /**
     * Notes:生成验证码
     * User: LJX
     * Date: 2024/2/2
     * Time: 11:36
     * @return mixed
     */
    public function getCaptcha()
    {
// 启动 session
        if (session_status() == PHP_SESSION_NONE) {
            session_start();
        }
// 生成验证码
        $captcha = new CaptchaBuilder;
        $captcha->setPhrase(Str::random(4)); // 设置验证码为4位
        $captcha->build();

// 将验证码存储到 session 中
        $_SESSION['captcha'] = $captcha->getPhrase();
// 将验证码图片数据返回给前端
        return jsonSuccessReturn(['captcha' => $captcha->inline()], '验证码获取成功');
    }

    /**
     * Notes:登录接口
     * User: LJX
     * Date: 2023/6/17
     * Time: 14:41
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function index(Request $request)
    {
// 验证用户输入的验证码是否与 Session 中存储的验证码一致
        if (config('sass.CAPTCHA_DISABLE')) {
            // 跳过 CAPTCHA 验证
            $credentials = $request->only('mobile', 'password');
            $token = Auth::guard('api')->attempt($credentials);

            if (!$token) {
                // 如果在 adminUser 中认证失败，检查 teacher 表
                $credentials = $request->only('mobile', 'password');
                $credentials['mobileNum'] = $credentials['mobile'];
                unset($credentials['mobile']);
                $token = Auth::guard('msk')->attempt($credentials);

                if (!$token) {
                    return jsonErrorReturn('fail', '手机号或密码错误！');
                }

            }

            $data = [
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => Auth::guard('api')->factory()->getTTL() * 60 * 24
            ];
            return jsonSuccessReturn($data, '登录成功');
        } else {
            // 获取用户提交的验证码
            $userCaptcha = $request->input('captcha');

// 获取 Session 中存储的验证码
            // 检查 session 是否已启动
            if (session_status() == PHP_SESSION_NONE) {
                // 如果 session 未启动，则启动 session
                session_start();
            }

            // 获取 captcha 的值
            $captcha = $_SESSION['captcha'] ?? null;
            if (strtolower($userCaptcha) === strtolower($captcha)) {
                // 验证成功，清除 session 中的 captcha
                unset($_SESSION['captcha']);

                // 关闭 session（可选）
                session_write_close();

                $credentials = $request->only('mobile', 'password');
                $token = Auth::guard('api')->attempt($credentials);

                if (!$token) {
                    // 如果在 adminUser 中认证失败，检查 teacher 表
                    $credentials = $request->only('mobile', 'password');
                    $credentials['mobileNum'] = $credentials['mobile'];
                    unset($credentials['mobile']);
                    $token = Auth::guard('msk')->attempt($credentials);

                    if (!$token) {
                        return jsonErrorReturn('fail', '手机号或密码错误！');
                    }
                    return jsonErrorReturn('fail', '手机号或密码错误！');
                }

                $data = [
                    'token' => $token,
                    'token_type' => 'Bearer',
                    'expires_in' => Auth::guard('api')->factory()->getTTL() * 60 * 24
                ];
                return jsonSuccessReturn($data, '登录成功');
            } else {
                return jsonErrorReturn('fail', '验证码不正确！');
            }
        }

    }

    /**
     * Notes:
     * User: LJX
     * Date: 2023/7/4
     * Time: 18:38
     * @return \Illuminate\Http\JsonResponse
     */
    public function update()
    {
        $token = auth('api')->refresh();
        $data = [
            'token' => bcrypt($token),
            'token_type' => 'Bearer',
            'expires_in' => Auth::guard('api')->factory()->getTTL() * 60
        ];
        return jsonSuccessReturn($data, '刷新成功');
    }

    /**
     * Notes:
     * User: LJX
     * Date: 2023/7/4
     * Time: 18:38
     * @return \Illuminate\Http\JsonResponse
     */
    public function loginOut()
    {
        auth('api')->logout();

        return jsonSuccessReturn([], '退出成功');
    }

    public function test()
    {
        return 'ok';
    }

    /**
     * Notes:用户登录
     * User: LJX
     * Date: 2024/3/25
     * Time: 11:39
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserInfo(Request $request)
    {
        // 从前端获取 code
        $code = $request->input('code');
        $mobile = $request->input('mobile', '');
        if (!$code) {
            return jsonErrorReturn('fail', 'code不能为空！');
        }
        // 发送请求获取 access_token
        $response = Http::get('https://api.weixin.qq.com/sns/jscode2session', [
            'appid' => config('sass.wxConfig')['WECHAT_APPID'],
            'secret' => config('sass.wxConfig')['WECHAT_SECRET'],
            'js_code' => $code,
            'grant_type' => 'authorization_code',
        ]);

        // 解析响应获取 openid 和 session_key
        $result = $response->json();
        if (!isset($result['openid'])) {
            return jsonErrorReturn('fail', '获取openid失败！' . $result['errmsg']);
        }
        $openid = $result['openid'];
        $sessionKey = $result['session_key'];
        //查询用户数据
        if ($mobile) {
            $admin = AdminUser::where('mobile', $mobile)->whereNot('status', 2)->first();
            $jsonCode = 210106;
        } else {
            $admin = AdminUser::where('open_id', $openid)->whereNot('status', 2)->first();
            $jsonCode = 210104;
        }
        if (!$admin) {
            return response()->json(['code' => $jsonCode, 'msg' => '此账号未注册，请先注册！', 'data' => ['openid' => $openid, 'mobile' => $mobile]]);
        } else {
            $menu = [];
            if (!$admin->open_id) {
                $admin->update(['open_id' => $openid]);
            }
            if ($admin->state == 1) {
                if ($admin->approve_status == 1) {
                    $state = 1;//待审批
                } elseif ($admin->approve_status == 2) {
                    $state = 2;//已通过
                } else {
                    $state = 3;//已拒绝
                }
            } else {
                if ($admin->status != 1) {
                    // 提示账户状态异常
                    return jsonErrorReturn('adminExpire');
                }
                $menu = $admin->getWxMenuTree();
                $state = 2;
            }
            $token = Auth::guard('api')->login($admin);

        }
        // 加密用户数据并返回给前端
        $data = [
            'openid' => $openid,
            'session_key' => $sessionKey,
            'token' => $token,
            'menu' => $menu,
            'info' => $admin,
            'state' => $state
        ];
        return jsonSuccessReturn($data, '信息获取成功');
    }


    /**
     * Notes:用户获取手机号
     * User: LJX
     * Date: 2024/3/25
     * Time: 11:38
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getUserMobile(Request $request)
    {
        // 从前端获取 code
        $code = $request->input('code');
        if (!$code) {
            return jsonErrorReturn('fail', 'code不能为空！');
        }
        // 发送请求获取 access_token
        $response = Http::get('https://api.weixin.qq.com/cgi-bin/token', [
            'appid' => config('sass.wxConfig')['WECHAT_APPID'],
            'secret' => config('sass.wxConfig')['WECHAT_SECRET'],
            'grant_type' => 'client_credential',
        ]);

        // 解析响应获取 access_token
        $result = $response->json();
        if (!isset($result['access_token'])) {
            return jsonErrorReturn('fail', '获取access_token失败！' . $result['errmsg']);
        }

        // 发送请求获取 mobile
        $response = Http::POST('https://api.weixin.qq.com/wxa/business/getuserphonenumber?access_token=' . $result['access_token'], [
            'code' => $code,
        ]);

        // 解析响应获取 mobile
        $result = $response->json();
        if (!isset($result['phone_info'])) {
            return jsonErrorReturn('fail', '获取mobile失败！' . $result['errmsg']);
        }


        // 加密用户数据并返回给前端
        $data = [
            'mobile' => $result['phone_info']
        ];
        return jsonSuccessReturn($data, '信息获取成功');
    }

    /**
     * Notes: 注册接口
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
            'openid' => 'required',
            'mobile' => [
                'required',
                'regex:/^1[3456789]\d{9}$/',
                Rule::unique('admin_users')->where(function ($query) {
                    $query->where('status', 1);
                })],
            'birthday' => 'required',
            'sex' => 'required',
            'department_id' => 'required|exists:departments,id',
        ], [
            'name.required' => '姓名不能为空',
            'openid.required' => 'openid不能为空',
            'mobile.required' => '手机号不能为空',
            'mobile.regex' => '手机号格式不正确',
            'mobile.unique' => '该手机号已存在',
            'birthday.required' => '出生日期不能为空',
            'sex.required' => '性别不能为空',
            'department_id.required' => '部门不能为空',
            'department_id.exists' => '部门不存在',
        ]);

        if ($validator->fails()) {
            return jsonErrorReturn('fail', $validator->errors()->first());
        }

        $birthday = $request->input('birthday');
        $age = Carbon::parse($birthday)->age;
        $id = $request->input('id', '');
        $info = [
            'username' => $request->input('name'),
            'open_id' => $request->input('openid'),
            'mobile' => $request->input('mobile'),
            'department_id' => $request->input('department_id'),
            'sex' => $request->input('sex'),
            'age' => $age,
            'password' => bcrypt('666666'),
            'birthday' => $birthday,
            'entry_time' => $request->input('entry_time'),
            'approve_status' => 1,
            'status' => 3,
            'state' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];


        try {
            DB::beginTransaction();
            if ($id) {
                $model = AdminUser::find($id);
                $bool = $model->update($info);
            } else {
                $bool = AdminUser::create($info);
            }
            if ($bool) {
                DB::commit();
                return jsonSuccessReturn([], '提交成功,请耐心等待审核！');
            } else {
                DB::rollback();
                return jsonErrorReturn('fail', '提交失败！');
            }
        } catch (\Exception $e) {
            DB::rollback();
            return jsonErrorReturn('fail', $e->getMessage());
        }
    }


    /**
     * Notes:大屏演示登录接口
     * User: LJX
     * Date: 2024/12/13
     * Time: 10:18
     * @return \Illuminate\Http\JsonResponse
     */
    public function screenLogin()
    {
        $credentials = [
            'mobile'=>"13812345678",
            'password'=>"666666"
        ];
        $token = Auth::guard('api')->attempt($credentials);
        if (!$token) {
            return jsonErrorReturn('fail', '手机号或密码错误！');
        }
        $data = [
            'token' => $token,
            'token_type' => 'Bearer',
            'expires_in' => Auth::guard('api')->factory()->getTTL() * 60 * 24
        ];
        return jsonSuccessReturn($data, '登录成功');


    }

}
