<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Change Request {{ $changeRequest->kode_cr }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0 0 4px; color: #0f172a; }
        .muted { color: #6b7280; }
        .section { margin-top: 18px; }
        .section-title { font-size: 12px; font-weight: bold; text-transform: uppercase; color: #0369a1; border-bottom: 1px solid #bae6fd; padding-bottom: 4px; margin-bottom: 8px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; vertical-align: top; }
        th { background: #eff6ff; width: 28%; }
        .grid th { width: auto; }
        .desc { border: 1px solid #d1d5db; padding: 8px; }
        .right { text-align: right; }
    </style>
</head>
<body>
    @php
        $cr = $changeRequest;
        $fmtDate = fn ($d) => $d ? \Carbon\Carbon::parse($d)->translatedFormat('d M Y') : '-';
        $fmtIdr = fn ($v) => (float) $v > 0 ? 'Rp ' . number_format((float) $v, 0, ',', '.') : '-';
        $pmNames = $cr->assignedPms()->pluck('name')->filter()->implode(', ');
        $totalMandays = (int) $cr->mindesk_analisis + (int) $cr->mindesk_development + (int) $cr->mindesk_testing;
        $deskripsi = trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", (string) $cr->deskripsi)), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    @endphp

    <h1>{{ $cr->judul }}</h1>
    <div class="muted">{{ $cr->kode_cr }} &middot; Status: {{ $cr->statusLabel() }} &middot; Dicetak: {{ now()->format('d M Y H:i') }}</div>

    <div class="section">
        <div class="section-title">Informasi CR</div>
        <table>
            <tr><th>Nama Perusahaan</th><td>{{ $cr->client?->company ?? '-' }}</td></tr>
            <tr><th>Nama Project</th><td>{{ $cr->project?->nama_proyek ?? '-' }}</td></tr>
            <tr><th>Nama PIC / Pemohon</th><td>{{ $cr->user?->name ?? '-' }}</td></tr>
            <tr><th>CR Owner</th><td>{{ $cr->cr_owner ?: '-' }}</td></tr>
            <tr><th>Project Manager</th><td>{{ $pmNames ?: '-' }}</td></tr>
            <tr><th>Prioritas</th><td>{{ ucfirst($cr->prioritas ?: 'normal') }}</td></tr>
            <tr><th>Tanggal Pengajuan</th><td>{{ $fmtDate($cr->tanggal_pengajuan ?? $cr->created_at) }}</td></tr>
            <tr><th>Dokumen CR</th><td>{{ $cr->dokumen_cr ? basename($cr->dokumen_cr) : '-' }}@if($cr->dokumen_link)<br>{{ $cr->dokumen_link }}@endif</td></tr>
            <tr><th>Request Go-Live</th><td>{{ $fmtDate($cr->target_selesai) }}</td></tr>
        </table>
    </div>

    <div class="section">
        <div class="section-title">Detail Deskripsi CR</div>
        <div class="desc">{!! nl2br(e($deskripsi !== '' ? $deskripsi : '-')) !!}</div>
    </div>

    @if ($cr->catatan_pengajuan)
        <div class="section">
            <div class="section-title">Catatan Pengajuan</div>
            <div class="desc">{!! nl2br(e($cr->catatan_pengajuan)) !!}</div>
        </div>
    @endif

    <div class="section">
        <div class="section-title">Estimasi Mandays</div>
        <table class="grid">
            <tr><th>Analisis</th><th>Development</th><th>Testing</th><th>Total</th></tr>
            <tr>
                <td>{{ (int) $cr->mindesk_analisis }} hari</td>
                <td>{{ (int) $cr->mindesk_development }} hari</td>
                <td>{{ (int) $cr->mindesk_testing }} hari</td>
                <td><strong>{{ $totalMandays }} hari</strong></td>
            </tr>
        </table>
        @if ($cr->catatan_analisis)
            <div class="desc" style="margin-top: 8px;">{!! nl2br(e($cr->catatan_analisis)) !!}</div>
        @endif
    </div>

    <div class="section">
        <div class="section-title">Approval &amp; Komersial</div>
        <table>
            <tr><th>Disetujui PM Head</th><td>{{ $cr->pmh_approved_at ? $cr->pmh_approved_at->format('d M Y H:i') . ' oleh ' . ($cr->pmhApprover?->name ?? '-') : '-' }}</td></tr>
            <tr><th>Catatan Approval</th><td>{{ $cr->catatan_approval ?: '-' }}</td></tr>
            <tr><th>Harga Penawaran</th><td>{{ $fmtIdr($cr->harga_penawaran) }}</td></tr>
            <tr><th>Tanggal Quotation</th><td>{{ $fmtDate($cr->quotation_date) }} &ndash; berlaku s/d {{ $fmtDate($cr->quotation_valid_until) }}</td></tr>
            @if ($cr->reject_reason)
                <tr><th>Alasan Penolakan</th><td>{{ $cr->reject_reason }}</td></tr>
            @endif
        </table>
    </div>

    @if ($cr->invoices->isNotEmpty())
        <div class="section">
            <div class="section-title">Termin Pembayaran</div>
            <table class="grid">
                <tr><th>Termin</th><th>No. Invoice</th><th class="right">Persentase</th><th class="right">Nominal</th><th>Status</th></tr>
                @foreach ($cr->invoices as $inv)
                    <tr>
                        <td>{{ $inv->term_name }}</td>
                        <td>{{ $inv->invoice_number }}</td>
                        <td class="right">{{ rtrim(rtrim(number_format((float) $inv->percentage, 2, ',', '.'), '0'), ',') }}%</td>
                        <td class="right">{{ $fmtIdr($inv->nominal) }}</td>
                        <td>{{ $inv->payment_status === 'paid' ? 'Lunas' : ($inv->payment_status === 'cancelled' ? 'Dibatalkan' : 'Belum Bayar') }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif
</body>
</html>
