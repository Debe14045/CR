<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Monitoring Change Request</title>
    <style>
        @page {
            margin: 18mm 14mm 16mm 14mm;
        }
        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 9px;
            color: #0F172A;
            margin: 0;
            padding: 0;
            line-height: 1.38;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 12px;
            border-bottom: 2.5px solid #1D4ED8;
            padding-bottom: 8px;
        }
        .header-table td {
            border: none;
            padding: 0 0 8px 0;
            vertical-align: bottom;
        }
        .brand-tag {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 0.08em;
            color: #1D4ED8;
            text-transform: uppercase;
            margin-bottom: 2px;
        }
        .doc-title {
            font-size: 16px;
            font-weight: bold;
            color: #0F172A;
            margin: 0;
        }
        .doc-sub {
            font-size: 8.5px;
            color: #64748B;
            margin: 2px 0 0 0;
        }
        .meta-right {
            text-align: right;
            font-size: 8px;
            color: #475569;
            line-height: 1.5;
        }
        .meta-right strong {
            color: #0F172A;
        }
        .summary-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 6px 0;
            margin: 0 -6px 12px -6px;
        }
        .summary-cell {
            width: 25%;
            background: #F8FAFC;
            border: 1px solid #CBD5E1;
            border-radius: 6px;
            padding: 7px 10px;
            vertical-align: top;
        }
        .summary-cell.accent-blue { background: #EFF6FF; border-color: #BFDBFE; }
        .summary-cell.accent-amber { background: #FFFBEB; border-color: #FDE68A; }
        .summary-cell.accent-green { background: #ECFDF5; border-color: #A7F3D0; }
        .summary-label {
            font-size: 7.2px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #64748B;
            margin-bottom: 2px;
        }
        .summary-value {
            font-size: 13px;
            font-weight: bold;
            color: #0F172A;
        }
        .summary-cell.accent-blue .summary-value { color: #1E40AF; }
        .summary-cell.accent-amber .summary-value { color: #B45309; }
        .summary-cell.accent-green .summary-value { color: #047857; }
        .data-table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .data-table thead th {
            background: #0F2E6B;
            color: #FFFFFF;
            font-size: 7.5px;
            font-weight: bold;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 6px 6px;
            border: 1px solid #0F2E6B;
            text-align: left;
            vertical-align: middle;
        }
        .data-table tbody td {
            border: 1px solid #E2E8F0;
            padding: 5.5px 6px;
            font-size: 8px;
            vertical-align: top;
            word-wrap: break-word;
        }
        .data-table tbody tr:nth-child(even) {
            background: #F8FAFC;
        }
        .data-table tfoot td {
            background: #EBF2FA;
            border: 1px solid #CBD5E1;
            padding: 6px 6px;
            font-size: 8.2px;
            font-weight: bold;
            color: #0F172A;
        }
        .text-center { text-align: center !important; }
        .text-right { text-align: right !important; }
        .code-text {
            font-family: DejaVu Sans Mono, monospace;
            font-size: 7.5px;
            font-weight: bold;
            color: #1E40AF;
        }
        .title-main {
            font-weight: bold;
            color: #0F172A;
            margin-bottom: 1px;
        }
        .sub-muted {
            font-size: 7.2px;
            color: #64748B;
        }
        .badge {
            display: inline-block;
            padding: 2px 6px;
            border-radius: 999px;
            font-size: 7px;
            font-weight: bold;
            white-space: nowrap;
        }
        .prio-urgent {
            background: #FEE2E2;
            color: #DC2626;
        }
        .prio-normal {
            background: #DCFCE7;
            color: #15803D;
        }
        .filter-note {
            font-size: 7.6px;
            color: #475569;
            background: #F1F5F9;
            border: 1px solid #E2E8F0;
            padding: 4px 8px;
            border-radius: 4px;
            margin-bottom: 10px;
        }
        .footer-note {
            margin-top: 10px;
            font-size: 7.4px;
            color: #64748B;
            text-align: left;
        }
        tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    @php
        $totalCr = $changeRequests->count();
        $inProgressCount = $changeRequests->filter(fn ($c) => in_array(strtolower((string) $c->status), ['diajukan','awaiting_pm','analisa','analysis','dianalisis','awaiting_pmh','review_pmh','revision_needed','validated','disetujui','quotation','development','develop','dikerjakan','sit','uat','training','deploying','awaiting_golive_validation'], true))->count();
        $doneCount = $changeRequests->filter(fn ($c) => $c->isFinished() || in_array(strtolower((string) $c->status), ['golive','go-live','go_live','invoicing','selesai'], true))->count();
        $totalMandaysAll = $changeRequests->sum(fn ($c) => $c->totalMindesk());
        $totalNilaiAll = (float) $changeRequests->sum(fn ($c) => (float) ($c->harga_penawaran ?? 0));
    @endphp

    <table class="header-table">
        <tr>
            <td style="width: 65%;">
                <div class="brand-tag">Sistem Monitoring Change Request</div>
                <h1 class="doc-title">Laporan Rekapitulasi Change Request</h1>
                <p class="doc-sub">Dokumen ringkasan resmi sesuai hak akses &amp; cakupan data pengguna</p>
            </td>
            <td class="meta-right" style="width: 35%;">
                <div>Dicetak oleh: <strong>{{ $exportedBy ?? '-' }}</strong></div>
                <div>Peran: <strong>{{ strtoupper((string) ($exportedRole ?? '-')) }}</strong></div>
                <div>Tanggal Cetak: <strong>{{ $exportedAt ?? now()->format('d M Y H:i') }} WIB</strong></div>
            </td>
        </tr>
    </table>

    @if(!empty($filterSummary))
        <div class="filter-note"><strong>Filter Aktif:</strong> {{ $filterSummary }}</div>
    @endif

    <table class="summary-table">
        <tr>
            <td class="summary-cell accent-blue">
                <div class="summary-label">Total CR</div>
                <div class="summary-value">{{ number_format($totalCr, 0, ',', '.') }} CR</div>
            </td>
            <td class="summary-cell accent-amber">
                <div class="summary-label">Dalam Proses</div>
                <div class="summary-value">{{ number_format($inProgressCount, 0, ',', '.') }} CR</div>
            </td>
            <td class="summary-cell accent-green">
                <div class="summary-label">Go-Live &amp; Selesai</div>
                <div class="summary-value">{{ number_format($doneCount, 0, ',', '.') }} CR</div>
            </td>
            <td class="summary-cell">
                <div class="summary-label">Total Nilai Penawaran</div>
                <div class="summary-value">Rp {{ number_format($totalNilaiAll, 0, ',', '.') }}</div>
            </td>
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th class="text-center" style="width: 4%;">No</th>
                <th style="width: 12%;">Kode CR</th>
                <th style="width: 19%;">Judul CR</th>
                <th style="width: 16%;">Klien &amp; Proyek</th>
                <th class="text-center" style="width: 8%;">Prioritas</th>
                <th class="text-center" style="width: 11%;">Status</th>
                <th class="text-center" style="width: 8%;">Pengajuan</th>
                <th class="text-center" style="width: 8%;">Target</th>
                <th class="text-center" style="width: 5%;">MD</th>
                <th class="text-right" style="width: 9%;">Nilai (IDR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($changeRequests as $idx => $item)
                @php
                    $badge = $item->statusBadgeConfig();
                    $isUrgent = strtolower((string) ($item->prioritas ?? 'normal')) === 'urgent';
                    $md = $item->totalMindesk();
                    $nilai = (float) ($item->harga_penawaran ?? 0);
                @endphp
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td class="code-text">{{ $item->kode_cr ?: ('CR-' . $item->id) }}</td>
                    <td>
                        <div class="title-main">{{ $item->judul }}</div>
                    </td>
                    <td>
                        <div class="title-main">{{ $item->client?->company ?: '-' }}</div>
                        <div class="sub-muted">{{ $item->project?->nama_proyek ?: '-' }}</div>
                    </td>
                    <td class="text-center">
                        <span class="badge {{ $isUrgent ? 'prio-urgent' : 'prio-normal' }}">
                            {{ $isUrgent ? 'URGENT' : 'NORMAL' }}
                        </span>
                    </td>
                    <td class="text-center">
                        <span class="badge" style="background: {{ $badge['bg'] }}; color: {{ $badge['color'] }};">
                            {{ $badge['text'] }}
                        </span>
                    </td>
                    <td class="text-center">
                        {{ $item->tanggal_pengajuan?->format('d/m/Y') ?? $item->created_at?->format('d/m/Y') ?? '-' }}
                    </td>
                    <td class="text-center">
                        {{ $item->target_selesai?->format('d/m/Y') ?? '-' }}
                    </td>
                    <td class="text-center">{{ $md > 0 ? $md : '-' }}</td>
                    <td class="text-right">
                        {{ $nilai > 0 ? number_format($nilai, 0, ',', '.') : '-' }}
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="text-center" style="padding: 18px; color: #64748B;">
                        Tidak ada data Change Request yang sesuai dengan filter dan hak akses Anda.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if($totalCr > 0)
            <tfoot>
                <tr>
                    <td colspan="8" class="text-right">TOTAL KESELURUHAN ({{ $totalCr }} Change Request)</td>
                    <td class="text-center">{{ $totalMandaysAll }}</td>
                    <td class="text-right">Rp {{ number_format($totalNilaiAll, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    <div class="footer-note">
        * MD = Estimasi total mandays (Analisis + Development + Testing). Nilai (IDR) mengacu pada Total Harga Penawaran resmi.
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->getFont("DejaVu Sans", "normal");
            $pdf->page_text(742, 560, "Halaman {PAGE_NUM} / {PAGE_COUNT}", $font, 7.5, [0.39, 0.45, 0.55]);
        }
    </script>
</body>
</html>
