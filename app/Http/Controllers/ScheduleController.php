<?php

namespace App\Http\Controllers;

use App\Models\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'day_of_week' => ['nullable', 'integer', 'between:1,7'],
            'class_name' => ['nullable', Rule::in(config('academic.class_options'))],
            'type' => ['nullable', 'in:teori,praktikum'],
            'status' => ['nullable', 'in:active,inactive'],
        ]);

        $schedules = Schedule::query()
            ->when(isset($filters['day_of_week']), fn ($q) => $q->where('day_of_week', (int) $filters['day_of_week']))
            ->when(isset($filters['class_name']), fn ($q) => $q->where('class_name', $filters['class_name']))
            ->when(isset($filters['type']), fn ($q) => $q->where('type', $filters['type']))
            ->when(isset($filters['status']), fn ($q) => $q->where('is_active', $filters['status'] === 'active'))
            ->orderBy('day_of_week')
            ->orderBy('start_time')
            ->orderBy('class_name')
            ->get();

        $groupedSchedules = $schedules->groupBy('day_of_week');

        return view('schedules.index', [
            'groupedSchedules' => $groupedSchedules,
            'totalSchedules' => $schedules->count(),
            'activeCount' => Schedule::where('is_active', true)->count(),
            'classes' => config('academic.class_options'),
            'dayLabels' => Schedule::DAY_LABELS,
            'typeLabels' => Schedule::TYPE_LABELS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Schedule::create($this->validatedData($request));

        return redirect()->route('schedules.index')->with('success', 'Jadwal kuliah berhasil ditambahkan.');
    }

    public function update(Request $request, Schedule $schedule): RedirectResponse
    {
        $schedule->update($this->validatedData($request));

        return redirect()->route('schedules.index')->with('success', 'Jadwal kuliah berhasil diperbarui.');
    }

    public function toggle(Schedule $schedule): RedirectResponse
    {
        $schedule->update(['is_active' => ! $schedule->is_active]);

        $label = $schedule->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('schedules.index')
            ->with('success', "Jadwal {$schedule->course_code} ({$schedule->class_name}) berhasil {$label}.");
    }

    public function destroy(Schedule $schedule): RedirectResponse
    {
        if ($schedule->attendances()->exists()) {
            $schedule->update(['is_active' => false]);

            return redirect()->route('schedules.index')
                ->with('success', 'Jadwal dinonaktifkan karena sudah memiliki riwayat absensi.');
        }

        $schedule->delete();

        return redirect()->route('schedules.index')->with('success', 'Jadwal kuliah berhasil dihapus.');
    }

    private function validatedData(Request $request): array
    {
        $validated = $request->validate([
            'course_code' => ['required', 'string', 'max:20'],
            'course_name' => ['required', 'string', 'max:100'],
            'type' => ['required', 'in:teori,praktikum'],
            'class_name' => ['required', Rule::in(config('academic.class_options'))],
            'day_of_week' => ['required', 'integer', 'between:1,7'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'room' => ['nullable', 'string', 'max:50'],
            'device_id' => ['nullable', 'string', 'max:50'],
            'is_active' => ['required', 'boolean'],
        ], [
            'end_time.after' => 'Jam selesai harus lebih akhir dari jam mulai.',
        ]);

        $validated['course_code'] = strtoupper(trim($validated['course_code']));

        return $validated;
    }
}
