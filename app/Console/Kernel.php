<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {

//        $schedule->command('attendance:add-daily-record')
//
//            ->dailyAt('00:00')->runInBackground()->appendOutputTo(storage_path('attendance.log'));


        // 新增：每分钟执行的新任务
        $schedule->command('clock:update-att-record')
            ->everyMinute()
//            ->runInBackground()

            ->appendOutputTo(storage_path('clock.log'));//考勤同步


        $schedule->command('warn:warn-over-flow')
            ->everyMinute()
//            ->runInBackground()

            ->appendOutputTo(storage_path('warn.log'));//展厅客流过载预警

        // 每 5 分钟执行
        $schedule->command('flow:update-icc-flow')
            ->everyFiveMinutes()
//            ->runInBackground()
            ->appendOutputTo(storage_path('flow.log'));//大华客流同步


        //每日清理telescope数据
        $schedule->command('telescope:prune --hours=24')->dailyAt('02:00');

    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
