{{-- Stepper alur CR (6 tahap), dipakai bersama oleh halaman detail Klien, PM, PM Head, Presales, dan Admin. --}}
@props(['cr'])
@php
    $stage = $cr->flowStage();
    $isReturned = $cr->isReturned();
    $percent = (int) round($stage / count($cr::FLOW_STAGES) * 100);
@endphp
<style>
    .cr-stepper-grid { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); gap: 10px; list-style: none; padding: 0; margin: 0; }
    .cr-step { display: flex; align-items: center; gap: 9px; padding: 10px 12px; border-radius: 10px; border: 1.5px solid #CBD5E1; background: #F8FAFC; color: #475569; line-height: 1.25; }
    .cr-step-num { width: 24px; height: 24px; border-radius: 50%; flex-shrink: 0; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: 800; background: #E2E8F0; color: #475569; }
    .cr-step-name { font-size: 0.84rem; font-weight: 700; color: #0F172A; overflow-wrap: anywhere; }
    .cr-step-state { font-size: 0.8rem; font-weight: 600; }
    .cr-step.is-done { background: #F0FDF4; border-color: #86EFAC; color: #15803D; }
    .cr-step.is-done .cr-step-num { background: #15803D; color: #FFFFFF; }
    .cr-step.is-active { background: #FFFFFF; border: 2px solid #0369A1; color: #0369A1; }
    .cr-step.is-active .cr-step-num { background: #0369A1; color: #FFFFFF; }
    .cr-step.is-returned { background: #FEF2F2; border: 2px solid #DC2626; color: #B91C1C; }
    .cr-step.is-returned .cr-step-num { background: #DC2626; color: #FFFFFF; }
    @media (max-width: 1199px) { .cr-stepper-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 575px) { .cr-stepper-grid { grid-template-columns: 1fr; } }
</style>
<div {{ $attributes->merge(['style' => 'background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 18px 20px; margin-bottom: 18px;']) }}>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
        <span style="font-size: 0.82rem; font-weight: 800; color: #334155;">STATUS ALUR CR</span>
        <span style="font-size: 0.82rem; color: #475569;"><span>Total Progres Alur</span>: <strong style="color: #0F172A;">{{ $percent }}%</strong></span>
    </div>
    <div style="height: 6px; background: #E2E8F0; border-radius: 9999px; margin: 12px 0 16px; overflow: hidden;" role="progressbar" aria-label="Progres alur CR" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100">
        <div style="height: 100%; width: {{ $percent }}%; background: {{ $isReturned ? '#DC2626' : '#0369A1' }};"></div>
    </div>
    <ol class="cr-stepper-grid">
        @foreach($cr::FLOW_STAGES as $number => $name)
            @php
                [$class, $state] = match (true) {
                    $number < $stage => ['is-done', 'Selesai'],
                    $number > $stage => ['', 'Menunggu'],
                    $isReturned => ['is-returned', 'Ditolak'],
                    default => ['is-active', 'Sedang Berjalan'],
                };
            @endphp
            <li class="cr-step {{ $class }}" @if($number === $stage) aria-current="step" @endif>
                <span class="cr-step-num">@if($class === 'is-done')<i class="bi bi-check-lg"></i>@elseif($class === 'is-returned')<i class="bi bi-x-lg"></i>@else{{ $number }}@endif</span>
                <span>
                    <span class="cr-step-name d-block">{{ $name }}</span>
                    <span class="cr-step-state d-block">{{ $state }}</span>
                </span>
            </li>
        @endforeach
    </ol>
</div>

@if($isReturned)
    <div class="alert d-flex align-items-start gap-3 mb-3" role="alert" style="background: #FEF2F2; border: 1.5px solid #FCA5A5; border-radius: 12px; color: #7F1D1D;">
        <i class="bi bi-x-octagon-fill" style="font-size: 1.3rem; color: #DC2626;"></i>
        <div style="min-width: 0;">
            <div class="fw-bold" style="font-size: 0.95rem;">Alasan Penolakan</div>
            <div data-no-i18n style="font-size: 0.9rem; white-space: pre-line; overflow-wrap: anywhere;">{{ $cr->reject_reason ?: ($cr->catatan_revisi ?: 'Alasan tidak dicatat.') }}</div>
        </div>
    </div>
@endif
