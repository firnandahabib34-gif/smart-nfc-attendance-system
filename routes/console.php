<?php

use App\Models\Schedule;
use App\Models\Student;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule as Scheduler;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Setiap hari pukul 23:59 WIB, buat status 'alpha' untuk mahasiswa aktif
// yang tidak melakukan tap pada jadwal kuliah offline hari tersebut.
Scheduler::call(function (): void {
    $today = now();
    $attendanceDate = $today->toDateString();

    $schedules = Schedule::query()
        ->where('is_active', true)
        ->where('day_of_week', $today->dayOfWeekIso)
        ->get();

    foreach ($schedules as $schedule) {
        Student::query()
            ->where('is_active', true)
            ->where('class_name', $schedule->class_name)
            ->select('id')
            ->chunkById(250, function ($students) use ($schedule, $attendanceDate, $today): void {
                $rows = $students->map(fn (Student $student) => [
                    'student_id' => $student->id,
                    'schedule_id' => $schedule->id,
                    'attendance_date' => $attendanceDate,
                    'status' => 'alpha',
                    'source' => 'generated',
                    'room' => $schedule->room,
                    'created_at' => $today,
                    'updated_at' => $today,
                ])->all();

                DB::table('attendances')->insertOrIgnore($rows);
            });
    }
})->dailyAt('23:59')->name('generate-daily-schedule-absences')->withoutOverlapping();
