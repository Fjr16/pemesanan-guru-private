<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Jadwal Kelas</title>
    <style>
        @page {
            margin: 28px;
        }

        body {
            color: #1a1a2e;
            font-family: DejaVu Sans, sans-serif;
            font-size: 11px;
        }

        h1 {
            font-size: 20px;
            margin: 0 0 5px;
        }

        .subtitle {
            color: #68708a;
            margin: 0 0 16px;
        }

        .filters {
            color: #4b5574;
            line-height: 1.7;
            margin-bottom: 14px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
        }

        thead {
            display: table-header-group;
        }

        th,
        td {
            border: 1px solid #dfe5f1;
            padding: 9px 10px;
            text-align: left;
        }

        th {
            background: #f1f4fb;
            color: #29345f;
            font-size: 10px;
            text-transform: uppercase;
        }

        tr {
            page-break-inside: avoid;
        }

        .status {
            color: #1e2d6b;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <h1>Jadwal Kelas</h1>
    <p class="subtitle">Rekap jadwal kelas siswa</p>

    <div class="filters">
        <strong>Status:</strong>
        {{ ['all' => 'Semua', 'menunggu' => 'Menunggu', 'selesai' => 'Selesai'][$statusFilter] ?? 'Semua' }}
        @if($tutorName)
            &nbsp;|&nbsp; <strong>Tutor:</strong> {{ $tutorName }}
        @endif
        @if($startDate || $endDate)
            &nbsp;|&nbsp; <strong>Periode:</strong>
            {{ $startDate ? \Carbon\Carbon::parse($startDate)->format('d-m-Y') : 'Awal' }}
            s.d.
            {{ $endDate ? \Carbon\Carbon::parse($endDate)->format('d-m-Y') : 'Sekarang' }}
        @endif
    </div>

    <table>
        <thead>
            <tr>
                <th>Nama Tutor</th>
                <th>Tanggal Kelas</th>
                <th>Waktu Kelas</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($sessions as $detail)
                <tr>
                    <td>{{ $detail->display_tutor }}</td>
                    <td>{{ \Carbon\Carbon::parse($detail->tanggal)->translatedFormat('d F Y') }}</td>
                    <td>{{ $detail->display_time }}</td>
                    <td class="status">{{ $detail->display_status }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" style="text-align:center;">Tidak ada jadwal kelas sesuai filter.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
