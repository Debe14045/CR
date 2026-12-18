@extends('layouts.app')

@section('title', 'Detail Change Request • ' . ($changeRequest->kode_cr ?: 'CR'))

@section('content')
@php
    use Illuminate\Support\Facades\Storage;

    $crTitle = $changeRequest->judul ?: 'Detail Change Request';
    $firstChar = strtoupper(substr($crTitle, 0, 1)) ?: 'C';
    $crCode = $changeRequest->kode_cr ?: '-';
    $statusKey = strtolower($changeRequest->status ?? '');

    $statusBadgeCfg = $changeRequest->statusBadgeConfig();

    $statusText = match($statusKey) {
        'validated', 'disetujui', 'quotation' => 'Menunggu Quotation',
        'development', 'dikerjakan' => 'Sedang Dikerjakan',
        'golive', 'selesai' => 'Selesai Go-Live',
        'ditolak', 'revision_needed' => 'Revisi Dibutuhkan',
        default => $statusBadgeCfg['text'],
    };

    $tglPengajuan = $changeRequest->tanggal_pengajuan ? $changeRequest->tanggal_pengajuan->format('d M Y') : ($changeRequest->created_at ? $changeRequest->created_at->format('d M Y') : '-');
    $tglHeader = $changeRequest->created_at ? $changeRequest->created_at->format('d M Y') : $tglPengajuan;
    $targetSelesai = $changeRequest->target_selesai ? $changeRequest->target_selesai->format('d M Y') : '-';

    // Ambil nama perusahaan secara konsisten
    $companyName = $changeRequest->klien ?: ($changeRequest->client?->company ?: '-');

    // Standardized Initial Generator (Sama persis dengan form Ajukan CR)
    $cleanName = trim(preg_replace('/^(pt\.?|cv\.?)\s+/i', '', $companyName));
    $words = preg_split('/\s+/', $cleanName);
    
    if (count($words) >= 2) {
        $clientInitial = strtoupper(substr($words[0], 0, 1) . substr($words[1], 0, 1));
    } elseif (!empty($words[0])) {
        $clientInitial = strtoupper(substr($words[0], 0, min(2, strlen($words[0]))));
    } else {
        $clientInitial = 'CR';
    }
    $firstPic = $changeRequest->client?->pics?->first();
    $clientEmail = $changeRequest->user?->email ?: ($firstPic?->email ?: ($changeRequest->client?->email ?: ''));
    $clientPhone = $changeRequest->user?->phone ?: ($firstPic?->phone ?: ($changeRequest->client?->phone ?: ''));
    $picName = $changeRequest->user?->name ?: ($changeRequest->owner_cr ?: '-');
    $projectName = $changeRequest->proyek_terkait ?: '-';
    $crOwner = $changeRequest->pic_sales ?: ($changeRequest->main_desk ?: ($changeRequest->nama_pm ?: '-'));
    $priority = $changeRequest->prioritas ? ucfirst($changeRequest->prioritas) : '-';

    $docUrl = $changeRequest->google_drive_url ?: null;
    if ($changeRequest->lampiran_pengajuan) {
        $initialFileUrl = route('change-requests.initial-file', $changeRequest);
        $initialFileName = basename($changeRequest->lampiran_pengajuan);
    } else {
        $initialFileUrl = null;
        $initialFileName = null;
    }
    $docName = $changeRequest->dokumen_cr_name ?: ($initialFileName ?: ($docUrl ? basename($docUrl) : null));
    $spFile = $changeRequest->solutionPaper?->solution_paper_file ?: null;
    $spFileUrl = $spFile && Storage::disk('public')->exists($spFile) ? Storage::url($spFile) : null;
    $solutionPaperUrl = $changeRequest->solution_paper_url ?: null;
    $spName = $changeRequest->solution_paper_name ?: ($spFile ? basename($spFile) : ($solutionPaperUrl ? basename($solutionPaperUrl) : null));

    $mandaysAnalisis = (float)($changeRequest->mindesk_analisis ?? 0);
    $mandaysDev = (float)($changeRequest->mindesk_development ?? 0);
    $mandaysTest = (float)($changeRequest->mindesk_testing ?? 0);
    $totalMandays = $mandaysAnalisis + $mandaysDev + $mandaysTest;
    $ratePerMandays = \App\Models\ChangeRequest::RATE_PER_MINDESK;
    $estimasiNilai = $changeRequest->saranHargaPenawaran();

    $catatanCR = $changeRequest->catatan_pengajuan ?: ($changeRequest->pesan_client ?: null);
    $alasanBg = $changeRequest->alasan ?: null;
    $deskripsiFull = $changeRequest->deskripsi ?: null;
    $dependensiNote = $changeRequest->solution_paper_note ?: ($changeRequest->solutionPaper?->notes ?: ($changeRequest->pesan_client ?: null));

    $currentStep = match($statusKey) {
        'diajukan' => 1,
        'awaiting_pm', 'analisa', 'dianalisis' => 2,
        'awaiting_pmh', 'revision_needed', 'ditolak' => 3,
        'validated', 'disetujui', 'quotation' => 4,
        'development', 'dikerjakan', 'sit', 'uat', 'training' => 5,
        'golive', 'selesai', 'invoicing', 'awaiting_golive_validation' => 6,
        default => 2,
    };
    $pctProgress = match($currentStep) {
        1 => 17, 2 => 34, 3 => 50, 4 => 67, 5 => 83, 6 => 100, default => 17,
    };
    $stepLabels = [
        1 => 'Diajukan',
        2 => 'Review PM',
        3 => 'Approval PM Head',
        4 => 'Quotation',
        5 => 'Development',
        6 => 'Invoice',
    ];

    // Quotation numbers (derived, not hardcoded)
    $createdYear = $changeRequest->created_at ? $changeRequest->created_at->format('Y') : date('Y');
    $nomorQuotation = 'QT-' . $createdYear . '-' . str_pad($changeRequest->id, 3, '0', STR_PAD_LEFT);
    $tglDibuat = $changeRequest->created_at ? $changeRequest->created_at->format('d M Y') : '-';
    $berlakuSampai = $changeRequest->created_at ? $changeRequest->created_at->copy()->addDays(30)->format('d M Y') : '-';

    $hargaPenawaran = $changeRequest->harga_penawaran !== null ? (float)$changeRequest->harga_penawaran : null;
    $totalPenawaranFinal = $hargaPenawaran ?? $estimasiNilai;
    $nilaiLayananAwal = $totalPenawaranFinal ? round($totalPenawaranFinal / 1.11) : 0;
    $ppnAwal = $totalPenawaranFinal ? ($totalPenawaranFinal - $nilaiLayananAwal) : 0;

    $subAnalisis = $mandaysAnalisis * $ratePerMandays;
    $subDev = $mandaysDev * $ratePerMandays;
    $subTest = $mandaysTest * $ratePerMandays;

    $invoices = $changeRequest->invoices ?? collect();
    $totalInvoiced = $invoices->sum('nominal');
    $totalPaid = $invoices->where('payment_status', 'paid')->sum('nominal');
    $totalPending = $totalInvoiced - $totalPaid;

    $canBeQuoted = $changeRequest->canBeQuoted();
    $isQuotationLocked = $changeRequest->isQuotationLocked();
    $isReadyInvoicing = $changeRequest->isReadyForInvoicing();

    $fmtIdr = fn($v) => 'Rp ' . number_format((float)$v, 0, ',', '.');
@endphp

