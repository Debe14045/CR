<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Change Requests Report</title>
    <style>
        body { font-family: sans-serif; font-size: 12px; color: #1f2937; }
        table { width: 100%; border-collapse: collapse; margin-top: 20px; }
        th, td { border: 1px solid #d1d5db; padding: 8px; text-align: left; }
        th { background: #eff6ff; }
        h2 { margin-bottom: 0; }
    </style>
</head>
<body>
    <h2>Laporan Change Request</h2>
    <div style="color:#6b7280;">Dicetak: {{ now()->format('d M Y H:i') }} &middot; Total: {{ $total }} CR</div>
    @if ($total > $changeRequests->count())
        <div style="color:#b45309;">Laporan ini memuat {{ $changeRequests->count() }} CR terbaru dari {{ $total }}. Gunakan ekspor Excel untuk data lengkap.</div>
    @endif
    <table>
        <thead>
            <tr>
                <th>Kode CR</th>
                <th>Judul</th>
                <th>Klien</th>
                <th>Status</th>
                <th>Tanggal</th>
                <th>Estimasi Mandays</th>
                <th>Harga Penawaran</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($changeRequests as $item)
                <tr>
                    <td>{{ $item->kode_cr }}</td>
                    <td>{{ $item->judul }}</td>
                    <td>{{ $item->client?->company ?? '-' }}</td>
                    <td>{{ $item->statusLabel() }}</td>
                    <td>{{ $item->tanggal_pengajuan?->format('d M Y') }}</td>
                    @php $md = (int) $item->mindesk_analisis + (int) $item->mindesk_development + (int) $item->mindesk_testing; @endphp
                    <td>{{ $md > 0 ? $md . ' MD' : '-' }}</td>
                    <td>{{ (float) $item->harga_penawaran > 0 ? 'Rp ' . number_format((float) $item->harga_penawaran, 0, ',', '.') : '-' }}</td>
                </tr>
            @endforeach
            @if ($changeRequests->isEmpty())
                <tr><td colspan="7" style="text-align:center;">Tidak ada data Change Request.</td></tr>
            @endif
        </tbody>
    </table>
</body>
</html>
