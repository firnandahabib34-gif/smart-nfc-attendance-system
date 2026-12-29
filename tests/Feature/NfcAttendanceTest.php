<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\Attendance;
use App\Models\Schedule;
use App\Models\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NfcAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private string $token = 'test-nfc-secret-token-2026';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.nfc.device_token' => $this->token,
            'services.nfc.enrollment_ttl_seconds' => 120,
        ]);

        AppSetting::setMany([
            'campus_name' => 'Politeknik Negeri Batam',
            'schedule_open_early_minutes' => 20,
            'schedule_late_minutes' => 15,
            'schedule_checkout_early_minutes' => 20,
            'schedule_checkout_grace_minutes' => 30,
            'schedule_cooldown_seconds' => 60,
        ]);
    }

    public function test_schedule_based_tables_and_columns_exist(): void
    {
        foreach (['users', 'students', 'schedules', 'attendances', 'nfc_logs', 'app_settings'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }

        $this->assertTrue(Schema::hasColumn('students', 'nfc_uid'));
        $this->assertTrue(Schema::hasColumn('attendances', 'schedule_id'));
        $this->assertTrue(Schema::hasColumn('attendances', 'room'));
        $this->assertTrue(Schema::hasColumn('attendances', 'device_id'));
        $this->assertTrue(Schema::hasColumn('nfc_logs', 'schedule_id'));
    }

    public function test_register_and_forgot_password_routes_are_disabled(): void
    {
        $this->get('/register')->assertStatus(404);
        $this->post('/register', [])->assertStatus(404);
        $this->get('/forgot-password')->assertStatus(404);
        $this->post('/forgot-password', [])->assertStatus(404);
        $this->get('/login')->assertOk()->assertDontSee('Lupa password?');
    }

    public function test_schedules_crud_and_toggle_work(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post(route('schedules.store'), [
                'course_code' => 'if314',
                'course_name' => 'Proyek Inovasi Agile',
                'type' => 'praktikum',
                'class_name' => 'Pagi IoT C',
                'day_of_week' => 1,
                'start_time' => '08:00',
                'end_time' => '10:00',
                'room' => 'GU 702',
                'device_id' => 'ESP32-NFC-01',
                'is_active' => '1',
            ])
            ->assertRedirect(route('schedules.index'));

        $schedule = Schedule::where('course_code', 'IF314')->firstOrFail();
        $this->assertSame('praktikum', $schedule->type);

        $this->actingAs($admin)
            ->patch(route('schedules.toggle', $schedule))
            ->assertRedirect(route('schedules.index'));
        $this->assertFalse($schedule->fresh()->is_active);

        $this->actingAs($admin)
            ->get(route('schedules.index'))
            ->assertOk()
            ->assertSee('IF314')
            ->assertSee('Proyek Inovasi Agile');
    }

    public function test_settings_update_schedule_parameters(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->put(route('settings.update'), [
                'campus_name' => 'Polibatam Test',
                'schedule_open_early_minutes' => 30,
                'schedule_late_minutes' => 10,
                'schedule_checkout_early_minutes' => 15,
                'schedule_checkout_grace_minutes' => 45,
                'schedule_cooldown_seconds' => 90,
            ])
            ->assertRedirect();

        $this->assertSame(30, AppSetting::getInt('schedule_open_early_minutes'));
        $this->assertSame(10, AppSetting::getInt('schedule_late_minutes'));
        $this->assertSame(90, AppSetting::getInt('schedule_cooldown_seconds'));
    }

    public function test_device_api_rejects_missing_and_invalid_tokens(): void
    {
        $this->postJson(route('device.nfc.scan'), ['nfc_uid' => 'A1B2C3D4'])
            ->assertStatus(401)
            ->assertJsonPath('event', 'unauthorized');

        config(['services.nfc.device_token' => '']);

        $this->withToken('anything')
            ->postJson(route('device.nfc.scan'), ['nfc_uid' => 'A1B2C3D4'])
            ->assertStatus(503)
            ->assertJsonPath('event', 'token_unconfigured');
    }

    public function test_no_button_enrollment_flow_still_works(): void
    {
        $admin = User::factory()->create();
        $student = Student::create([
            'student_number' => '2026010',
            'name' => 'Budi Santoso',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi IoT C',
            'email' => 'budi@example.test',
            'phone' => '08123456789',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post(route('nfc.enroll.start', $student));

        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => 'a1:b2:c3:d4',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertOk()
            ->assertJsonPath('event', 'nfc_enrolled')
            ->assertJsonPath('nfc_uid', 'A1B2C3D4')
            ->assertJsonPath('line1', 'KARTU TERDAFTAR');

        $this->assertDatabaseHas('students', [
            'id' => $student->id,
            'nfc_uid' => 'A1B2C3D4',
        ]);
    }

    public function test_tap_outside_schedule_returns_no_schedule(): void
    {
        Student::create([
            'student_number' => '2026020',
            'name' => 'Siti Aminah',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi IoT C',
            'email' => 'siti@example.test',
            'phone' => '08123456789',
            'nfc_uid' => '11223344',
            'nfc_registered_at' => now(),
            'is_active' => true,
        ]);

        Schedule::create([
            'course_code' => 'IF314',
            'course_name' => 'Proyek Inovasi Agile',
            'type' => 'praktikum',
            'class_name' => 'Pagi IoT C',
            'day_of_week' => 1, // Senin
            'start_time' => '08:00',
            'end_time' => '10:00',
            'room' => 'GU 702',
            'is_active' => true,
        ]);

        // Senin 15:00 WIB -> di luar jadwal
        $this->travelTo(CarbonImmutable::parse('2026-12-28 15:00:00', 'Asia/Jakarta'));

        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '11223344',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertStatus(409)
            ->assertJsonPath('event', 'no_schedule')
            ->assertJsonPath('line1', 'TIDAK ADA JADWAL')
            ->assertJsonPath('line2', 'Cek jam kuliah');
    }

    public function test_schedule_check_in_cooldown_early_checkout_check_out_and_duplicate(): void
    {
        $student = Student::create([
            'student_number' => '2026021',
            'name' => 'Firnanda Habibullah',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi IoT C',
            'email' => 'firnanda@example.test',
            'phone' => '08123456789',
            'nfc_uid' => 'AABBCCDD',
            'nfc_registered_at' => now(),
            'is_active' => true,
        ]);

        $schedule = Schedule::create([
            'course_code' => 'IF314',
            'course_name' => 'Proyek Inovasi Agile',
            'type' => 'praktikum',
            'class_name' => 'Pagi IoT C',
            'day_of_week' => 1, // Senin
            'start_time' => '08:00',
            'end_time' => '10:00',
            'room' => 'GU 702',
            'is_active' => true,
        ]);

        // 07:50 Senin (open_early = 20 mnt) -> CHECK-IN hadir
        $this->travelTo(CarbonImmutable::parse('2026-12-28 07:50:00', 'Asia/Jakarta'));
        $resIn = $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => 'aa:bb:cc:dd',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertOk()
            ->assertJsonPath('event', 'attendance_check_in')
            ->assertJsonPath('status', 'hadir')
            ->assertJsonPath('line1', 'IF314 CHECK-IN');

        $this->assertLessThanOrEqual(16, strlen($resIn->json('line1')));
        $this->assertLessThanOrEqual(16, strlen($resIn->json('line2')));

        // 07:50:20 -> Cooldown (429)
        $this->travelTo(CarbonImmutable::parse('2026-12-28 07:50:20', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), ['nfc_uid' => 'AABBCCDD', 'device_id' => 'ESP32-NFC-01'])
            ->assertStatus(429)
            ->assertJsonPath('event', 'cooldown');

        // 08:30 -> Belum waktu check-out (mulai 09:40)
        $this->travelTo(CarbonImmutable::parse('2026-12-28 08:30:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), ['nfc_uid' => 'AABBCCDD', 'device_id' => 'ESP32-NFC-01'])
            ->assertStatus(409)
            ->assertJsonPath('event', 'too_early_checkout');

        // 09:45 -> CHECK-OUT berhasil
        $this->travelTo(CarbonImmutable::parse('2026-12-28 09:45:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), ['nfc_uid' => 'AABBCCDD', 'device_id' => 'ESP32-NFC-01'])
            ->assertOk()
            ->assertJsonPath('event', 'attendance_check_out')
            ->assertJsonPath('line1', 'IF314 CHECK-OUT');

        // 09:50 -> Sudah absen (409)
        $this->travelTo(CarbonImmutable::parse('2026-12-28 09:50:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), ['nfc_uid' => 'AABBCCDD', 'device_id' => 'ESP32-NFC-01'])
            ->assertStatus(409)
            ->assertJsonPath('event', 'already_completed');

        $this->assertDatabaseHas('attendances', [
            'student_id' => $student->id,
            'schedule_id' => $schedule->id,
            'status' => 'hadir',
            'source' => 'nfc',
            'room' => 'GU 702',
            'device_id' => 'ESP32-NFC-01',
        ]);
    }

    public function test_late_check_in_marks_terlambat(): void
    {
        Student::create([
            'student_number' => '2026030',
            'name' => 'Andi Pratama',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi AI D',
            'email' => 'andi@example.test',
            'phone' => '08123456789',
            'nfc_uid' => '55667788',
            'nfc_registered_at' => now(),
            'is_active' => true,
        ]);

        Schedule::create([
            'course_code' => 'IF320',
            'course_name' => 'Kecerdasan Buatan',
            'type' => 'teori',
            'class_name' => 'Pagi AI D',
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'room' => 'GU 503',
            'is_active' => true,
        ]);

        // 08:25 (> 08:00 + 15 mnt) -> terlambat
        $this->travelTo(CarbonImmutable::parse('2026-12-28 08:25:00', 'Asia/Jakarta'));
        $res = $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), ['nfc_uid' => '55667788', 'device_id' => 'ESP32-NFC-01'])
            ->assertOk()
            ->assertJsonPath('event', 'attendance_check_in')
            ->assertJsonPath('status', 'terlambat')
            ->assertJsonPath('line1', 'TERLAMBAT IF320');

        $this->assertLessThanOrEqual(16, strlen($res->json('line1')));
    }

    public function test_unregistered_card_returns_404_with_admin_hint(): void
    {
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '99:88:77:66',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertStatus(404)
            ->assertJsonPath('event', 'unregistered')
            ->assertJsonPath('line1', 'TIDAK TERDAFTAR')
            ->assertJsonPath('line2', 'Cek admin');
    }

    public function test_attendance_report_filters_and_exports_csv_and_pdf(): void
    {
        $admin = User::factory()->create();
        $student = Student::create([
            'student_number' => '2026040',
            'name' => 'Dewi Lestari',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi IoT C',
            'email' => 'dewi@example.test',
            'phone' => '08123456789',
            'is_active' => true,
        ]);
        $schedule = Schedule::create([
            'course_code' => 'IF314',
            'course_name' => 'Proyek Inovasi Agile',
            'type' => 'praktikum',
            'class_name' => 'Pagi IoT C',
            'day_of_week' => 1,
            'start_time' => '08:00',
            'end_time' => '10:00',
            'room' => 'GU 702',
            'is_active' => true,
        ]);
        Attendance::create([
            'student_id' => $student->id,
            'schedule_id' => $schedule->id,
            'attendance_date' => '2026-12-28',
            'status' => 'hadir',
            'check_in' => '07:55:00',
            'check_out' => '09:50:00',
            'source' => 'nfc',
            'room' => 'GU 702',
        ]);

        $this->actingAs($admin)
            ->get(route('attendance.index', [
                'mode' => 'monthly',
                'month' => '2026-12',
                'class_name' => 'Pagi IoT C',
                'schedule_id' => $schedule->id,
                'status' => 'hadir',
            ]))
            ->assertOk()
            ->assertSee('IF314')
            ->assertSee('Dewi Lestari')
            ->assertSee('Praktikum');

        $csv = $this->actingAs($admin)
            ->get(route('attendance.export', ['mode' => 'monthly', 'month' => '2026-12']))
            ->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('content-type'));

        $pdf = $this->actingAs($admin)
            ->get(route('attendance.export.pdf', ['mode' => 'monthly', 'month' => '2026-12']))
            ->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
    }
}