<style>
    .cr-detail-container {
        border: 1px solid #CBD5E1;
        border-radius: 20px;
        background: #FFFFFF;
        box-shadow: 0 1px 3px rgba(0,0,0,0.02);
    }
    .cr-subcard {
        border: 1px solid #BAE6FD !important;
        border-radius: 16px !important;
        background: #FFFFFF;
        overflow: hidden;
    }
    .flow-bar-item { flex: 1; height: 4px; background: #E2E8F0; }
    .flow-bar-item.active { background: #0284C7; }
    .flow-bar-item.completed { background: #10B981; }
    .flow-step-box {
        border-radius: 10px;
        padding: 0.65rem 0.85rem;
        display: flex;
        align-items: center;
        gap: 0.65rem;
        transition: all 0.15s ease;
    }
    .doc-pill-box {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        background: #F0F9FF;
        border-radius: 8px;
        padding: 7px 14px;
        color: #0284C7;
        font-size: 0.84rem;
        font-weight: 600;
        text-decoration: none;
        transition: background 0.15s ease;
        max-width: 100%;
    }
    .doc-pill-box:hover { background: #E0F2FE; color: #0369A1; }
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
    
    /* Quotation Components Styling */
    .section-num-badge {
        width: 18px; height: 18px; border-radius: 4px;
        background: #0084FF; color: #FFFFFF;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 0.7rem; font-weight: 800; flex-shrink: 0;
    }
    .section-title-label {
        font-size: 0.76rem; letter-spacing: 0.05em; color: #334155; font-weight: 800; text-transform: uppercase;
    }
    .field-label-sm {
        font-size: 0.75rem; font-weight: 600; color: #334155; margin-bottom: 0.35rem; display: block;
    }
    .form-control-disabled-gray {
        background-color: #CBD5E1 !important; border: 1.5px solid #CBD5E1 !important;
        border-radius: 8px !important; font-size: 0.85rem !important; color: #1E293B !important;
        font-weight: 600 !important; height: 42px !important;
    }
    .form-control-white {
        background-color: #FFFFFF !important; border: 1.5px solid #CBD5E1 !important;
        border-radius: 8px !important; font-size: 0.85rem !important; color: #1E293B !important;
        height: 42px !important;
    }
    .form-select-custom {
        border: 1.5px solid #CBD5E1 !important; border-radius: 8px !important;
        font-size: 0.85rem !important; color: #1E293B !important; height: 42px !important;
    }
    .termin-table th {
        background: #F8FAFC !important; font-size: 0.72rem !important; text-transform: uppercase !important;
        letter-spacing: 0.04em !important; color: #64748B !important; padding: 0.85rem 1rem !important;
        border-bottom: 1.5px solid #E2E8F0 !important; vertical-align: middle;
    }
    .termin-table td {
        padding: 1rem !important; font-size: 0.84rem !important;
        border-bottom: 1px solid #F1F5F9 !important; vertical-align: middle; background: #FFFFFF;
    }
    .termin-no-badge {
        width: 28px; height: 28px; border-radius: 50%; border: 1px solid #CBD5E1;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 0.8rem; font-weight: 600; color: #64748B; background: #FFFFFF;
    }
</style>

<div class="page-shell pb-5">

    <div class="mb-3">
        <h1 class="fw-bold mb-1" id="pageHeaderTitle" style="color: #0F172A; font-size: 2rem; font-weight: 800; letter-spacing: -0.02em; line-height: 1.2;">
            {{ $isQuotationLocked ? 'Detail Change Request' : 'Quotation' }}
        </h1>
        <p class="text-muted mb-0" style="font-size: 0.86rem; color: #64748B;">Melihat Data Lengkap CR</p>
    </div>

    {{-- ============ RINGKASAN HEADER CR & STATUS ALUR (DI ATAS TAB) ============ --}}
    <div class="cr-detail-container p-4 mb-4">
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
                      style="background: {{ $statusBadgeCfg['bg'] }}; color: {{ $statusBadgeCfg['color'] }}; border-radius: 999px; font-size: 0.72rem; font-weight: 700; letter-spacing: 0.02em;">
                    <span style="width: 5px; height: 5px; border-radius: 50%; background: {{ $statusBadgeCfg['color'] }};"></span>
                    {{ $statusBadgeCfg['text'] }}
                </span>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pb-3 mb-3 border-bottom">
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <span style="font-size: 0.78rem; font-weight: 700; color: #475569; font-family: 'SF Mono', Monaco, Consolas, monospace;">
                    ID: &nbsp;<strong style="color: #0F172A;">{{ $crCode }}</strong>
                </span>
                <span class="px-3 py-1 fw-semibold d-inline-flex align-items-center gap-2"
                      style="border: 1px solid #E2E8F0; background: #F8FAFC; color: #475569; border-radius: 6px; font-size: 0.76rem; font-weight: 700;">
                    Prioritas: {{ $priority }}
                </span>
            </div>
            <div class="text-muted small d-flex align-items-center gap-1.5" style="font-size: 0.8rem; color: #64748B;">
                <i class="bi bi-calendar3" style="font-size: 0.82rem; color: #94A3B8;"></i>
                <span>Tanggal Pengajuan: <strong style="color: #0F172A; font-weight: 800;">{{ $tglHeader }}</strong></span>
            </div>
        </div>

        @include('partials.cr-status-bar', ['changeRequest' => $changeRequest])
    </div>

    <div class="pm-filter-container" role="tablist" aria-label="Tab Detail CR">
        <button type="button" class="pm-filter-tab" id="tabBtnDetail" onclick="switchCrTab('detail')" role="tab" aria-selected="false" style="border-top-left-radius: 11px; border-bottom-left-radius: 11px;">
            <span>Detail Change Request</span>
            <i class="bi bi-check2 ms-1" style="font-size: 1.15rem; color: #0072D2; font-weight: bold;"></i>
        </button>
        <div class="pm-filter-divider" id="divDetailQuot"></div>
        @if($isQuotationLocked)
            <button type="button" class="pm-filter-tab is-locked" id="tabBtnQuotation" disabled aria-disabled="true" role="tab" aria-selected="false"
                    title="Quotation telah disimpan dan terkunci">
                <i class="bi bi-lock-fill" style="font-size: 0.84rem; margin-right: 5px;"></i>
                <span>Quotation <small style="font-weight: 700;">(Terkunci)</small></span>
            </button>
        @else
            <button type="button" class="pm-filter-tab active" id="tabBtnQuotation" onclick="switchCrTab('quotation')" role="tab" aria-selected="true">
                <span>Quotation</span>
                <span style="color: #EF4444; font-weight: 800; margin-left: 2px;">*</span>
            </button>
        @endif
        <div class="pm-filter-divider" id="divQuotPay"></div>
        @if(!$isReadyInvoicing)
            <button type="button" class="pm-filter-tab is-locked" id="tabBtnPayment" onclick="notifyPaymentLocked()" role="tab"
                    title="Halaman belum bisa dibuka, baru dapat diakses setelah CR selesai atau setelah Go-Live"
                    style="border-top-right-radius: 11px; border-bottom-right-radius: 11px;">
                <i class="bi bi-lock-fill" style="font-size: 0.84rem; margin-right: 5px;"></i>
                <span>Data Pembayaran &amp; GR <small style="font-weight: 700;">(Terkunci)</small></span>
            </button>
        @else
            <button type="button" class="pm-filter-tab" id="tabBtnPayment" onclick="switchCrTab('payment')" role="tab" aria-selected="false" style="border-top-right-radius: 11px; border-bottom-right-radius: 11px;">
                <span>Data Pembayaran &amp; GR</span>
            </button>
        @endif
    </div>

    {{-- ============ TAB: DETAIL ============ --}}
    <div id="tabContentDetail" class="cr-detail-container p-4 p-md-5 mb-4">

        <div class="row g-4 mb-4">
            <div class="col-lg-6 col-12">
                <div class="cr-subcard p-4 h-100">
                    <div class="fw-bold mb-3 text-uppercase" style="font-size: 0.76rem; letter-spacing: 0.05em; color: #64748B; font-weight: 700;">
                        INFORMASI CR
                    </div>
                    <div class="row g-3">
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">NAMA PERUSAHAAN</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $companyName }}</div>
                        </div>
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">INISIAL KLIEN</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $clientInitial }}</div>
                        </div>
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">NAMA PIC</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $picName }}</div>
                        </div>
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">NAMA PROJECT</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $projectName }}</div>
                        </div>
                        <div class="col-8">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">CR OWNER</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $crOwner }}</div>
                        </div>
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">TANGGAL PENGAJUAN</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $tglPengajuan }}</div>
                        </div>
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">REQUEST GO-LIVE</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $targetSelesai }}</div>
                        </div>
                        <div class="col-4">
                            <div class="text-uppercase" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">PRIORITAS CR</div>
                            <div class="fw-bold mt-1" style="font-size: 0.9rem; color: #0C4A6E; font-weight: 800;">{{ $priority }}</div>
                        </div>
                    </div>
                    @if($changeRequest->client)
                        <div class="mt-3 pt-3" style="border-top: 1px solid #F1F5F9; font-size: 0.8rem; color: #64748B;">
                            <span class="fw-bold" style="color:#0C4A6E;">Kontak klien:</span>
                            {{ $clientEmail ?: '-' }}
                            @if($clientPhone) &bull; {{ $clientPhone }} @endif
                        </div>
                    @endif
                </div>
            </div>
            <div class="col-lg-6 col-12">
                <div class="cr-subcard p-4 h-100">
                    <div class="fw-bold mb-3 text-uppercase" style="font-size: 0.76rem; letter-spacing: 0.05em; color: #64748B; font-weight: 700;">
                        DOKUMEN
                    </div>
                    <div class="d-flex flex-column gap-3">
                        <div>
                            <div class="text-uppercase mb-1" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">DOKUMEN CR</div>
                            @if($docUrl)
                                <a href="{{ $docUrl }}" target="_blank" rel="noopener" class="doc-pill-box">
                                    <i class="bi bi-file-earmark-text"></i>
                                    <span class="text-truncate">{{ $docName ?: $docUrl }}</span>
                                </a>
                            @elseif($initialFileUrl)
                                <a href="{{ $initialFileUrl }}" class="doc-pill-box">
                                    <i class="bi bi-paperclip"></i>
                                    <span class="text-truncate">{{ $initialFileName }}</span>
                                </a>
                            @else
                                <div class="fw-bold mt-1" style="font-size: 0.95rem; color: #64748B;">-</div>
                            @endif
                        </div>
                        <div>
                            <div class="text-uppercase mb-1" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">SOLUTION PAPER</div>
                            @if($spFileUrl)
                                <a href="{{ $spFileUrl }}" target="_blank" rel="noopener" class="doc-pill-box">
                                    <i class="bi bi-file-earmark-code"></i>
                                    <span class="text-truncate">{{ basename($spFile) }}</span>
                                </a>
                            @elseif($solutionPaperUrl)
                                <a href="{{ $solutionPaperUrl }}" target="_blank" rel="noopener" class="doc-pill-box">
                                    <i class="bi bi-file-earmark-code"></i>
                                    <span class="text-truncate">{{ $solutionPaperUrl }}</span>
                                </a>
                            @else
                                <div class="fw-bold mt-1" style="font-size: 0.95rem; color: #64748B;">-</div>
                            @endif
                        </div>
                        @if($changeRequest->berita_acara_file)
                            <div>
                                <div class="text-uppercase mb-1" style="font-size: 0.68rem; font-weight: 700; color: #64748B;">BERITA ACARA (BA)</div>
                                <div class="text-muted small" style="font-size: 0.82rem;">
                                    No: <strong>{{ $changeRequest->berita_acara_no ?: '-' }}</strong>
                                    &bull; Tgl: <strong>{{ $changeRequest->berita_acara_date ? $changeRequest->berita_acara_date->format('d M Y') : '-' }}</strong>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        <div class="cr-subcard p-4 mb-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div class="d-flex align-items-center gap-2">
                    <i class="bi bi-file-earmark-text" style="color: #0284C7; font-size: 1.1rem;"></i>
                    <h5 class="fw-bold mb-0 text-dark" style="font-size: 0.95rem; font-weight: 800;">Detail Deskripsi CR</h5>
                </div>
            </div>
            <div class="text-secondary" style="font-size: 0.84rem; line-height: 1.65; color: #334155 !important; overflow-wrap: anywhere; word-break: break-word;">
                @php
                    $deskripsiKonten = (string) ($changeRequest->deskripsi ?: ($changeRequest->alasan ?: ''));
                    $decodedKonten = html_entity_decode($deskripsiKonten, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                    $hasHtmlKonten = $decodedKonten !== strip_tags($decodedKonten);
                    if ($hasHtmlKonten) {
                        $safeKontenHtml = strip_tags($decodedKonten, '<p><br><b><strong><i><em><u><s><ul><ol><li><span><div><h1><h2><h3><h4><h5><h6><table><thead><tbody><tr><th><td><a><img><blockquote><pre><code><hr>');
                        $safeKontenHtml = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $safeKontenHtml);
                        $safeKontenHtml = preg_replace('/href\s*=\s*(["\'])\s*javascript:.*?\1/i', 'href="#"', $safeKontenHtml);
                    }
                @endphp
                @if (trim($deskripsiKonten))
                    @if ($hasHtmlKonten)
                        {!! $safeKontenHtml !!}
                    @else
                        {!! nl2br(e($deskripsiKonten)) !!}
                    @endif
                @else
                    <div class="fw-bold text-muted" style="font-size: 0.95rem; color: #64748B;">-</div>
                @endif
            </div>
        </div>


        <div class="row g-4">
            <div class="col-lg-6 col-12">
                <div class="cr-subcard p-4 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="fw-bold mb-3 text-uppercase" style="font-size: 0.76rem; letter-spacing: 0.05em; color: #64748B; font-weight: 700;">
                            ESTIMASI MANDAYS
                        </div>
                        <div class="d-flex flex-column gap-3">
                            <div>
                                <div class="d-flex justify-content-between small mb-1" style="font-size: 0.8rem;">
                                    <span style="color: #475569; font-weight: 500;">Analisis</span>
                                    <span style="color: #0F172A; font-weight: 800;">{{ rtrim(rtrim(number_format($mandaysAnalisis, 2, ',', '.'), '0'), ',') }} hari</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 999px; background: #E0F2FE;">
                                    <div class="progress-bar" style="width: {{ $totalMandays > 0 ? ($mandaysAnalisis / $totalMandays) * 100 : 0 }}%; background: #0284C7; border-radius: 999px;"></div>
                                </div>
                            </div>
                            <div>
                                <div class="d-flex justify-content-between small mb-1" style="font-size: 0.8rem;">
                                    <span style="color: #475569; font-weight: 500;">Development</span>
                                    <span style="color: #0F172A; font-weight: 800;">{{ rtrim(rtrim(number_format($mandaysDev, 2, ',', '.'), '0'), ',') }} hari</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 999px; background: #E0F2FE;">
                                    <div class="progress-bar" style="width: {{ $totalMandays > 0 ? ($mandaysDev / $totalMandays) * 100 : 0 }}%; background: #0284C7; border-radius: 999px;"></div>
                                </div>
                            </div>
                            <div>
                                <div class="d-flex justify-content-between small mb-1" style="font-size: 0.8rem;">
                                    <span style="color: #475569; font-weight: 500;">Testing</span>
                                    <span style="color: #0F172A; font-weight: 800;">{{ rtrim(rtrim(number_format($mandaysTest, 2, ',', '.'), '0'), ',') }} hari</span>
                                </div>
                                <div class="progress" style="height: 6px; border-radius: 999px; background: #E0F2FE;">
                                    <div class="progress-bar" style="width: {{ $totalMandays > 0 ? ($mandaysTest / $totalMandays) * 100 : 0 }}%; background: #2563EB; border-radius: 999px;"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-3 mt-3" style="border-top: 1px solid #F1F5F9;">
                        <span style="font-size: 0.88rem; color: #475569; font-weight: 500;">Total</span>
                        <span style="font-size: 0.95rem; color: #0F172A; font-weight: 800;">{{ rtrim(rtrim(number_format($totalMandays, 2, ',', '.'), '0'), ',') }} hari kerja</span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 mt-2" style="border-top: 1px solid #F1F5F9;">
                        <span style="font-size: 0.88rem; color: #475569; font-weight: 500;">Estimasi Nilai ({{ $fmtIdr($ratePerMandays) }}/md)</span>
                        <span style="font-size: 1rem; color: #16A34A; font-weight: 800;">{{ $fmtIdr($estimasiNilai) }}</span>
                    </div>
                    @if($totalMandays == 0)
                        <div class="text-muted small mt-2" style="font-size: 0.76rem;">Belum ada estimasi man-days yang diinput PM.</div>
                    @endif
                </div>
            </div>
            <div class="col-lg-6 col-12">
                <div class="cr-subcard p-4 h-100 d-flex flex-column">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <i class="bi bi-chat-square-text" style="color: #0C4A6E; font-size: 0.95rem;"></i>
                        <span class="fw-bold text-uppercase" style="font-size: 0.76rem; letter-spacing: 0.05em; color: #0C4A6E; font-weight: 800;">
                            CR Notes / Catatan
                        </span>
                    </div>
                    <div class="p-4 flex-grow-1 d-flex align-items-center justify-content-center" style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 12px; min-width: 0; overflow: hidden;">
                        @if($catatanCR)
                            <p class="mb-0" style="font-size: 0.85rem; line-height: 1.65; color: #0C4A6E; overflow-wrap: anywhere; word-break: break-word; width: 100%;">&ldquo;{{ $catatanCR }}&rdquo;</p>
                        @else
                            <p class="mb-0 text-muted" style="font-size: 0.83rem;">Belum ada catatan untuk CR ini.</p>
                        @endif
                    </div>
                    @if($changeRequest->catatan_revisi)
                        <div class="mt-3 p-3" style="background: #FFF1F2; border: 1px solid #FECDD3; border-radius: 10px; font-size: 0.82rem; color: #991B1B;">
                            <strong>Catatan Revisi:</strong> {{ $changeRequest->catatan_revisi }}
                        </div>
                    @endif
                    @if($changeRequest->catatan_approval)
                        <div class="mt-2 p-3" style="background: #F0FDF4; border: 1px solid #BBF7D0; border-radius: 10px; font-size: 0.82rem; color: #065F46;">
                            <strong>Catatan Approval:</strong> {{ $changeRequest->catatan_approval }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

    </div>

    {{-- ============ TAB 2: QUOTATION ============ --}}
    <div id="tabContentQuotation" class="cr-detail-container p-4 p-md-5 mb-4">

        <form method="POST" action="{{ route('change-requests.quotation.save', $changeRequest->id ?: 1) }}" enctype="multipart/form-data" id="presalesQuotationForm">
            @csrf
            <input type="hidden" name="harga_penawaran" id="formHargaPenawaran" value="{{ $hargaPenawaran }}">
            <input type="hidden" name="biaya_pengerjaan" id="formBiayaPengerjaan" value="0">
            <input type="hidden" name="termins_json" id="formTerminsJson" value="">

            {{-- RINGKASAN INFORMASI REFERENSI (Non-Input: Nomor Quotation, Perusahaan, PIC & Mandays) --}}
            <div class="row g-3 mb-4">
                {{-- Kiri: Info Quotation & Klien --}}
                <div class="col-lg-6 col-12">
                    <div class="p-3 p-md-4 h-100" style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 14px;">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="text-uppercase fw-bold" style="font-size: 0.72rem; letter-spacing: 0.06em; color: #64748B;">
                                <i class="bi bi-file-earmark-text me-1 text-primary"></i>Informasi Quotation &amp; Klien
                            </span>
                            <span class="badge font-monospace" style="background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; font-size: 0.76rem; font-weight: 800; padding: 0.38rem 0.65rem; border-radius: 8px;">
                                {{ $nomorQuotation }}
                            </span>
                        </div>
                        <div class="row g-3">
                            <div class="col-sm-4 col-12">
                                <div class="text-uppercase" style="font-size: 0.66rem; font-weight: 700; color: #94A3B8; letter-spacing: 0.04em;">Nomor Quotation</div>
                                <div class="fw-bold mt-1 font-monospace" style="font-size: 0.88rem; color: #0F172A;">{{ $nomorQuotation }}</div>
                            </div>
                            <div class="col-sm-4 col-6">
                                <div class="text-uppercase" style="font-size: 0.66rem; font-weight: 700; color: #94A3B8; letter-spacing: 0.04em;">Nama Perusahaan (PT)</div>
                                <div class="fw-bold mt-1 text-truncate" style="font-size: 0.88rem; color: #0F172A;" title="{{ $companyName }}">{{ $companyName }}</div>
                            </div>
                            <div class="col-sm-4 col-6">
                                <div class="text-uppercase" style="font-size: 0.66rem; font-weight: 700; color: #94A3B8; letter-spacing: 0.04em;">Nama PIC</div>
                                <div class="fw-bold mt-1 text-truncate" style="font-size: 0.88rem; color: #0F172A;" title="{{ $picName }}">{{ $picName }}</div>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Kanan: Info Estimasi Mandays --}}
                <div class="col-lg-6 col-12">
                    <div class="p-3 p-md-4 h-100" style="background: #F0F9FF; border: 1px solid #BAE6FD; border-radius: 14px;">
                        <div class="d-flex align-items-center justify-content-between mb-3">
                            <span class="text-uppercase fw-bold" style="font-size: 0.72rem; letter-spacing: 0.06em; color: #0369A1;">
                                <i class="bi bi-clock-history me-1"></i>Estimasi Mandays
                            </span>
                            <span class="badge" style="background: #0284C7; color: #FFFFFF; font-size: 0.75rem; font-weight: 800; padding: 0.38rem 0.7rem; border-radius: 8px;">
                                Total: {{ rtrim(rtrim(number_format($totalMandays, 2, ',', '.'), '0'), ',') }} MD
                            </span>
                        </div>
                        <div class="row g-2">
                            <div class="col-3">
                                <div class="p-2 text-center" style="background: #FFFFFF; border: 1px solid #E0F2FE; border-radius: 10px;">
                                    <div class="text-uppercase" style="font-size: 0.64rem; font-weight: 700; color: #64748B;">Analisis</div>
                                    <div class="fw-bold mt-1" style="font-size: 0.92rem; color: #0F172A;">{{ rtrim(rtrim(number_format($mandaysAnalisis, 2, ',', '.'), '0'), ',') }} <span style="font-size: 0.72rem; font-weight: 600; color: #64748B;">hari</span></div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="p-2 text-center" style="background: #FFFFFF; border: 1px solid #E0F2FE; border-radius: 10px;">
                                    <div class="text-uppercase" style="font-size: 0.64rem; font-weight: 700; color: #64748B;">Development</div>
                                    <div class="fw-bold mt-1" style="font-size: 0.92rem; color: #0F172A;">{{ rtrim(rtrim(number_format($mandaysDev, 2, ',', '.'), '0'), ',') }} <span style="font-size: 0.72rem; font-weight: 600; color: #64748B;">hari</span></div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="p-2 text-center" style="background: #FFFFFF; border: 1px solid #E0F2FE; border-radius: 10px;">
                                    <div class="text-uppercase" style="font-size: 0.64rem; font-weight: 700; color: #64748B;">Testing</div>
                                    <div class="fw-bold mt-1" style="font-size: 0.92rem; color: #0F172A;">{{ rtrim(rtrim(number_format($mandaysTest, 2, ',', '.'), '0'), ',') }} <span style="font-size: 0.72rem; font-weight: 600; color: #64748B;">hari</span></div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="p-2 text-center" style="background: #E0F2FE; border: 1px solid #7DD3FC; border-radius: 10px;">
                                    <div class="text-uppercase" style="font-size: 0.64rem; font-weight: 800; color: #0369A1;">Total</div>
                                    <div class="fw-bold mt-1" style="font-size: 0.92rem; color: #0369A1;">{{ rtrim(rtrim(number_format($totalMandays, 2, ',', '.'), '0'), ',') }} <span style="font-size: 0.72rem; font-weight: 700;">hari</span></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 1. JADWAL & PENGIRIMAN QUOTATION --}}
            @php
                $todayWib = \Carbon\Carbon::now('Asia/Jakarta')->format('Y-m-d');
                $validUntilDefaultWib = \Carbon\Carbon::now('Asia/Jakarta')->addDays(30)->format('Y-m-d');
            @endphp
            <div class="mb-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="section-num-badge">1</span>
                    <span class="section-title-label">JADWAL &amp; PENGIRIMAN QUOTATION</span>
                </div>
                <div class="row g-3 align-items-start">
                    <div class="col-lg-3 col-md-6 col-12">
                        <label class="field-label-sm">Tanggal Dibuat</label>
                        <input type="date" id="quotationCreatedDate" class="form-control form-control-white"
                               value="{{ $todayWib }}" min="{{ $todayWib }}"
                               onchange="syncQuotationDates(this)" oninput="syncQuotationDates(this)">
                    </div>
                    <div class="col-lg-3 col-md-6 col-12">
                        <label class="field-label-sm">Berlaku Sampai</label>
                        <input type="date" id="quotationValidUntilDate" class="form-control form-control-white"
                               value="{{ $validUntilDefaultWib }}" min="{{ $todayWib }}"
                               onchange="syncQuotationDates(this)" oninput="syncQuotationDates(this)">
                    </div>
                    @php
                        $oldMetode = old('metode_pengiriman', 'email');
                        $isWhatsappOld = $oldMetode === 'whatsapp';
                    @endphp
                    <div class="col-lg-3 col-md-6 col-12">
                        <label class="field-label-sm">Metode Pengiriman<span class="text-danger">*</span></label>
                        <select name="metode_pengiriman" class="form-select form-select-custom bg-white" id="metodePengirimanSelect" onchange="onDeliveryMethodChange(this.value)">
                            <option value="email" {{ $oldMetode === 'email' ? 'selected' : '' }}>Email</option>
                            <option value="whatsapp" {{ $oldMetode === 'whatsapp' ? 'selected' : '' }}>WhatsApp Business</option>
                            <option value="portal" {{ $oldMetode === 'portal' ? 'selected' : '' }}>Client Portal</option>
                        </select>
                    </div>
                    <div class="col-lg-3 col-md-6 col-12">
                        <label class="field-label-sm" id="tujuanPengirimanLabel">{{ $isWhatsappOld ? 'Nomor HP Tujuan' : 'Alamat Email Tujuan' }}<span class="text-danger">*</span></label>
                        <input type="{{ $isWhatsappOld ? 'tel' : 'email' }}"
                               name="tujuan_pengiriman"
                               id="tujuanPengirimanInput"
                               required
                               class="form-control form-control-white @error('tujuan_pengiriman') is-invalid @enderror"
                               value="{{ old('tujuan_pengiriman', '') }}"
                               maxlength="{{ $isWhatsappOld ? 19 : 255 }}"
                               placeholder="{{ $isWhatsappOld ? ($clientPhone ?: '0812-3456-7890') : ($clientEmail ?: 'contoh@perusahaan.com') }}"
                               data-default-email="{{ $clientEmail }}"
                               data-default-phone="{{ $clientPhone }}"
                               onkeydown="handleTujuanKeydown(event)"
                               oninput="handleTujuanInput(this)"
                               onblur="validateTujuanPengirimanInput()">
                        <div class="text-danger small mt-1" id="tujuanPengirimanError" style="display: {{ $errors->has('tujuan_pengiriman') ? 'block' : 'none' }}; font-size: 0.74rem;">
                            {{ $errors->first('tujuan_pengiriman') ?: 'Format alamat email tidak valid (contoh: nama@perusahaan.com).' }}
                        </div>
                    </div>
                </div>
            </div>

            {{-- 2. PENAWARAN HARGA & DOKUMEN QUOTATION --}}
            <div class="mb-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="section-num-badge">2</span>
                    <span class="section-title-label">PENAWARAN HARGA &amp; DOKUMEN QUOTATION</span>
                </div>

                {{-- Total Harga Penawaran & Dokumen Quotation Sejajar 1 Baris --}}
                <div class="row g-3 align-items-start">
                    <div class="col-lg-6 col-12">
                        <label class="field-label-sm fw-bold" style="font-size: 0.85rem; color: #0F172A;">
                            Total Harga Penawaran <span class="text-danger">*</span>
                        </label>
                        <input type="text" id="totalHargaField" class="form-control form-control-white fw-bold"
                               value="{{ ($hargaPenawaran && $hargaPenawaran > 0) ? $fmtIdr($hargaPenawaran) : '' }}"
                               onfocus="if(this.value === 'Rp 0' || this.value === '0') this.value = '';"
                               onblur="if(this.value === 'Rp 0' || this.value === '0') this.value = '';"
                               oninput="onTotalHargaChange(this)"
                               placeholder="Contoh: 200000000"
                               style="font-size: 1.1rem; color: #0072D2; height: 50px !important; padding: 0 1rem; border: 2px solid #0072D2 !important; border-radius: 10px !important;">
                        <div class="form-text text-muted small mt-1" style="font-size: 0.76rem;">
                            <i class="bi bi-info-circle me-1 text-primary"></i>Ketik total penawaran (misal: <strong>200000000</strong>). Nominal ini menjadi batas maksimal dan acuan persentase termin.
                        </div>
                    </div>
                    <div class="col-lg-6 col-12">
                        <label class="field-label-sm fw-bold" style="font-size: 0.85rem; color: #0F172A;">
                            Dokumen Quotation <span class="text-danger">*</span>
                        </label>
                        <div class="d-flex align-items-center gap-2 px-2" style="border: 1.5px solid #CBD5E1; border-radius: 10px; background: #FFFFFF; height: 50px;">
                            <button type="button" class="btn text-white d-flex align-items-center gap-1 px-3 py-1.5 flex-shrink-0"
                                    style="background: #0B2545; border-radius: 7px; font-size: 0.8rem; font-weight: 700; border: none;"
                                    onclick="document.getElementById('dokumenFileInput').click();">
                                <i class="bi bi-upload me-1"></i> Pilih File
                            </button>
                            <input type="file" id="dokumenFileInput" name="quotation_file" accept=".pdf" style="display: none;" onchange="onFileSelected(this)">
                            <span id="dokumenFileName" class="text-muted small ms-1 text-truncate" style="font-size: 0.82rem;">Tidak ada file yang dipilih</span>
                        </div>
                        <div class="form-text text-muted small mt-1" style="font-size: 0.76rem;">
                            <i class="bi bi-file-earmark-pdf me-1 text-danger"></i>Unggah dokumen quotation resmi berformat PDF (maks. 5 MB).
                        </div>
                    </div>
                </div>
            </div>

            {{-- 3. TERMIN OF PAYMENT (SKEMA TAHAPAN PEMBAYARAN) --}}
            <div class="mb-4">
                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-num-badge">3</span>
                        <span class="section-title-label">TERMIN OF PAYMENT (SKEMA TAHAPAN PEMBAYARAN)</span>
                    </div>
                    <button type="button" class="btn text-white fw-bold px-3 py-1.5 shadow-sm" style="background: #22C55E; border-radius: 8px; font-size: 0.82rem; border: none;" onclick="openAddTerminModal()">
                        <i class="bi bi-plus-lg"></i> Tambah Termin
                    </button>
                </div>
                <div class="table-responsive" style="border: 1px solid #E2E8F0; border-radius: 12px; background: #FFFFFF;">
                    <table class="table mb-0 align-middle termin-table">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 60px;">NO</th>
                                <th>TERMIN OF PAYMENT</th>
                                <th>KETERANGAN / MILESTONE DELIVERABLE</th>
                                <th class="text-end">NOMINAL (IDR)</th>
                                <th class="text-center" style="width: 185px;">AKSI</th>
                            </tr>
                        </thead>
                        <tbody id="terminTableBody">
                            {{-- Diisi dinamis via JavaScript --}}
                        </tbody>
                    </table>
                    <div class="d-flex justify-content-between align-items-center px-4 py-3 flex-wrap gap-2" style="background: #FFFFFF; border-top: 1px solid #E2E8F0;">
                        <div id="terminAllocationStatus"></div>
                        <div class="d-flex align-items-center">
                            <div class="fw-bold me-3" style="font-size: 0.86rem; color: #334155;">Subtotal Termin (<span id="milestoneCountText">0</span> Milestone):</div>
                            <div class="fw-bold" id="milestoneSubtotalText" style="font-size: 1.05rem; color: #0F172A;">Rp 0</div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- RINGKASAN HARGA FINAL (Di bawah Termin) --}}
            <div class="row justify-content-end mb-4">
                <div class="col-lg-6 col-12">
                    <div class="p-4" style="background: #FFFFFF; border: 1.5px solid #E2E8F0; border-radius: 12px;">
                        <div class="d-flex justify-content-between align-items-center mb-1.5" style="font-size: 0.86rem;">
                            <span style="color: #64748B;">Total Nilai Layanan ({{ $totalMandays }} MD)</span>
                            <span class="fw-bold" id="nilaiLayananText">{{ $fmtIdr($nilaiLayananAwal) }}</span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mb-2" style="font-size: 0.86rem;">
                            <span style="color: #64748B;">PPN 11% (UU HPP No. 7/2021)</span>
                            <span class="fw-bold" id="ppnText">{{ $fmtIdr($ppnAwal) }}</span>
                        </div>
                        <div style="border-top: 1.5px solid #E2E8F0; margin: 0.65rem 0;"></div>
                        <div class="d-flex justify-content-between align-items-center pt-1">
                            <div>
                                <div class="fw-bold" style="font-size: 0.95rem; color: #0F172A;">Total Penawaran Final</div>
                                <div class="text-muted small" style="font-size: 0.72rem;">Nett Termasuk Pajak</div>
                            </div>
                            <div class="fw-bold" id="totalPenawaranFinalText" style="font-size: 1.35rem; color: #0072D2;">
                                {{ $totalPenawaranFinal ? $fmtIdr($totalPenawaranFinal) : 'Rp 0' }}
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="button" class="btn text-white fw-bold px-4 py-2.5 d-inline-flex align-items-center gap-2"
                        style="background: #22C55E; border-radius: 8px; font-size: 0.88rem; border: none;"
                        onclick="simpanDanSubmitQuotation()">
                    <i class="bi bi-check2" style="font-size: 1.15rem;"></i> Simpan Quotation
                </button>
            </div>

        </form>

    </div>

    {{-- ============ TAB 3: PAYMENT & GR ============ --}}
    <div id="tabContentPayment" class="cr-detail-container p-4 p-md-5 mb-4" style="display: none;">
        @php
            $orderedInvoices = $invoices->sortBy('id')->values();
            $computedTotalTagihan = (float) $orderedInvoices->sum('nominal');
            $totalBiayaCr = (float) ($changeRequest->harga_penawaran ?: $computedTotalTagihan);
            $computedSudahDibayar = (float) $orderedInvoices->filter(fn ($inv) => $inv->hasPaymentProof())->sum('nominal');
            $sisaTagihan = max(0, $computedTotalTagihan - $computedSudahDibayar);

            $unpaidTerminList = [];
            foreach ($orderedInvoices as $idx => $invCheck) {
                if (!$invCheck->hasPaymentProof()) {
                    $unpaidTerminList[] = 'Termin ' . ($idx + 1);
                }
            }
            $totalTerminCount = $orderedInvoices->count();
            $unpaidTerminCount = count($unpaidTerminList);
            $paidTerminCount = max(0, $totalTerminCount - $unpaidTerminCount);
            $unpaidTerminSummaryText = $totalTerminCount === 0
                ? 'Belum ada skema termin'
                : ($unpaidTerminCount > 0 ? implode(', ', $unpaidTerminList) : 'Semua termin sudah lunas');

            $activePaymentForm = old('active_payment_form');
            $activeErrorInvoiceId = old('active_invoice_id') ? (int) old('active_invoice_id') : null;
            $hasCrGrError = isset($errors) && $errors->any() && in_array($activePaymentForm, ['cr_gr', 'cr_gr_modal'], true);
            $hasTerminDocError = isset($errors) && $errors->any() && ($activeErrorInvoiceId || str_starts_with((string) $activePaymentForm, 'invoice_'));

            $termMetaById = [];
            $terminJsOptions = [];
            foreach ($orderedInvoices as $idx => $invItem) {
                $tLabel = 'Termin ' . ($idx + 1);
                $pctStr = (float) $invItem->percentage > 0
                    ? rtrim(rtrim(number_format((float) $invItem->percentage, 2, ',', '.'), '0'), ',') . '%'
                    : null;
                $nomStr = $fmtIdr($invItem->nominal);
                $termMetaById[$invItem->id] = [
                    'label' => $tLabel,
                    'percentage' => $pctStr,
                    'nominal' => $nomStr,
                ];
                $terminJsOptions[] = [
                    'id' => (int) $invItem->id,
                    'label' => $tLabel,
                    'percentage' => $pctStr,
                    'nominal' => $nomStr,
                ];
            }

            $savedCrGrs = \Illuminate\Support\Facades\Schema::hasTable('change_request_grs')
                ? ($changeRequest->relationLoaded('grs') ? $changeRequest->grs : $changeRequest->grs()->with('invoices')->get())
                : collect();

            $claimedTerminToGrMap = [];
            foreach ($savedCrGrs as $gItem) {
                $gLinkedIds = $gItem->relationLoaded('invoices')
                    ? $gItem->invoices->pluck('id')->all()
                    : $gItem->invoices()->pluck('invoices.id')->all();
                foreach ($gLinkedIds as $lid) {
                    $claimedTerminToGrMap[(int) $lid] = (int) $gItem->id;
                }
            }
            $paidTerminIds = $orderedInvoices->filter(fn ($inv) => $inv->hasPaymentProof())->pluck('id')->map(fn ($id) => (int) $id)->all();
            $hasAvailableTerminForNewGr = $orderedInvoices->contains(fn ($inv) => !isset($claimedTerminToGrMap[(int) $inv->id]));
        @endphp

        {{-- Header & 3 Kartu Ringkasan Kanan Atas --}}
        <div class="d-flex align-items-start justify-content-between gap-3 mb-4 flex-wrap">
            <div>
                <h4 class="fw-bold mb-1" style="font-size: 1.18rem; color: #0F172A; font-weight: 800;">
                    Data Pembayaran &amp; GR
                </h4>
                <p class="text-muted small mb-0" style="font-size: 0.84rem;">
                    Catat Data GR (bisa mencakup beberapa termin) lalu unggah dokumen Invoice &amp; Bukti Pembayaran tiap termin secara berurutan.
                </p>
            </div>
            <div class="d-flex align-items-stretch gap-2 flex-wrap">
                <div class="px-3 py-2" style="background: #EFF6FF; border: 1px solid #BFDBFE; border-radius: 10px; min-width: 155px;">
                    <div style="font-size: 0.68rem; font-weight: 700; color: #1D4ED8; text-transform: uppercase; letter-spacing: 0.03em;">Total Biaya</div>
                    <div class="fw-bold" style="font-size: 0.94rem; color: #1E3A8A;">{{ $fmtIdr($totalBiayaCr) }}</div>
                    <div style="font-size: 0.69rem; color: #3B82F6; font-weight: 600;">{{ $totalTerminCount }} Termin Penagihan</div>
                </div>
                <div class="px-3 py-2" style="background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 10px; min-width: 155px;">
                    <div style="font-size: 0.68rem; font-weight: 700; color: #059669; text-transform: uppercase; letter-spacing: 0.03em;">Sudah Dibayar</div>
                    <div class="fw-bold" style="font-size: 0.94rem; color: #047857;">{{ $fmtIdr($computedSudahDibayar) }}</div>
                    <div style="font-size: 0.69rem; color: #10B981; font-weight: 600;">{{ $paidTerminCount }}/{{ $totalTerminCount }} Termin Lunas</div>
                </div>
                <div class="px-3 py-2" style="background: #FFFBEB; border: 1px solid #FDE68A; border-radius: 10px; min-width: 155px;">
                    <div style="font-size: 0.68rem; font-weight: 700; color: #D97706; text-transform: uppercase; letter-spacing: 0.03em;">Sisa Tagihan</div>
                    <div class="fw-bold" style="font-size: 0.94rem; color: #B45309;">{{ $fmtIdr($sisaTagihan) }}</div>
                    <div style="font-size: 0.69rem; color: #D97706; font-weight: 600;">{{ $sisaTagihan > 0 ? 'Menunggu Pelunasan' : 'Tagihan Lunas' }}</div>
                </div>
                <div class="px-3 py-2" style="background: {{ $unpaidTerminCount > 0 ? '#FEF2F2' : '#ECFDF5' }}; border: 1px solid {{ $unpaidTerminCount > 0 ? '#FECACA' : '#A7F3D0' }}; border-radius: 10px; min-width: 175px; max-width: 245px;">
                    <div style="font-size: 0.68rem; font-weight: 700; color: {{ $unpaidTerminCount > 0 ? '#DC2626' : '#059669' }}; text-transform: uppercase; letter-spacing: 0.03em;">Termin Belum Terbayar</div>
                    <div class="fw-bold" style="font-size: 0.94rem; color: {{ $unpaidTerminCount > 0 ? '#991B1B' : '#047857' }};">
                        {{ $totalTerminCount === 0 ? '0 Termin' : ($unpaidTerminCount > 0 ? $unpaidTerminCount . ' Termin' : 'Semua Lunas') }}
                    </div>
                    <div style="font-size: 0.69rem; color: {{ $unpaidTerminCount > 0 ? '#B91C1C' : '#059669' }}; font-weight: 600; line-height: 1.3;">
                        {{ $unpaidTerminSummaryText }}
                    </div>
                </div>
            </div>
        </div>

        @if(isset($errors) && $errors->any() && ($hasCrGrError || $hasTerminDocError))
            <div class="alert alert-danger border-0 shadow-sm mb-4" style="background: #FEF2F2; color: #991B1B; border-left: 4px solid #DC2626 !important; border-radius: 10px;">
                <div class="fw-bold small mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Gagal menyimpan data. Periksa input berikut:</div>
                <ul class="mb-0 ps-3 small">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($orderedInvoices->isEmpty())
            <div class="text-center py-5 px-3" style="background: #F8FAFC; border: 1.5px dashed #CBD5E1; border-radius: 14px;">
                <i class="bi bi-receipt-cutoff text-muted" style="font-size: 2.2rem;"></i>
                <div class="fw-bold mt-2" style="color: #0F172A; font-size: 0.98rem;">Belum Ada Data Termin Pembayaran</div>
                <p class="text-muted small mb-3" style="font-size: 0.84rem;">
                    Silakan tambahkan dan simpan skema Termin of Payment pada tab <strong>Quotation</strong> terlebih dahulu.
                </p>
                <button type="button" class="btn btn-primary btn-sm fw-bold px-3 py-2" style="border-radius: 8px;" onclick="switchCrTab('quotation')">
                    <i class="bi bi-arrow-left me-1"></i>Ke Tab Quotation
                </button>
            </div>
        @else
            {{-- ================= 1. TABEL DATA GR ================= --}}
            <div class="mb-4">
                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-num-badge">1</span>
                        <span class="section-title-label">DATA GR (GOODS RECEIPT)</span>
                    </div>
                    @if($hasAvailableTerminForNewGr)
                        <button type="button"
                                class="btn text-white fw-bold px-3 py-1.5 shadow-sm d-inline-flex align-items-center gap-1"
                                style="background: #0284C7; border-radius: 8px; font-size: 0.82rem; border: none;"
                                onclick="openAddGrModal()">
                            <i class="bi bi-plus-lg"></i>
                            <span>Tambah GR</span>
                        </button>
                    @else
                        <span class="badge fw-bold d-inline-flex align-items-center gap-1"
                              style="background: #ECFDF5; color: #059669; border: 1px solid #A7F3D0; padding: 0.48rem 0.85rem; border-radius: 8px; font-size: 0.78rem;">
                            <i class="bi bi-check-circle-fill"></i>
                            <span>Semua Termin Sudah Memiliki GR</span>
                        </span>
                    @endif
                </div>

                <div class="table-responsive" style="border: 1px solid #E2E8F0; border-radius: 12px; background: #FFFFFF;">
                    <table class="table mb-0 align-middle termin-table">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 55px;">NO</th>
                                <th style="width: 190px;">NOMOR GR</th>
                                <th>CAKUPAN TERMIN</th>
                                <th style="width: 210px;">FILE GR</th>
                                <th class="text-center" style="width: 185px;">AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($savedCrGrs as $grIdx => $grRow)
                                @php
                                    $linkedIds = $grRow->relationLoaded('invoices')
                                        ? $grRow->invoices->pluck('id')->map(fn ($id) => (int) $id)->all()
                                        : $grRow->invoices()->pluck('invoices.id')->map(fn ($id) => (int) $id)->all();
                                    $hasPaidTermin = !empty(array_intersect($linkedIds, $paidTerminIds ?? []));
                                    $grViewUrl = !empty($grRow->gr_file)
                                        ? route('change-requests.grs.view', ['changeRequest' => $changeRequest->id, 'gr' => $grRow->id])
                                        : '';
                                    $grPayload = [
                                        'id' => (int) $grRow->id,
                                        'gr_number' => $grRow->gr_number ?? '',
                                        'gr_file_name' => !empty($grRow->gr_file) ? basename($grRow->gr_file) : '',
                                        'gr_view_url' => $grViewUrl,
                                        'invoice_ids' => $linkedIds,
                                        'has_paid_termin' => $hasPaidTermin,
                                    ];
                                @endphp
                                <tr>
                                    <td class="text-center fw-bold text-muted" style="font-size: 0.82rem;">{{ $grIdx + 1 }}</td>
                                    <td>
                                        @if(!empty($grRow->gr_number))
                                            <span class="font-monospace fw-bold" style="color: #0F172A; font-size: 0.84rem;">{{ $grRow->gr_number }}</span>
                                        @else
                                            <span class="text-muted small fst-italic">Belum ada nomor</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if(empty($linkedIds))
                                            <span class="text-muted small">-</span>
                                        @else
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach($linkedIds as $tid)
                                                    @if(isset($termMetaById[$tid]))
                                                        <span class="badge fw-semibold" style="background: #E0F2FE; color: #0369A1; font-size: 0.72rem; padding: 0.3rem 0.55rem; border-radius: 6px;">
                                                            {{ $termMetaById[$tid]['label'] }}
                                                        </span>
                                                    @endif
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td>
                                        @if($grViewUrl)
                                            <a href="{{ $grViewUrl }}" target="_blank" rel="noopener"
                                               class="d-inline-flex align-items-center gap-1 fw-semibold text-decoration-none text-truncate"
                                               style="max-width: 190px; font-size: 0.78rem; color: #0284C7;">
                                                <i class="bi bi-file-earmark-check-fill flex-shrink-0"></i>
                                                <span class="text-truncate">{{ basename($grRow->gr_file) }}</span>
                                            </a>
                                        @else
                                            <span class="badge" style="background: #F1F5F9; color: #64748B; font-size: 0.7rem;">Belum diunggah</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <div class="d-inline-flex align-items-center justify-content-center gap-2">
                                            @if($hasPaidTermin)
                                                <button type="button"
                                                        class="btn btn-sm fw-semibold d-inline-flex align-items-center gap-1"
                                                        disabled
                                                        title="Data GR tidak dapat dihapus karena mencakup termin yang sudah dibayar"
                                                        style="background: #E2E8F0; color: #64748B; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; cursor: not-allowed;">
                                                    <i class="bi bi-lock-fill" style="font-size: 0.78rem;"></i>
                                                    <span>Terkunci</span>
                                                </button>
                                            @else
                                                <form method="POST"
                                                      action="{{ route('change-requests.grs.destroy', ['changeRequest' => $changeRequest->id, 'gr' => $grRow->id]) }}"
                                                      class="d-inline"
                                                      data-confirm-title="Hapus Data GR"
                                                      data-confirm="Apakah Anda yakin ingin menghapus Data GR ini secara permanen?"
                                                      data-confirm-variant="danger"
                                                      data-confirm-btn="Ya, Hapus">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit"
                                                            class="btn btn-sm text-white fw-semibold d-inline-flex align-items-center gap-1"
                                                            style="background: #DC2626; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; box-shadow: 0 1px 2px rgba(220,38,38,0.25); transition: opacity 0.15s ease;"
                                                            onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';">
                                                        <i class="bi bi-trash" style="font-size: 0.78rem;"></i>
                                                        <span>Hapus</span>
                                                    </button>
                                                </form>
                                            @endif
                                            <button type="button"
                                                    class="btn btn-sm text-white fw-semibold d-inline-flex align-items-center gap-1"
                                                    style="background: #FFC107; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; box-shadow: 0 1px 2px rgba(255,193,7,0.25); transition: opacity 0.15s ease;"
                                                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';"
                                                    onclick='openEditGrModal(@json($grPayload))'>
                                                <i class="bi bi-pencil-square" style="font-size: 0.78rem;"></i>
                                                <span>Edit</span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted small">
                                        Belum ada Data GR. Klik <strong>+ Tambah GR</strong> untuk mencatat nomor/file GR dan memilih termin cakupannya.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ================= 2. TABEL PEMBAYARAN TERMIN (MUNCUL BERTAHAP) ================= --}}
            <div>
                <div class="d-flex align-items-center justify-content-between mb-3 flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2">
                        <span class="section-num-badge">2</span>
                        <span class="section-title-label">PENAGIHAN &amp; PEMBAYARAN TERMIN</span>
                    </div>
                </div>

                @php
                    $allPreviousPaid = true;
                    $lockedTerminNotices = [];
                    $waitingGrNotices = [];
                    $visibleTerminCount = 0;
                @endphp

                <div class="table-responsive" style="border: 1px solid #E2E8F0; border-radius: 12px; background: #FFFFFF;">
                    <table class="table mb-0 align-middle termin-table">
                        <thead>
                            <tr>
                                <th>TERMIN</th>
                                <th>GR TERKAIT</th>
                                <th class="text-center" style="width: 120px;">INVOICE</th>
                                <th class="text-center" style="width: 130px;">BUKTI BAYAR</th>
                                <th class="text-end" style="width: 145px;">NOMINAL (IDR)</th>
                                <th class="text-center" style="width: 165px;">STATUS</th>
                                <th class="text-center" style="width: 165px;">AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($orderedInvoices as $idx => $inv)
                                @php
                                    $termLabel = 'Termin ' . ($idx + 1);
                                    $hasSavedProof = $inv->hasPaymentProof();
                                    $isUnlocked = ($idx === 0) || $allPreviousPaid;
                                    $allPreviousPaid = $allPreviousPaid && $hasSavedProof;
                                    $pctText = (float) $inv->percentage > 0
                                        ? rtrim(rtrim(number_format((float) $inv->percentage, 2, ',', '.'), '0'), ',') . '%'
                                        : null;

                                    $hasUploadedGr = $inv->hasUploadedGr();
                                    $hasAnyUploadedDoc = !empty($inv->ba_file) || $hasSavedProof;

                                    if (!$isUnlocked) {
                                        $lockedTerminNotices[] = [
                                            'label' => $termLabel,
                                            'percentage' => $pctText,
                                            'nominal' => $fmtIdr($inv->nominal),
                                            'prev_label' => 'Termin ' . $idx,
                                        ];
                                        continue;
                                    }

                                    // Termin hanya tampil di Bagian 2 apabila GR untuk termin ini sudah diunggah
                                    if (!$hasUploadedGr && !$hasAnyUploadedDoc) {
                                        $waitingGrNotices[] = [
                                            'label' => $termLabel,
                                            'percentage' => $pctText,
                                            'nominal' => $fmtIdr($inv->nominal),
                                        ];
                                        continue;
                                    }

                                    $visibleTerminCount++;
                                    $linkedGrs = $inv->resolvedGrItems();
                                    $invViewUrl = !empty($inv->ba_file)
                                        ? route('invoices.documents.view', ['invoice' => $inv->id, 'type' => 'invoice'])
                                        : '';
                                    $proofViewUrl = $hasSavedProof
                                        ? route('invoices.documents.view', ['invoice' => $inv->id, 'type' => 'payment_proof'])
                                        : '';

                                    $terminModalData = [
                                        'id' => (int) $inv->id,
                                        'term_label' => $termLabel,
                                        'percentage' => $pctText ?: '',
                                        'nominal' => $fmtIdr($inv->nominal),
                                        'invoice_number' => $inv->invoice_number ?? '',
                                        'journal_number' => $inv->journal_number ?? '',
                                        'is_paid' => $hasSavedProof,
                                        'has_uploaded_gr' => $hasUploadedGr,
                                        'invoice_file_name' => !empty($inv->ba_file) ? basename($inv->ba_file) : '',
                                        'invoice_view_url' => $invViewUrl,
                                        'proof_file_name' => $hasSavedProof ? basename($inv->journal_file) : '',
                                        'proof_view_url' => $proofViewUrl,
                                    ];
                                @endphp
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="fw-bold" style="color: #0F172A; font-size: 0.88rem;">{{ $termLabel }}</span>
                                            @if($pctText)
                                                <span class="badge fw-bold" style="background: #DBEAFE; color: #1D4ED8; font-size: 0.7rem;">{{ $pctText }}</span>
                                            @endif
                                        </div>
                                        <div class="text-muted small" style="font-size: 0.74rem;">
                                            <span class="font-monospace">{{ $inv->invoice_number }}</span>
                                            @if($inv->job_description) &bull; {{ $inv->job_description }}@endif
                                        </div>
                                    </td>
                                    <td>
                                        @if($linkedGrs->isEmpty())
                                            <span class="badge" style="background: #FEF3C7; color: #B45309; font-size: 0.7rem;">Belum Upload GR</span>
                                        @else
                                            <div class="d-flex flex-wrap gap-1">
                                                @foreach($linkedGrs as $lGr)
                                                    @php
                                                        $grHasFile = !empty($lGr->gr_file);
                                                        $grDisplayName = !empty($lGr->gr_number)
                                                            ? $lGr->gr_number
                                                            : ($grHasFile ? basename($lGr->gr_file) : 'GR #' . ($loop->iteration));
                                                    @endphp
                                                    <span class="badge d-inline-flex align-items-center gap-1 fw-semibold"
                                                          style="background: {{ $grHasFile ? '#E0F2FE' : '#FEF3C7' }}; color: {{ $grHasFile ? '#0369A1' : '#B45309' }}; font-size: 0.72rem; padding: 0.3rem 0.55rem; border-radius: 6px;">
                                                        <i class="bi {{ $grHasFile ? 'bi-file-earmark-check-fill' : 'bi-exclamation-circle' }}"></i>
                                                        <span>{{ $grDisplayName }}{{ $grHasFile ? '' : ' (Belum ada file)' }}</span>
                                                    </span>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($invViewUrl)
                                            <a href="{{ $invViewUrl }}" target="_blank" rel="noopener"
                                               class="badge text-decoration-none fw-bold"
                                               style="background: #E0F2FE; color: #0284C7; font-size: 0.72rem; padding: 0.35rem 0.6rem; border-radius: 6px;">
                                                <i class="bi bi-eye me-1"></i>Lihat
                                            </a>
                                        @else
                                            <span class="badge" style="background: #F1F5F9; color: #64748B; font-size: 0.7rem;">Belum ada</span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if($proofViewUrl)
                                            <a href="{{ $proofViewUrl }}" target="_blank" rel="noopener"
                                               class="badge text-decoration-none fw-bold"
                                               style="background: #DCFCE7; color: #15803D; font-size: 0.72rem; padding: 0.35rem 0.6rem; border-radius: 6px;">
                                                <i class="bi bi-eye me-1"></i>Lihat
                                            </a>
                                            @if(!empty($inv->journal_number))
                                                <div class="text-muted font-monospace mt-1" style="font-size: 0.68rem;">{{ $inv->journal_number }}</div>
                                            @endif
                                        @else
                                            <span class="badge" style="background: #FEF3C7; color: #B45309; font-size: 0.7rem;">Belum ada</span>
                                        @endif
                                    </td>
                                    <td class="text-end fw-bold" style="color: #0F172A; font-size: 0.88rem;">
                                        {{ $fmtIdr($inv->nominal) }}
                                    </td>
                                    <td class="text-center">
                                        @if($hasSavedProof)
                                            <span class="badge fw-bold d-inline-flex align-items-center gap-1"
                                                  style="background: #DCFCE7; color: #15803D; font-size: 0.72rem; padding: 0.38rem 0.65rem; border-radius: 999px;">
                                                <i class="bi bi-check-circle-fill"></i>Lunas / Dibayar
                                            </span>
                                        @else
                                            <span class="badge fw-bold d-inline-flex align-items-center gap-1"
                                                  style="background: #FEF3C7; color: #B45309; font-size: 0.72rem; padding: 0.38rem 0.65rem; border-radius: 999px;">
                                                <i class="bi bi-hourglass-split"></i>Menunggu Pembayaran
                                            </span>
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        @if(!$hasUploadedGr && !$hasAnyUploadedDoc)
                                            <button type="button"
                                                    class="btn btn-sm fw-semibold d-inline-flex align-items-center gap-1"
                                                    style="background: #FEF3C7; color: #B45309; border: 1px solid #FDE68A; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem;"
                                                    title="Unggah File GR di Bagian 1 terlebih dahulu"
                                                    onclick="window.showAppToast ? window.showAppToast('File GR untuk {{ $termLabel }} belum diunggah. Silakan tambah atau edit Data GR pada Bagian 1 di atas dan unggah File GR terlebih dahulu sebelum mengunggah Invoice.', 'warning') : alert('File GR untuk {{ $termLabel }} belum diunggah.');">
                                                <i class="bi bi-lock-fill" style="font-size: 0.78rem;"></i>
                                                <span>Upload GR Dulu</span>
                                            </button>
                                        @elseif($hasAnyUploadedDoc)
                                            <button type="button"
                                                    class="btn btn-sm text-white fw-semibold d-inline-flex align-items-center gap-1"
                                                    style="background: #FFC107; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; box-shadow: 0 1px 2px rgba(255,193,7,0.25); transition: opacity 0.15s ease;"
                                                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';"
                                                    onclick='openTerminDocModal(@json($terminModalData))'>
                                                <i class="bi bi-pencil-square" style="font-size: 0.78rem;"></i>
                                                <span>Edit</span>
                                            </button>
                                        @else
                                            <button type="button"
                                                    class="btn btn-sm text-white fw-semibold d-inline-flex align-items-center gap-1"
                                                    style="background: #0284C7; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; box-shadow: 0 1px 2px rgba(2,132,199,0.25); transition: opacity 0.15s ease;"
                                                    onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';"
                                                    onclick='openTerminDocModal(@json($terminModalData))'>
                                                <i class="bi bi-upload" style="font-size: 0.78rem;"></i>
                                                <span>Upload</span>
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach

                            @if($visibleTerminCount === 0)
                                <tr>
                                    <td colspan="7" class="text-center py-4 px-3">
                                        <div class="d-inline-flex flex-column align-items-center gap-1" style="max-width: 520px;">
                                            <div class="fw-bold" style="color: #0F172A; font-size: 0.88rem;">
                                                <i class="bi bi-file-earmark-arrow-up me-1 text-primary"></i>
                                                @if(!empty($waitingGrNotices))
                                                    {{ $waitingGrNotices[0]['label'] }} Belum Dapat Ditampilkan
                                                @else
                                                    Belum Ada Termin Siap Ditagih
                                                @endif
                                            </div>
                                            <div class="text-muted small" style="font-size: 0.78rem;">
                                                @if(!empty($waitingGrNotices))
                                                    Termin penagihan hanya muncul setelah File GR diunggah. Silakan tambah Data GR dan unggah File GR untuk <strong>{{ $waitingGrNotices[0]['label'] }}</strong> ({{ $waitingGrNotices[0]['nominal'] }}) pada <strong>Bagian 1</strong> di atas.
                                                @else
                                                    Lengkapi dokumen GR dan pembayaran termin sebelumnya terlebih dahulu.
                                                @endif
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            @endif
                        </tbody>
                    </table>

                    @if(!empty($waitingGrNotices) && $visibleTerminCount > 0)
                        @php $nextWaitingGr = $waitingGrNotices[0]; @endphp
                        <div class="px-4 py-2.5 d-flex align-items-center justify-content-between flex-wrap gap-2"
                             style="background: #F0F9FF; border-top: 1px solid #BAE6FD;">
                            <div class="small" style="color: #0369A1; font-size: 0.78rem;">
                                <i class="bi bi-info-circle-fill me-1" style="color: #0284C7;"></i>
                                <strong>{{ $nextWaitingGr['label'] }}</strong> ({{ $nextWaitingGr['nominal'] }}) menunggu upload <strong>File GR</strong> pada Bagian 1 di atas agar muncul di daftar penagihan ini.
                            </div>
                        </div>
                    @endif

                    @if(!empty($lockedTerminNotices))
                        @php $nextLocked = $lockedTerminNotices[0]; @endphp
                        <div class="px-4 py-2.5 d-flex align-items-center justify-content-between flex-wrap gap-2"
                             style="background: #FFFBEB; border-top: 1px solid #FDE68A;">
                            <div class="small" style="color: #92400E; font-size: 0.78rem;">
                                <i class="bi bi-lock-fill me-1" style="color: #D97706;"></i>
                                <strong>{{ $nextLocked['label'] }}</strong> ({{ $nextLocked['nominal'] }}) akan muncul otomatis setelah Bukti Pembayaran <strong>{{ $nextLocked['prev_label'] }}</strong> disimpan dan File GR-nya diunggah.
                            </div>
                        </div>
                    @endif
                </div>
            </div>
        @endif
    </div>

