<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\IccFlowService;

class FlowUpdateCommand extends Command
{
    protected $signature = 'flow:update-icc-flow';
    protected $description = 'Update icc flow';

    /**
     * Execute the console command.
     */
    public function handle(IccFlowService $iccFlowService): int
    {
        $result = $iccFlowService->updateFlow();

        if ($result['bool']) {
            $this->info('客流更新成功 - ' . ($result['message'] ?? '') . ' 插入条数: ' . ($result['count'] ?? 0) . ' -- ' . now());
        } else {
            $this->error('客流更新失败 - ' . ($result['message'] ?? '') . ' -- ' . now());
        }

        return $result['bool'] ? Command::SUCCESS : Command::FAILURE;
    }
}