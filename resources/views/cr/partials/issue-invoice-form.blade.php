{{-- Penerbitan invoice satu termin. Perlu: $invoice --}}
<form method="POST" action="{{ route('invoices.issue', $invoice) }}" class="d-flex align-items-end flex-wrap gap-2">
    @csrf
    <div>
        <label for="invDate{{ $invoice->id }}" class="form-label fw-bold mb-1" style="font-size: 0.8rem;">Tanggal Invoice</label>
        <input type="date" id="invDate{{ $invoice->id }}" name="invoice_date" required class="form-control form-control-sm" value="{{ today()->toDateString() }}">
    </div>
    <div>
        <label for="dueDate{{ $invoice->id }}" class="form-label fw-bold mb-1" style="font-size: 0.8rem;">Jatuh Tempo</label>
        <input type="date" id="dueDate{{ $invoice->id }}" name="planned_payment_date" required class="form-control form-control-sm"
               value="{{ ($invoice->planned_payment_date?->isFuture() ? $invoice->planned_payment_date : today()->addDays(30))->toDateString() }}">
    </div>
    <button type="submit" class="btn btn-sm text-white fw-bold" style="background: #047857; border-radius: 8px;">
        <i class="bi bi-send-check me-1"></i><span>Terbitkan Invoice</span>
    </button>
</form>