</div>

{{-- Modal Tambah / Edit Termin --}}
<div class="modal fade" id="terminModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <div class="modal-header border-0 pb-0 px-4 pt-4">
                <h5 class="modal-title fw-bold text-dark" id="modalTerminLabel"><i class="bi bi-plus-circle text-primary me-2"></i>Tambah Termin</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body px-4 py-3">
                <input type="hidden" id="modalTerminIndex" value="-1">

                {{-- Alert Total Harga Acuan & Sisa Alokasi --}}
                <div class="alert alert-primary p-3 mb-3 d-flex align-items-center justify-content-between" id="modalTotalHargaAlert"
                     style="background: #EFF6FF; border: 1.5px solid #93C5FD; border-radius: 12px; color: #1E40AF;">
                    <div class="d-flex align-items-center gap-2.5">
                        <i class="bi bi-info-circle-fill text-primary" style="font-size: 1.3rem;"></i>
                        <div>
                            <div style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700; color: #3B82F6; letter-spacing: 0.04em;">Total Harga Acuan</div>
                            <div class="fw-bold" style="font-size: 1.1rem; color: #1E3A8A;" id="modalAlertTotalHarga">Rp 0</div>
                        </div>
                    </div>
                    <div class="text-end">
                        <div style="font-size: 0.72rem; color: #64748B; font-weight: 700; text-transform: uppercase;">Sisa Alokasi</div>
                        <div class="fw-bold" style="font-size: 0.98rem; color: #059669;" id="modalAlertSisaAlokasi">Rp 0</div>
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold text-dark mb-0">Nama Termin</label>
                        <span class="badge" style="background: #E2E8F0; color: #475569; font-size: 0.68rem; font-weight: 700; border-radius: 4px;">
                            <i class="bi bi-lock-fill me-1"></i>Otomatis Urut
                        </span>
                    </div>
                    <input type="text" id="modalTerminName" class="form-control fw-bold" readonly
                           style="background-color: #F1F5F9; color: #334155; cursor: not-allowed;">
                </div>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label class="form-label small fw-bold text-dark mb-0">Persentase (%) <span class="text-danger">*</span></label>
                        <div class="d-flex gap-1">
                            <button type="button" class="btn btn-xs py-0 px-2 fw-semibold" style="font-size: 0.72rem; background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; border-radius: 5px;" onclick="applyQuickPercent(20)">20%</button>
                            <button type="button" class="btn btn-xs py-0 px-2 fw-semibold" style="font-size: 0.72rem; background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; border-radius: 5px;" onclick="applyQuickPercent(30)">30%</button>
                            <button type="button" class="btn btn-xs py-0 px-2 fw-semibold" style="font-size: 0.72rem; background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; border-radius: 5px;" onclick="applyQuickPercent(50)">50%</button>
                            <button type="button" class="btn btn-xs py-0 px-2 fw-semibold" style="font-size: 0.72rem; background: #E0F2FE; color: #0369A1; border: 1px solid #BAE6FD; border-radius: 5px;" onclick="applyQuickPercent(100)">100%</button>
                            <button type="button" class="btn btn-xs py-0 px-2 fw-bold" style="font-size: 0.72rem; background: #FEF3C7; color: #92400E; border: 1px solid #FDE68A; border-radius: 5px;" onclick="applyQuickRemainingPercent()">Sisa</button>
                        </div>
                    </div>
                    <div class="input-group">
                        <input type="text" id="modalTerminBadge" class="form-control" placeholder="Contoh: 50"
                               inputmode="decimal"
                               onkeydown="filterPercentageKeys(event)"
                               oninput="onTerminBadgeInput(this)"
                               maxlength="5">
                        <span class="input-group-text fw-bold text-primary" style="background: #F1F5F9; border-color: #CBD5E1;">%</span>
                    </div>
                    <div class="form-text text-muted" style="font-size: 0.74rem;">Ketik angka persentase (hanya angka, misal: <strong>50</strong>), nominal terhitung otomatis dari Total Harga.</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-bold text-dark mb-1">Milestone Deliverable <span class="text-danger">*</span></label>
                    <textarea id="modalTerminDeliverable" class="form-control" rows="2" placeholder="Deskripsi milestone deliverable termin ini" required></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold text-dark mb-1">Nominal (IDR) <span class="text-danger">*</span></label>
                    <input type="text" id="modalTerminNominal" class="form-control fw-bold" placeholder="Contoh: 100.000.000"
                           oninput="onTerminNominalInput(this)" required>
                    <div id="modalCalcHelperText" class="mt-1.5 small fw-semibold" style="display: none; font-size: 0.82rem; color: #0284C7;"></div>
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-0">
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                <button type="button" class="btn btn-sm px-4 fw-bold text-white shadow-sm" style="background: #22C55E; border: none; border-radius: 8px;" onclick="saveTerminModal()">Simpan Termin</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah / Edit Data GR --}}
<div class="modal fade" id="grDocumentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <form id="grModalForm" method="POST" action="{{ route('change-requests.grs.upsert', $changeRequest) }}" enctype="multipart/form-data"
                  data-confirm-title="Konfirmasi Simpan Data GR"
                  data-confirm="Data GR beserta cakupan termin yang dipilih akan disimpan ke database. Lanjutkan?"
                  data-confirm-variant="primary"
                  data-confirm-btn="Ya, Simpan Data GR"
                  onsubmit="return validateGrModalForm(this)">
                @csrf
                <input type="hidden" name="active_payment_form" value="cr_gr_modal">
                <input type="hidden" name="gr_id" id="grModalId" value="">
                <div class="modal-header border-0 pb-0 px-4 pt-4">
                    <h5 class="modal-title fw-bold text-dark" id="grModalTitle"><i class="bi bi-plus-circle text-primary me-2"></i>Tambah Data GR</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <div class="mb-3">
                        <label class="form-label small fw-bold text-dark mb-1">Nomor GR <span class="text-muted fw-normal">(Opsional)</span></label>
                        <input type="text" name="gr_number" id="grModalNumber" class="form-control" maxlength="100" placeholder="Contoh: GR-2026-001">
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-bold text-dark mb-0">File GR <span class="text-muted fw-normal">(PDF/JPG/PNG, maks. 5 MB)</span></label>
                            <a id="grModalViewLink" href="#" target="_blank" rel="noopener" class="small fw-bold text-decoration-none" style="display: none; color: #0284C7;">
                                <i class="bi bi-eye me-1"></i>Lihat File Saat Ini
                            </a>
                        </div>
                        <div class="d-flex align-items-center gap-2 px-2" style="border: 1.5px solid #CBD5E1; border-radius: 8px; background: #FFFFFF; height: 42px;">
                            <button type="button" class="btn text-white btn-sm fw-bold flex-shrink-0" style="background: #0B2545; border-radius: 6px; font-size: 0.76rem; border: none;" onclick="document.getElementById('grModalFileInput').click();">
                                <i class="bi bi-upload me-1"></i>Pilih File
                            </button>
                            <input type="file" id="grModalFileInput" name="gr_file" accept=".pdf,.jpg,.jpeg,.png" style="display: none;" onchange="onModalPaymentFileChange(this, 'grModalFileLabel', 'Belum ada file dipilih')">
                            <span id="grModalFileLabel" class="text-muted small text-truncate" style="font-size: 0.8rem;">Belum ada file dipilih</span>
                        </div>
                    </div>

                    <div class="mb-1">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label small fw-bold text-dark mb-0">Pilih Termin yang Dicakup <span class="text-danger">*</span></label>
                            <div class="d-flex align-items-center gap-2">
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-bold" style="font-size: 0.74rem;" onclick="toggleGrModalTermins(true)">Pilih Semua</button>
                                <span class="text-muted" style="font-size: 0.7rem;">|</span>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-muted" style="font-size: 0.74rem;" onclick="toggleGrModalTermins(false)">Reset</button>
                            </div>
                        </div>
                        <div id="grModalTerminCheckboxes" class="p-2 d-flex flex-column gap-1.5" style="background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 8px; max-height: 180px; overflow-y: auto;">
                            @foreach($terminJsOptions ?? [] as $opt)
                                @php
                                    $claimedBy = $claimedTerminToGrMap[$opt['id']] ?? '';
                                    $isPaidOpt = in_array((int) $opt['id'], $paidTerminIds ?? [], true);
                                @endphp
                                <label class="form-check d-flex align-items-center justify-content-between gap-2 m-0 px-2 py-1.5 rounded gr-modal-termin-item"
                                       data-invoice-id="{{ $opt['id'] }}"
                                       data-claimed-by="{{ $claimedBy }}"
                                       data-is-paid="{{ $isPaidOpt ? '1' : '0' }}"
                                       style="cursor: pointer;">
                                    <span class="d-flex align-items-center gap-2">
                                        <input class="form-check-input m-0 gr-modal-termin-cb" type="checkbox" name="invoice_ids[]" value="{{ $opt['id'] }}">
                                        <span class="small fw-semibold text-dark">
                                            {{ $opt['label'] }}
                                            <span class="text-muted fw-normal">@if($opt['percentage'])({{ $opt['percentage'] }} &bull; {{ $opt['nominal'] }})@else({{ $opt['nominal'] }})@endif</span>
                                        </span>
                                    </span>
                                    @if($isPaidOpt)
                                        <span class="badge gr-paid-lock-badge" style="display: none; background: #DCFCE7; color: #15803D; font-size: 0.66rem;">Lunas (Terkunci)</span>
                                    @endif
                                </label>
                            @endforeach
                            <div id="grModalNoTerminAvailable" class="text-muted small py-2 text-center" style="display: none;">
                                Semua termin sudah memiliki Data GR.
                            </div>
                        </div>
                        <div id="grModalTerminHiddenPaid"></div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm px-4 fw-bold text-white shadow-sm" style="background: #0284C7; border: none; border-radius: 8px;">Simpan Data GR</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Modal Upload Invoice & Bukti Pembayaran Termin --}}
