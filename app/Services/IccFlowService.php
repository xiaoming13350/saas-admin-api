<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\OriginFlow;
use Illuminate\Support\Facades\Log;
use Exception;

class IccFlowService
{
    /**
     * 更新客流数据（供定时任务调用）
     *
     * @return array{bool: bool, message: string, count?: int}
     */
    public function updateFlow(): array
    {
        try {
            // 1. 获取公钥
            $publickeyResult = dahua_public_key(config('sass.dahua')['publickey_url']);
            if (!isset($publickeyResult['success']) || !$publickeyResult['success']) {
                throw new Exception('获取公钥失败');
            }
            $publickey = $publickeyResult['publicKey'];

            // 2. 拼接公钥并验证
            $rsaPublic = "-----BEGIN PUBLIC KEY-----\n" . $publickey . "\n-----END PUBLIC KEY-----";
            $key = openssl_pkey_get_public($rsaPublic);
            if (!$key) {
                throw new Exception('公钥不可用');
            }

            // 3. RSA 加密密码
            $returnEn = openssl_public_encrypt(config('sass.dahua')['password'], $crypted, $key);
            if (!$returnEn) {
                throw new Exception('加密失败，请检查RSA秘钥');
            }

            // 4. 获取 token
            $info = [
                "grant_type"    => 'password',
                "username"      => config('sass.dahua')['username'],
                "client_id"     => config('sass.dahua')['client_id'],
                "client_secret" => config('sass.dahua')['client_secret'],
                'public_key'    => $publickey,
                'password'      => base64_encode($crypted)
            ];
            $tokenResult = dahua_token(config('sass.dahua')['token_url'], $info);
            if (!isset($tokenResult['success']) || !$tokenResult['success']) {
                throw new Exception('获取token失败');
            }
            $accessToken = $tokenResult['data']['access_token'];

            // 5. 开始事务
            DB::beginTransaction();
            $insertData = [];
            $placeIds = config('sass.dahua_place');

            foreach ($placeIds as $val) {
                $prams = [
                    'regionId' => $val['id_icc'],
                    'pageNum'  => 1,
                    'pageSize' => 1
                ];
                $dataResult = dahua_flow($accessToken, config('sass.dahua')['now_flow_url'], $prams);
                if (!isset($dataResult['success']) || !$dataResult['success']) {
                    throw new Exception('获取客流数据失败');
                }
                $data = data_get($dataResult, 'data.data.pageData', []);
                if (empty($data)) {
                    continue; // 该场地无数据，跳过
                }

                $reportBeginTime = $data[0]['reportBeginTime'];
                $placeId = $val['id']; // 使用配置中的 place_id

                // 查重
                $exists = OriginFlow::where('reportBeginTime', $reportBeginTime)
                    ->where('place_id', $placeId)
                    ->exists();
                if ($exists) {
                    continue; // 已存在，跳过
                }

                $insertData[] = [
                    'reportBeginTime' => $reportBeginTime,
                    'reportEndTime'   => $data[0]['reportEndTime'],
                    'inCount'         => $data[0]['inCount'],
                    'outCount'        => $data[0]['outCount'],
                    'totalInCount'    => $data[0]['totalInCount'],
                    'totalOutCount'   => $data[0]['totalOutCount'],
                    'place_id'        => $placeId,
                    'place_icc'       => $val['id_icc'],
                    'created_at'      => now(),
                    'updated_at'      => now()
                ];
            }

            // 如果没有新数据
            if (empty($insertData)) {
                DB::commit();
                return [
                    'bool'    => true,
                    'message' => '没有新数据需要写入',
                    'count'   => 0
                ];
            }

            // 批量插入
            $inserted = OriginFlow::insert($insertData);
            if (!$inserted) {
                DB::rollBack();
                return [
                    'bool'    => false,
                    'message' => '写入失败'
                ];
            }

            DB::commit();
            return [
                'bool'    => true,
                'message' => '写入成功',
                'count'   => count($insertData)
            ];
        } catch (Exception $e) {
            DB::rollBack();
            // 记录错误到 Laravel 默认日志（可选）
            Log::error('IccFlowService updateFlow 失败: ' . $e->getMessage());
            return [
                'bool'    => false,
                'message' => $e->getMessage()
            ];
        }
    }
}