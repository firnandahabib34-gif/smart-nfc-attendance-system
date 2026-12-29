<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\Student;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function __invoke()
    {
        $today = Carbon::today();
        $weekStart = $today->copy()->subDays(6);

        $weekly = Attendance::query()
            ->selectRaw('attendance_date, COUNT(*) as total')
            ->whereBetween('attendance_date', [$weekStart, $today])
            ->whereIn('status', ['hadir', 'terlambat', 'present', 'late'])
            ->groupBy('attendance_date')
            ->pluck('total', 'attendance_date');

        $chart = collect(range(6, 0))->map(function (int $daysAgo) use ($today, $weekly) {
            $date = $today->copy()->subDays($daysAgo);

            return [
                'label' => $date->translatedFormat('D'),
                'date' => $date->toDateString(),
                'total' => (int) ($weekly[$date->toDateString()] ?? 0),
            ];
        });

        $todaySchedules = Schedule::query()
            ->where('is_active', true)
            ->where('day_of_week', $today->dayOfWeekIso)
            ->orderBy('start_time')
            ->get();

        return view('dashboard', [
            'studentCount' => Student::where('is_active', true)->count(),
            'todayCount' => Attendance::whereDate('attendance_date', $today)
                ->whereIn('status', ['hadir', 'terlambat', 'present', 'late'])->count(),
            'lateCount' => Attendance::whereDate('attendance_date', $today)
                ->whereIn('status', ['terlambat', 'late'])->count(),
            'nfcCount' => Student::whereNotNull('nfc_uid')->count(),
            'todaySchedules' => $todaySchedules,
            'recentAttendances' => Attendance::with(['student', 'schedule'])
                ->whereDate('attendance_date', $today)
                ->latest('updated_at')
                ->limit(6)
                ->get(),
            'chart' => $chart,
            'chartMaximum' => max(1, (int) $chart->max('total')),
        ]);
    }
}