<div class="modal fade" id="terminDocModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px;">
            <form id="terminDocModalForm" method="POST" action="" enctype="multipart/form-data"
                  data-confirm-title="Konfirmasi Simpan Dokumen Termin"
                  data-confirm="Dokumen Invoice dan Bukti Pembayaran Termin akan disimpan ke database dan memperbarui status pembayaran secara otomatis. Lanjutkan?"
                  data-confirm-variant="success"
                  data-confirm-btn="Ya, Simpan Dokumen"
                  onsubmit="return validateTerminDocModalForm(this)">
                @csrf
                <input type="hidden" name="active_invoice_id" id="terminDocModalInvoiceId" value="">
                <input type="hidden" name="active_payment_form" id="terminDocModalFormKey" value="">
                <input type="hidden" name="remove_invoice_file" id="terminDocModalRemoveInv" value="0">
                <input type="hidden" name="remove_payment_proof_file" id="terminDocModalRemoveProof" value="0">
                <div class="modal-header border-0 pb-0 px-4 pt-4">
                    <h5 class="modal-title fw-bold text-dark" id="terminDocModalTitle"><i class="bi bi-cloud-arrow-up text-primary me-2"></i>Dokumen Termin</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <div class="p-3 mb-3 d-flex align-items-center justify-content-between flex-wrap gap-2" style="background: #F0F9FF; border: 1px solid #BAE6FD; border-radius: 10px;">
                        <div>
                            <div class="fw-bold text-dark" style="font-size: 0.9rem;" id="terminDocModalInfoTitle">Termin 1</div>
                            <div class="text-muted small" style="font-size: 0.76rem;" id="terminDocModalInfoSub">-</div>
                        </div>
                        <span id="terminDocModalStatusBadge" class="badge fw-bold" style="font-size: 0.72rem; padding: 0.35rem 0.65rem; border-radius: 999px;">-</span>
                    </div>

                    <div id="terminDocModalGrWarning" class="alert alert-warning py-2 px-3 small mb-3" style="display: none; background: #FFFBEB; border: 1px solid #FDE68A; color: #92400E; border-radius: 8px;">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i>
                        File GR untuk termin ini belum tersedia. Unggah File GR di <strong>Bagian 1 (Data GR)</strong> terlebih dahulu untuk dapat mengunggah file Invoice atau Bukti Pembayaran.
                    </div>

                    {{-- Bagian Invoice --}}
                    <div class="p-3 mb-3" style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px;">
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-dark mb-1">Nomor Invoice</label>
                            <input type="text" name="invoice_number" id="terminDocModalInvNumber" class="form-control form-control-sm" maxlength="100" placeholder="Contoh: INV-2026-0001">
                        </div>
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-1">
                                <label class="form-label small fw-bold text-dark mb-0">File Invoice <span class="text-danger">*</span> <span class="text-muted fw-normal">(Wajib &bull; PDF/JPG/PNG, maks. 5 MB)</span></label>
                                <div class="d-flex align-items-center gap-2">
                                    <a id="terminDocModalInvView" href="#" target="_blank" rel="noopener" class="small fw-bold text-decoration-none" style="display: none; color: #0284C7;">
                                        <i class="bi bi-eye me-1"></i>Lihat
                                    </a>
                                    <button type="button" id="terminDocModalInvRemoveBtn" class="btn btn-link btn-sm p-0 text-danger text-decoration-none fw-bold" style="display: none; font-size: 0.75rem;" onclick="markRemoveTerminFile('invoice')">
                                        <i class="bi bi-trash3 me-1"></i>Hapus
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 px-2" style="border: 1.5px solid #CBD5E1; border-radius: 8px; background: #FFFFFF; height: 42px;">
                                <button type="button" id="terminDocModalInvPickBtn" class="btn text-white btn-sm fw-bold flex-shrink-0" style="background: #0B2545; border-radius: 6px; font-size: 0.75rem; border: none;" onclick="document.getElementById('terminDocModalInvFile').click();">
                                    <i class="bi bi-upload me-1"></i>Pilih File
                                </button>
                                <input type="file" id="terminDocModalInvFile" name="invoice_file" accept=".pdf,.jpg,.jpeg,.png" style="display: none;" onchange="onTerminModalFileSelected(this, 'invoice')">
                                <span id="terminDocModalInvLabel" class="text-muted small text-truncate" style="font-size: 0.8rem;">Belum ada file invoice dipilih</span>
                            </div>
                        </div>
                    </div>

                    {{-- Bagian Bukti Pembayaran Termin --}}
                    <div class="p-3 mb-2" style="background: #F8FAFC; border: 1px solid #E2E8F0; border-radius: 10px;">
                        <div class="mb-2">
                            <label class="form-label small fw-bold text-dark mb-1">Nomor Referensi / Bukti Bayar <span class="text-muted fw-normal">(Opsional)</span></label>
                            <input type="text" name="journal_number" id="terminDocModalJournalNumber" class="form-control form-control-sm" maxlength="100" placeholder="Contoh: TRF-2026-001">
                        </div>
                        <div>
                            <div class="d-flex justify-content-between align-items-center mb-1 flex-wrap gap-1">
                                <label class="form-label small fw-bold text-dark mb-0">File Bukti Pembayaran <span class="text-danger">*</span> <span class="text-muted fw-normal">(Wajib &bull; PDF/JPG/PNG, maks. 5 MB)</span></label>
                                <div class="d-flex align-items-center gap-2">
                                    <a id="terminDocModalProofView" href="#" target="_blank" rel="noopener" class="small fw-bold text-decoration-none" style="display: none; color: #059669;">
                                        <i class="bi bi-eye me-1"></i>Lihat
                                    </a>
                                    <button type="button" id="terminDocModalProofRemoveBtn" class="btn btn-link btn-sm p-0 text-danger text-decoration-none fw-bold" style="display: none; font-size: 0.75rem;" onclick="markRemoveTerminFile('proof')">
                                        <i class="bi bi-trash3 me-1"></i>Hapus
                                    </button>
                                </div>
                            </div>
                            <div class="d-flex align-items-center gap-2 px-2" style="border: 1.5px solid #CBD5E1; border-radius: 8px; background: #FFFFFF; height: 42px;">
                                <button type="button" id="terminDocModalProofPickBtn" class="btn text-white btn-sm fw-bold flex-shrink-0" style="background: #0B2545; border-radius: 6px; font-size: 0.75rem; border: none;" onclick="document.getElementById('terminDocModalProofFile').click();">
                                    <i class="bi bi-upload me-1"></i>Pilih File
                                </button>
                                <input type="file" id="terminDocModalProofFile" name="payment_proof_file" accept=".pdf,.jpg,.jpeg,.png" style="display: none;" onchange="onTerminModalFileSelected(this, 'proof')">
                                <span id="terminDocModalProofLabel" class="text-muted small text-truncate" style="font-size: 0.8rem;">Belum ada bukti bayar dipilih</span>
                            </div>
                            <div class="form-text text-muted small mt-1" style="font-size: 0.73rem;">
                                Bukti bayar wajib diunggah. Status otomatis <strong>Lunas / Dibayar</strong> &amp; membuka termin berikutnya.
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 px-4 pb-4 pt-0">
                    <button type="button" class="btn btn-outline-secondary btn-sm px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="terminDocModalSubmitBtn" class="btn btn-sm px-4 fw-bold text-white shadow-sm" style="background: #0284C7; border: none; border-radius: 8px;">Simpan Dokumen</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let terminList = [
        @if(isset($changeRequest->invoices) && $changeRequest->invoices->count() > 0)
            @foreach($changeRequest->invoices as $inv)
            @php
                $cleanTermName = trim((string) preg_replace('/(\s*\(\s*\d+(?:[.,]\d+)?%\s*\))+$/', '', (string) $inv->term_name));
            @endphp
            {
                name: "{{ addslashes($cleanTermName !== '' ? $cleanTermName : $inv->term_name) }}",
                badge: "{{ $inv->percentage > 0 ? (float)$inv->percentage . '%' : '' }}",
                deliverable: "{{ addslashes($inv->job_description ?? '') }}",
                nominal: {{ (int)$inv->nominal }}
            },
            @endforeach
        @endif
    ];

    function formatRupiah(num) {
        return 'Rp ' + Number(num || 0).toLocaleString('id-ID');
    }

    function getTotalHargaNumber() {
        const input = document.getElementById('totalHargaField');
        if (!input) return 0;
        const raw = input.value.replace(/[^0-9]/g, '');
        return raw === '' ? 0 : parseInt(raw, 10);
    }

    function renderTerminTable() {
        const tbody = document.getElementById('terminTableBody');
        if (!tbody) return;
        tbody.innerHTML = '';
        let total = 0;

        if (terminList.length === 0) {
            tbody.innerHTML = `<tr><td colspan="5" class="text-center py-4 text-muted small fst-italic">Belum ada termin pembayaran yang ditambahkan. Silakan klik Tambah Termin.</td></tr>`;
        }

        terminList.forEach((item, idx) => {
            item.name = 'Termin ' + (idx + 1);
            total += Number(item.nominal || 0);
            const tr = document.createElement('tr');
            tr.innerHTML = `
                <td class="text-center"><div class="termin-no-badge">${idx + 1}</div></td>
                <td>
                    <div class="fw-bold" style="color: #0F172A; font-size: 0.85rem;">${item.name}</div>
                    <div class="d-flex align-items-center gap-1.5 mt-1">
                        <span style="background: #DBEAFE; color: #2563EB; font-size: 0.68rem; font-weight: 700; padding: 2px 7px; border-radius: 4px;">${item.badge || 'Termin'}</span>
                    </div>
                </td>
                <td>
                    <div class="fw-semibold text-dark" style="font-size: 0.83rem;">${item.deliverable}</div>
                </td>
                <td class="text-end fw-bold" style="color: #0F172A; font-size: 0.88rem;">${formatRupiah(item.nominal)}</td>
                <td class="text-center">
                    <div class="d-inline-flex align-items-center justify-content-center gap-2">
                        <button type="button"
                                class="btn btn-sm text-white fw-semibold d-inline-flex align-items-center gap-1"
                                style="background: #DC2626; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; box-shadow: 0 1px 2px rgba(220,38,38,0.25); transition: opacity 0.15s ease;"
                                onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';"
                                onclick="deleteTermin(${idx})">
                            <i class="bi bi-trash" style="font-size: 0.78rem;"></i>
                            <span>Hapus</span>
                        </button>
                        <button type="button"
                                class="btn btn-sm text-white fw-semibold d-inline-flex align-items-center gap-1"
                                style="background: #FFC107; border-radius: 6px; font-size: 0.74rem; padding: 0.35rem 0.65rem; border: none; box-shadow: 0 1px 2px rgba(255,193,7,0.25); transition: opacity 0.15s ease;"
                                onmouseover="this.style.opacity='0.9';" onmouseout="this.style.opacity='1';"
                                onclick="editTermin(${idx})">
                            <i class="bi bi-pencil-square" style="font-size: 0.78rem;"></i>
                            <span>Edit</span>
                        </button>
                    </div>
                </td>
            `;
            tbody.appendChild(tr);
        });

        document.getElementById('milestoneCountText').innerText = terminList.length;
        document.getElementById('milestoneSubtotalText').innerText = formatRupiah(total);

        // Update status alokasi termin terhadap Total Harga
        const totalHarga = getTotalHargaNumber();
        const statusEl = document.getElementById('terminAllocationStatus');
        if (statusEl) {
            if (totalHarga > 0) {
                const diff = totalHarga - total;
                if (diff === 0) {
                    statusEl.innerHTML = `<span class="badge bg-success-subtle text-success fw-bold px-3 py-1.5" style="border: 1px solid #86EFAC; font-size: 0.8rem;"><i class="bi bi-check-circle-fill me-1"></i>Termin 100% Sesuai Total Harga</span>`;
                } else if (diff > 0) {
                    const pctDiff = ((diff / totalHarga) * 100).toFixed(1).replace('.0', '');
                    statusEl.innerHTML = `<span class="badge bg-warning-subtle text-warning-emphasis fw-bold px-3 py-1.5" style="border: 1px solid #FDE68A; font-size: 0.8rem;"><i class="bi bi-exclamation-circle-fill me-1"></i>Sisa Belum Dialokasikan: ${formatRupiah(diff)} (${pctDiff}%)</span>`;
                } else {
                    statusEl.innerHTML = `<span class="badge bg-danger-subtle text-danger fw-bold px-3 py-1.5" style="border: 1px solid #FCA5A5; font-size: 0.8rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i>Melebihi Total Harga: ${formatRupiah(Math.abs(diff))}</span>`;
                }
            } else {
                statusEl.innerHTML = '';
            }
        }
    }

    function getMaxAllowedNominalForModal() {
        const totalHarga = getTotalHargaNumber();
        const idx = parseInt(document.getElementById('modalTerminIndex').value, 10);
        const otherAllocated = terminList.reduce((sum, it, i) => i === idx ? sum : sum + Number(it.nominal || 0), 0);
        return Math.max(0, totalHarga - otherAllocated);
    }

    function openAddTerminModal() {
        const totalHarga = getTotalHargaNumber();
        if (totalHarga <= 0) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Silakan masukkan Total Harga terlebih dahulu sebelum menambahkan Termin of Payment.', 'warning');
            const field = document.getElementById('totalHargaField');
            if (field) {
                field.scrollIntoView({ behavior: 'smooth', block: 'center' });
                field.focus();
            }
            return;
        }

        const currentAllocated = terminList.reduce((sum, item) => sum + Number(item.nominal || 0), 0);
        const sisaAlokasi = Math.max(0, totalHarga - currentAllocated);
        if (sisaAlokasi <= 0) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Total alokasi termin sudah mencapai 100% dari Total Harga Penawaran (' + formatRupiah(totalHarga) + ').', 'warning');
            return;
        }

        const sisaPct = ((sisaAlokasi / totalHarga) * 100).toFixed(1).replace('.0', '');

        document.getElementById('modalTerminIndex').value = '-1';
        document.getElementById('modalTerminLabel').innerHTML = '<i class="bi bi-plus-circle text-primary me-2"></i>Tambah Termin';
        document.getElementById('modalTerminName').value = 'Termin ' + (terminList.length + 1);
        document.getElementById('modalTerminBadge').value = '';
        document.getElementById('modalTerminDeliverable').value = '';
        document.getElementById('modalTerminNominal').value = '';

        // Tampilkan alert box di dalam modal dengan total harga acuan dan sisa alokasi
        document.getElementById('modalAlertTotalHarga').innerText = formatRupiah(totalHarga);
        document.getElementById('modalAlertSisaAlokasi').innerText = `${formatRupiah(sisaAlokasi)} (${sisaPct}%)`;

        const helper = document.getElementById('modalCalcHelperText');
        if (helper) helper.style.display = 'none';

        const modal = new bootstrap.Modal(document.getElementById('terminModal'));
        modal.show();
    }

    function editTermin(idx) {
        if (idx < 0 || idx >= terminList.length) return;
        const item = terminList[idx];
        const totalHarga = getTotalHargaNumber();

        const otherAllocated = terminList.reduce((sum, it, i) => i === idx ? sum : sum + Number(it.nominal || 0), 0);
        const sisaAlokasi = Math.max(0, totalHarga - otherAllocated);
        const sisaPct = totalHarga > 0 ? ((sisaAlokasi / totalHarga) * 100).toFixed(1).replace('.0', '') : 0;

        document.getElementById('modalTerminIndex').value = idx;
        document.getElementById('modalTerminLabel').innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Termin ' + (idx + 1);
        document.getElementById('modalTerminName').value = 'Termin ' + (idx + 1);
        document.getElementById('modalTerminBadge').value = (item.badge || '').replace(/[^0-9.,]/g, '');
        document.getElementById('modalTerminDeliverable').value = item.deliverable || '';
        document.getElementById('modalTerminNominal').value = item.nominal ? Number(item.nominal).toLocaleString('id-ID') : '';

        document.getElementById('modalAlertTotalHarga').innerText = formatRupiah(totalHarga);
        document.getElementById('modalAlertSisaAlokasi').innerText = `${formatRupiah(sisaAlokasi)} (${sisaPct}%)`;

        const helper = document.getElementById('modalCalcHelperText');
        if (helper && item.nominal && totalHarga > 0) {
            const pct = ((item.nominal / totalHarga) * 100).toFixed(1).replace('.0', '');
            helper.innerHTML = `<i class="bi bi-calculator me-1"></i>Terhitung: <strong style="color: #0072D2;">${formatRupiah(item.nominal)}</strong> (${pct}% dari Total Harga ${formatRupiah(totalHarga)})`;
            helper.style.display = 'block';
        } else if (helper) {
            helper.style.display = 'none';
        }

        const modal = new bootstrap.Modal(document.getElementById('terminModal'));
        modal.show();
    }

    function filterPercentageKeys(e) {
        // Izinkan: backspace (8), tab (9), enter (13), escape (27), delete (46), panah (37-40), home (36), end (35)
        if ([8, 9, 13, 27, 46, 35, 36, 37, 38, 39, 40].indexOf(e.keyCode) !== -1 ||
            // Izinkan kombinasi shortcut: Ctrl+A, Ctrl+C, Ctrl+V, Ctrl+X
            (e.ctrlKey === true || e.metaKey === true)) {
            return;
        }
        // Izinkan titik (.) atau koma (,) untuk desimal maksimal 1 kali
        if (e.key === '.' || e.key === ',' || e.keyCode === 190 || e.keyCode === 188 || e.keyCode === 110) {
            const val = e.target.value;
            if (val.indexOf('.') === -1 && val.indexOf(',') === -1) {
                return;
            } else {
                e.preventDefault();
                return;
            }
        }
        // Cegah huruf (seperti 'a', 'e', dll) dan karakter lain (hanya angka 0-9)
        if ((e.shiftKey || (e.keyCode < 48 || e.keyCode > 57)) && (e.keyCode < 96 || e.keyCode > 105)) {
            e.preventDefault();
        }
    }

    function onTerminBadgeInput(input) {
        // Mencegah dan membersihkan paste huruf seperti 'aaaaaa' atau '10e'
        input.value = input.value.replace(/[^0-9.,]/g, '');

        const totalHarga = getTotalHargaNumber();
        if (totalHarga <= 0) return;

        const maxAllowed = getMaxAllowedNominalForModal();
        const maxPercent = totalHarga > 0 ? (maxAllowed / totalHarga) * 100 : 0;

        let val = input.value.trim().replace(',', '.');
        let percent = parseFloat(val);

        const nominalInput = document.getElementById('modalTerminNominal');
        const helper = document.getElementById('modalCalcHelperText');

        if (!isNaN(percent) && percent >= 0) {
            let isClamped = false;
            if (percent > maxPercent) {
                percent = Math.floor(maxPercent * 10) / 10;
                input.value = percent;
                isClamped = true;
            }

            let nominal = Math.round(totalHarga * (percent / 100));
            if (nominal > maxAllowed) {
                nominal = maxAllowed;
                isClamped = true;
            }

            if (nominalInput) {
                nominalInput.value = Number(nominal).toLocaleString('id-ID');
            }
            if (helper) {
                const warn = isClamped ? `<div class="text-danger small mt-0.5"><i class="bi bi-shield-exclamation me-1"></i>Dibatasi otomatis agar tidak melebihi sisa alokasi maksimal (${formatRupiah(maxAllowed)}).</div>` : '';
                helper.innerHTML = `<i class="bi bi-calculator me-1"></i>Terhitung: <strong style="color: #0072D2;">${formatRupiah(nominal)}</strong> (${percent}% dari Total Harga ${formatRupiah(totalHarga)})${warn}`;
                helper.style.display = 'block';
            }
        } else {
            if (helper) helper.style.display = 'none';
        }
    }

    function applyQuickPercent(percent) {
        const totalHarga = getTotalHargaNumber();
        const maxAllowed = getMaxAllowedNominalForModal();
        const maxPercent = totalHarga > 0 ? Math.floor((maxAllowed / totalHarga) * 100 * 10) / 10 : 0;

        if (percent > maxPercent) {
            percent = maxPercent;
        }

        const badgeInput = document.getElementById('modalTerminBadge');
        if (badgeInput) {
            badgeInput.value = percent;
            onTerminBadgeInput(badgeInput);
        }
    }

    function applyQuickRemainingPercent() {
        const totalHarga = getTotalHargaNumber();
        const maxAllowed = getMaxAllowedNominalForModal();
        if (totalHarga > 0 && maxAllowed > 0) {
            const pct = Math.floor(((maxAllowed / totalHarga) * 100) * 10) / 10;
            applyQuickPercent(pct);
        }
    }

    function onTerminNominalInput(input) {
        const totalHarga = getTotalHargaNumber();
        const raw = input.value.replace(/[^0-9]/g, '');
        let nominal = raw === '' ? 0 : parseInt(raw, 10);
        const maxAllowed = getMaxAllowedNominalForModal();
        let isClamped = false;

        // Cegah input melebihi sisa alokasi / total harga
        if (maxAllowed >= 0 && nominal > maxAllowed) {
            nominal = maxAllowed;
            isClamped = true;
        }

        input.value = (nominal === 0 && raw === '') ? '' : Number(nominal).toLocaleString('id-ID');

        const helper = document.getElementById('modalCalcHelperText');
        const badgeInput = document.getElementById('modalTerminBadge');

        if (totalHarga > 0 && nominal > 0) {
            const pct = ((nominal / totalHarga) * 100).toFixed(1).replace('.0', '');
            if (badgeInput) {
                badgeInput.value = pct;
            }
            if (helper) {
                const warn = isClamped ? `<div class="text-danger small mt-0.5"><i class="bi bi-shield-exclamation me-1"></i>Dibatasi otomatis agar tidak melebihi sisa alokasi (${formatRupiah(maxAllowed)}).</div>` : '';
                helper.innerHTML = `<i class="bi bi-calculator me-1"></i>Terhitung: <strong style="color: #0072D2;">${formatRupiah(nominal)}</strong> (${pct}% dari Total Harga ${formatRupiah(totalHarga)})${warn}`;
                helper.style.display = 'block';
            }
        } else {
            if (helper) helper.style.display = 'none';
        }
    }

    function saveTerminModal() {
        const idx = parseInt(document.getElementById('modalTerminIndex').value, 10);
        const terminNumber = (idx >= 0 && idx < terminList.length) ? (idx + 1) : (terminList.length + 1);
        const name = 'Termin ' + terminNumber;
        const deliverable = document.getElementById('modalTerminDeliverable').value.trim();
        const nominalRaw = document.getElementById('modalTerminNominal').value.replace(/[^0-9]/g, '');
        const nominal = parseInt(nominalRaw, 10) || 0;
        const totalHarga = getTotalHargaNumber();
        const maxAllowed = getMaxAllowedNominalForModal();

        if (!deliverable) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Mohon lengkapi Milestone Deliverable.', 'warning');
            return;
        }

        if (nominal <= 0) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Mohon masukkan nominal atau persentase termin yang valid (lebih dari 0).', 'warning');
            return;
        }

        if (nominal > maxAllowed) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Nominal termin (' + formatRupiah(nominal) + ') melebihi sisa alokasi yang tersedia (' + formatRupiah(maxAllowed) + ').', 'warning');
            return;
        }

        // Format badge selalu berupa angka persentase bersih dengan simbol '%'
        const rawPercent = document.getElementById('modalTerminBadge').value.replace(/[^0-9.,]/g, '').replace(',', '.');
        const pctNum = parseFloat(rawPercent) || 0;
        let badge = '';

        if (pctNum > 0) {
            badge = pctNum + '%';
        } else if (totalHarga > 0 && nominal > 0) {
            badge = ((nominal / totalHarga) * 100).toFixed(1).replace('.0', '') + '%';
        } else {
            badge = 'Termin';
        }

        const dataObj = { name, badge, deliverable, nominal };

        if (idx >= 0 && idx < terminList.length) {
            terminList[idx] = dataObj;
        } else {
            terminList.push(dataObj);
        }

        renderTerminTable();
        const modalEl = document.getElementById('terminModal');
        const modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) modalInstance.hide();
    }

    function deleteTermin(idx) {
        terminList.splice(idx, 1);
        renderTerminTable();
    }

    function onTotalHargaChange(input) {
        const raw = input.value.replace(/[^0-9]/g, '');
        const num = raw === '' ? 0 : parseInt(raw, 10);
        input.value = num === 0 && raw === '' ? '' : formatRupiah(num);

        // Perhitungan PPN Hitung Mundur UU HPP No. 7/2021 (11%)
        const nilaiLayanan = Math.round(num / 1.11);
        const ppn = num - nilaiLayanan;

        document.getElementById('nilaiLayananText').innerText = formatRupiah(nilaiLayanan);
        document.getElementById('ppnText').innerText = formatRupiah(ppn);
        document.getElementById('totalPenawaranFinalText').innerText = formatRupiah(num);

        renderTerminTable();
    }

    function getTodayIsoLocal() {
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        const d = String(now.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function syncQuotationDates(changedEl = null) {
        const createdEl = document.getElementById('quotationCreatedDate');
        const validEl = document.getElementById('quotationValidUntilDate');
        const today = getTodayIsoLocal();

        if (createdEl) {
            createdEl.min = today;
            if (createdEl.value && createdEl.value < today) {
                createdEl.value = today;
            }
        }

        const minValid = (createdEl && createdEl.value && createdEl.value >= today) ? createdEl.value : today;
        if (validEl) {
            validEl.min = minValid;
            if (validEl.value && validEl.value < minValid) {
                validEl.value = minValid;
            }
        }
    }

    function formatPhoneDigits(raw) {
        let digits = String(raw || '').replace(/\D/g, '');
        if (digits.length > 15) {
            digits = digits.substring(0, 15);
        }
        const parts = [];
        for (let i = 0; i < digits.length; i += 4) {
            parts.push(digits.substring(i, i + 4));
        }
        return parts.join('-');
    }

    function handleTujuanKeydown(e) {
        if (currentDeliveryMode !== 'whatsapp') return;

        const allowedNavKeys = ['Backspace', 'Tab', 'Enter', 'Delete', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'];
        if (allowedNavKeys.includes(e.key)) {
            if (e.key === 'Backspace') {
                const input = e.target;
                const start = input.selectionStart;
                const end = input.selectionEnd;
                if (start === end && start > 0 && input.value[start - 1] === '-') {
                    e.preventDefault();
                    const val = input.value;
                    input.value = val.substring(0, start - 2) + val.substring(start);
                    input.setSelectionRange(start - 2, start - 2);
                    handleTujuanInput(input);
                }
            }
            return;
        }

        if ((e.ctrlKey || e.metaKey) && ['a', 'c', 'v', 'x'].includes(e.key.toLowerCase())) {
            return;
        }

        // Blokir semua karakter non-angka termasuk huruf 'e', 'E', '+', '-', '.', spasi
        if (!/^\d$/.test(e.key)) {
            e.preventDefault();
        }
    }

    function handleTujuanInput(input) {
        if (!input) return;
        if (currentDeliveryMode === 'whatsapp') {
            input.value = formatPhoneDigits(input.value);
        }
        validateTujuanPengirimanInput();
    }

    function validateTujuanPengirimanInput() {
        const input = document.getElementById('tujuanPengirimanInput');
        const errEl = document.getElementById('tujuanPengirimanError');
        if (!input) return true;

        const val = input.value.trim();

        if (currentDeliveryMode === 'whatsapp') {
            const digits = val.replace(/\D/g, '');
            if (val.length === 0) {
                if (errEl) {
                    errEl.innerText = 'Nomor HP tujuan wajib diisi (minimal 8 digit angka).';
                    errEl.style.display = 'block';
                }
                input.classList.add('is-invalid');
                input.setCustomValidity('Nomor HP tujuan wajib diisi.');
                return false;
            }
            if (digits.length < 8) {
                if (errEl) {
                    errEl.innerText = 'Nomor HP minimal 8 digit angka (hanya angka).';
                    errEl.style.display = 'block';
                }
                input.classList.add('is-invalid');
                input.setCustomValidity('Nomor HP minimal 8 digit angka.');
                return false;
            }
            if (errEl) errEl.style.display = 'none';
            input.classList.remove('is-invalid');
            input.setCustomValidity('');
            return true;
        }

        // Mode Email / Client Portal: wajib diisi dengan format email yang valid
        if (val.length === 0) {
            if (errEl) {
                errEl.innerText = 'Alamat email tujuan wajib diisi.';
                errEl.style.display = 'block';
            }
            input.classList.add('is-invalid');
            input.setCustomValidity('Alamat email tujuan wajib diisi.');
            return false;
        }

        const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
        if (!emailRegex.test(val)) {
            if (errEl) {
                errEl.innerText = 'Format alamat email tidak valid (contoh: nama@perusahaan.com).';
                errEl.style.display = 'block';
            }
            input.classList.add('is-invalid');
            input.setCustomValidity('Masukkan alamat email yang valid.');
            return false;
        }

        if (errEl) errEl.style.display = 'none';
        input.classList.remove('is-invalid');
        input.setCustomValidity('');
        return true;
    }

    let savedEmailTujuan = "{{ old('metode_pengiriman', 'email') === 'whatsapp' ? '' : old('tujuan_pengiriman', '') }}";
    let savedPhoneTujuan = "{{ old('metode_pengiriman', 'email') === 'whatsapp' ? old('tujuan_pengiriman', '') : '' }}";
    let currentDeliveryMode = "{{ old('metode_pengiriman', 'email') }}";

    function onDeliveryMethodChange(method) {
        const label = document.getElementById('tujuanPengirimanLabel');
        const input = document.getElementById('tujuanPengirimanInput');
        if (!label || !input) return;

        // Simpan nilai yang terakhir diketik pada mode sebelumnya
        if (currentDeliveryMode === 'whatsapp') {
            savedPhoneTujuan = formatPhoneDigits(input.value);
        } else {
            savedEmailTujuan = input.value;
        }

        if (method === 'whatsapp') {
            const phPhone = formatPhoneDigits(input.getAttribute('data-default-phone') || '') || '0812-3456-7890';
            label.innerHTML = 'Nomor HP Tujuan<span class="text-danger">*</span>';
            input.type = 'tel';
            input.inputMode = 'numeric';
            input.maxLength = 19;
            input.placeholder = phPhone;
            input.dataset.origPlaceholder = phPhone;
            input.value = formatPhoneDigits(savedPhoneTujuan);
        } else {
            const phEmail = input.getAttribute('data-default-email') || 'contoh@perusahaan.com';
            label.innerHTML = 'Alamat Email Tujuan<span class="text-danger">*</span>';
            input.type = 'email';
            input.inputMode = 'email';
            input.maxLength = 255;
            input.placeholder = phEmail;
            input.dataset.origPlaceholder = phEmail;
            input.value = savedEmailTujuan;
        }

        currentDeliveryMode = method;
        validateTujuanPengirimanInput();
    }

    function onFileSelected(input) {
        const nameEl = document.getElementById('dokumenFileName');
        if (input.files && input.files[0]) {
            nameEl.innerText = input.files[0].name;
            nameEl.style.color = '#0F172A';
        }
    }

    const PAYMENT_ALLOWED_EXT = ['pdf', 'jpg', 'jpeg', 'png'];
    const PAYMENT_MAX_BYTES = 5 * 1024 * 1024;
    const GR_NUMBER_PATTERN = /^[A-Za-z0-9\/\.\-_ ]+$/;
    const INVOICE_UPLOAD_URL_TEMPLATE = "{{ route('invoices.documents.upload', ['invoice' => '__INVOICE_ID__']) }}";

    function validatePaymentFile(file) {
        if (!file) return { valid: true };
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        if (!PAYMENT_ALLOWED_EXT.includes(ext)) {
            return { valid: false, message: 'Format file "' + file.name + '" tidak didukung. Gunakan PDF, JPG, atau PNG.' };
        }
        if (file.size > PAYMENT_MAX_BYTES) {
            return { valid: false, message: 'Ukuran file "' + file.name + '" melebihi batas maksimal 5 MB.' };
        }
        return { valid: true };
    }

    function onModalPaymentFileChange(input, labelId, fallbackText) {
        const label = document.getElementById(labelId);
        if (!input || !input.files || !input.files[0]) return;
        const file = input.files[0];
        const check = validatePaymentFile(file);
        if (!check.valid) {
            if (typeof window.showAppToast === 'function') window.showAppToast(check.message, 'error');
            input.value = '';
            return;
        }
        if (label) {
            label.innerText = file.name;
            label.style.color = '#0F172A';
            label.classList.remove('text-muted');
        }
    }

    function toggleGrModalTermins(checked) {
        document.querySelectorAll('.gr-modal-termin-item').forEach(item => {
            if (item.style.display === 'none') return;
            const cb = item.querySelector('.gr-modal-termin-cb');
            if (cb && !cb.disabled) {
                cb.checked = !!checked;
            }
        });
    }

    function filterGrModalTerminChoices(editGrId, selectedIds) {
        const items = Array.from(document.querySelectorAll('.gr-modal-termin-item'));
        const selectedSet = new Set((selectedIds || []).map(Number));
        const hiddenContainer = document.getElementById('grModalTerminHiddenPaid');
        if (hiddenContainer) hiddenContainer.innerHTML = '';

        let visibleCount = 0;
        items.forEach(item => {
            const invId = Number(item.dataset.invoiceId);
            const claimedBy = item.dataset.claimedBy ? Number(item.dataset.claimedBy) : null;
            const isPaid = item.dataset.isPaid === '1';
            const cb = item.querySelector('.gr-modal-termin-cb');
            const lockBadge = item.querySelector('.gr-paid-lock-badge');

            // Sembunyikan termin yang sudah diklaim oleh GR lain
            const isAvailable = !claimedBy || (editGrId && claimedBy === Number(editGrId));
            if (isAvailable) {
                item.style.setProperty('display', 'flex', 'important');
                visibleCount++;
                const isChecked = selectedSet.has(invId);
                if (cb) {
                    cb.checked = isChecked;
                    const lockPaid = !!(editGrId && isChecked && isPaid);
                    cb.disabled = lockPaid;
                    if (lockBadge) lockBadge.style.display = lockPaid ? 'inline-block' : 'none';
                    if (lockPaid && hiddenContainer) {
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'invoice_ids[]';
                        hidden.value = String(invId);
                        hiddenContainer.appendChild(hidden);
                    }
                }
            } else {
                item.style.setProperty('display', 'none', 'important');
                if (cb) {
                    cb.checked = false;
                    cb.disabled = false;
                }
                if (lockBadge) lockBadge.style.display = 'none';
            }
        });

        const emptyNote = document.getElementById('grModalNoTerminAvailable');
        if (emptyNote) {
            emptyNote.style.display = visibleCount === 0 ? 'block' : 'none';
        }
    }

    function openAddGrModal() {
        document.getElementById('grModalTitle').innerHTML = '<i class="bi bi-plus-circle text-primary me-2"></i>Tambah Data GR';
        document.getElementById('grModalId').value = '';
        document.getElementById('grModalNumber').value = '';
        document.getElementById('grModalFileInput').value = '';
        const lbl = document.getElementById('grModalFileLabel');
        lbl.innerText = 'Belum ada file dipilih';
        lbl.style.color = '#64748B';
        lbl.classList.add('text-muted');
        document.getElementById('grModalViewLink').style.display = 'none';
        filterGrModalTerminChoices(null, []);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('grDocumentModal')).show();
    }

    function openEditGrModal(grData) {
        document.getElementById('grModalTitle').innerHTML = '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Data GR';
        document.getElementById('grModalId').value = grData.id || '';
        document.getElementById('grModalNumber').value = grData.gr_number || '';
        document.getElementById('grModalFileInput').value = '';

        const lbl = document.getElementById('grModalFileLabel');
        if (grData.gr_file_name) {
            lbl.innerText = grData.gr_file_name;
            lbl.style.color = '#0F172A';
            lbl.classList.remove('text-muted');
        } else {
            lbl.innerText = 'Belum ada file dipilih';
            lbl.style.color = '#64748B';
            lbl.classList.add('text-muted');
        }

        const viewLink = document.getElementById('grModalViewLink');
        if (grData.gr_view_url) {
            viewLink.href = grData.gr_view_url;
            viewLink.style.display = 'inline-block';
        } else {
            viewLink.style.display = 'none';
        }

        filterGrModalTerminChoices(grData.id, grData.invoice_ids || []);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('grDocumentModal')).show();
    }

    function validateGrModalForm(form) {
        const grNumEl = document.getElementById('grModalNumber');
        const grFileEl = document.getElementById('grModalFileInput');
        const grIdVal = document.getElementById('grModalId').value;
        const viewLinkVisible = document.getElementById('grModalViewLink').style.display !== 'none';

        const grNum = grNumEl ? (grNumEl.value || '').trim() : '';
        if (grNum.length > 100) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Nomor GR maksimal 100 karakter.', 'warning');
            if (grNumEl) grNumEl.focus();
            return false;
        }
        if (grNum !== '' && !GR_NUMBER_PATTERN.test(grNum)) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Nomor GR hanya boleh berisi huruf, angka, spasi, (/), (.), (-), atau (_).', 'warning');
            if (grNumEl) grNumEl.focus();
            return false;
        }

        const hasNewFile = !!(grFileEl && grFileEl.files && grFileEl.files[0]);
        if (hasNewFile) {
            const check = validatePaymentFile(grFileEl.files[0]);
            if (!check.valid) {
                if (typeof window.showAppToast === 'function') window.showAppToast(check.message, 'error');
                return false;
            }
        }

        if (grNum === '' && !hasNewFile && !(grIdVal && viewLinkVisible)) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Isi minimal Nomor GR atau pilih File GR.', 'warning');
            return false;
        }

        const checkedCount = Array.from(form.querySelectorAll('.gr-modal-termin-item'))
            .filter(item => item.style.display !== 'none')
            .filter(item => item.querySelector('.gr-modal-termin-cb')?.checked)
            .length;
        const visibleItems = Array.from(form.querySelectorAll('.gr-modal-termin-item'))
            .filter(item => item.style.display !== 'none').length;

        if (visibleItems > 0 && checkedCount === 0) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Pilih minimal 1 termin yang dicakup oleh GR ini.', 'warning');
            return false;
        }
        return true;
    }

    let terminModalOrigMeta = { invoiceNumber: '', journalNumber: '', hasSavedProof: false };

    function onTerminModalFileSelected(input, kind) {
        const isInv = kind === 'invoice';
        const labelId = isInv ? 'terminDocModalInvLabel' : 'terminDocModalProofLabel';
        const removeHidden = document.getElementById(isInv ? 'terminDocModalRemoveInv' : 'terminDocModalRemoveProof');
        if (!input || !input.files || !input.files[0]) return;

        const check = validatePaymentFile(input.files[0]);
        if (!check.valid) {
            if (typeof window.showAppToast === 'function') window.showAppToast(check.message, 'error');
            input.value = '';
            return;
        }
        if (removeHidden) removeHidden.value = '0';
        const label = document.getElementById(labelId);
        if (label) {
            label.innerText = input.files[0].name;
            label.style.color = '#0F172A';
            label.classList.remove('text-muted', 'text-danger');
        }
    }

    function markRemoveTerminFile(kind) {
        const isInv = kind === 'invoice';
        const fileEl = document.getElementById(isInv ? 'terminDocModalInvFile' : 'terminDocModalProofFile');
        const labelEl = document.getElementById(isInv ? 'terminDocModalInvLabel' : 'terminDocModalProofLabel');
        const removeHidden = document.getElementById(isInv ? 'terminDocModalRemoveInv' : 'terminDocModalRemoveProof');
        const removeBtn = document.getElementById(isInv ? 'terminDocModalInvRemoveBtn' : 'terminDocModalProofRemoveBtn');

        if (fileEl) fileEl.value = '';
        if (removeHidden) removeHidden.value = '1';
        if (labelEl) {
            labelEl.innerText = 'File akan dihapus saat disimpan';
            labelEl.style.color = '#DC2626';
            labelEl.classList.remove('text-muted');
        }
        if (removeBtn) removeBtn.style.display = 'none';
    }

    function openTerminDocModal(data) {
        const form = document.getElementById('terminDocModalForm');
        form.action = INVOICE_UPLOAD_URL_TEMPLATE.replace('__INVOICE_ID__', data.id);
        document.getElementById('terminDocModalInvoiceId').value = data.id;
        document.getElementById('terminDocModalFormKey').value = 'invoice_' + data.id;
        document.getElementById('terminDocModalRemoveInv').value = '0';
        document.getElementById('terminDocModalRemoveProof').value = '0';

        const isEditMode = !!(data.invoice_file_name || data.proof_file_name);
        document.getElementById('terminDocModalTitle').innerHTML = isEditMode
            ? '<i class="bi bi-pencil-square text-primary me-2"></i>Edit Dokumen ' + data.term_label
            : '<i class="bi bi-cloud-arrow-up text-primary me-2"></i>Upload Dokumen ' + data.term_label;
        document.getElementById('terminDocModalInfoTitle').innerText = data.term_label + (data.percentage ? ' (' + data.percentage + ')' : '');
        document.getElementById('terminDocModalInfoSub').innerText = (data.invoice_number || '') + ' • ' + (data.nominal || '');
        document.getElementById('terminDocModalSubmitBtn').innerText = 'Simpan Dokumen ' + data.term_label;

        terminModalOrigMeta = {
            invoiceNumber: (data.invoice_number || '').trim(),
            journalNumber: (data.journal_number || '').trim(),
            hasSavedInv: !!data.invoice_file_name,
            hasSavedProof: !!data.proof_file_name
        };
        document.getElementById('terminDocModalInvNumber').value = data.invoice_number || '';
        document.getElementById('terminDocModalJournalNumber').value = data.journal_number || '';

        const badge = document.getElementById('terminDocModalStatusBadge');
        if (data.is_paid) {
            badge.style.background = '#DCFCE7';
            badge.style.color = '#15803D';
            badge.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>Lunas / Dibayar';
        } else {
            badge.style.background = '#FEF3C7';
            badge.style.color = '#B45309';
            badge.innerHTML = '<i class="bi bi-hourglass-split me-1"></i>Menunggu Pembayaran';
        }

        const invInput = document.getElementById('terminDocModalInvFile');
        const invLabel = document.getElementById('terminDocModalInvLabel');
        const invView = document.getElementById('terminDocModalInvView');
        const invRemove = document.getElementById('terminDocModalInvRemoveBtn');
        const invPickBtn = document.getElementById('terminDocModalInvPickBtn');
        const proofInput = document.getElementById('terminDocModalProofFile');
        const proofLabel = document.getElementById('terminDocModalProofLabel');
        const proofView = document.getElementById('terminDocModalProofView');
        const proofRemove = document.getElementById('terminDocModalProofRemoveBtn');
        const proofPickBtn = document.getElementById('terminDocModalProofPickBtn');
        const grWarnEl = document.getElementById('terminDocModalGrWarning');
        const hasUploadedGr = !!data.has_uploaded_gr;

        if (grWarnEl) {
            grWarnEl.style.display = hasUploadedGr ? 'none' : 'block';
        }
        if (invPickBtn) invPickBtn.disabled = !hasUploadedGr;
        if (proofPickBtn) proofPickBtn.disabled = !hasUploadedGr;

        invInput.value = '';
        if (data.invoice_file_name) {
            invLabel.innerText = data.invoice_file_name;
            invLabel.style.color = '#0F172A';
            invLabel.classList.remove('text-muted');
            invView.href = data.invoice_view_url;
            invView.style.display = 'inline-block';
            invRemove.style.display = 'inline-block';
            invPickBtn.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Ganti File';
        } else {
            invLabel.innerText = 'Belum ada file invoice dipilih';
            invLabel.style.color = '#64748B';
            invLabel.classList.add('text-muted');
            invView.style.display = 'none';
            invRemove.style.display = 'none';
            invPickBtn.innerHTML = '<i class="bi bi-upload me-1"></i>Pilih File';
        }

        proofInput.value = '';
        if (data.proof_file_name) {
            proofLabel.innerText = data.proof_file_name;
            proofLabel.style.color = '#0F172A';
            proofLabel.classList.remove('text-muted');
            proofView.href = data.proof_view_url;
            proofView.style.display = 'inline-block';
            if (proofRemove) proofRemove.style.display = 'inline-block';
            proofPickBtn.innerHTML = '<i class="bi bi-arrow-repeat me-1"></i>Ganti File';
        } else {
            proofLabel.innerText = 'Belum ada bukti bayar dipilih';
            proofLabel.style.color = '#64748B';
            proofLabel.classList.add('text-muted');
            proofView.style.display = 'none';
            if (proofRemove) proofRemove.style.display = 'none';
            proofPickBtn.innerHTML = '<i class="bi bi-upload me-1"></i>Pilih File';
        }

        bootstrap.Modal.getOrCreateInstance(document.getElementById('terminDocModal')).show();
    }

    function validateTerminDocModalForm(form) {
        const invNumEl = document.getElementById('terminDocModalInvNumber');
        const journalNumEl = document.getElementById('terminDocModalJournalNumber');
        const invNum = invNumEl ? invNumEl.value.trim() : '';
        const journalNum = journalNumEl ? journalNumEl.value.trim() : '';

        if (invNum !== '' && !GR_NUMBER_PATTERN.test(invNum)) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Nomor Invoice hanya boleh berisi huruf, angka, spasi, (/), (.), (-), atau (_).', 'warning');
            if (invNumEl) invNumEl.focus();
            return false;
        }
        if (journalNum !== '' && !GR_NUMBER_PATTERN.test(journalNum)) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Nomor Referensi / Bukti Bayar hanya boleh berisi huruf, angka, spasi, (/), (.), (-), atau (_).', 'warning');
            if (journalNumEl) journalNumEl.focus();
            return false;
        }

        const invFile = document.getElementById('terminDocModalInvFile');
        const proofFile = document.getElementById('terminDocModalProofFile');
        const hasInv = !!(invFile && invFile.files && invFile.files[0]);
        const hasProof = !!(proofFile && proofFile.files && proofFile.files[0]);
        const remInv = document.getElementById('terminDocModalRemoveInv').value === '1';
        const remProof = document.getElementById('terminDocModalRemoveProof').value === '1';
        const metaChanged = (invNum !== '' && invNum !== terminModalOrigMeta.invoiceNumber)
            || (journalNum !== terminModalOrigMeta.journalNumber);

        const finalHasInv = hasInv || (terminModalOrigMeta.hasSavedInv && !remInv);
        const finalHasProof = hasProof || (terminModalOrigMeta.hasSavedProof && !remProof);

        // Invoice & Bukti bayar keduanya mandatori (file lama yang dihapus harus diganti file baru)
        if (!finalHasInv) {
            if (typeof window.showAppToast === 'function') window.showAppToast('File Invoice bersifat mandatori dan wajib diunggah! Silakan pilih file Invoice.', 'warning');
            return false;
        }
        if (!finalHasProof) {
            if (typeof window.showAppToast === 'function') window.showAppToast('File Bukti Pembayaran Termin bersifat mandatori dan wajib diunggah! Silakan pilih file Bukti Pembayaran.', 'warning');
            return false;
        }

        if (!hasInv && !hasProof && !remInv && !remProof && !metaChanged) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Tidak ada perubahan atau file baru yang dipilih untuk disimpan.', 'warning');
            return false;
        }
        if (hasInv) {
            const c1 = validatePaymentFile(invFile.files[0]);
            if (!c1.valid) {
                if (typeof window.showAppToast === 'function') window.showAppToast(c1.message, 'error');
                return false;
            }
        }
        if (hasProof) {
            const c2 = validatePaymentFile(proofFile.files[0]);
            if (!c2.valid) {
                if (typeof window.showAppToast === 'function') window.showAppToast(c2.message, 'error');
                return false;
            }
        }
        return true;
    }

    function simpanDanSubmitQuotation() {
        syncQuotationDates();

        const tujuanInput = document.getElementById('tujuanPengirimanInput');
        if (!validateTujuanPengirimanInput()) {
            const isEmptyTujuan = !tujuanInput || tujuanInput.value.trim().length === 0;
            if (tujuanInput) {
                tujuanInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                tujuanInput.focus();
            }
            const msg = isEmptyTujuan
                ? (currentDeliveryMode === 'whatsapp'
                    ? 'Nomor HP tujuan wajib diisi sebelum menyimpan Quotation.'
                    : 'Alamat email tujuan wajib diisi sebelum menyimpan Quotation.')
                : (currentDeliveryMode === 'whatsapp'
                    ? 'Nomor HP tujuan tidak valid. Pastikan hanya berisi angka minimal 8 digit.'
                    : 'Alamat email tujuan tidak valid. Harap masukkan format email yang benar.');
            if (typeof window.showAppToast === 'function') window.showAppToast(msg, 'warning');
            return;
        }

        const totalHargaInput = document.getElementById('totalHargaField');
        const formHarga = document.getElementById('formHargaPenawaran');
        const formBiaya = document.getElementById('formBiayaPengerjaan');
        const formTermins = document.getElementById('formTerminsJson');
        const form = document.getElementById('presalesQuotationForm');

        const totalNum = getTotalHargaNumber();
        if (totalNum <= 0) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Mohon masukkan Total Harga Penawaran terlebih dahulu.', 'warning');
            if (totalHargaInput) {
                totalHargaInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
                totalHargaInput.focus();
            }
            return;
        }

        const totalTermin = terminList.reduce((sum, item) => sum + Number(item.nominal || 0), 0);
        if (terminList.length > 0 && totalTermin > totalNum) {
            if (typeof window.showAppToast === 'function') window.showAppToast('Total nominal termin pembayaran (' + formatRupiah(totalTermin) + ') melebihi Total Harga Penawaran (' + formatRupiah(totalNum) + ').', 'warning');
            return;
        }

        if (totalHargaInput && formHarga) {
            formHarga.value = totalNum.toString();
            if (formBiaya) {
                formBiaya.value = Math.round(totalNum / 1.11).toString();
            }
        }

        if (formTermins) {
            formTermins.value = JSON.stringify(terminList);
        }

        let confirmMessage = 'Quotation beserta skema termin pembayaran akan disimpan ke database. Lanjutkan?';
        let confirmVariant = 'success';
        if (terminList.length > 0 && totalTermin < totalNum) {
            const sisa = totalNum - totalTermin;
            confirmMessage = 'Total termin pembayaran belum mencapai 100% dari Total Harga Penawaran (sisa alokasi ' + formatRupiah(sisa) + '). Tetap simpan Quotation ke database?';
            confirmVariant = 'warning';
        }

        if (form) {
            if (typeof window.confirmAndSubmitForm === 'function') {
                window.confirmAndSubmitForm(form, {
                    title: 'Konfirmasi Simpan Quotation',
                    message: confirmMessage,
                    variant: confirmVariant,
                    confirmText: 'Ya, Simpan Quotation',
                    cancelText: 'Batal'
                });
            } else {
                form.submit();
            }
        }
    }

    function notifyQuotationLocked() {
        const msg = 'Quotation sudah disimpan dan tab dikunci.';
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(msg, 'warning');
        }
    }

    function notifyPaymentLocked() {
        const msg = 'Halaman Data Pembayaran & GR belum bisa dibuka. Halaman ini baru terbuka ketika CR sudah selesai atau setelah mencapai tahap Go-Live.';
        if (typeof window.showAppToast === 'function') {
            window.showAppToast(msg, 'warning');
        }
    }

    function switchCrTab(tab) {
        if (tab === 'quotation' && {{ $isQuotationLocked ? 'true' : 'false' }}) {
            notifyQuotationLocked();
            tab = 'detail';
        }
        if (tab === 'payment' && !{{ $isReadyInvoicing ? 'true' : 'false' }}) {
            notifyPaymentLocked();
            return;
        }

        const tabConfigs = {
            detail: { title: 'Detail Change Request', btnId: 'tabBtnDetail', contentId: 'tabContentDetail' },
            quotation: { title: 'Quotation', btnId: 'tabBtnQuotation', contentId: 'tabContentQuotation' },
            payment: { title: 'Data Pembayaran & GR', btnId: 'tabBtnPayment', contentId: 'tabContentPayment' }
        };

        const activeKey = tabConfigs[tab] ? tab : ({{ $isQuotationLocked ? 'true' : 'false' }} ? 'detail' : 'quotation');
        document.getElementById('pageHeaderTitle').innerText = tabConfigs[activeKey].title;

        Object.keys(tabConfigs).forEach(k => {
            const btn = document.getElementById(tabConfigs[k].btnId);
            const content = document.getElementById(tabConfigs[k].contentId);
            if (!btn || !content) return;
            if (k === activeKey) {
                btn.classList.add('active');
                content.style.display = 'block';
            } else {
                btn.classList.remove('active');
                content.style.display = 'none';
            }
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        const isQuotationLocked = {{ $isQuotationLocked ? 'true' : 'false' }};
        const isReadyInvoicing = {{ $isReadyInvoicing ? 'true' : 'false' }};
        const hasPaymentValidationError = {{ (isset($errors) && $errors->any() && (old('active_invoice_id') || old('active_payment_form'))) ? 'true' : 'false' }};

        let initialTab = isQuotationLocked ? 'detail' : 'quotation';
        const url = new URL(window.location.href);
        const q = url.searchParams.get('tab');
        if (hasPaymentValidationError && isReadyInvoicing) {
            initialTab = 'payment';
        } else if (['detail', 'quotation', 'payment'].includes(q)) {
            if (q === 'payment' && !isReadyInvoicing) {
                initialTab = isQuotationLocked ? 'detail' : 'quotation';
            } else if (q === 'quotation' && isQuotationLocked) {
                initialTab = 'detail';
            } else {
                initialTab = q;
            }
        }
        switchCrTab(initialTab);
        const thField = document.getElementById('totalHargaField');
        if (thField && thField.value) {
            onTotalHargaChange(thField);
        }
        syncQuotationDates();
        const deliverySelect = document.getElementById('metodePengirimanSelect');
        if (deliverySelect && deliverySelect.value === 'whatsapp') {
            onDeliveryMethodChange('whatsapp');
        } else {
            validateTujuanPengirimanInput();
        }
        renderTerminTable();
    });
</script>
@endsection