@extends('layouts.app')

@section('title', 'Detail Change Request · ' . ($changeRequest->kode_cr ?: 'CR-2026-06-0042'))

@section('content')
@php
    use Illuminate\Support\Facades\Storage;

    $isClientUser = auth()->check() && auth()->user()->isClient();
    $isPmUser = auth()->check() && (auth()->user()->isPm() || (auth()->user()->isPmh() && session('active_role') === 'pm'));
    $statusKey = strtolower($changeRequest->status ?? '');

    $isVerificationLocked = in_array($statusKey, ['validated', 'disetujui', 'awaiting_pmh', 'review_pmh', 'development', 'develop', 'dikerjakan', 'sit', 'uat', 'training', 'deploying', 'awaiting_golive_validation', 'golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true);

    // ── 1. STEPPER & ALUR STATUS UTAMA ──
    $currentStep = match(true) {
        in_array($statusKey, ['diajukan', 'draft']) => 1,
        in_array($statusKey, ['awaiting_pm', 'dianalisis', 'analisa', 'analysis']) => 2,
        in_array($statusKey, ['awaiting_pmh', 'revision_needed', 'ditolak']) => 3,
        in_array($statusKey, ['validated', 'disetujui', 'quotation']) => 4,
        in_array($statusKey, ['development', 'dikerjakan', 'sit', 'uat', 'training']) => 5,
        in_array($statusKey, ['awaiting_golive_validation', 'golive', 'invoicing', 'selesai']) => 6,
        default => 1,
    };

    $mainStageNum = $currentStep;
    $progressPct = match($currentStep) {
        1 => 17,
        2 => 33,
        3 => 50,
        4 => 67,
        5 => 83,
        6 => 100,
        default => 17,
    };

    // Sub-stepper pengerjaan teknis (Develop, SIT, UAT, Training, Go-Live) - 5 Sub-Tahap Aktif
    $pmStatusStep = match($statusKey) {
        'sit' => 2,
        'uat' => 3,
        'training' => 4,
        'awaiting_golive_validation', 'golive', 'selesai', 'invoicing' => 5,
        default => 1,
    };

    $subStepperData = match($pmStatusStep) {
        1 => ['pct' => '20%', 'label' => 'Develop', 'line' => '0%'],
        2 => ['pct' => '40%', 'label' => 'SIT', 'line' => '23%'],
        3 => ['pct' => '60%', 'label' => 'UAT', 'line' => '46%'],
        4 => ['pct' => '80%', 'label' => 'Training', 'line' => '69%'],
        5 => ['pct' => '100%', 'label' => 'Go Live', 'line' => '92%'],
        default => ['pct' => '20%', 'label' => 'Develop', 'line' => '0%'],
    };

    $pmStatusPct = $subStepperData['pct'];
    $pmStatusLabel = $subStepperData['label'];
    $pmStatusLineWidth = $subStepperData['line'];

    // Tab Status CR hanya muncul setelah CR resmi masuk tahap development (atau setelahnya)
    $isStatusCrUnlocked = in_array($statusKey, ['development', 'develop', 'dikerjakan', 'sit', 'uat', 'training', 'deploying', 'awaiting_golive_validation', 'golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true);

    // ── 2. DATA UTAMA & IDENTITAS CR ──
    $crTitle = $changeRequest->judul ?: ('Change Request #' . $changeRequest->id);
    $crCode = $changeRequest->kode_cr ?: ('CR-' . str_pad($changeRequest->id, 4, '0', STR_PAD_LEFT));
    $firstChar = strtoupper(substr($crTitle, 0, 1)) ?: 'C';

    $companyName = $changeRequest->client?->company ?: '-';
    $cleanName = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $companyName));
    $words = array_values(array_filter(preg_split('/[^A-Za-z0-9]+/u', $cleanName) ?: [], fn ($w) => $w !== ''));
    if (count($words) >= 2) {
        $clientInitial = strtoupper(mb_substr($words[0], 0, 1) . mb_substr($words[1], 0, 1));
    } elseif (!empty($words[0])) {
        $clientInitial = strtoupper(mb_substr($words[0], 0, 2));
    } else {
        $clientInitial = 'CR';
    }

    $picName = $changeRequest->user?->name ?: '-';
    $projectName = $changeRequest->project?->nama_proyek ?: '-';
    $crOwner = $changeRequest->user?->name ?: '-';
    $priorityLabel = ucfirst($changeRequest->prioritas ?: 'Normal');

    $tanggalPengajuan = $changeRequest->tanggal_pengajuan ? $changeRequest->tanggal_pengajuan->translatedFormat('d M Y') : ($changeRequest->created_at ? $changeRequest->created_at->translatedFormat('d M Y') : '-');
    $headerTanggalPengajuan = $tanggalPengajuan;
    $requestGoLive = $changeRequest->target_selesai ? $changeRequest->target_selesai->translatedFormat('d M Y') : '-';

    $mandaysAnalisis = (int)($changeRequest->mindesk_analisis ?? 0);
    $mandaysDevelopment = (int)($changeRequest->mindesk_development ?? 0);
    $mandaysTesting = (int)($changeRequest->mindesk_testing ?? 0);
    $totalMandays = $mandaysAnalisis + $mandaysDevelopment + $mandaysTesting;

    $catatanPengajuan = $changeRequest->catatan_pengajuan ?: '-';
    
    $statusDisplay = 'Menunggu Review';
    if ($statusKey === 'dikerjakan' || $statusKey === 'development') {
        $statusDisplay = 'Sedang Dikerjakan';
    } elseif ($statusKey === 'disetujui' || $statusKey === 'validated') {
        $statusDisplay = 'Disetujui';
    } elseif ($statusKey === 'selesai' || $statusKey === 'golive') {
        $statusDisplay = 'Selesai Go-Live';
    } elseif ($statusKey === 'ditolak') {
        $statusDisplay = 'Ditolak';
    }

    $stages = [
        1 => ['num' => 1, 'name' => 'Diajukan'],
        2 => ['num' => 2, 'name' => 'Review PM'],
        3 => ['num' => 3, 'name' => 'Approval PM Head'],
        4 => ['num' => 4, 'name' => 'Quotation'],
        5 => ['num' => 5, 'name' => 'Development'],
        6 => ['num' => 6, 'name' => 'Invoice'],
    ];

    $activeTab = request('tab', 'detail');
    if ($isClientUser || !$isStatusCrUnlocked) {
        $activeTab = 'detail';
    } elseif (isset($errors) && ($errors->has('berita_acara_file') || $errors->has('status'))) {
        $activeTab = 'status';
    } elseif (!in_array($activeTab, ['detail', 'status'], true)) {
        $activeTab = 'detail';
    }
@endphp

<style>
    .cr-grid-info-doc {
        display: grid;
        grid-template-columns: 1.6fr 1fr;
        gap: 16px;
        margin-bottom: 18px;
        width: 100%;
        box-sizing: border-box;
    }
    .cr-grid-mandays-notes {
        display: grid;
        grid-template-columns: 1fr 1.6fr;
        gap: 16px;
        width: 100%;
        box-sizing: border-box;
    }
    .cr-grid-status-ba {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
        width: 100%;
        box-sizing: border-box;
    }
    @media (max-width: 991px) {
        .cr-grid-info-doc,
        .cr-grid-mandays-notes,
        .cr-grid-status-ba {
            grid-template-columns: 1fr !important;
        }
    }
    .pm-filter-container {
        display: flex; align-items: stretch; width: 100%;
        background: #EAF2FB; border: 1px solid #CBDCEE;
        border-radius: 12px; overflow: hidden; margin-bottom: 1.5rem; padding: 0 !important;
    }
    .pm-filter-tab {
        flex: 1; display: flex; align-items: center; justify-content: center;
        padding: 0.75rem 1rem; font-size: 0.9rem; font-weight: 700;
        text-decoration: none; text-align: center; transition: all 0.15s ease;
        position: relative; cursor: pointer; border: none; background: transparent; color: #0B6EBD;
    }
    .pm-filter-tab.active { background: #0072D2 !important; color: #FFFFFF !important; box-shadow: none !important; }
    .pm-filter-tab:not(.active):not(.is-locked):hover { background: rgba(11,110,189,0.08) !important; }
    .pm-filter-tab.is-locked {
        background: #E2E8F0 !important;
        color: #94A3B8 !important;
        cursor: not-allowed !important;
    }
    .pm-filter-tab.is-locked:hover {
        background: #CBD5E1 !important;
        color: #64748B !important;
    }
    .pm-filter-tab.is-locked i,
    .pm-filter-tab.is-locked small {
        color: inherit !important;
    }
    .pm-filter-divider { width: 1px; background: #CBDCEE; flex-shrink: 0; }
</style>

<div style="font-family: 'Plus Jakarta Sans', sans-serif; color: #0F172A; width: 100%; box-sizing: border-box; padding-bottom: 3.5rem;">

    {{-- HEADER HALAMAN --}}
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 20px; flex-wrap: wrap; gap: 12px;">
        <div>
            <h1 id="pageHeaderTitle" style="font-size: 1.65rem; font-weight: 800; color: #0F172A; letter-spacing: -0.02em; margin: 0 0 3px; line-height: 1.2;">
                Detail Change Request
            </h1>
            <p style="font-size: 0.82rem; color: #64748B; margin: 0; font-weight: 400;">Melihat Data Lengkap CR</p>
        </div>
        @if($isPmUser && !$isVerificationLocked)
            <a href="{{ route('change-requests.verify', $changeRequest) }}"
               class="btn fw-bold d-inline-flex align-items-center gap-2 shadow-sm"
               style="background: #0072D2; color: #FFFFFF; border: none; border-radius: 10px; padding: 0.58rem 1.25rem; font-size: 0.86rem; text-decoration: none;">
                <i class="bi bi-clipboard2-check-fill"></i>
                <span>Verifikasi CR</span>
            </a>
        @endif
    </div>
    <div style="height: 1.5px; background: #E2E8F0; margin: 0 0 20px;"></div>

    @if(isset($errors) && $errors->any())
        <div class="alert alert-danger border-0 shadow-sm mb-3" style="background: #FEF2F2; color: #991B1B; border-left: 4px solid #DC2626 !important; border-radius: 10px;">
            <div class="fw-bold small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Gagal memperbarui data. Periksa kembali:</div>
            <ul class="mb-0 small ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════════════════
        RINGKASAN HEADER CR & STATUS ALUR (DI ATAS TAB NAVIGASI)
    ══════════════════════════════════════════════════════════════ --}}
    @php
        $badgeCfg = $changeRequest->statusBadgeConfig();
        $isInvoiceCompleted = $changeRequest->isAllInvoicesPaid() || $statusKey === 'selesai';
    @endphp
    <div style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 20px; padding: 24px; margin-bottom: 20px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02); width: 100%; box-sizing: border-box;">
        {{-- Top Identity Row --}}
        <div class="d-flex align-items-center gap-3 mb-3">
            <div class="d-flex align-items-center justify-content-center text-white fw-bold shadow-sm"
                 style="width: 44px; height: 44px; background: #007DFF; font-size: 1.35rem; border-radius: 12px; flex-shrink: 0;">
                {{ $firstChar }}
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <h3 class="fw-bold mb-0" style="color: #0F172A; font-size: 1.35rem; font-weight: 800; letter-spacing: -0.015em;">
                    {{ $crTitle }}
                </h3>
                <span class="badge px-3 py-1 fw-bold d-inline-flex align-items-center gap-1"
                      style="background: {{ $badgeCfg['bg'] }}; color: {{ $badgeCfg['color'] }}; border-radius: 999px; font-size: 0.72rem; font-weight: 700;">
                    <span style="width: 5px; height: 5px; border-radius: 50%; background: {{ $badgeCfg['color'] }};"></span>
                    <span>{{ $badgeCfg['text'] }}</span>
                </span>
            </div>
        </div>

        {{-- Metadata Sub-bar --}}
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <span style="font-size: 0.78rem; font-weight: 700; color: #475569; font-family: 'SF Mono', Monaco, Consolas, monospace;">
                    ID: &nbsp;<strong style="color: #0F172A;">{{ $crCode }}</strong>
                </span>
                <span class="px-3 py-1 fw-semibold d-inline-flex align-items-center gap-2"
                      style="border: 1px solid #E2E8F0; background: #F8FAFC; color: #475569; border-radius: 6px; font-size: 0.76rem; font-weight: 700;">
                    Prioritas: {{ $priorityLabel }}
                </span>
            </div>
            <div class="text-muted small d-flex align-items-center" style="gap: 0.4rem; font-size: 0.8rem; color: #64748B;">
                <i class="bi bi-calendar3" style="font-size: 0.82rem; color: #94A3B8;"></i>
                <span>Tanggal Pengajuan: <strong style="color: #0F172A; font-weight: 800;">{{ $headerTanggalPengajuan }}</strong></span>
            </div>
        </div>

        {{-- STATUS ALUR CR Card Utama --}}
        @include('partials.cr-status-bar', ['changeRequest' => $changeRequest])

        {{-- ── SUB-STATUS / PROGRESS PENGERJAAN TEKNIS (Hanya Tampil Jika Alur CR Sudah Sampai Development) ── --}}
        @if($currentStep >= 5)
        <div style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 12px; padding: 18px 24px; margin-top: 16px;">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 18px;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <div style="width: 28px; height: 28px; border-radius: 8px; background: #0084FF; color: #FFFFFF; display: flex; align-items: center; justify-content: center; font-size: 0.85rem;">
                        <i class="bi bi-code-slash"></i>
                    </div>
                    <div>
                        <div style="font-size: 0.84rem; font-weight: 800; color: #0F172A; text-transform: uppercase;">PROGRESS PENGERJAAN {{ strtoupper($pmStatusLabel) }}</div>
                        <div style="font-size: 0.72rem; color: #64748B;">Tahap teknis berjalan: <strong>{{ $pmStatusStep }} dari 5 sub-tahap aktif</strong></div>
                    </div>
                </div>
                <div style="display: flex; align-items: center; gap: 12px;">
                    <span style="font-size: 0.74rem; color: #64748B;"><i class="bi bi-clock me-1"></i>Est. Selesai: {{ $requestGoLive }}</span>
                    <span style="background: #0084FF; color: #FFFFFF; font-size: 0.74rem; font-weight: 700; padding: 4px 14px; border-radius: 9999px;">
                        {{ $pmStatusPct }} — {{ $pmStatusLabel }}
                    </span>
                </div>
            </div>

            <div style="position: relative; margin-top: 28px; margin-bottom: 4px;">
                <div style="position: absolute; top: 15px; left: 4%; right: 4%; height: 3px; background: #E2E8F0; z-index: 1;"></div>
                <div style="position: absolute; top: 15px; left: 4%; width: {{ $pmStatusLineWidth }}; height: 3px; background: #0084FF; z-index: 2; transition: width 0.3s ease;"></div>

                <div style="display: flex; justify-content: space-between; position: relative; z-index: 3;">
                    @php
                        $subLabels = [1 => 'Develop', 2 => 'SIT', 3 => 'UAT', 4 => 'Training', 5 => 'Go-Live'];
                    @endphp
                    @for($i = 1; $i <= 5; $i++)
                        @php
                            $isSubPast = ($i < $pmStatusStep);
                            $isSubCurrent = ($i === $pmStatusStep);
                        @endphp
                        <div style="display: flex; flex-direction: column; align-items: center; width: 60px;">
                            <div style="width: 30px; height: 30px; border-radius: 50%; 
                                @if($isSubPast || $isSubCurrent) background: #0084FF; color: #FFFFFF; font-weight: 700; 
                                @else background: #FFFFFF; border: 2px solid #CBD5E1; color: #94A3B8; font-weight: 600; @endif
                                display: flex; align-items: center; justify-content: center; font-size: 0.80rem;">
                                {{ $i }}
                            </div>
                            <span style="margin-top: 8px; font-size: 0.72rem; font-weight: {{ $isSubCurrent ? '800' : '600' }}; color: {{ $isSubCurrent ? '#0084FF' : '#64748B' }}; text-align: center;">
                                {{ $subLabels[$i] }}
                            </span>
                        </div>
                    @endfor
                </div>
            </div>
        </div>
        @endif
    </div>

    {{-- TAB NAVIGASI KHUSUS PM — HANYA MUNCUL SETELAH MASUK DEVELOPMENT --}}
    @if(!$isClientUser && $isStatusCrUnlocked)
    <div class="pm-filter-container" role="tablist" aria-label="Tab Detail CR">
        <button type="button" class="pm-filter-tab {{ $activeTab === 'detail' ? 'active' : '' }}" id="tabBtnDetail" onclick="switchDetailTab('detail')" role="tab" style="border-top-left-radius: 11px; border-bottom-left-radius: 11px;">
            <span>Detail Change Request</span>
        </button>
        <div class="pm-filter-divider"></div>
        <button type="button" class="pm-filter-tab {{ $activeTab === 'status' ? 'active' : '' }}" id="tabBtnStatus" onclick="switchDetailTab('status')" role="tab" style="border-top-right-radius: 11px; border-bottom-right-radius: 11px;">
            <span>Status CR</span>
        </button>
    </div>
    @endif

    {{-- ══════════════════════════════════════════════════════════════
        TAB PANEL 1: DETAIL CHANGE REQUEST (DENGAN SUB-STATUS)
    ══════════════════════════════════════════════════════════════ --}}
    <div id="tabPanel-detail" class="{{ (!$isClientUser && $activeTab !== 'detail') ? 'd-none' : '' }}">
        <div style="background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 20px; padding: 24px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.02); width: 100%; box-sizing: border-box;">

            {{-- INFORMASI CR & DOKUMEN --}}
            <div class="cr-grid-info-doc">
                <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; height: 100%;">
                    <div style="color: #94A3B8; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; margin-bottom: 18px;">INFORMASI CR</div>
                    <div style="display: grid; grid-template-columns: repeat(3, 1fr); row-gap: 18px; column-gap: 16px;">
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">NAMA PERUSAHAAN</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $companyName }}</div></div>
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">INISIAL KLIEN</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $clientInitial }}</div></div>
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">NAMA PIC</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $picName }}</div></div>
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">NAMA PROJECT</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $projectName }}</div></div>
                        <div style="grid-column: span 2;"><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">CR OWNER</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $crOwner }}</div></div>
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">TANGGAL PENGAJUAN</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $tanggalPengajuan }}</div></div>
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">REQUEST GO-LIVE</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $requestGoLive }}</div></div>
                        <div><div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700;">PRIORITAS CR</div><div style="color: #0F172A; font-size: 0.82rem; font-weight: 800;">{{ $priorityLabel }}</div></div>
                    </div>
                </div>
                <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; height: 100%;">
                    <div style="color: #94A3B8; font-size: 0.72rem; font-weight: 800; text-transform: uppercase; margin-bottom: 18px;">DOKUMEN</div>
                    <div style="margin-bottom: 18px;">
                        <div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700; margin-bottom: 8px;">DOKUMEN CR</div>
                        @if(!empty($changeRequest->dokumen_cr))
                        <a href="{{ route('change-requests.initial-file', $changeRequest) }}" target="_blank" rel="noopener noreferrer" style="color: #0284C7; font-size: 0.78rem; font-weight: 600;">{{ basename($changeRequest->dokumen_cr) }}</a>
                        @else <span class="text-muted small">-</span> @endif
                    </div>
                    <div>
                        <div style="color: #94A3B8; font-size: 0.65rem; font-weight: 700; margin-bottom: 8px;">SOLUTION PAPER</div>
                        @if(!empty($changeRequest->solution_paper_file))
                        <a href="{{ Storage::disk('public')->url($changeRequest->solution_paper_file) }}" target="_blank" rel="noopener noreferrer" style="color: #0284C7; font-size: 0.78rem; font-weight: 600;">{{ basename($changeRequest->solution_paper_file) }}</a>
                        @else <span class="text-muted small">-</span> @endif
                    </div>
                </div>
            </div>

            {{-- DESKRIPSI & MANDAYS --}}
            <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; margin-bottom: 18px; min-width: 0; overflow: hidden;">
                <div style="font-weight: 800; font-size: 0.88rem; margin-bottom: 12px; color: #0F172A;">Detail Deskripsi CR</div>
                @php
                    $rawDesc = (string) ($changeRequest->deskripsi ?: ($changeRequest->alasan ?: ''));
                    $safeDescHtml = \App\Models\ChangeRequest::sanitizeHtml($rawDesc);
                @endphp
                <div style="font-size: 0.80rem; color: #334155; line-height: 1.6; overflow-wrap: anywhere; word-break: break-word;">
                    @if(trim($rawDesc) === '')
                        <span class="text-muted">-</span>
                    @else
                        {!! $safeDescHtml !!}
                    @endif
                </div>
            </div>

            <div class="cr-grid-mandays-notes">
                <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; display: flex; flex-direction: column; justify-content: space-between;">
                    <div>
                        <div style="color: #64748B; font-size: 0.76rem; font-weight: 700; letter-spacing: 0.05em; text-transform: uppercase; margin-bottom: 16px;">ESTIMASI MANDAYS</div>
                        <div class="d-flex flex-column gap-3">
                            <div>
                                <div class="d-flex justify-content-between small mb-1" style="font-size: 0.8rem;">
                                    <span style="color: #475569; font-weight: 500;">Analisis</span>
                                    <span style="color: #0F172A; font-weight: 800;">{{ $mandaysAnalisis }} hari</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 999px; background: #E0F2FE;">
                                    <div class="progress-bar" style="width: {{ $totalMandays > 0 ? ($mandaysAnalisis / $totalMandays) * 100 : 0 }}%; background: #0284C7; border-radius: 999px;"></div>
                                </div>
                            </div>
                            <div>
                                <div class="d-flex justify-content-between small mb-1" style="font-size: 0.8rem;">
                                    <span style="color: #475569; font-weight: 500;">Development</span>
                                    <span style="color: #0F172A; font-weight: 800;">{{ $mandaysDevelopment }} hari</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 999px; background: #E0F2FE;">
                                    <div class="progress-bar" style="width: {{ $totalMandays > 0 ? ($mandaysDevelopment / $totalMandays) * 100 : 0 }}%; background: #0284C7; border-radius: 999px;"></div>
                                </div>
                            </div>
                            <div>
                                <div class="d-flex justify-content-between small mb-1" style="font-size: 0.8rem;">
                                    <span style="color: #475569; font-weight: 500;">Testing</span>
                                    <span style="color: #0F172A; font-weight: 800;">{{ $mandaysTesting }} hari</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 999px; background: #E0F2FE;">
                                    <div class="progress-bar" style="width: {{ $totalMandays > 0 ? ($mandaysTesting / $totalMandays) * 100 : 0 }}%; background: #2563EB; border-radius: 999px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-3 mt-3" style="border-top: 1px solid #F1F5F9;">
                        <span style="font-size: 0.88rem; color: #475569; font-weight: 500;">Total</span>
                        <span style="font-size: 0.95rem; color: #0F172A; font-weight: 800;">{{ $totalMandays }} hari kerja</span>
                    </div>
                </div>
                <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; display: flex; flex-direction: column; min-width: 0; overflow: hidden;">
                    <div style="font-weight: 800; font-size: 0.84rem; margin-bottom: 12px;">CR Notes / Catatan</div>
                    <div style="flex: 1; background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px; padding: 15px; color: #475569; font-size: 0.78rem; overflow-wrap: anywhere; word-break: break-word;">&ldquo;{{ $catatanPengajuan }}&rdquo;</div>
                    @if(!empty($changeRequest->catatan_revisi) || !empty($changeRequest->reject_reason))
                        <div class="mt-3 p-3" style="background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 10px; font-size: 0.78rem; color: #92400E;">
                            <div class="fw-bold mb-1"><i class="bi bi-arrow-counterclockwise me-1"></i>Catatan Revisi / Penolakan</div>
                            <div>{{ $changeRequest->catatan_revisi ?: $changeRequest->reject_reason }}</div>
                        </div>
                    @endif
                </div>
            </div>

            {{-- RIWAYAT PERUBAHAN STATUS --}}
            @php
                $statusLogs = $changeRequest->relationLoaded('statusLogs')
                    ? $changeRequest->statusLogs
                    : (\Illuminate\Support\Facades\Schema::hasTable('change_request_status_logs')
                        ? $changeRequest->statusLogs()->with('user')->get()
                        : collect());
            @endphp
            @if($statusLogs->isNotEmpty())
            <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 20px 22px; margin-top: 18px;">
                <div style="font-weight: 800; font-size: 0.84rem; color: #0F172A; margin-bottom: 14px; text-transform: uppercase;">
                    <i class="bi bi-clock-history text-primary me-1"></i> Riwayat Perubahan Status
                </div>
                <div class="d-flex flex-column gap-2">
                    @foreach($statusLogs as $log)
                        <div class="d-flex align-items-start justify-content-between gap-2 py-2 px-3" style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 8px; font-size: 0.78rem;">
                            <div>
                                <span class="fw-bold text-dark">{{ strtoupper(str_replace('_', ' ', $log->to_status)) }}</span>
                                @if($log->from_status)
                                    <span class="text-muted">(dari {{ strtoupper(str_replace('_', ' ', $log->from_status)) }})</span>
                                @endif
                                @if($log->user)
                                    <span class="text-muted">&bull; oleh <strong>{{ $log->user->name }}</strong></span>
                                @endif
                                @if($log->notes)
                                    <div class="text-muted mt-1">{{ $log->notes }}</div>
                                @endif
                            </div>
                            <span class="text-muted flex-shrink-0" style="font-size: 0.72rem;">{{ $log->created_at?->format('d M Y H:i') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

        </div>
    </div>

    {{-- ══════════════════════════════════════════════════════════════
        TAB PANEL 2: STATUS CR (UPDATE STATUS & BERITA ACARA WAJIB)
    ══════════════════════════════════════════════════════════════ --}}
    @if(!$isClientUser && $isStatusCrUnlocked)
    <div id="tabPanel-status" class="{{ $activeTab !== 'status' ? 'd-none' : '' }}">
        <div style="background: #F4F6F9; border: 1.5px solid #DCE6F1; border-radius: 18px; padding: 26px 28px;">
            <form id="formUpdateStatusCr" method="POST" action="{{ route('change-requests.update-status', $changeRequest) }}" enctype="multipart/form-data"
                  data-confirm-title="Konfirmasi Update Status CR"
                  data-confirm="Perubahan status pengerjaan beserta dokumen Berita Acara akan disimpan ke database. Lanjutkan?"
                  data-confirm-variant="success"
                  data-confirm-btn="Ya, Update Status"
                  onsubmit="return validateUpdateStatusForm(event)">
                @csrf

                <div class="cr-grid-status-ba">
                    <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 22px 24px;">
                        <div style="font-size: 0.85rem; font-weight: 800; color: #0F172A; text-transform: uppercase; margin-bottom: 16px;">UPDATE STATUS CR</div>
                        <div style="margin-bottom: 18px;">
                            <label style="font-size: 0.72rem; font-weight: 800; color: #64748B; text-transform: uppercase; margin-bottom: 8px; display: block;">Status Baru <span class="text-danger">*</span></label>
                            @php
                                $subStatusOptions = [
                                    ['value' => 'development', 'label' => 'Develop', 'step' => 1],
                                    ['value' => 'sit', 'label' => 'SIT', 'step' => 2],
                                    ['value' => 'uat', 'label' => 'UAT', 'step' => 3],
                                    ['value' => 'training', 'label' => 'Training', 'step' => 4],
                                    ['value' => 'golive', 'label' => 'GO-LIVE', 'step' => 5],
                                ];
                            @endphp
                            <select name="status" style="width: 100%; height: 42px; background: #FFFFFF; border: 1.5px solid #0098EA; border-radius: 8px; padding: 0 14px; font-weight: 600;">
                                @foreach($subStatusOptions as $opt)
                                    <option value="{{ $opt['value'] }}"
                                            @selected($pmStatusStep === $opt['step'])
                                            @if($opt['step'] < $pmStatusStep) disabled style="color: #94A3B8; background: #F1F5F9;" @endif>
                                        {{ $opt['label'] }} @if($opt['step'] < $pmStatusStep) (Selesai - Tidak dapat mundur) @elseif($opt['step'] === $pmStatusStep) (Status Saat Ini) @endif
                                    </option>
                                @endforeach
                            </select>
                            <div style="font-size: 0.73rem; color: #64748B; margin-top: 6px;">
                                <i class="bi bi-info-circle me-1 text-primary"></i>Alur status pengerjaan bersifat progresif maju dan tidak dapat dimundurkan ke tahap sebelumnya.
                            </div>
                        </div>
                    </div>

                    <div style="background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 12px; padding: 22px 24px; display: flex; flex-direction: column;">
                        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-1">
                            <div style="font-size: 0.85rem; font-weight: 800; color: #0F172A; text-transform: uppercase;">
                                UPLOAD BERITA ACARA <span class="text-danger">*</span>
                            </div>
                            <span class="badge" style="background: #FEE2E2; color: #DC2626; font-size: 0.68rem; font-weight: 700;">Wajib</span>
                        </div>
                        <input type="file" id="ba_file_input" name="berita_acara_file" accept=".pdf,.doc,.docx" style="display: none;" onchange="handleBaStatusFile(this)">
                        <div id="ba_upload_box" onclick="document.getElementById('ba_file_input').click()"
                             style="border: 1.5px dashed #93C5FD; background: #FFFFFF; border-radius: 10px; height: 120px; display: flex; flex-direction: column; align-items: center; justify-content: center; cursor: pointer; padding: 12px; text-align: center; transition: border-color 0.15s ease;">
                            <i class="bi bi-cloud-arrow-up fs-4 text-primary mb-1"></i>
                            <span id="ba_file_status_label" style="font-size: 0.8rem; color: #64748B; font-weight: 600;">
                                Klik untuk upload dokumen Berita Acara (Wajib)
                            </span>
                            <span style="font-size: 0.7rem; color: #94A3B8; margin-top: 2px;">Format: PDF, DOC, DOCX &bull; Maks. 5 MB</span>
                        </div>
                        @if(!empty($changeRequest->berita_acara_file))
                            <div class="mt-2 d-flex align-items-center justify-content-between gap-2" style="font-size: 0.72rem; color: #64748B;">
                                <span class="text-truncate">BA terakhir: <strong>{{ basename($changeRequest->berita_acara_file) }}</strong></span>
                                <a href="{{ Storage::disk('public')->url($changeRequest->berita_acara_file) }}" target="_blank" rel="noopener" class="fw-bold text-decoration-none flex-shrink-0" style="color: #0284C7;">
                                    <i class="bi bi-eye me-1"></i>Lihat
                                </a>
                            </div>
                        @endif
                    </div>
                </div>

                <div style="display: flex; justify-content: flex-end;">
                    @if($pmStatusStep >= 5)
                        <span class="badge px-3 py-2 fw-bold" style="background: #DCFCE7; color: #15803D; font-size: 0.8rem; border-radius: 8px;">
                            <i class="bi bi-check-circle-fill me-1"></i>Tahap teknis telah selesai (Go-Live / Selesai)
                        </span>
                    @elseif($isPmUser)
                        <button type="submit" style="background: #10B981; color: #FFFFFF; border: none; border-radius: 8px; padding: 10px 24px; font-weight: 700; cursor: pointer;">
                            Update Status CR
                        </button>
                    @else
                        <span class="badge px-3 py-2 fw-semibold" style="background: #F1F5F9; color: #64748B; font-size: 0.78rem; border-radius: 8px;">
                            Perubahan status teknis hanya dapat dilakukan oleh Project Manager (PM).
                        </span>
                    @endif
                </div>
            </form>
        </div>
    </div>
    @endif

</div>

<script>
    function handleBaStatusFile(input) {
        var label = document.getElementById('ba_file_status_label');
        var box = document.getElementById('ba_upload_box');
        if (!input || !input.files || !input.files[0]) {
            if (label) {
                label.textContent = 'Klik untuk upload dokumen Berita Acara (Wajib)';
                label.style.color = '#64748B';
            }
            if (box) box.style.borderColor = '#93C5FD';
            return;
        }
        var file = input.files[0];
        var ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!['pdf', 'doc', 'docx'].includes(ext)) {
            if (typeof window.showAppToast === 'function') {
                window.showAppToast('Format dokumen Berita Acara wajib PDF, DOC, atau DOCX.', 'error');
            }
            input.value = '';
            if (label) {
                label.textContent = 'Klik untuk upload dokumen Berita Acara (Wajib)';
                label.style.color = '#DC2626';
            }
            if (box) box.style.borderColor = '#DC2626';
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            if (typeof window.showAppToast === 'function') {
                window.showAppToast('Ukuran dokumen Berita Acara maksimal 5 MB.', 'error');
            }
            input.value = '';
            if (label) {
                label.textContent = 'Klik untuk upload dokumen Berita Acara (Wajib)';
                label.style.color = '#DC2626';
            }
            if (box) box.style.borderColor = '#DC2626';
            return;
        }
        if (label) {
            label.textContent = file.name;
            label.style.color = '#0F172A';
        }
        if (box) box.style.borderColor = '#10B981';
    }

    function validateUpdateStatusForm(event) {
        var fileInput = document.getElementById('ba_file_input');
        var box = document.getElementById('ba_upload_box');
        if (!fileInput || !fileInput.files || fileInput.files.length === 0) {
            if (event) event.preventDefault();
            if (typeof window.showAppToast === 'function') {
                window.showAppToast('Dokumen Berita Acara (PDF/DOC/DOCX) wajib diunggah setiap kali melakukan perubahan status!', 'error');
            }
            if (box) {
                box.style.borderColor = '#DC2626';
                box.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            return false;
        }
        return true;
    }

    function switchDetailTab(tabName) {
        var isUnlocked = {{ $isStatusCrUnlocked ? 'true' : 'false' }};
        if (tabName === 'status' && !isUnlocked) {
            tabName = 'detail';
        }

        ['detail', 'status'].forEach(function(t) {
            var btn = document.getElementById('tabBtn' + t.charAt(0).toUpperCase() + t.slice(1));
            var panel = document.getElementById('tabPanel-' + t);
            if (panel) {
                panel.classList.toggle('d-none', t !== tabName);
            }
            if (btn) {
                btn.classList.toggle('active', t === tabName);
            }
        });

        try {
            const url = new URL(window.location.href);
            url.searchParams.set('tab', tabName);
            window.history.replaceState({}, '', url.toString());
        } catch (e) {}
    }

    document.addEventListener('DOMContentLoaded', function () {
        let initialTab = '{{ $activeTab }}';
        const url = new URL(window.location.href);
        const q = url.searchParams.get('tab');
        if (q === 'status' && {{ $isStatusCrUnlocked ? 'true' : 'false' }}) {
            initialTab = 'status';
        } else if (q === 'detail') {
            initialTab = 'detail';
        }
        switchDetailTab(initialTab);
    });
</script>
@endsection