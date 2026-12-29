<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Absensi — {{ $periodLabel }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #1f2937; margin: 18px; }
        .header { border-bottom: 2px solid #153a32; padding-bottom: 10px; margin-bottom: 14px; }
        .header h1 { margin: 0; font-size: 16px; color: #153a32; }
        .header p { margin: 3px 0 0; font-size: 10px; color: #4b5563; }
        .meta { width: 100%; border-collapse: collapse; margin-bottom: 12px; font-size: 9.5px; }
        .meta td { padding: 3px 6px 3px 0; }
        .meta .label { width: 110px; color: #6b7280; font-weight: bold; }
        .summary { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .summary td { border: 1px solid #d1d5db; background: #f5f7f3; padding: 6px 8px; text-align: center; }
        .summary .num { display: block; font-size: 13px; font-weight: bold; color: #153a32; }
        .summary .lbl { font-size: 8.5px; color: #4b5563; text-transform: uppercase; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #153a32; color: #ffffff; text-align: left; padding: 6px 5px; font-size: 8.5px; border: 1px solid #153a32; }
        table.data td { border: 1px solid #d1d5db; padding: 5px; font-size: 8.8px; vertical-align: top; }
        table.data tr:nth-child(even) td { background: #f9fafb; }
        .badge { display: inline-block; padding: 2px 6px; border-radius: 3px; font-size: 8px; font-weight: bold; }
        .badge-hadir { background: #e6f4ea; color: #1e6b3a; }
        .badge-terlambat { background: #fef3c7; color: #92400e; }
        .badge-alpha { background: #fee2e2; color: #991b1b; }
        .badge-izin, .badge-sakit { background: #dbeafe; color: #1e40af; }
        .empty { text-align: center; padding: 20px; color: #6b7280; }
        .footer { margin-top: 14px; font-size: 8.5px; color: #6b7280; text-align: right; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $campusName }}</h1>
        <p>Laporan Rekapitulasi Absensi Mahasiswa — Smart NFC Attendance System</p>
    </div>

    <table class="meta">
        <tr>
            <td class="label">Periode</td>
            <td>: {{ $periodLabel }}</td>
            <td class="label">Kelas</td>
            <td>: {{ $selectedClass ?: 'Semua kelas' }}</td>
        </tr>
        <tr>
            <td class="label">Mata Kuliah</td>
            <td>: {{ $selectedSchedule ? $selectedSchedule->course_code.' — '.$selectedSchedule->course_name : 'Semua mata kuliah' }}</td>
            <td class="label">Status</td>
            <td>: {{ $selectedStatus ? ucfirst($selectedStatus) : 'Semua status' }}</td>
        </tr>
    </table>

    <table class="summary">
        <tr>
            <td><span class="num">{{ $summary['total'] }}</span><span class="lbl">Total Catatan</span></td>
            <td><span class="num">{{ $summary['hadir'] }}</span><span class="lbl">Hadir</span></td>
            <td><span class="num">{{ $summary['terlambat'] }}</span><span class="lbl">Terlambat</span></td>
            <td><span class="num">{{ $summary['alpha'] }}</span><span class="lbl">Alpha</span></td>
            <td><span class="num">{{ $summary['izin'] }}</span><span class="lbl">Izin</span></td>
            <td><span class="num">{{ $summary['sakit'] }}</span><span class="lbl">Sakit</span></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th style="width:24px">No</th>
                <th style="width:65px">Tanggal</th>
                <th style="width:72px">NIM</th>
                <th>Nama Mahasiswa</th>
                <th style="width:74px">Kelas</th>
                <th style="width:52px">Kode MK</th>
                <th>Mata Kuliah</th>
                <th style="width:58px">Jenis</th>
                <th style="width:48px">Masuk</th>
                <th style="width:48px">Pulang</th>
                <th style="width:62px">Status</th>
                <th style="width:44px">Sumber</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $index => $row)
                @php
                    $badgeKey = match ($row->status) {
                        'hadir', 'present' => 'hadir',
                        'terlambat', 'late' => 'terlambat',
                        'alpha', 'absent' => 'alpha',
                        'sakit' => 'sakit',
                        default => 'izin',
                    };
                @endphp
                <tr>
                    <td>{{ $index + 1 }}</td>
                    <td>{{ $row->attendance_date?->format('d/m/Y') }}</td>
                    <td>{{ $row->student?->student_number }}</td>
                    <td>{{ $row->student?->name }}</td>
                    <td>{{ $row->student?->class_name }}</td>
                    <td>{{ $row->schedule?->course_code ?? '-' }}</td>
                    <td>{{ $row->schedule?->course_name ?? 'Tanpa jadwal' }}</td>
                    <td>{{ $row->schedule?->type_label ?? '-' }}</td>
                    <td>{{ $row->check_in ? substr($row->check_in, 0, 5) : '-' }}</td>
                    <td>{{ $row->check_out ? substr($row->check_out, 0, 5) : '-' }}</td>
                    <td><span class="badge badge-{{ $badgeKey }}">{{ $row->status_label }}</span></td>
                    <td>{{ $row->source_label }}</td>
                </tr>
            @empty
                <tr><td colspan="12" class="empty">Tidak ada data absensi pada periode dan filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="footer">
        Dicetak pada {{ $generatedAt }}
    </div>
</body>
</html>
