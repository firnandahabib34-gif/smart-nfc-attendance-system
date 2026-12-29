<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\Attendance;
use App\Models\NfcLog;
use App\Models\Schedule;
use App\Models\Student;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AttendanceController extends Controller
{
    public const ENROLLMENT_CACHE_KEY = 'nfc_pending_enrollment';

    private const EVENT_LABELS = [
        'registered' => 'Registrasi kartu',
        'updated' => 'Pembaruan kartu',
        'detached' => 'Kartu dilepas',
        'enroll_conflict' => 'Konflik kartu',
        'no_schedule' => 'Tidak ada jadwal',
        'attendance_scan' => 'Kartu tak dikenal',
        'attendance_check_in' => 'Absen masuk',
        'attendance_check_out' => 'Absen pulang',
        'attendance_cooldown' => 'Double-tap diabaikan',
        'attendance_checkout_too_early' => 'Belum waktu pulang',
        'attendance_duplicate' => 'Sudah lengkap',
    ];

    private const RESULT_LABELS = [
        'success' => 'Berhasil',
        'failed' => 'Gagal',
        'ignored' => 'Diabaikan',
    ];

    public function nfcIndex(): View
    {
        return view('nfc.index', [
            'recentLogs' => NfcLog::with(['student', 'schedule'])->latest()->limit(15)->get(),
            'pendingStudents' => Student::where('is_active', true)
                ->whereNull('nfc_uid')
                ->orderBy('name')
                ->get(),
            'registeredStudents' => Student::where('is_active', true)
                ->whereNotNull('nfc_uid')
                ->orderByDesc('nfc_registered_at')
                ->get(),
            'pendingEnrollment' => $this->activePendingEnrollment(),
            'classes' => config('academic.class_options'),
            'deviceApiConfigured' => filled(config('services.nfc.device_token')),
            'scanCooldownSeconds' => AppSetting::getInt('schedule_cooldown_seconds', 60),
            'enrollmentTtlSeconds' => max(15, (int) config('services.nfc.enrollment_ttl_seconds', 120)),
            'eventLabels' => self::EVENT_LABELS,
            'resultLabels' => self::RESULT_LABELS,
        ]);
    }

    public function nfcStatus(): JsonResponse
    {
        $logs = NfcLog::with(['student', 'schedule'])
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (NfcLog $log) => [
                'id' => $log->id,
                'time' => $log->created_at?->format('d M Y H:i:s'),
                'student_name' => $log->student?->name ?? 'Tidak dikenal',
                'course_code' => $log->schedule?->course_code,
                'nfc_uid' => $log->nfc_uid ?: '—',
                'event_type' => $log->event_type,
                'event_label' => self::EVENT_LABELS[$log->event_type] ?? $log->event_type,
                'device_id' => $log->device_id ?: '—',
                'result' => $log->result,
                'result_label' => self::RESULT_LABELS[$log->result] ?? $log->result,
                'message' => $log->message,
            ]);

        return response()->json([
            'pending_enrollment' => $this->activePendingEnrollment(),
            'logs' => $logs,
            'registered_count' => Student::where('is_active', true)->whereNotNull('nfc_uid')->count(),
            'waiting_count' => Student::where('is_active', true)->whereNull('nfc_uid')->count(),
        ]);
    }

    public function startEnrollment(Student $student): RedirectResponse
    {
        if (! $student->is_active) {
            return redirect()->route('nfc.index')
                ->withErrors(['enrollment' => 'Hanya mahasiswa aktif yang dapat didaftarkan kartu NFC.']);
        }

        $ttl = max(15, (int) config('services.nfc.enrollment_ttl_seconds', 120));
        $expiresAt = now()->addSeconds($ttl);

        Cache::put(self::ENROLLMENT_CACHE_KEY, [
            'student_id' => $student->id,
            'student_number' => $student->student_number,
            'name' => $student->name,
            'expires_at' => $expiresAt->toIso8601String(),
        ], $expiresAt);

        return redirect()->route('nfc.index')
            ->with('success', "Mode daftar aktif untuk {$student->name} ({$student->student_number}). Tempelkan kartu NFC pada reader RC522 dalam {$ttl} detik.");
    }

    public function cancelEnrollment(): RedirectResponse
    {
        Cache::forget(self::ENROLLMENT_CACHE_KEY);

        return redirect()->route('nfc.index')
            ->with('success', 'Mode pendaftaran kartu NFC dibatalkan.');
    }

    public function detachCard(Student $student): RedirectResponse
    {
        if (! $student->nfc_uid) {
            return redirect()->route('nfc.index')
                ->with('success', 'Mahasiswa ini belum memiliki kartu NFC terdaftar.');
        }

        $oldUid = $student->nfc_uid;
        $student->update([
            'nfc_uid' => null,
            'nfc_registered_at' => null,
        ]);

        NfcLog::create([
            'student_id' => $student->id,
            'nfc_uid' => $oldUid,
            'event_type' => 'detached',
            'result' => 'success',
            'device_id' => 'WEB-ADMIN',
            'message' => 'Tautan kartu NFC dilepas oleh admin.',
        ]);

        return redirect()->route('nfc.index')
            ->with('success', "Kartu NFC untuk {$student->name} berhasil dilepas. Silakan daftarkan kartu baru.");
    }

    public function index(Request $request): View
    {
        $filterState = $this->parseAttendanceFilters($request);
        $query = $this->buildAttendanceQuery($filterState);

        $summaryBase = clone $query;
        $statusCounts = (clone $summaryBase)
            ->selectRaw('attendances.status, COUNT(*) as total')
            ->groupBy('attendances.status')
            ->pluck('total', 'status');

        $attendances = $query
            ->orderByDesc('attendances.attendance_date')
            ->orderByRaw($this->classOrderSql(), config('academic.class_options'))
            ->orderBy('students.name')
            ->select('attendances.*')
            ->paginate(20)
            ->withQueryString();

        return view('attendance.index', [
            'attendances' => $attendances,
            'mode' => $filterState['mode'],
            'date' => $filterState['date'],
            'week' => $filterState['week'],
            'month' => $filterState['month'],
            'periodLabel' => $filterState['period_label'],
            'classes' => config('academic.class_options'),
            'schedules' => Schedule::orderBy('day_of_week')->orderBy('start_time')->get(),
            'statusOptions' => [
                'hadir' => 'Hadir',
                'terlambat' => 'Terlambat',
                'alpha' => 'Alpha',
                'izin' => 'Izin',
                'sakit' => 'Sakit',
            ],
            'summary' => [
                'hadir' => (int) ($statusCounts['hadir'] ?? 0) + (int) ($statusCounts['present'] ?? 0),
                'terlambat' => (int) ($statusCounts['terlambat'] ?? 0) + (int) ($statusCounts['late'] ?? 0),
                'alpha' => (int) ($statusCounts['alpha'] ?? 0) + (int) ($statusCounts['absent'] ?? 0),
                'izin' => (int) ($statusCounts['izin'] ?? 0) + (int) ($statusCounts['excused'] ?? 0),
                'sakit' => (int) ($statusCounts['sakit'] ?? 0),
            ],
            'selectedClass' => $filterState['class_name'],
            'selectedScheduleId' => $filterState['schedule_id'],
            'selectedStatus' => $filterState['status'],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $filterState = $this->parseAttendanceFilters($request);
        $rows = $this->buildAttendanceQuery($filterState)
            ->orderByDesc('attendances.attendance_date')
            ->orderByRaw($this->classOrderSql(), config('academic.class_options'))
            ->orderBy('students.name')
            ->select('attendances.*')
            ->get();

        $filename = 'laporan-absensi-'.$filterState['file_slug'].'.csv';

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Tanggal', 'NIM', 'Nama', 'Kelas', 'Kode MK', 'Mata Kuliah', 'Jenis', 'Ruangan', 'Jam Masuk', 'Jam Pulang', 'Status', 'Sumber']);

            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->attendance_date?->format('Y-m-d'),
                    $row->student?->student_number,
                    $row->student?->name,
                    $row->student?->class_name,
                    $row->schedule?->course_code ?? '-',
                    $row->schedule?->course_name ?? 'Tanpa jadwal',
                    $row->schedule?->type_label ?? '-',
                    $row->room ?: ($row->schedule?->room ?? '-'),
                    $row->check_in,
                    $row->check_out,
                    $row->status_label,
                    $row->source_label,
                ]);
            }

            fclose($file);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        $filterState = $this->parseAttendanceFilters($request);
        $rows = $this->buildAttendanceQuery($filterState)
            ->orderByDesc('attendances.attendance_date')
            ->orderByRaw($this->classOrderSql(), config('academic.class_options'))
            ->orderBy('students.name')
            ->select('attendances.*')
            ->get();

        $selectedSchedule = $filterState['schedule_id']
            ? Schedule::find($filterState['schedule_id'])
            : null;

        $summary = [
            'hadir' => $rows->whereIn('status', ['hadir', 'present'])->count(),
            'terlambat' => $rows->whereIn('status', ['terlambat', 'late'])->count(),
            'alpha' => $rows->whereIn('status', ['alpha', 'absent'])->count(),
            'izin' => $rows->whereIn('status', ['izin', 'excused'])->count(),
            'sakit' => $rows->where('status', 'sakit')->count(),
            'total' => $rows->count(),
        ];

        $pdf = Pdf::loadView('attendance.pdf', [
            'rows' => $rows,
            'campusName' => AppSetting::getValue('campus_name'),
            'periodLabel' => $filterState['period_label'],
            'selectedClass' => $filterState['class_name'],
            'selectedSchedule' => $selectedSchedule,
            'selectedStatus' => $filterState['status'],
            'summary' => $summary,
            'generatedAt' => now()->translatedFormat('d F Y H:i').' WIB',
        ])->setPaper('a4', 'landscape');

        return $pdf->download('laporan-absensi-'.$filterState['file_slug'].'.pdf');
    }

    // ==============================================================
    // API PERANGKAT IOT (ESP32 + MFRC522) — BERBASIS JADWAL OFFLINE
    // ==============================================================

    public function deviceStatus(Request $request): JsonResponse
    {
        if ($response = $this->authorizeDevice($request)) {
            return $response;
        }

        return response()->json([
            'ok' => true,
            'server_time' => now()->format('Y-m-d H:i:s'),
            'timezone' => config('app.timezone'),
            'pending_enrollment' => $this->activePendingEnrollment(),
        ]);
    }

    public function recordDeviceNfc(Request $request): JsonResponse
    {
        if ($response = $this->authorizeDevice($request)) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'nfc_uid' => ['required', 'string', 'max:64'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'event' => 'invalid_payload',
                'message' => 'Data NFC tidak valid.',
                'errors' => $validator->errors(),
                'line1' => 'DATA INVALID',
                'line2' => 'Cek payload API',
            ], 422);
        }

        $validated = $validator->validated();
        $nfcUid = Student::normalizeNfcUid($validated['nfc_uid']);
        $deviceId = $validated['device_id'] ?? null;

        if (strlen($nfcUid) < 4) {
            return response()->json([
                'event' => 'invalid_uid',
                'message' => 'UID kartu NFC terlalu pendek atau tidak valid.',
                'line1' => 'UID INVALID',
                'line2' => 'Tap ulang kartu',
            ], 422);
        }

        // Mode daftar kartu tanpa tombol fisik tetap diprioritaskan.
        if ($pending = $this->activePendingEnrollment()) {
            $pendingStudent = Student::find($pending['student_id']);
            if ($pendingStudent && $pendingStudent->is_active) {
                return $this->linkCardToStudent($pendingStudent, $nfcUid, $deviceId, clearPending: true);
            }
            Cache::forget(self::ENROLLMENT_CACHE_KEY);
        }

        $student = Student::where('nfc_uid', $nfcUid)
            ->where('is_active', true)
            ->first();

        if (! $student) {
            NfcLog::create([
                'nfc_uid' => $nfcUid,
                'event_type' => 'attendance_scan',
                'result' => 'failed',
                'device_id' => $deviceId,
                'message' => 'Kartu NFC belum terdaftar pada mahasiswa aktif.',
            ]);

            return response()->json([
                'event' => 'unregistered',
                'nfc_uid' => $nfcUid,
                'message' => 'Kartu NFC belum terdaftar.',
                'line1' => 'TIDAK TERDAFTAR',
                'line2' => 'Cek admin',
            ], 404);
        }

        $now = CarbonImmutable::instance(now());
        $openEarlyMinutes = AppSetting::getInt('schedule_open_early_minutes', 20);
        $lateMinutes = AppSetting::getInt('schedule_late_minutes', 15);
        $checkoutEarlyMinutes = AppSetting::getInt('schedule_checkout_early_minutes', 20);
        $checkoutGraceMinutes = AppSetting::getInt('schedule_checkout_grace_minutes', 30);
        $cooldownSeconds = AppSetting::getInt('schedule_cooldown_seconds', 60);

        $schedule = $this->findActiveScheduleFor($student, $now, $openEarlyMinutes, $checkoutGraceMinutes);

        if (! $schedule) {
            NfcLog::create([
                'student_id' => $student->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'no_schedule',
                'result' => 'ignored',
                'device_id' => $deviceId,
                'message' => "Tidak ada jadwal aktif untuk kelas {$student->class_name} saat ini.",
            ]);

            return response()->json([
                'event' => 'no_schedule',
                'status' => 'no_schedule',
                'student_number' => $student->student_number,
                'name' => $student->name,
                'time' => $now->format('H:i'),
                'message' => 'Tidak ada jadwal kuliah aktif saat ini.',
                'line1' => 'TIDAK ADA JADWAL',
                'line2' => 'Cek jam kuliah',
            ], 409);
        }

        $scheduleStart = CarbonImmutable::parse($now->toDateString().' '.$schedule->start_time, config('app.timezone'));
        $scheduleEnd = CarbonImmutable::parse($now->toDateString().' '.$schedule->end_time, config('app.timezone'));
        $courseCode = strtoupper($schedule->course_code);

        $attendance = Attendance::firstOrNew([
            'student_id' => $student->id,
            'schedule_id' => $schedule->id,
            'attendance_date' => $now->toDateString(),
        ]);

        // Belum check-in pada jadwal ini -> Check-in otomatis
        if (! $attendance->check_in) {
            $lateDeadline = $scheduleStart->addMinutes($lateMinutes);
            $status = $now->lte($lateDeadline) ? 'hadir' : 'terlambat';

            $attendance->check_in = $now->format('H:i:s');
            $attendance->status = $status;
            $attendance->source = 'nfc';
            $attendance->room = $schedule->room;
            $attendance->device_id = $deviceId;
            $attendance->save();

            $message = $status === 'terlambat'
                ? "Absen masuk {$courseCode} berhasil (terlambat)."
                : "Absen masuk {$courseCode} berhasil.";

            NfcLog::create([
                'student_id' => $student->id,
                'schedule_id' => $schedule->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'attendance_check_in',
                'result' => 'success',
                'device_id' => $deviceId,
                'message' => $message,
            ]);

            $line1 = $status === 'terlambat'
                ? "TERLAMBAT {$courseCode}"
                : "{$courseCode} CHECK-IN";

            return response()->json([
                'event' => 'attendance_check_in',
                'status' => $status,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'course_code' => $courseCode,
                'course_name' => $schedule->course_name,
                'time' => $now->format('H:i'),
                'message' => $message,
                'line1' => $this->lcdText($line1),
                'line2' => $this->lcdText($student->name),
            ], 200);
        }

        // Sudah check-in & check-out pada jadwal ini
        if ($attendance->check_out) {
            NfcLog::create([
                'student_id' => $student->id,
                'schedule_id' => $schedule->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'attendance_duplicate',
                'result' => 'ignored',
                'device_id' => $deviceId,
                'message' => "Mahasiswa sudah check-in dan check-out pada {$courseCode}.",
            ]);

            return response()->json([
                'event' => 'already_completed',
                'status' => $attendance->status,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'course_code' => $courseCode,
                'time' => $now->format('H:i'),
                'message' => "Anda sudah check-in dan check-out untuk {$courseCode}.",
                'line1' => 'SUDAH ABSEN',
                'line2' => $this->lcdText($student->name),
            ], 409);
        }

        // Anti double-tap cooldown
        if ($cooldownSeconds > 0) {
            $checkInAt = CarbonImmutable::parse($now->toDateString().' '.$attendance->check_in, config('app.timezone'));
            $elapsed = $checkInAt->diffInSeconds($now, false);

            if ($elapsed >= 0 && $elapsed < $cooldownSeconds) {
                $remaining = max(1, (int) ceil($cooldownSeconds - $elapsed));
                NfcLog::create([
                    'student_id' => $student->id,
                    'schedule_id' => $schedule->id,
                    'nfc_uid' => $nfcUid,
                    'event_type' => 'attendance_cooldown',
                    'result' => 'ignored',
                    'device_id' => $deviceId,
                    'message' => "Double-tap diabaikan. Tunggu {$remaining} detik.",
                ]);

                return response()->json([
                    'event' => 'cooldown',
                    'status' => $attendance->status,
                    'student_number' => $student->student_number,
                    'name' => $student->name,
                    'retry_after' => $remaining,
                    'message' => "Baru saja check-in, tunggu {$remaining} detik sebelum check-out.",
                    'line1' => 'TUNGGU SEBENTAR',
                    'line2' => $this->lcdText("Sisa {$remaining} dtk"),
                ], 429);
            }
        }

        // Cek jendela waktu check-out (mulai end_time - checkout_early_minutes)
        $checkoutOpensAt = $scheduleEnd->subMinutes($checkoutEarlyMinutes);
        if ($now->lt($checkoutOpensAt)) {
            $openLabel = $checkoutOpensAt->format('H:i');
            NfcLog::create([
                'student_id' => $student->id,
                'schedule_id' => $schedule->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'attendance_checkout_too_early',
                'result' => 'ignored',
                'device_id' => $deviceId,
                'message' => "Check-out {$courseCode} baru dibuka pukul {$openLabel}.",
            ]);

            return response()->json([
                'event' => 'too_early_checkout',
                'status' => $attendance->status,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'course_code' => $courseCode,
                'checkout_opens_at' => $openLabel,
                'message' => "Check-out {$courseCode} baru dibuka pukul {$openLabel}.",
                'line1' => 'BLM WKT PULANG',
                'line2' => $this->lcdText("Mulai {$openLabel}"),
            ], 409);
        }

        // Check-out otomatis
        $attendance->check_out = $now->format('H:i:s');
        $attendance->source = 'nfc';
        $attendance->device_id = $deviceId ?: $attendance->device_id;
        $attendance->save();

        NfcLog::create([
            'student_id' => $student->id,
            'schedule_id' => $schedule->id,
            'nfc_uid' => $nfcUid,
            'event_type' => 'attendance_check_out',
            'result' => 'success',
            'device_id' => $deviceId,
            'message' => "Absen pulang {$courseCode} berhasil.",
        ]);

        return response()->json([
            'event' => 'attendance_check_out',
            'status' => $attendance->status,
            'student_number' => $student->student_number,
            'name' => $student->name,
            'course_code' => $courseCode,
            'course_name' => $schedule->course_name,
            'time' => $now->format('H:i'),
            'message' => "Absen pulang {$courseCode} berhasil.",
            'line1' => $this->lcdText("{$courseCode} CHECK-OUT"),
            'line2' => $this->lcdText($student->name),
        ], 200);
    }

    public function registerDeviceNfc(Request $request): JsonResponse
    {
        if ($response = $this->authorizeDevice($request)) {
            return $response;
        }

        $validator = Validator::make($request->all(), [
            'student_number' => ['required', 'string', 'max:50'],
            'nfc_uid' => ['required', 'string', 'max:64'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ]);

        if ($validator->fails()) {
            return response()->json([
                'event' => 'invalid_payload',
                'message' => 'Data registrasi NFC tidak valid.',
                'errors' => $validator->errors(),
                'line1' => 'DATA INVALID',
                'line2' => 'Cek payload API',
            ], 422);
        }

        $validated = $validator->validated();
        $nfcUid = Student::normalizeNfcUid($validated['nfc_uid']);
        $deviceId = $validated['device_id'] ?? null;

        if (strlen($nfcUid) < 4) {
            return response()->json([
                'event' => 'invalid_uid',
                'message' => 'UID kartu NFC terlalu pendek atau tidak valid.',
                'line1' => 'UID INVALID',
                'line2' => 'Tap ulang kartu',
            ], 422);
        }

        $student = Student::where('student_number', $validated['student_number'])->first();
        if (! $student || ! $student->is_active) {
            return response()->json([
                'event' => 'student_not_found',
                'message' => 'Mahasiswa aktif tidak ditemukan.',
                'line1' => 'NIM TAK ADA',
                'line2' => $this->lcdText($validated['student_number']),
            ], 404);
        }

        $pending = $this->activePendingEnrollment();
        $clearPending = $pending !== null && (int) $pending['student_id'] === $student->id;

        return $this->linkCardToStudent($student, $nfcUid, $deviceId, $clearPending);
    }

    private function findActiveScheduleFor(
        Student $student,
        CarbonImmutable $now,
        int $openEarlyMinutes,
        int $checkoutGraceMinutes,
    ): ?Schedule {
        $candidates = Schedule::query()
            ->where('day_of_week', $now->dayOfWeekIso)
            ->where('class_name', $student->class_name)
            ->where('is_active', true)
            ->get();

        $matched = [];
        foreach ($candidates as $schedule) {
            $start = CarbonImmutable::parse($now->toDateString().' '.$schedule->start_time, config('app.timezone'));
            $end = CarbonImmutable::parse($now->toDateString().' '.$schedule->end_time, config('app.timezone'));
            $windowStart = $start->subMinutes($openEarlyMinutes);
            $windowEnd = $end->addMinutes($checkoutGraceMinutes);

            if ($now->betweenIncluded($windowStart, $windowEnd)) {
                $matched[] = [
                    'schedule' => $schedule,
                    'distance' => abs($now->diffInSeconds($start, false)),
                ];
            }
        }

        if ($matched === []) {
            return null;
        }

        usort($matched, fn (array $a, array $b) => $a['distance'] <=> $b['distance']);

        return $matched[0]['schedule'];
    }

    private function parseAttendanceFilters(Request $request): array
    {
        $validated = $request->validate([
            'mode' => ['nullable', 'in:daily,weekly,monthly'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'week' => ['nullable', 'regex:/^\d{4}-W\d{2}$/'],
            'month' => ['nullable', 'date_format:Y-m'],
            'class_name' => ['nullable', Rule::in(config('academic.class_options'))],
            'schedule_id' => ['nullable', 'integer', 'exists:schedules,id'],
            'status' => ['nullable', 'in:hadir,terlambat,alpha,izin,sakit'],
        ]);

        $mode = $validated['mode'] ?? 'daily';
        $today = CarbonImmutable::today();
        $date = $validated['date'] ?? $today->toDateString();
        $week = $validated['week'] ?? $today->format('o-\WW');
        $month = $validated['month'] ?? $today->format('Y-m');

        if ($mode === 'weekly') {
            [$isoYear, $isoWeek] = array_map('intval', explode('-W', $week));
            $start = CarbonImmutable::now()->setISODate($isoYear, $isoWeek)->startOfWeek();
            $end = $start->endOfWeek();
            $label = 'Minggu '.$start->translatedFormat('d M').' – '.$end->translatedFormat('d M Y');
            $slug = 'minggu-'.$week;
        } elseif ($mode === 'monthly') {
            $start = CarbonImmutable::createFromFormat('!Y-m', $month)->startOfMonth();
            $end = $start->endOfMonth();
            $label = 'Bulan '.$start->translatedFormat('F Y');
            $slug = 'bulan-'.$month;
        } else {
            $mode = 'daily';
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $date)->startOfDay();
            $end = $start->endOfDay();
            $label = $start->translatedFormat('l, d F Y');
            $slug = $date;
        }

        return [
            'mode' => $mode,
            'date' => $date,
            'week' => $week,
            'month' => $month,
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
            'period_label' => $label,
            'file_slug' => $slug,
            'class_name' => $validated['class_name'] ?? null,
            'schedule_id' => isset($validated['schedule_id']) ? (int) $validated['schedule_id'] : null,
            'status' => $validated['status'] ?? null,
        ];
    }

    private function buildAttendanceQuery(array $filters): Builder
    {
        return Attendance::with(['student', 'schedule'])
            ->join('students', 'attendances.student_id', '=', 'students.id')
            ->whereBetween('attendances.attendance_date', [$filters['start_date'], $filters['end_date']])
            ->when($filters['class_name'], fn (Builder $q) => $q->where('students.class_name', $filters['class_name']))
            ->when($filters['schedule_id'], fn (Builder $q) => $q->where('attendances.schedule_id', $filters['schedule_id']))
            ->when($filters['status'], function (Builder $q) use ($filters): void {
                $statusMap = [
                    'hadir' => ['hadir', 'present'],
                    'terlambat' => ['terlambat', 'late'],
                    'alpha' => ['alpha', 'absent'],
                    'izin' => ['izin', 'excused'],
                    'sakit' => ['sakit'],
                ];
                $q->whereIn('attendances.status', $statusMap[$filters['status']] ?? [$filters['status']]);
            });
    }

    private function linkCardToStudent(Student $student, string $nfcUid, ?string $deviceId, bool $clearPending): JsonResponse
    {
        $owner = Student::where('nfc_uid', $nfcUid)
            ->where('id', '!=', $student->id)
            ->first();

        if ($owner) {
            NfcLog::create([
                'student_id' => $student->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'enroll_conflict',
                'result' => 'failed',
                'device_id' => $deviceId,
                'message' => "Kartu sudah terdaftar pada {$owner->name} ({$owner->student_number}).",
            ]);

            return response()->json([
                'event' => 'card_already_used',
                'nfc_uid' => $nfcUid,
                'message' => "Kartu NFC sudah digunakan oleh {$owner->name}.",
                'line1' => 'KARTU DIPAKAI',
                'line2' => $this->lcdText($owner->name),
            ], 409);
        }

        $eventType = $student->nfc_uid ? 'updated' : 'registered';
        $student->update([
            'nfc_uid' => $nfcUid,
            'nfc_registered_at' => now(),
        ]);

        if ($clearPending) {
            Cache::forget(self::ENROLLMENT_CACHE_KEY);
        }

        NfcLog::create([
            'student_id' => $student->id,
            'nfc_uid' => $nfcUid,
            'event_type' => $eventType,
            'result' => 'success',
            'device_id' => $deviceId,
            'message' => "Kartu NFC berhasil ditautkan ke {$student->name}.",
        ]);

        return response()->json([
            'event' => 'nfc_enrolled',
            'student_number' => $student->student_number,
            'name' => $student->name,
            'nfc_uid' => $nfcUid,
            'message' => 'Kartu NFC berhasil didaftarkan.',
            'line1' => 'KARTU TERDAFTAR',
            'line2' => $this->lcdText($student->name),
        ], 200);
    }

    private function activePendingEnrollment(): ?array
    {
        $pending = Cache::get(self::ENROLLMENT_CACHE_KEY);
        if (! is_array($pending) || empty($pending['student_id']) || empty($pending['expires_at'])) {
            return null;
        }

        $expiresAt = CarbonImmutable::parse($pending['expires_at']);
        $remaining = (int) ceil(now()->diffInSeconds($expiresAt, false));
        if ($remaining <= 0) {
            Cache::forget(self::ENROLLMENT_CACHE_KEY);

            return null;
        }

        return [
            'student_id' => (int) $pending['student_id'],
            'student_number' => $pending['student_number'],
            'name' => $pending['name'],
            'expires_at' => $expiresAt->toIso8601String(),
            'expires_in' => $remaining,
        ];
    }

    private function authorizeDevice(Request $request): ?JsonResponse
    {
        $token = config('services.nfc.device_token');
        if (! is_string($token) || $token === '') {
            return response()->json([
                'event' => 'token_unconfigured',
                'message' => 'Token perangkat belum dikonfigurasi.',
                'line1' => 'TOKEN KOSONG',
                'line2' => 'Atur di .env',
            ], 503);
        }

        $providedToken = $request->bearerToken();
        if (! is_string($providedToken) || ! hash_equals($token, $providedToken)) {
            return response()->json([
                'event' => 'unauthorized',
                'message' => 'Token perangkat tidak valid.',
                'line1' => 'TOKEN SALAH',
                'line2' => 'Cek config.h',
            ], 401);
        }

        return null;
    }

    private function lcdText(string $text): string
    {
        $clean = trim((string) preg_replace('/[^\x20-\x7E]/', '', $text));

        return substr($clean, 0, 16);
    }

    private function classOrderSql(): string
    {
        $cases = collect(config('academic.class_options'))
            ->map(fn (string $className, int $index) => 'WHEN ? THEN '.($index + 1))
            ->implode(' ');

        return "CASE students.class_name {$cases} ELSE 999 END";
    }
}
