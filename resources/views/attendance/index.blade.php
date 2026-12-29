@extends('layouts.admin')

@section('title', 'Absensi & laporan')

@section('content')
    <div class="page-heading">
        <div>
            <h1>Absensi &amp; laporan</h1>
            <p>{{ $periodLabel }} · {{ $attendances->total() }} catatan sesi kuliah</p>
        </div>
        <div class="table-actions">
            @php($exportQuery = [
                'mode' => $mode,
                'date' => $date,
                'week' => $week,
                'month' => $month,
                'class_name' => $selectedClass,
                'schedule_id' => $selectedScheduleId,
                'status' => $selectedStatus,
            ])
            <a class="button button-light" href="{{ route('attendance.export', $exportQuery) }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                Ekspor CSV
            </a>
            <a class="button button-primary" href="{{ route('attendance.export.pdf', $exportQuery) }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path stroke-linecap="round" d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v3h14v-3"/></svg>
                Ekspor PDF
            </a>
        </div>
    </div>

    <section class="stat-grid" aria-label="Rekap status periode" style="grid-template-columns:repeat(5, minmax(0, 1fr))">
        <article class="stat-card" style="min-height:94px"><div class="stat-top">Hadir</div><div class="stat-value" style="font-size:24px">{{ $summary['hadir'] }}</div></article>
        <article class="stat-card" style="min-height:94px"><div class="stat-top">Terlambat</div><div class="stat-value" style="font-size:24px">{{ $summary['terlambat'] }}</div></article>
        <article class="stat-card" style="min-height:94px"><div class="stat-top">Alpha</div><div class="stat-value" style="font-size:24px">{{ $summary['alpha'] }}</div></article>
        <article class="stat-card" style="min-height:94px"><div class="stat-top">Izin</div><div class="stat-value" style="font-size:24px">{{ $summary['izin'] }}</div></article>
        <article class="stat-card" style="min-height:94px"><div class="stat-top">Sakit</div><div class="stat-value" style="font-size:24px">{{ $summary['sakit'] }}</div></article>
    </section>

    <section class="panel" style="margin-bottom:16px">
        <form id="attendance-filter-form" class="toolbar" method="GET" action="{{ route('attendance.index') }}">
            <label class="filter-field">
                <span class="field-label">Mode periode</span>
                <select class="select" name="mode" id="attendance-mode">
                    <option value="daily" @selected($mode === 'daily')>Harian</option>
                    <option value="weekly" @selected($mode === 'weekly')>Mingguan</option>
                    <option value="monthly" @selected($mode === 'monthly')>Bulanan</option>
                </select>
            </label>

            <label class="filter-field" data-period-field="daily" @if ($mode !== 'daily') hidden @endif>
                <span class="field-label">Tanggal</span>
                <input class="field" type="date" name="date" value="{{ $date }}">
            </label>

            <label class="filter-field" data-period-field="weekly" @if ($mode !== 'weekly') hidden @endif>
                <span class="field-label">Minggu</span>
                <input class="field" type="week" name="week" value="{{ $week }}">
            </label>

            <label class="filter-field" data-period-field="monthly" @if ($mode !== 'monthly') hidden @endif>
                <span class="field-label">Bulan</span>
                <input class="field" type="month" name="month" value="{{ $month }}">
            </label>

            <label class="filter-field">
                <span class="field-label">Kelas</span>
                <select class="select" name="class_name">
                    <option value="">Semua kelas</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class }}" @selected($selectedClass === $class)>{{ $class }}</option>
                    @endforeach
                </select>
            </label>

            <label class="filter-field" style="min-width:190px">
                <span class="field-label">Mata Kuliah</span>
                <select class="select" name="schedule_id">
                    <option value="">Semua mata kuliah</option>
                    @foreach ($schedules as $schedule)
                        <option value="{{ $schedule->id }}" @selected($selectedScheduleId === $schedule->id)>
                            {{ $schedule->course_code }} — {{ $schedule->course_name }} ({{ $schedule->class_name }})
                        </option>
                    @endforeach
                </select>
            </label>

            <label class="filter-field">
                <span class="field-label">Status</span>
                <select class="select" name="status">
                    <option value="">Semua status</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected($selectedStatus === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>

            <a class="button button-light" href="{{ route('attendance.index') }}" style="align-self:flex-end">Reset filter</a>
        </form>
    </section>

    <section class="panel">
        <div class="panel-heading">
            <div>
                <div class="panel-title">Daftar kehadiran per sesi kuliah</div>
                <div class="panel-subtitle">Filter otomatis diterapkan saat pilihan diubah · {{ $attendances->total() }} baris</div>
            </div>
        </div>

        @if ($attendances->isEmpty())
            <div class="empty-state">Belum ada absensi pada periode atau filter yang dipilih.</div>
        @else
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Mahasiswa</th>
                            <th>Kelas</th>
                            <th>Mata Kuliah</th>
                            <th>Jenis</th>
                            <th>Jam masuk</th>
                            <th>Jam pulang</th>
                            <th>Status</th>
                            <th>Sumber</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($attendances as $attendance)
                            <tr>
                                <td>{{ $attendance->attendance_date?->format('d M Y') }}</td>
                                <td>
                                    <div class="person-name">{{ $attendance->student?->name }}</div>
                                    <span class="person-id">{{ $attendance->student?->student_number }}</span>
                                </td>
                                <td>{{ $attendance->student?->class_name }}</td>
                                <td>
                                    <div class="person-name">{{ $attendance->schedule?->course_code ?? '—' }}</div>
                                    <span class="person-id">{{ $attendance->schedule?->course_name ?? 'Absensi harian lama' }}</span>
                                </td>
                                <td>
                                    @if ($attendance->schedule)
                                        <span class="badge {{ $attendance->schedule->type === 'praktikum' ? 'badge-excused' : 'badge-inactive' }}">{{ $attendance->schedule->type_label }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td>{{ $attendance->check_in ? substr($attendance->check_in, 0, 5) : '—' }}</td>
                                <td>{{ $attendance->check_out ? substr($attendance->check_out, 0, 5) : '—' }}</td>
                                <td><span class="badge {{ $attendance->status_badge_class }}">{{ $attendance->status_label }}</span></td>
                                <td>{{ $attendance->source_label }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($attendances->hasPages())
            <div class="pagination">
                <span>Menampilkan {{ $attendances->firstItem() }}–{{ $attendances->lastItem() }} dari {{ $attendances->total() }} catatan</span>
                {{ $attendances->links() }}
            </div>
        @endif
    </section>

    <script>
        const filterForm = document.querySelector('#attendance-filter-form');
        const modeSelect = document.querySelector('#attendance-mode');

        const togglePeriodInputs = () => {
            const activeMode = modeSelect?.value || 'daily';
            document.querySelectorAll('[data-period-field]').forEach((el) => {
                el.hidden = el.dataset.periodField !== activeMode;
            });
        };

        togglePeriodInputs();

        filterForm?.querySelectorAll('select, input').forEach((field) => {
            field.addEventListener('change', () => {
                if (field === modeSelect) togglePeriodInputs();
                filterForm.submit();
            });
        });
    </script>
@endsection
