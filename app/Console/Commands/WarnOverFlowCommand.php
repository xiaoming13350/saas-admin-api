<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use App\Models\Place;
use Illuminate\Support\Facades\Cache;
use App\Models\OriginFlow;
use Illuminate\Console\Command;

class WarnOverFlowCommand extends Command
{
    protected $signature = 'warn:warn-over-flow';
    protected $description = 'Warn over flow';

    /**
     * Execute the console command.
     */

    public function handle()
    {
        $placeIds = config('sass.information_place');
        $note = '';

        foreach ($placeIds as $val) {
            $placeId = $val['id'];
            $pageId = $val['page_id'];
            $name = $val['name'];

            // 获取当前人数
            $maxPeople = Place::where('id', $placeId)->value('alarm_customer');
            $nowPeople = OriginFlow::where('place_id', $placeId)->orderBy('reportBeginTime', 'desc')->first();
            $nowCount = max(0, $nowPeople['totalInCount'] - $nowPeople['totalOutCount']);

            // 计算新状态：1预警，2正常
            $newStatus = ($nowCount > $maxPeople) ? 1 : 2;

            // 获取旧状态（默认正常）
            $oldStatus = Cache::get("place_alert_status_{$placeId}", 2);

            // 仅当状态发生变化时才调用接口并更新缓存
            if ($newStatus != $oldStatus) {
                if ($newStatus == 1) {
                    $params = [
                        "page_id" => $pageId,
                        "enabled" => true,
                        "text" => "当前展厅客流已达峰值，请结束参观的游客有序离场"
                    ];
                    $result = imformation_warn(config('sass.information_public'), $params);
                    $note .= "--{$name}人流已过载发起预警--" . data_get($result, 'message', '');
                } else {
                    $params = [
                        "page_id" => $pageId,
                        "enabled" => false,
                        "text" => ""
                    ];
                    $result = imformation_warn(config('sass.information_public'), $params);
                    $note .= "--{$name}人流恢复正常--" . data_get($result, 'message', '');
                }

                // 更新缓存中的状态
                Cache::put("place_alert_status_{$placeId}", $newStatus, 3600); // 有效期1小时，可按需调整
            } else {
                // 状态未变，记录（可选）
                $note .= "--{$name}状态未变（" . ($newStatus == 1 ? '预警' : '正常') . "），无需操作";
            }
        }

        if (!$note) {
            $note = '暂无预警';
        }

        $this->info($note . ' -- ' . now());
        return Command::SUCCESS;
    }
}