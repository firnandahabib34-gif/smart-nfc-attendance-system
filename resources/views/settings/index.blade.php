@extends('layouts.admin')

@section('title', 'Pengaturan')

@section('content')
    <div class="page-heading">
        <div>
            <h1>Pengaturan</h1>
            <p>Parameter jendela waktu jadwal kuliah offline dan perilaku reader NFC.</p>
        </div>
    </div>

    <div class="notice">
        <strong>Catatan:</strong> Absensi mengikuti jadwal mata kuliah offline yang diatur pada menu <a href="{{ route('schedules.index') }}" style="text-decoration:underline;font-weight:700">Jadwal Kuliah</a>. Kelas online tidak diproses melalui tap kartu NFC.
    </div>

    <div class="settings-grid">
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-title">Parameter Jadwal &amp; NFC</div>
                    <div class="panel-subtitle">Berlaku untuk seluruh kelas dan jadwal aktif</div>
                </div>
            </div>
            <form method="POST" action="{{ route('settings.update') }}" class="form-stack">
                @csrf
                @method('PUT')
                <div>
                    <label class="field-label" for="campus_name">Nama institusi</label>
                    <input class="field" id="campus_name" name="campus_name" value="{{ old('campus_name', $settings['campus_name']) }}" required>
                    @error('campus_name')<small class="field-error">{{ $message }}</small>@enderror
                </div>
                <div class="form-grid">
                    <div>
                        <label class="field-label" for="schedule_open_early_minutes">Buka check-in lebih awal (menit)</label>
                        <input class="field" id="schedule_open_early_minutes" type="number" min="0" max="120" name="schedule_open_early_minutes" value="{{ old('schedule_open_early_minutes', $settings['schedule_open_early_minutes']) }}" required>
                        <small class="device-note" style="display:block;margin-top:4px">Sebelum jam mulai kuliah (default 20 menit).</small>
                        @error('schedule_open_early_minutes')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="schedule_late_minutes">Batas toleransi terlambat (menit)</label>
                        <input class="field" id="schedule_late_minutes" type="number" min="0" max="120" name="schedule_late_minutes" value="{{ old('schedule_late_minutes', $settings['schedule_late_minutes']) }}" required>
                        <small class="device-note" style="display:block;margin-top:4px">Lewat batas ini dicatat <strong>Terlambat</strong> (default 15 menit).</small>
                        @error('schedule_late_minutes')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="schedule_checkout_early_minutes">Buka check-out sebelum selesai (menit)</label>
                        <input class="field" id="schedule_checkout_early_minutes" type="number" min="0" max="120" name="schedule_checkout_early_minutes" value="{{ old('schedule_checkout_early_minutes', $settings['schedule_checkout_early_minutes']) }}" required>
                        <small class="device-note" style="display:block;margin-top:4px">Sebelum jam selesai kuliah (default 20 menit).</small>
                        @error('schedule_checkout_early_minutes')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div>
                        <label class="field-label" for="schedule_checkout_grace_minutes">Batas akhir check-out setelah selesai (menit)</label>
                        <input class="field" id="schedule_checkout_grace_minutes" type="number" min="0" max="180" name="schedule_checkout_grace_minutes" value="{{ old('schedule_checkout_grace_minutes', $settings['schedule_checkout_grace_minutes']) }}" required>
                        <small class="device-note" style="display:block;margin-top:4px">Sesudah jam selesai kuliah (default 30 menit).</small>
                        @error('schedule_checkout_grace_minutes')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                    <div class="form-field full">
                        <label class="field-label" for="schedule_cooldown_seconds">Jeda anti double-tap (detik)</label>
                        <input class="field" id="schedule_cooldown_seconds" type="number" min="0" max="600" name="schedule_cooldown_seconds" value="{{ old('schedule_cooldown_seconds', $settings['schedule_cooldown_seconds']) }}" required>
                        <small class="device-note" style="display:block;margin-top:4px">Mencegah kartu yang nempel lama langsung melakukan check-out (default 60 detik).</small>
                        @error('schedule_cooldown_seconds')<small class="field-error">{{ $message }}</small>@enderror
                    </div>
                </div>
                <div class="form-actions">
                    <button class="button button-primary" type="submit">Simpan pengaturan</button>
                </div>
            </form>
        </section>

        <section class="panel">
            <div class="panel-heading"><div><div class="panel-title">Akun admin</div><div class="panel-subtitle">Sesi yang sedang digunakan</div></div></div>
            <div class="settings-list">
                <div class="settings-row"><span class="settings-key">Nama</span><span class="settings-value">{{ auth()->user()->name }}</span></div>
                <div class="settings-row"><span class="settings-key">Email</span><span class="settings-value">{{ auth()->user()->email }}</span></div>
                <div class="settings-row"><span class="settings-key">Hak akses</span><span class="settings-value">Administrator</span></div>
                <div class="settings-row"><span class="settings-key">Mode sistem</span><span class="settings-value">Closed (khusus admin)</span></div>
            </div>
            <a class="button button-light" href="{{ route('profile.edit') }}" style="margin-top:15px">Kelola profil</a>
        </section>
    </div>
@endsection
