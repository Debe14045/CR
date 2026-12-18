@php
    $statusKey = strtolower((string) ($changeRequest->status ?? ''));
    $isCrFinished = $changeRequest->isFinished();

    $currentStep = match (true) {
        $isCrFinished => 7,
        in_array($statusKey, ['diajukan', 'draft'], true) => 1,
        in_array($statusKey, ['awaiting_pm', 'dianalisis', 'analisa', 'analysis'], true) => 2,
        in_array($statusKey, ['awaiting_pmh', 'review_pmh', 'revision_needed', 'ditolak'], true) => 3,
        in_array($statusKey, ['validated', 'disetujui', 'quotation', 'presales_review'], true) => 4,
        in_array($statusKey, ['development', 'develop', 'dikerjakan', 'sit', 'uat', 'training'], true) => 5,
        in_array($statusKey, ['awaiting_golive_validation', 'golive', 'go-live', 'go_live', 'invoicing'], true) => 6,
        default => 1,
    };

    $progressPct = match ($currentStep) {
        1 => 14,
        2 => 29,
        3 => 43,
        4 => 57,
        5 => 71,
        6 => 86,
        7 => 100,
        default => 14,
    };

    $flowSteps = [
        1 => 'Diajukan',
        2 => 'Review PM',
        3 => 'Approval PM Head',
        4 => 'Quotation',
        5 => 'Development',
        6 => 'Invoice',
        7 => 'Selesai',
    ];
@endphp

<style>
    .cr-flow-grid-7 {
        display: grid;
        grid-template-columns: repeat(7, minmax(0, 1fr));
        gap: 0.5rem;
    }
    @media (max-width: 1199px) {
        .cr-flow-grid-7 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    }
    @media (max-width: 767px) {
        .cr-flow-grid-7 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>

<div>
    <div class="d-flex justify-content-between align-items-center mb-2">
        <span class="fw-bold text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.05em; color: #334155; font-weight: 800;">
            STATUS ALUR CR
        </span>
        <span class="text-muted small" style="font-size: 0.74rem; font-weight: 600; color: #64748B;">
            Total Progres Alur: <strong style="font-weight: 800; color: #1E293B;">{{ $progressPct }}%</strong>
        </span>
    </div>
    <div class="position-relative mb-3" style="height: 5px; background: #E2E8F0; border-radius: 9999px; overflow: hidden;">
        <div style="height: 100%; width: {{ $progressPct }}%; background: #007DFF; border-radius: 9999px; transition: width 0.35s ease;"></div>
    </div>
    <div class="cr-flow-grid-7">
        @foreach($flowSteps as $sNum => $stepTitle)
            @php
                $isPast = ($sNum < $currentStep) || ($sNum === 7 && $currentStep === 7 && $isCrFinished);
                $isCurrent = ($sNum === $currentStep) && !$isPast;
            @endphp
            @if($isPast)
                <div class="h-100" style="background: #F0FDF4; border: 1.5px solid #86EFAC; border-radius: 10px; padding: 10px 11px; display: flex; align-items: center; gap: 8px; min-width: 0;">
                    <i class="bi bi-check-circle-fill text-success" style="font-size: 1rem; flex-shrink: 0;"></i>
                    <div style="line-height: 1.2; min-width: 0;">
                        <div class="fw-bold" style="font-size: 0.74rem; color: #0F172A;">{{ $stepTitle }}</div>
                        <div class="text-success small fw-semibold" style="font-size: 0.65rem;">Selesai</div>
                    </div>
                </div>
            @elseif($isCurrent)
                <div class="h-100" style="background: #FFFFFF; border: 2px solid #0284C7; border-radius: 10px; padding: 10px 11px; display: flex; align-items: center; gap: 8px; box-shadow: 0 1px 3px rgba(2,132,199,0.15); min-width: 0;">
                    <span class="rounded-circle d-flex align-items-center justify-content-center fw-bold text-white" style="width: 18px; height: 18px; background: #0284C7; font-size: 0.65rem; flex-shrink: 0;">{{ $sNum }}</span>
                    <div style="line-height: 1.2; min-width: 0;">
                        <div class="fw-bold" style="font-size: 0.74rem; color: #0284C7;">{{ $stepTitle }}</div>
                        <div class="small fw-semibold" style="font-size: 0.65rem; color: #0284C7;">Sedang Berjalan</div>
                    </div>
                </div>
            @else
                <div class="h-100" style="background: #FAFAFA; border: 1.5px solid #E2E8F0; border-radius: 10px; padding: 10px 11px; display: flex; align-items: center; gap: 8px; min-width: 0;">
                    <span class="rounded-circle d-flex align-items-center justify-content-center fw-bold" style="width: 18px; height: 18px; background: #E2E8F0; font-size: 0.65rem; flex-shrink: 0; color: #94A3B8;">{{ $sNum }}</span>
                    <div style="line-height: 1.2; min-width: 0;">
                        <div class="fw-semibold" style="font-size: 0.74rem; color: #64748B;">{{ $stepTitle }}</div>
                        <div class="text-muted small" style="font-size: 0.65rem;">Menunggu</div>
                    </div>
                </div>
            @endif
        @endforeach
    </div>
</div>
