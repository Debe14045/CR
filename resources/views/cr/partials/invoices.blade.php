{{-- Termin dan invoice pada halaman detail. Klien hanya dapat mengunduh invoice yang sudah diterbitkan. --}}
@if($changeRequest->invoices->isNotEmpty() && $changeRequest->isReadyForInvoicing())
<div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; margin-top: 18px;">
    <div style="color: #0F172A; font-size: 0.92rem; font-weight: 800; margin-bottom: 12px;">Invoice Pembayaran</div>
    @error('planned_payment_date')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror
    <div class="table-responsive">
        <table class="table align-middle mb-0" style="font-size: 0.84rem; min-width: 760px;">
            <thead>
                <tr><th>Termin</th><th>No. Invoice</th><th class="text-end">Nominal</th><th>Tanggal Invoice</th><th>Jatuh Tempo</th><th>Status</th><th>Aksi</th></tr>
            </thead>
            <tbody>
                @foreach($changeRequest->invoices as $invoice)
                    @php
                        [$label, $color, $background] = match (true) {
                            $invoice->payment_status === 'paid' => ['Lunas', '#166534', '#DCFCE7'],
                            $invoice->payment_status === 'cancelled' => ['Dibatalkan', '#991B1B', '#FEE2E2'],
                            $invoice->isIssued() => ['Menunggu Pembayaran', '#92400E', '#FEF3C7'],
                            default => ['Belum Diterbitkan', '#334155', '#E2E8F0'],
                        };
                    @endphp
                    <tr>
                        <td>{{ $invoice->term_name }}</td>
                        <td class="fw-bold" data-no-i18n>{{ $invoice->invoice_number }}</td>
                        <td class="text-end fw-bold">Rp {{ number_format((float) $invoice->nominal, 0, ',', '.') }}</td>
                        <td>{{ $invoice->invoice_date?->translatedFormat('d M Y') ?? '-' }}</td>
                        <td>{{ $invoice->isIssued() ? ($invoice->planned_payment_date?->translatedFormat('d M Y') ?? '-') : '-' }}</td>
                        <td><span class="badge" style="background: {{ $background }}; color: {{ $color }}; font-size: 0.8rem;">{{ $label }}</span></td>
                        <td>
                            @if($invoice->isIssued())
                                <a href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-sm fw-bold" style="color: #0B3C70; border: 1.5px solid #0B3C70; border-radius: 8px;"><i class="bi bi-download me-1"></i><span>Unduh PDF</span></a>
                            @elseif($invoice->payment_status === 'pending' && auth()->user()->can('manageInvoices', $changeRequest))
                                @include('cr.partials.issue-invoice-form')
                            @else
                                -
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif
