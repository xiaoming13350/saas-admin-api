<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\AttendanceService;

class UpdateAttCommand extends Command
{
    protected $signature = 'clock:update-att-record';
    protected $description = 'Update user clock-in records';

    /**
     * Execute the console command.
     *
     * @param  \App\Services\AttendanceService  $attService
     * @return int
     */
    public function handle(AttendanceService $attService)
    {
        $bool = $attService->updateAtt();

        if ($bool['bool']) {
            $this->info('minute clock record updated successfully.'.$bool['count'].' -- ' . now());
        } else {
            $this->error('minute clock record update failed. -- ' . now());
        }

         Command::SUCCESS;
    }
}