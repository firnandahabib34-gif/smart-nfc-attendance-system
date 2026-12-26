<?php

namespace Tests\Feature;

use App\Models\Attendance;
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
            'services.nfc.scan_cooldown_seconds' => 60,
            'services.nfc.enrollment_ttl_seconds' => 120,
        ]);
    }

    public function test_nfc_application_tables_and_columns_exist(): void
    {
        foreach (['users', 'students', 'attendances', 'nfc_logs'] as $table) {
            $this->assertTrue(Schema::hasTable($table));
        }

        $this->assertFalse(Schema::hasTable('fingerprint_logs'));
        $this->assertFalse(Schema::hasTable('app_settings'));
        $this->assertTrue(Schema::hasColumn('students', 'nfc_uid'));
        $this->assertTrue(Schema::hasColumn('students', 'nfc_registered_at'));
        $this->assertTrue(Schema::hasColumn('students', 'department'));
        $this->assertTrue(Schema::hasColumn('users', 'attendance_start'));
        $this->assertTrue(Schema::hasColumn('users', 'attendance_end'));
    }

    public function test_nfc_page_displays_student_modal_and_endpoints(): void
    {
        $student = Student::create([
            'student_number' => '2026008',
            'name' => 'Mahasiswa Modal',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi Web A',
            'email' => 'modal@example.test',
            'phone' => '08123456789',
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('nfc.index'))
            ->assertOk()
            ->assertSee('NFC &amp; perangkat', false)
            ->assertSee('/api/device/nfc/scan')
            ->assertSee('/api/device/nfc/enroll')
            ->assertSee('/api/device/nfc/status')
            ->assertSee($student->name)
            ->assertSee('Daftar kartu');
    }

    public function test_student_created_from_nfc_modal_redirects_back_to_nfc_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->post(route('students.store'), [
                'origin' => 'nfc',
                'student_number' => '2026009',
                'name' => 'Mahasiswa Baru',
                'department' => 'Teknik Informatika',
                'program' => 'Informatika',
                'class_name' => 'Pagi IoT C',
                'email' => 'baru@example.test',
                'phone' => '08123456789',
                'is_active' => '1',
            ])
            ->assertRedirect(route('nfc.index'));

        $this->assertDatabaseHas('students', [
            'student_number' => '2026009',
            'nfc_uid' => null,
        ]);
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

    public function test_device_api_always_returns_json_on_invalid_payload(): void
    {
        $this->withToken($this->token)
            ->post(route('device.nfc.scan'), ['nfc_uid' => ''])
            ->assertStatus(422)
            ->assertJsonPath('event', 'invalid_payload');
    }

    public function test_no_button_enrollment_flow_from_web_to_card_tap(): void
    {
        $admin = User::factory()->create();
        $student = Student::create([
            'student_number' => '2026010',
            'name' => 'Budi Santoso',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi Web A',
            'email' => 'budi@example.test',
            'phone' => '08123456789',
            'is_active' => true,
        ]);

        // Admin klik "Daftar kartu" di halaman web
        $this->actingAs($admin)
            ->post(route('nfc.enroll.start', $student))
            ->assertRedirect(route('nfc.index'));

        // ESP32 mengecek status dan melihat mode daftar aktif
        $this->withToken($this->token)
            ->getJson(route('device.nfc.status'))
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('pending_enrollment.student_number', '2026010');

        // ESP32 menempelkan kartu dengan pemisah colon & huruf kecil -> dinormalisasi!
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

        // Mode daftar otomatis berakhir setelah kartu berhasil ditautkan
        $this->withToken($this->token)
            ->getJson(route('device.nfc.status'))
            ->assertOk()
            ->assertJsonPath('pending_enrollment', null);
    }

    public function test_enrollment_rejects_card_already_assigned_to_another_student(): void
    {
        $owner = Student::create([
            'student_number' => '2026011',
            'name' => 'Pemilik Kartu',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi Web A',
            'email' => 'owner@example.test',
            'phone' => '08123456789',
            'nfc_uid' => 'DEADBEEF',
            'nfc_registered_at' => now(),
            'is_active' => true,
        ]);

        Student::create([
            'student_number' => '2026012',
            'name' => 'Mahasiswa Kedua',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi Web A',
            'email' => 'kedua@example.test',
            'phone' => '08123456789',
            'is_active' => true,
        ]);

        $this->withToken($this->token)
            ->postJson(route('device.nfc.enroll'), [
                'student_number' => '2026012',
                'nfc_uid' => 'de:ad:be:ef',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertStatus(409)
            ->assertJsonPath('event', 'card_already_used')
            ->assertJsonPath('line1', 'KARTU DIPAKAI');

        $this->assertDatabaseHas('students', ['id' => $owner->id, 'nfc_uid' => 'DEADBEEF']);
    }

    public function test_auto_check_in_cooldown_check_out_and_duplicate_flow(): void
    {
        User::factory()->create(['attendance_start' => '07:30']);
        $student = Student::create([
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

        // Pre-existing generated absent record must be overwritten on check-in
        Attendance::create([
            'student_id' => $student->id,
            'attendance_date' => '2026-10-20',
            'status' => 'absent',
            'source' => 'generated',
        ]);

        // Tap 1 (07:15) -> Hadir tepat waktu
        $this->travelTo(CarbonImmutable::parse('2026-10-20 07:15:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '11 22 33 44',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertOk()
            ->assertJsonPath('event', 'attendance_check_in')
            ->assertJsonPath('status', 'present')
            ->assertJsonPath('line1', 'HADIR 07:15');

        // Tap ulang 15 detik kemudian -> ditolak cooldown (HTTP 429)
        $this->travelTo(CarbonImmutable::parse('2026-10-20 07:15:15', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '11223344',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertStatus(429)
            ->assertJsonPath('event', 'cooldown');

        // Tap 2 (15:30) -> Check-out otomatis
        $this->travelTo(CarbonImmutable::parse('2026-10-20 15:30:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '11223344',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertOk()
            ->assertJsonPath('event', 'attendance_check_out')
            ->assertJsonPath('line1', 'PULANG 15:30');

        // Tap 3 (15:40) -> Sudah lengkap (HTTP 409)
        $this->travelTo(CarbonImmutable::parse('2026-10-20 15:40:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '11223344',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertStatus(409)
            ->assertJsonPath('event', 'already_completed');

        $this->assertDatabaseHas('attendances', [
            'student_id' => $student->id,
            'status' => 'present',
            'source' => 'nfc',
            'check_in' => '07:15:00',
            'check_out' => '15:30:00',
        ]);
    }

    public function test_unregistered_card_returns_404_and_is_logged(): void
    {
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => '99:88:77:66',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertStatus(404)
            ->assertJsonPath('event', 'unregistered')
            ->assertJsonPath('nfc_uid', '99887766')
            ->assertJsonPath('line1', 'TIDAK TERDAFTAR');

        $this->assertDatabaseHas('nfc_logs', [
            'nfc_uid' => '99887766',
            'event_type' => 'attendance_scan',
            'result' => 'failed',
        ]);
    }

    public function test_late_check_in_and_card_detach(): void
    {
        $admin = User::factory()->create(['attendance_start' => '07:30']);
        $student = Student::create([
            'student_number' => '2026030',
            'name' => 'Andi Pratama',
            'department' => 'Teknik Informatika',
            'program' => 'Informatika',
            'class_name' => 'Pagi AI D',
            'email' => 'andi@example.test',
            'phone' => '08123456789',
            'nfc_uid' => 'AABBCCDD',
            'nfc_registered_at' => now(),
            'is_active' => true,
        ]);

        $this->travelTo(CarbonImmutable::parse('2026-10-21 08:05:00', 'Asia/Jakarta'));
        $this->withToken($this->token)
            ->postJson(route('device.nfc.scan'), [
                'nfc_uid' => 'aabbccdd',
                'device_id' => 'ESP32-NFC-01',
            ])
            ->assertOk()
            ->assertJsonPath('status', 'late')
            ->assertJsonPath('line1', 'TERLAMBAT 08:05');

        $this->actingAs($admin)
            ->delete(route('nfc.card.detach', $student))
            ->assertRedirect(route('nfc.index'));

        $this->assertDatabaseHas('students', ['id' => $student->id, 'nfc_uid' => null]);
        $this->assertDatabaseHas('nfc_logs', [
            'student_id' => $student->id,
            'nfc_uid' => 'AABBCCDD',
            'event_type' => 'detached',
        ]);
    }
}
