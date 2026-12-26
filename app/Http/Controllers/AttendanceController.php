<?php

namespace App\Http\Controllers;

use App\Models\Attendance;
use App\Models\NfcLog;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
        'attendance_scan' => 'Kartu tak dikenal',
        'attendance_check_in' => 'Absen masuk',
        'attendance_check_out' => 'Absen pulang',
        'attendance_cooldown' => 'Double-tap diabaikan',
        'attendance_duplicate' => 'Sudah lengkap',
    ];

    private const RESULT_LABELS = [
        'success' => 'Berhasil',
        'failed' => 'Gagal',
        'ignored' => 'Diabaikan',
    ];

    public function nfcIndex(): View
    {
        $pendingEnrollment = $this->activePendingEnrollment();

        return view('nfc.index', [
            'recentLogs' => NfcLog::with('student')->latest()->limit(15)->get(),
            'pendingStudents' => Student::where('is_active', true)
                ->whereNull('nfc_uid')
                ->orderBy('name')
                ->get(),
            'registeredStudents' => Student::where('is_active', true)
                ->whereNotNull('nfc_uid')
                ->orderByDesc('nfc_registered_at')
                ->get(),
            'pendingEnrollment' => $pendingEnrollment,
            'classes' => config('academic.class_options'),
            'deviceApiConfigured' => filled(config('services.nfc.device_token')),
            'scanCooldownSeconds' => max(0, (int) config('services.nfc.scan_cooldown_seconds', 60)),
            'enrollmentTtlSeconds' => max(15, (int) config('services.nfc.enrollment_ttl_seconds', 120)),
            'eventLabels' => self::EVENT_LABELS,
            'resultLabels' => self::RESULT_LABELS,
        ]);
    }

    public function nfcStatus(): JsonResponse
    {
        $logs = NfcLog::with('student')
            ->latest()
            ->limit(15)
            ->get()
            ->map(fn (NfcLog $log) => [
                'id' => $log->id,
                'time' => $log->created_at?->format('d M Y H:i:s'),
                'student_name' => $log->student?->name ?? 'Tidak dikenal',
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
        $filters = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'month_number' => ['nullable', 'integer', 'between:1,12'],
            'day' => ['nullable', 'integer', 'between:1,31'],
            'class_name' => ['nullable', Rule::in(config('academic.class_options'))],
            'status' => ['nullable', 'in:present,late,absent,excused'],
        ]);
        $legacyMonth = isset($filters['month'])
            ? CarbonImmutable::createFromFormat('!Y-m', $filters['month'])
            : null;
        $year = (int) ($filters['year'] ?? $legacyMonth?->year ?? now()->year);
        $monthNumber = (int) ($filters['month_number'] ?? $legacyMonth?->month ?? now()->month);
        $hasPeriodFilter = isset($filters['year']) || isset($filters['month_number']) || $legacyMonth !== null;
        $day = isset($filters['day']) ? (int) $filters['day'] : ($hasPeriodFilter ? null : now()->day);

        if ($day !== null && ! checkdate($monthNumber, $day, $year)) {
            throw ValidationException::withMessages([
                'day' => 'Tanggal tidak valid untuk bulan dan tahun yang dipilih.',
            ]);
        }

        $periodStart = CarbonImmutable::createFromDate($year, $monthNumber, 1);
        $historyDays = DB::table('attendances')
            ->select('attendance_date')
            ->whereBetween('attendance_date', [$periodStart->startOfMonth(), $periodStart->endOfMonth()])
            ->when($day !== null, fn ($query) => $query->whereDay('attendance_date', $day))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['class_name']), fn ($query) => $query->whereExists(
                fn ($query) => $query->selectRaw('1')
                    ->from('students')
                    ->whereColumn('students.id', 'attendances.student_id')
                    ->where('students.class_name', $filters['class_name']),
            ))
            ->distinct()
            ->orderByDesc('attendance_date')
            ->paginate(1, ['attendance_date'], 'history_page')
            ->withQueryString();
        $dates = $historyDays->getCollection()->pluck('attendance_date');
        $attendances = Attendance::with('student')
            ->whereIn('attendance_date', $dates)
            ->where(function ($query) use ($filters): void {
                $query
                    ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
                    ->when(isset($filters['class_name']), fn ($query) => $query->whereHas(
                        'student',
                        fn ($query) => $query->where('class_name', $filters['class_name']),
                    ));
            })
            ->join('students', 'attendances.student_id', '=', 'students.id')
            ->orderByRaw($this->classOrderSql(), config('academic.class_options'))
            ->orderBy('students.name')
            ->select('attendances.*')
            ->get();

        return view('attendance.index', [
            'attendances' => $attendances,
            'historyDays' => $historyDays,
            'historyDate' => $dates->first(),
            'year' => $year,
            'monthNumber' => $monthNumber,
            'day' => $day,
            'classes' => config('academic.class_options'),
            'years' => $this->availableYears(),
            'daysInMonth' => $periodStart->daysInMonth,
            'periodLabel' => $periodStart->translatedFormat('F Y'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'day' => ['nullable', 'integer', 'between:1,31'],
            'class_name' => ['nullable', Rule::in(config('academic.class_options'))],
            'status' => ['nullable', 'in:present,late,absent,excused'],
        ]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $validated['month'].'-01');
        if (isset($validated['day']) && ! checkdate($start->month, (int) $validated['day'], $start->year)) {
            throw ValidationException::withMessages([
                'day' => 'Tanggal tidak valid untuk bulan dan tahun yang dipilih.',
            ]);
        }

        $rows = Attendance::with('student')
            ->whereBetween('attendance_date', [$start->startOfMonth(), $start->endOfMonth()])
            ->when(isset($validated['day']), fn ($query) => $query->whereDay('attendance_date', $validated['day']))
            ->when(isset($validated['status']), fn ($query) => $query->where('status', $validated['status']))
            ->when(isset($validated['class_name']), fn ($query) => $query->whereHas(
                'student',
                fn ($query) => $query->where('class_name', $validated['class_name']),
            ))
            ->join('students', 'attendances.student_id', '=', 'students.id')
            ->orderByRaw($this->classOrderSql(), config('academic.class_options'))
            ->orderBy('attendance_date')
            ->orderBy('student_id')
            ->select('attendances.*')
            ->get();

        return response()->streamDownload(function () use ($rows) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['NIM', 'Nama', 'Program Studi', 'Kelas', 'Tanggal', 'Status', 'Jam Masuk', 'Jam Keluar', 'Sumber']);

            foreach ($rows as $row) {
                fputcsv($file, [
                    $row->student->student_number,
                    $row->student->name,
                    $row->student->program,
                    $row->student->class_name,
                    $row->attendance_date->format('Y-m-d'),
                    $row->status,
                    $row->check_in,
                    $row->check_out,
                    $row->source,
                ]);
            }

            fclose($file);
        }, 'laporan-absensi-'.$validated['month'].'.csv');
    }

    // ==============================================================
    // API PERANGKAT IOT (ESP32 + MFRC522)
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

        // Jika admin mengaktifkan mode daftar kartu dari halaman web (tanpa tombol fisik),
        // tap kartu berikutnya langsung menautkan UID ke mahasiswa yang menunggu.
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
                'line2' => $this->lcdText($nfcUid),
            ], 404);
        }

        $now = now();
        $attendance = Attendance::firstOrNew([
            'student_id' => $student->id,
            'attendance_date' => $now->toDateString(),
        ]);

        // Tap pertama hari ini (atau menimpa baris alpha hasil generate sebelum hadir)
        if (! $attendance->check_in) {
            $startTime = User::query()->whereNotNull('attendance_start')->value('attendance_start') ?: '07:30';
            $status = $now->format('H:i') > $startTime ? 'late' : 'present';
            $attendance->check_in = $now->format('H:i:s');
            $attendance->status = $status;
            $attendance->source = 'nfc';
            $attendance->save();

            $message = $status === 'late' ? 'Absen masuk berhasil (terlambat)' : 'Absen masuk berhasil';
            NfcLog::create([
                'student_id' => $student->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'attendance_check_in',
                'result' => 'success',
                'device_id' => $deviceId,
                'message' => $message,
            ]);

            return response()->json([
                'event' => 'attendance_check_in',
                'status' => $status,
                'student_number' => $student->student_number,
                'name' => $student->name,
                'time' => $now->format('H:i'),
                'message' => $message,
                'line1' => ($status === 'late' ? 'TERLAMBAT ' : 'HADIR ').$now->format('H:i'),
                'line2' => $this->lcdText($student->name),
            ], 200);
        }

        // Sudah check-in dan check-out pada hari yang sama
        if ($attendance->check_out) {
            NfcLog::create([
                'student_id' => $student->id,
                'nfc_uid' => $nfcUid,
                'event_type' => 'attendance_duplicate',
                'result' => 'ignored',
                'device_id' => $deviceId,
                'message' => 'Mahasiswa sudah check-in dan check-out hari ini.',
            ]);

            return response()->json([
                'event' => 'already_completed',
                'student_number' => $student->student_number,
                'name' => $student->name,
                'message' => 'Anda sudah check-in dan check-out hari ini.',
                'line1' => 'SUDAH ABSEN',
                'line2' => $this->lcdText($student->name),
            ], 409);
        }

        // Anti double-tap cooldown sebelum mengizinkan check-out
        $cooldownSeconds = max(0, (int) config('services.nfc.scan_cooldown_seconds', 60));
        if ($cooldownSeconds > 0) {
            $checkInAt = CarbonImmutable::parse($now->toDateString().' '.$attendance->check_in, config('app.timezone'));
            $elapsed = $checkInAt->diffInSeconds(CarbonImmutable::instance($now), false);

            if ($elapsed >= 0 && $elapsed < $cooldownSeconds) {
                $remaining = max(1, (int) ceil($cooldownSeconds - $elapsed));
                NfcLog::create([
                    'student_id' => $student->id,
                    'nfc_uid' => $nfcUid,
                    'event_type' => 'attendance_cooldown',
                    'result' => 'ignored',
                    'device_id' => $deviceId,
                    'message' => "Double-tap diabaikan. Tunggu {$remaining} detik.",
                ]);

                return response()->json([
                    'event' => 'cooldown',
                    'student_number' => $student->student_number,
                    'name' => $student->name,
                    'retry_after' => $remaining,
                    'message' => "Baru saja check-in, tunggu {$remaining} detik sebelum check-out.",
                    'line1' => 'TUNGGU SEBENTAR',
                    'line2' => "Sisa {$remaining} detik",
                ], 429);
            }
        }

        // Tap kedua setelah cooldown -> Check-out otomatis
        $attendance->check_out = $now->format('H:i:s');
        $attendance->source = 'nfc';
        $attendance->save();

        NfcLog::create([
            'student_id' => $student->id,
            'nfc_uid' => $nfcUid,
            'event_type' => 'attendance_check_out',
            'result' => 'success',
            'device_id' => $deviceId,
            'message' => 'Absen pulang berhasil.',
        ]);

        return response()->json([
            'event' => 'attendance_check_out',
            'status' => $attendance->status,
            'student_number' => $student->student_number,
            'name' => $student->name,
            'time' => $now->format('H:i'),
            'message' => 'Absen pulang berhasil.',
            'line1' => 'PULANG '.$now->format('H:i'),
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

    private function availableYears(): array
    {
        $oldestDate = Attendance::min('attendance_date');
        $newestDate = Attendance::max('attendance_date');
        $oldestYear = $oldestDate ? CarbonImmutable::parse($oldestDate)->year : now()->year;
        $newestYear = $newestDate ? CarbonImmutable::parse($newestDate)->year : now()->year;

        return range(max(now()->year, $newestYear), min(now()->year, $oldestYear));
    }

    private function classOrderSql(): string
    {
        $cases = collect(config('academic.class_options'))
            ->map(fn (string $className, int $index) => 'WHEN ? THEN '.($index + 1))
            ->implode(' ');

        return "CASE students.class_name {$cases} ELSE 999 END";
    }
}
