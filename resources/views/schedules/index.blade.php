@extends('layouts.admin')

@section('title', 'Jadwal Kuliah')

@section('content')
    <div class="page-heading">
        <div>
            <h1>Jadwal Kuliah</h1>
            <p>{{ $totalSchedules }} jadwal ditampilkan · {{ $activeCount }} jadwal aktif untuk absensi NFC offline</p>
        </div>
        <button class="button button-primary" type="button" data-open-schedule-create>
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 5v14m-7-7h14"/></svg>
            Tambah jadwal
        </button>
    </div>

    <div class="notice" style="display:flex;align-items:center;gap:10px">
        <strong>Info:</strong> Absensi tap kartu NFC hanya aktif untuk jadwal kuliah <strong>offline</strong> yang tercantum di bawah. Kelas online diisi manual bila diperlukan.
    </div>

    <section class="panel" style="margin-bottom:16px">
        <form id="schedule-filter-form" class="toolbar" method="GET" action="{{ route('schedules.index') }}">
            <label class="filter-field">
                <span class="field-label">Hari</span>
                <select class="select" name="day_of_week" onchange="this.form.submit()">
                    <option value="">Semua hari</option>
                    @foreach ($dayLabels as $dayNum => $dayLabel)
                        <option value="{{ $dayNum }}" @selected((string) request('day_of_week') === (string) $dayNum)>{{ $dayLabel }}</option>
                    @endforeach
                </select>
            </label>
            <label class="filter-field">
                <span class="field-label">Kelas</span>
                <select class="select" name="class_name" onchange="this.form.submit()">
                    <option value="">Semua kelas</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class }}" @selected(request('class_name') === $class)>{{ $class }}</option>
                    @endforeach
                </select>
            </label>
            <label class="filter-field">
                <span class="field-label">Jenis</span>
                <select class="select" name="type" onchange="this.form.submit()">
                    <option value="">Teori &amp; Praktikum</option>
                    @foreach ($typeLabels as $typeKey => $typeLabel)
                        <option value="{{ $typeKey }}" @selected(request('type') === $typeKey)>{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </label>
            <label class="filter-field">
                <span class="field-label">Status</span>
                <select class="select" name="status" onchange="this.form.submit()">
                    <option value="">Semua status</option>
                    <option value="active" @selected(request('status') === 'active')>Aktif</option>
                    <option value="inactive" @selected(request('status') === 'inactive')>Nonaktif</option>
                </select>
            </label>
            <a class="button button-light" href="{{ route('schedules.index') }}" style="align-self:flex-end">Reset</a>
        </form>
    </section>

    @forelse ($groupedSchedules as $dayNumber => $daySchedules)
        <section class="panel" style="margin-bottom:16px">
            <div class="panel-heading">
                <div>
                    <div class="panel-title">{{ $dayLabels[$dayNumber] ?? 'Hari '.$dayNumber }}</div>
                    <div class="panel-subtitle">{{ $daySchedules->count() }} sesi kuliah</div>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Jam</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Kelas</th>
                            <th>Ruangan</th>
                            <th>Device</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($daySchedules as $schedule)
                            <tr>
                                <td><strong>{{ $schedule->time_range }}</strong></td>
                                <td>
                                    <div class="person-name">{{ $schedule->course_name }}</div>
                                    <span class="person-id">{{ $schedule->course_code }}</span>
                                </td>
                                <td><span class="badge {{ $schedule->type === 'praktikum' ? 'badge-excused' : 'badge-inactive' }}">{{ $schedule->type_label }}</span></td>
                                <td>{{ $schedule->class_name }}</td>
                                <td>{{ $schedule->room ?: '—' }}</td>
                                <td><span class="person-id" style="margin:0">{{ $schedule->device_id ?: 'Semua reader' }}</span></td>
                                <td>
                                    <span class="badge {{ $schedule->is_active ? 'badge-present' : 'badge-inactive' }}">
                                        {{ $schedule->is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="table-actions">
                                        <button class="button button-light button-sm" type="button" data-edit-schedule
                                            data-id="{{ $schedule->id }}"
                                            data-url="{{ route('schedules.update', $schedule) }}"
                                            data-course-code="{{ $schedule->course_code }}"
                                            data-course-name="{{ $schedule->course_name }}"
                                            data-type="{{ $schedule->type }}"
                                            data-class-name="{{ $schedule->class_name }}"
                                            data-day-of-week="{{ $schedule->day_of_week }}"
                                            data-start-time="{{ substr($schedule->start_time, 0, 5) }}"
                                            data-end-time="{{ substr($schedule->end_time, 0, 5) }}"
                                            data-room="{{ $schedule->room }}"
                                            data-device-id="{{ $schedule->device_id }}"
                                            data-is-active="{{ (int) $schedule->is_active }}">Edit</button>
                                        <form method="POST" action="{{ route('schedules.toggle', $schedule) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button class="button button-light button-sm" type="submit">{{ $schedule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                        </form>
                                        <form method="POST" action="{{ route('schedules.destroy', $schedule) }}" onsubmit="return confirm('Hapus jadwal {{ $schedule->course_code }} ({{ $schedule->class_name }})? Jika sudah ada absensi, jadwal akan dinonaktifkan.')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="button button-danger button-sm" type="submit">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @empty
        <section class="panel"><div class="empty-state">Belum ada jadwal kuliah yang sesuai filter. Klik <strong>Tambah jadwal</strong> untuk menambahkan jadwal offline baru.</div></section>
    @endforelse

    <dialog id="schedule-form-modal" class="modal-dialog" aria-labelledby="schedule-modal-title">
        <div class="modal-panel">
            <div class="panel-heading">
                <div>
                    <div class="panel-title" id="schedule-modal-title">Tambah jadwal kuliah</div>
                    <div class="panel-subtitle">Jadwal kuliah offline untuk pencatatan absensi kartu NFC.</div>
                </div>
                <button class="modal-close" type="button" data-close-modal aria-label="Tutup">×</button>
            </div>
            <form id="schedule-form" method="POST" action="{{ route('schedules.store') }}" class="form-stack">
                @csrf
                <input type="hidden" name="_method" id="schedule-form-method" value="POST">
                <div class="form-grid">
                    <div class="form-field">
                        <label class="field-label" for="sch_course_code">Kode MK</label>
                        <input class="field" id="sch_course_code" name="course_code" maxlength="20" placeholder="IF314" required>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_course_name">Nama Mata Kuliah</label>
                        <input class="field" id="sch_course_name" name="course_name" maxlength="100" placeholder="Proyek Inovasi Agile" required>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_type">Jenis</label>
                        <select class="select" id="sch_type" name="type" required>
                            <option value="teori">Teori</option>
                            <option value="praktikum">Praktikum</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_class_name">Kelas</label>
                        <select class="select" id="sch_class_name" name="class_name" required>
                            <option value="">Pilih kelas</option>
                            @foreach ($classes as $class)
                                <option value="{{ $class }}">{{ $class }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_day_of_week">Hari</label>
                        <select class="select" id="sch_day_of_week" name="day_of_week" required>
                            @foreach ($dayLabels as $dayNum => $dayLabel)
                                <option value="{{ $dayNum }}">{{ $dayLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_room">Ruangan</label>
                        <input class="field" id="sch_room" name="room" maxlength="50" placeholder="GU 702">
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_start_time">Jam mulai</label>
                        <input class="field" id="sch_start_time" type="time" name="start_time" required>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_end_time">Jam selesai</label>
                        <input class="field" id="sch_end_time" type="time" name="end_time" required>
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_device_id">Device ID (opsional)</label>
                        <input class="field" id="sch_device_id" name="device_id" maxlength="50" placeholder="ESP32-NFC-01">
                    </div>
                    <div class="form-field">
                        <label class="field-label" for="sch_is_active">Status jadwal</label>
                        <select class="select" id="sch_is_active" name="is_active" required>
                            <option value="1">Aktif</option>
                            <option value="0">Nonaktif</option>
                        </select>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="button button-light" type="button" data-close-modal>Batal</button>
                    <button class="button button-primary" type="submit" id="schedule-form-submit">Simpan jadwal</button>
                </div>
            </form>
        </div>
    </dialog>

    <script>
        const scheduleModal = document.querySelector('#schedule-form-modal');
        const scheduleForm = document.querySelector('#schedule-form');
        const scheduleMethod = document.querySelector('#schedule-form-method');
        const scheduleTitle = document.querySelector('#schedule-modal-title');
        const scheduleSubmit = document.querySelector('#schedule-form-submit');
        const storeUrl = @json(route('schedules.store'));

        document.querySelector('[data-open-schedule-create]')?.addEventListener('click', () => {
            scheduleForm.action = storeUrl;
            scheduleMethod.value = 'POST';
            scheduleTitle.textContent = 'Tambah jadwal kuliah';
            scheduleSubmit.textContent = 'Simpan jadwal';
            scheduleForm.reset();
            scheduleForm.elements.is_active.value = '1';
            scheduleModal?.showModal();
        });

        document.querySelectorAll('[data-edit-schedule]').forEach((btn) => {
            btn.addEventListener('click', () => {
                scheduleForm.action = btn.dataset.url;
                scheduleMethod.value = 'PUT';
                scheduleTitle.textContent = `Edit jadwal ${btn.dataset.courseCode}`;
                scheduleSubmit.textContent = 'Simpan perubahan';
                scheduleForm.elements.course_code.value = btn.dataset.courseCode || '';
                scheduleForm.elements.course_name.value = btn.dataset.courseName || '';
                scheduleForm.elements.type.value = btn.dataset.type || 'teori';
                scheduleForm.elements.class_name.value = btn.dataset.className || '';
                scheduleForm.elements.day_of_week.value = btn.dataset.dayOfWeek || '1';
                scheduleForm.elements.start_time.value = btn.dataset.startTime || '';
                scheduleForm.elements.end_time.value = btn.dataset.endTime || '';
                scheduleForm.elements.room.value = btn.dataset.room || '';
                scheduleForm.elements.device_id.value = btn.dataset.deviceId || '';
                scheduleForm.elements.is_active.value = btn.dataset.isActive ?? '1';
                scheduleModal?.showModal();
            });
        });

        scheduleModal?.querySelectorAll('[data-close-modal]').forEach((btn) => btn.addEventListener('click', () => scheduleModal?.close()));
        scheduleModal?.addEventListener('click', (e) => {
            if (e.target === scheduleModal) scheduleModal.close();
        });
    </script>
@endsection
