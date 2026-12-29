@extends('layouts.admin')

@section('title', 'NFC & perangkat')

@section('content')
    <div class="page-heading">
        <div>
            <h1>NFC &amp; perangkat</h1>
            <p>Kelola mahasiswa, pendaftaran kartu MFRC522 tanpa tombol fisik, dan log scan ESP32 secara langsung.</p>
        </div>
        <button class="button button-primary" type="button" data-open-student-modal>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14m-7-7h14"/></svg>
            Tambah mahasiswa
        </button>
    </div>

    <div id="enrollment-banner-container">
        @if ($pendingEnrollment)
            <section class="panel enroll-banner" data-expires-at="{{ $pendingEnrollment['expires_at'] }}">
                <div class="enroll-banner-body">
                    <span class="enroll-pulse" aria-hidden="true"></span>
                    <div>
                        <div class="panel-title">Mode pendaftaran aktif — tempelkan kartu NFC sekarang</div>
                        <div class="panel-subtitle">
                            Menunggu kartu untuk <strong>{{ $pendingEnrollment['name'] }}</strong> ({{ $pendingEnrollment['student_number'] }}) · Sisa waktu <strong data-countdown>{{ $pendingEnrollment['expires_in'] }}</strong> detik
                        </div>
                    </div>
                </div>
                <form method="POST" action="{{ route('nfc.enroll.cancel') }}">
                    @csrf
                    <button class="button button-light" type="submit">Batalkan</button>
                </form>
            </section>
        @endif
    </div>

    <section class="panel device-panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title">Integrasi perangkat ESP32 + MFRC522</div>
                <div class="panel-subtitle">Absensi otomatis mengikuti jadwal kuliah offline aktif · anti double-tap {{ $scanCooldownSeconds }} dtk · tanpa tombol fisik.</div>
            </div>
            <span class="badge {{ $deviceApiConfigured ? 'badge-present' : 'badge-inactive' }}">{{ $deviceApiConfigured ? 'Token perangkat siap' : 'Atur token perangkat' }}</span>
        </div>
        <div class="device-endpoints device-endpoints-3">
            <div><span class="field-label">POST · Scan / Daftar otomatis</span><code>{{ url('/api/device/nfc/scan') }}</code></div>
            <div><span class="field-label">POST · Registrasi langsung (NIM)</span><code>{{ url('/api/device/nfc/enroll') }}</code></div>
            <div><span class="field-label">GET · Status &amp; ping perangkat</span><code>{{ url('/api/device/nfc/status') }}</code></div>
        </div>
        <p class="device-note">Untuk mendaftarkan kartu mahasiswa: klik tombol <strong>Daftar kartu</strong> di bawah, lalu tempelkan kartu NFC/RFID pada reader MFRC522 (berlaku {{ $enrollmentTtlSeconds }} detik). Server otomatis menyimpan UID dalam format HEX huruf besar tanpa pemisah.</p>
    </section>

    <div class="nfc-split-grid">
        <section class="panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-title">Menunggu kartu NFC</div>
                    <div class="panel-subtitle"><span id="waiting-count">{{ $pendingStudents->count() }}</span> mahasiswa aktif belum punya kartu</div>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Mahasiswa</th><th>Kelas</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @forelse ($pendingStudents as $student)
                            <tr>
                                <td>
                                    <div class="person-name">{{ $student->name }}</div>
                                    <span class="person-id">{{ $student->student_number }}</span>
                                </td>
                                <td>{{ $student->class_name }}</td>
                                <td>
                                    <form method="POST" action="{{ route('nfc.enroll.start', $student) }}">
                                        @csrf
                                        <button class="button button-primary button-sm" type="submit">Daftar kartu</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><div class="empty-state">Semua mahasiswa aktif sudah memiliki kartu NFC.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-title">Kartu terdaftar</div>
                    <div class="panel-subtitle"><span id="registered-count">{{ $registeredStudents->count() }}</span> mahasiswa siap tap absen</div>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr><th>Mahasiswa</th><th>UID Kartu</th><th>Aksi</th></tr></thead>
                    <tbody>
                        @forelse ($registeredStudents as $student)
                            <tr>
                                <td>
                                    <div class="person-name">{{ $student->name }}</div>
                                    <span class="person-id">{{ $student->student_number }}</span>
                                </td>
                                <td><code class="uid-pill">{{ $student->nfc_uid }}</code></td>
                                <td>
                                    <div class="table-actions">
                                        <form method="POST" action="{{ route('nfc.enroll.start', $student) }}">
                                            @csrf
                                            <button class="button button-light button-sm" type="submit">Ganti</button>
                                        </form>
                                        <form method="POST" action="{{ route('nfc.card.detach', $student) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button class="button button-danger button-sm" type="submit">Lepas</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><div class="empty-state">Belum ada kartu NFC yang terdaftar.</div></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <section class="panel" style="margin-top:16px">
        <div class="panel-heading">
            <div>
                <div class="panel-title">Riwayat perangkat</div>
                <div class="panel-subtitle"><span id="log-count">{{ $recentLogs->count() }}</span> aktivitas terbaru · diperbarui otomatis tiap 5 detik</div>
            </div>
        </div>
        <div class="table-wrap"><table class="data-table">
            <thead><tr><th>Waktu</th><th>Mahasiswa</th><th>MK</th><th>UID NFC</th><th>Aktivitas</th><th>Perangkat</th><th>Hasil</th></tr></thead>
            <tbody id="nfc-logs-body">
                @forelse ($recentLogs as $log)
                    <tr>
                        <td>{{ $log->created_at->format('d M Y H:i:s') }}</td>
                        <td>{{ $log->student?->name ?? 'Tidak dikenal' }}</td>
                        <td>{{ $log->schedule?->course_code ?? '—' }}</td>
                        <td>@if ($log->nfc_uid)<code class="uid-pill">{{ $log->nfc_uid }}</code>@else — @endif</td>
                        <td>{{ $eventLabels[$log->event_type] ?? $log->event_type }}</td>
                        <td>{{ $log->device_id ?: '—' }}</td>
                        <td><span class="badge {{ $log->result === 'success' ? 'badge-present' : ($log->result === 'failed' ? 'badge-absent' : 'badge-inactive') }}">{{ $resultLabels[$log->result] ?? $log->result }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty-state">Belum ada aktivitas dari perangkat NFC.</div></td></tr>
                @endforelse
            </tbody>
        </table></div>
    </section>

    <dialog id="student-create-modal" class="modal-dialog" aria-labelledby="student-create-title" @if ($errors->any() && old('origin') === 'nfc') open @endif>
        <div class="modal-panel">
            <div class="panel-heading">
                <div><div class="panel-title" id="student-create-title">Tambah mahasiswa</div><div class="panel-subtitle">Setelah tersimpan, klik tombol Daftar kartu untuk menautkan kartu NFC.</div></div>
                <button class="modal-close" type="button" data-close-modal aria-label="Tutup">×</button>
            </div>
            <form method="POST" action="{{ route('students.store') }}" class="form-stack">
                @csrf
                <input type="hidden" name="origin" value="nfc">
                <input type="hidden" name="department" value="Teknik Informatika">
                <input type="hidden" name="program" value="Informatika">
                <input type="hidden" name="is_active" value="1">
                <div class="form-grid">
                    <div class="form-field"><label class="field-label" for="new_student_number">NIM</label><input class="field" id="new_student_number" name="student_number" value="{{ old('student_number') }}" required>@error('student_number')<small class="field-error">{{ $message }}</small>@enderror</div>
                    <div class="form-field"><label class="field-label" for="new_student_name">Nama lengkap</label><input class="field" id="new_student_name" name="name" value="{{ old('name') }}" required>@error('name')<small class="field-error">{{ $message }}</small>@enderror</div>
                    <div class="form-field"><label class="field-label" for="new_student_department">Jurusan</label><input class="field" id="new_student_department" value="Teknik Informatika" disabled></div>
                    <div class="form-field"><label class="field-label" for="new_student_program">Program studi</label><input class="field" id="new_student_program" value="Informatika" disabled></div>
                    <div class="form-field"><label class="field-label" for="new_student_class">Kelas pagi</label><select class="select" id="new_student_class" name="class_name" required><option value="">Pilih kelas</option>@foreach ($classes as $class)<option value="{{ $class }}" @selected(old('class_name') === $class)>{{ $class }}</option>@endforeach</select>@error('class_name')<small class="field-error">{{ $message }}</small>@enderror</div>
                    <div class="form-field"><label class="field-label" for="new_student_email">Email</label><input class="field" id="new_student_email" type="email" name="email" value="{{ old('email') }}" required>@error('email')<small class="field-error">{{ $message }}</small>@enderror</div>
                    <div class="form-field"><label class="field-label" for="new_student_phone">Nomor telepon</label><input class="field" id="new_student_phone" name="phone" value="{{ old('phone') }}" required>@error('phone')<small class="field-error">{{ $message }}</small>@enderror</div>
                </div>
                <div class="form-actions"><button class="button button-light" type="button" data-close-modal>Batal</button><button class="button button-primary" type="submit">Simpan mahasiswa</button></div>
            </form>
        </div>
    </dialog>

    <script>
        const studentCreateModal = document.querySelector('#student-create-modal');
        document.querySelector('[data-open-student-modal]')?.addEventListener('click', () => studentCreateModal?.showModal());
        document.querySelectorAll('#student-create-modal [data-close-modal]').forEach((button) => button.addEventListener('click', () => studentCreateModal?.close()));
        if (studentCreateModal?.hasAttribute('open')) {
            studentCreateModal.removeAttribute('open');
            studentCreateModal.showModal();
        }

        const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const statusUrl = @json(route('nfc.status'));
        const hadPending = @json((bool) $pendingEnrollment);

        const updateCountdown = () => {
            const banner = document.querySelector('.enroll-banner[data-expires-at]');
            const countdownEl = banner?.querySelector('[data-countdown]');
            if (!banner || !countdownEl) return;
            const remaining = Math.max(0, Math.floor((new Date(banner.dataset.expiresAt).getTime() - Date.now()) / 1000));
            countdownEl.textContent = String(remaining);
            if (remaining === 0) window.location.reload();
        };
        setInterval(updateCountdown, 1000);

        const renderLogs = (logs) => {
            const body = document.querySelector('#nfc-logs-body');
            const countEl = document.querySelector('#log-count');
            if (!body) return;
            if (countEl) countEl.textContent = String(logs.length);
            if (!logs.length) {
                body.innerHTML = '<tr><td colspan="7"><div class="empty-state">Belum ada aktivitas dari perangkat NFC.</div></td></tr>';
                return;
            }
            body.innerHTML = logs.map((log) => {
                const badgeClass = log.result === 'success' ? 'badge-present' : (log.result === 'failed' ? 'badge-absent' : 'badge-inactive');
                const uidHtml = log.nfc_uid && log.nfc_uid !== '—' ? `<code class="uid-pill">${esc(log.nfc_uid)}</code>` : '—';
                return `<tr>
                    <td>${esc(log.time)}</td>
                    <td>${esc(log.student_name)}</td>
                    <td>${esc(log.course_code || '—')}</td>
                    <td>${uidHtml}</td>
                    <td>${esc(log.event_label)}</td>
                    <td>${esc(log.device_id)}</td>
                    <td><span class="badge ${badgeClass}">${esc(log.result_label)}</span></td>
                </tr>`;
            }).join('');
        };

        setInterval(async () => {
            try {
                const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
                if (!res.ok) return;
                const data = await res.json();
                renderLogs(data.logs || []);
                if (hadPending && !data.pending_enrollment) {
                    window.location.reload();
                }
            } catch (_) {
                // abaikan gangguan jaringan sementara saat polling
            }
        }, 5000);
    </script>
@endsection
