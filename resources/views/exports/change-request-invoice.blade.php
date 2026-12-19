<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice {{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 24px; margin: 0; color: #0b3c70; }
        table { width: 100%; border-collapse: collapse; }
        .plain td { padding: 3px 0; vertical-align: top; }
        .items { margin-top: 22px; }
        .items th, .items td { border: 1px solid #cbd5e1; padding: 9px; text-align: left; vertical-align: top; }
        .items th { background: #0b3c70; color: #ffffff; }
        .right, .items .right { text-align: right; }
        .total td { font-size: 13px; font-weight: bold; background: #eff6ff; }
        .label { color: #475569; }
    </style>
</head>
<body>
    @php
        $cr = $invoice->changeRequest;
        $rupiah = 'Rp ' . number_format((float) $invoice->nominal, 0, ',', '.');
        $percentage = rtrim(rtrim(number_format((float) $invoice->percentage, 2, ',', '.'), '0'), ',');
        $status = ['paid' => 'LUNAS', 'cancelled' => 'DIBATALKAN'][$invoice->payment_status] ?? ($invoice->isIssued() ? 'BELUM DIBAYAR' : 'BELUM DITERBITKAN');
    @endphp

    <table class="plain">
        <tr>
            <td><strong style="font-size: 14px;">PT. ITPI Technology</strong></td>
            <td class="right"><h1>INVOICE</h1><strong>{{ $invoice->invoice_number }}</strong></td>
        </tr>
    </table>

    <table class="plain" style="margin-top: 22px;">
        <tr>
            <td style="width: 55%;">
                <span class="label">Ditagihkan kepada</span><br>
                <strong>{{ $cr->client?->company ?? '-' }}</strong><br>
                u.p. {{ $cr->cr_owner ?: ($cr->user?->name ?? '-') }}
            </td>
            <td>
                <table class="plain">
                    <tr><td class="label">Tanggal Invoice</td><td class="right">{{ $invoice->invoice_date?->translatedFormat('d F Y') ?? '-' }}</td></tr>
                    <tr><td class="label">Jatuh Tempo</td><td class="right">{{ $invoice->planned_payment_date?->translatedFormat('d F Y') ?? '-' }}</td></tr>
                    <tr><td class="label">Status</td><td class="right"><strong>{{ $status }}</strong></td></tr>
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <tr><th>Uraian</th><th style="width: 18%;" class="right">Persentase</th><th style="width: 27%;" class="right">Nominal</th></tr>
        <tr>
            <td>
                <strong>{{ $invoice->term_name }}: {{ $cr->judul }}</strong><br>
                {{ $cr->kode_cr }} &middot; Proyek {{ $cr->project?->nama_proyek ?? '-' }}
                @if($invoice->job_description)<br>{{ $invoice->job_description }}@endif
            </td>
            <td class="right">{{ $percentage }}%</td>
            <td class="right">{{ $rupiah }}</td>
        </tr>
        <tr class="total"><td colspan="2" class="right">Total Tagihan</td><td class="right">{{ $rupiah }}</td></tr>
    </table>

    <p class="label" style="margin-top: 18px;">Nilai penawaran CR: Rp {{ number_format((float) $cr->harga_penawaran, 0, ',', '.') }}</p>
</body>
</html>
