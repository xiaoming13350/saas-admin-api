<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Attendance;
use App\Models\AdminUser;
use App\Models\Schedule;
use App\Models\Oa;
use Carbon\Carbon;
class AddDailyAttendance extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attendance:add-daily-record';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Daily attendance record added.';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $dayOfWeek = Carbon::now()->dayOfWeek;
        if($dayOfWeek==0){
            $dayOfWeek=7;
        }
        $today = Carbon::now()->toDateString();

        $users = AdminUser::where(['status'=>1,'state'=>2])->get();
        $data = [];
        foreach($users as $val){
            $state=2;
            if($val->schedule_id!=0){
                $schedule = Schedule::find($val->schedule_id);
                if($schedule->work_days){
                    $workDays = explode(',',$schedule->work_days);
                    if(in_array($dayOfWeek,$workDays)){
                        $state=1;
                    }
                }
            }

            if($state == 1){
                $exists = Oa::where([
                    'user_id'  => $val->id,
                    'type'     => 23,
                    'status'   => 2,
                    'started_day'  => $today,
                ])->exists();

                $state = $exists ? 2 : $state;
            }else{
                $exists = Oa::where([
                    'user_id'  => $val->id,
                    'type'     => 23,
                    'status'   => 2,
                    'end_day'  => $today,
                ])->exists();

                $state = $exists ? 1 : $state;
            }


            $data[]=[
                'user_id'=>$val->id,
                'work_date'=>$today,
                'dayType'=>$state,
                'created_at'=>now(),
                'updated_at'=>now(),
            ];
        }
        Attendance::insert($data);

        $this->info('Daily attendance record added successfully.--'.now());

        return Command::SUCCESS;
    }
}
