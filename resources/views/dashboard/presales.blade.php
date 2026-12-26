@extends('layouts.app')

@section('title', 'Dashboard Manajerial Presales • Monitoring CR')

@section('content')
@php
    $kpi = $kpiSummary ?? [];
    $stages = $stageCounts ?? [];
    $offerPeriods = $offerTrendPeriods ?? [];
    $payPeriods = $paymentTrendPeriods ?? [];
    $defaultOffer = $offerPeriods['monthly'] ?? ['subtitle' => '6 Bulan Terakhir', 'total_value_compact' => 'Rp 0', 'items' => []];
    $defaultPay = $payPeriods['monthly'] ?? ['subtitle' => '6 Bulan Terakhir', 'total_value_compact' => 'Rp 0', 'items' => []];
    $clientsList = $clients ?? collect();
    $projectsList = $projects ?? collect();
    $clientBars = $clientBreakdown ?? [];
    $pay = $paymentSummary ?? [];
    $needQuot = $needQuotList ?? ($needQuotationList ?? []);
    $needGr = $needGrBillingList ?? [];
    $rows = $monitoringRows ?? collect();

    $buildSmoothSvg = function (array $values, int $width = 460, int $height = 165) {
        $count = count($values);
        if ($count === 0) {
            return ['line' => '', 'area' => '', 'points' => [], 'baseY' => 132, 'padLeft' => 36, 'rightX' => 440, 'yTicks' => []];
        }

        $padLeft = 36;
        $padRight = 20;
        $padTop = 26;
        $padBottom = 28;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;

        $rawMax = max($values);
        if ($rawMax > 0 && $rawMax <= 10) {
            $niceMax = (float) max(4, (int) ceil($rawMax / 2) * 2);
        } elseif ($rawMax > 10) {
            $step = pow(10, floor(log10($rawMax)));
            $niceMax = ceil($rawMax / ($step / 2)) * ($step / 2);
        } else {
            $niceMax = 4.0;
        }

        $points = [];
        foreach ($values as $idx => $val) {
            $x = $count > 1 ? $padLeft + ($idx / ($count - 1)) * $plotW : $padLeft + ($plotW / 2);
            $ratio = $niceMax > 0 ? min(1, max(0, $val / $niceMax)) : 0;
            $y = $padTop + $plotH - ($ratio * $plotH);
            $points[] = ['x' => round($x, 1), 'y' => round($y, 1), 'val' => $val];
        }

        $linePath = '';
        foreach ($points as $i => $pt) {
            if ($i === 0) {
                $linePath .= "M {$pt['x']} {$pt['y']}";
            } else {
                $prev = $points[$i - 1];
                $cpX = round(($prev['x'] + $pt['x']) / 2, 1);
                $linePath .= " C {$cpX} {$prev['y']}, {$cpX} {$pt['y']}, {$pt['x']} {$pt['y']}";
            }
        }

        $baseY = $padTop + $plotH;
        $firstPt = $points[0];
        $lastPt = $points[$count - 1];
        $areaPath = $linePath . " L {$lastPt['x']} {$baseY} L {$firstPt['x']} {$baseY} Z";

        $yTicks = [];
        for ($t = 0; $t <= 4; $t++) {
            $valTick = ($niceMax / 4) * $t;
            $yTick = round($baseY - ($t / 4) * $plotH, 1);
            $yTicks[] = [
                'y' => $yTick,
                'label' => $valTick >= 10 || $valTick == floor($valTick)
                    ? (string) round($valTick)
                    : number_format($valTick, 1, ',', '.'),
            ];
        }

        return [
            'line' => $linePath,
            'area' => $areaPath,
            'points' => $points,
            'baseY' => $baseY,
            'padLeft' => $padLeft,
            'rightX' => $width - $padRight,
            'yTicks' => $yTicks,
        ];
    };

    $offerItems = $defaultOffer['items'] ?? [];
    $payItems = $defaultPay['items'] ?? [];
    $offerChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['value_juta'] ?? 0), $offerItems));
    $payChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['value_juta'] ?? 0), $payItems));

    $psDevSteps = [
        ['key' => 'develop', 'label' => 'Develop', 'count' => (int) ($stages['develop'] ?? 0), 'icon' => 'bi-code-slash', 'bg' => '#F5F3FF', 'border' => '#DDD6FE', 'accent' => '#7C3AED'],
        ['key' => 'sit', 'label' => 'SIT', 'count' => (int) ($stages['sit'] ?? 0), 'icon' => 'bi-display', 'bg' => '#FDF2F8', 'border' => '#FBCFE8', 'accent' => '#DB2777'],
        ['key' => 'uat', 'label' => 'UAT', 'count' => (int) ($stages['uat'] ?? 0), 'icon' => 'bi-people', 'bg' => '#FFFBEB', 'border' => '#FDE68A', 'accent' => '#D97706'],
        ['key' => 'training', 'label' => 'Training', 'count' => (int) ($stages['training'] ?? 0), 'icon' => 'bi-mortarboard', 'bg' => '#F0FDFA', 'border' => '#99F6E4', 'accent' => '#0F766E'],
        ['key' => 'golive', 'label' => 'Go-Live', 'count' => (int) ($stages['golive'] ?? 0), 'icon' => 'bi-rocket-takeoff', 'bg' => '#ECFDF5', 'border' => '#A7F3D0', 'accent' => '#059669'],
    ];
    $psDevTotal = array_sum(array_column($psDevSteps, 'count'));

    $pipelineCards = [
        ['key' => 'quotation', 'label' => 'Quotation', 'count' => (int) ($stages['quotation'] ?? 0), 'hint' => null, 'icon' => 'bi-file-earmark-spreadsheet', 'bg' => '#FEFCE8', 'border' => '#FEF08A', 'accent' => '#CA8A04'],
        ['key' => 'dev_group', 'label' => 'Development', 'count' => $psDevTotal, 'hint' => '5 Sub-tahap', 'icon' => 'bi-code-slash', 'bg' => '#F5F3FF', 'border' => '#C4B5FD', 'accent' => '#7C3AED'],
        ['key' => 'invoice', 'label' => 'Invoice', 'count' => (int) ($stages['invoice'] ?? 0), 'hint' => null, 'icon' => 'bi-receipt', 'bg' => '#ECFEFF', 'border' => '#A5F3FC', 'accent' => '#0891B2'],
        ['key' => 'selesai', 'label' => 'Selesai', 'count' => (int) ($stages['selesai'] ?? 0), 'hint' => null, 'icon' => 'bi-check-circle', 'bg' => '#DCFCE7', 'border' => '#86EFAC', 'accent' => '#15803D'],
    ];
@endphp

<style>
    .ps-canvas {
        width: 100%;
        padding-bottom: 2rem;
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        color: var(--heading, #0F172A);
    }

    .ps-header-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        padding-bottom: 1rem;
        margin-bottom: 1.25rem;
        border-bottom: 1.5px solid var(--line, #E2E8F0);
    }

    .ps-header-actions {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: nowrap;
        flex-shrink: 0;
    }

    .ps-select-inline {
        width: auto !important;
        min-width: 140px;
        max-width: 210px;
        height: 36px;
        border-radius: 9px;
        border: 1px solid var(--line, #DCE3EE);
        background-color: var(--panel, #FFFFFF);
        color: var(--heading, #0F172A);
        font-size: 0.81rem;
        font-weight: 600;
        padding: 0 2rem 0 0.8rem;
        cursor: pointer;
        flex: 0 0 auto;
    }

    .ps-input-inline {
        width: 225px !important;
        height: 36px;
        padding-left: 1.95rem;
        border-radius: 9px;
        font-size: 0.81rem;
        flex: 0 0 auto;
    }

    .ps-btn-primary {
        height: 36px;
        background: #0063D7;
        color: #FFFFFF !important;
        border-radius: 9px;
        padding: 0 0.95rem;
        font-size: 0.81rem;
        font-weight: 700;
        border: none;
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        white-space: nowrap;
        flex-shrink: 0;
        box-shadow: 0 3px 10px rgba(0, 99, 215, 0.22);
        text-decoration: none;
    }

    @media (max-width: 1100px) {
        .ps-header-bar { flex-direction: column; align-items: flex-start; }
        .ps-header-actions { flex-wrap: wrap; }
    }

    /* 5 Solid KPI Cards */
    .ps-kpi-row {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 0.85fr)) repeat(3, minmax(175px, 1.15fr));
        gap: 0.95rem;
        margin-bottom: 1.25rem;
    }

    @media (max-width: 1279px) {
        .ps-kpi-row { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 767px) {
        .ps-kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    .ps-kpi {
        border-radius: 16px;
        padding: 1.15rem 1.2rem;
        display: flex;
        align-items: center;
        gap: 0.9rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        transition: transform 0.16s ease, box-shadow 0.16s ease;
        cursor: pointer;
        text-align: left;
        width: 100%;
    }

    .ps-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.07);
    }

    .ps-kpi-blue { background: #EFF6FF; border: 1.5px solid #BFDBFE; }
    .ps-kpi-blue .ps-kpi-ico { background: #DBEAFE; color: #1D4ED8; }
    .ps-kpi-blue .ps-kpi-val { color: #1E3A8A; }

    .ps-kpi-amber { background: #FFFBEB; border: 1.5px solid #FDE68A; }
    .ps-kpi-amber .ps-kpi-ico { background: #FEF3C7; color: #B45309; }
    .ps-kpi-amber .ps-kpi-val { color: #92400E; }

    .ps-kpi-indigo { background: #EEF2FF; border: 1.5px solid #C7D2FE; }
    .ps-kpi-indigo .ps-kpi-ico { background: #E0E7FF; color: #4338CA; }
    .ps-kpi-indigo .ps-kpi-val { color: #312E81; }

    .ps-kpi-emerald { background: #DCFCE7; border: 1.5px solid #86EFAC; }
    .ps-kpi-emerald .ps-kpi-ico { background: #BBF7D0; color: #15803D; }
    .ps-kpi-emerald .ps-kpi-val { color: #14532D; }

    .ps-kpi-teal { background: #CCFBF1; border: 1.5px solid #5EEAD4; }
    .ps-kpi-teal .ps-kpi-ico { background: #99F6E4; color: #0F766E; }
    .ps-kpi-teal .ps-kpi-val { color: #115E59; }

    .ps-kpi-ico {
        width: 44px;
        height: 44px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        flex-shrink: 0;
    }

    .ps-kpi-label {
        font-size: 0.79rem;
        color: #475569;
        font-weight: 700;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ps-kpi-val {
        font-size: 1.55rem;
        font-weight: 800;
        line-height: 1.15;
        margin-top: 2px;
    }

    .ps-card {
        background: var(--panel, #FFFFFF);
        border: 1px solid var(--line, #E2E8F0);
        border-radius: 16px;
        padding: 1.2rem 1.3rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }

    .ps-card-title {
        font-size: 0.95rem;
        font-weight: 800;
        color: var(--heading, #0F172A);
        margin: 0;
    }

    /* Pipeline toggle: 1 baris Alur Utama (4 kartu) atau Tahap Development (5 kartu), Read-Only */
    .ps-lc-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 0.75rem;
        padding: 2px;
    }

    .ps-lc-grid-dev {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.75rem;
        padding: 2px;
    }

    .ps-lc-item {
        border-radius: 12px;
        padding: 0.82rem 0.5rem;
        text-align: center;
        position: relative;
        cursor: default;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 92px;
        min-width: 0;
    }

    .ps-lc-chevron {
        position: absolute;
        right: -0.52rem;
        top: 50%;
        transform: translateY(-50%);
        color: #94A3B8;
        font-size: 0.65rem;
        pointer-events: none;
        z-index: 2;
    }

    .ps-lc-tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        margin-left: 0.3rem;
        padding: 0.05rem 0.42rem;
        border-radius: 999px;
        font-size: 0.66rem;
        font-weight: 800;
        background: rgba(100, 116, 139, 0.14);
        color: inherit;
    }

    .ps-period-btn.is-active .ps-lc-tab-count {
        background: rgba(255, 255, 255, 0.24);
        color: #FFFFFF;
    }

    @media (max-width: 991px) {
        .ps-lc-grid,
        .ps-lc-grid-dev { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .ps-lc-chevron { display: none; }
    }

    @media (max-width: 575px) {
        .ps-lc-grid,
        .ps-lc-grid-dev { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    /* Period Switcher */
    .ps-period-switch {
        display: inline-flex;
        align-items: center;
        background: var(--panel-secondary, #F1F5F9);
        border: 1px solid var(--line, #E2E8F0);
        border-radius: 10px;
        padding: 3px;
        gap: 2px;
    }

    .ps-period-btn {
        border: none;
        background: transparent;
        color: var(--muted, #64748B);
        font-size: 0.75rem;
        font-weight: 700;
        padding: 0.32rem 0.78rem;
        border-radius: 7px;
        cursor: pointer;
        transition: all 0.14s ease;
    }

    .ps-period-btn.is-active {
        background: #0063D7;
        color: #FFFFFF;
        box-shadow: 0 2px 6px rgba(0, 99, 215, 0.22);
    }

    .ps-mini-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        padding: 0.58rem 0.8rem;
        border-radius: 10px;
        border: 1px solid var(--line, #E5EAF2);
        background: var(--panel, #FFFFFF);
        text-decoration: none;
        color: inherit;
        transition: border-color 0.14s ease, background-color 0.14s ease;
    }

    .ps-mini-row:hover { border-color: #93C5FD; background: #F8FAFC; }

    .ps-client-link {
        display: flex;
        align-items: center;
        gap: 0.7rem;
        padding: 0.36rem 0.45rem;
        border-radius: 8px;
        text-decoration: none;
        color: inherit;
        transition: background-color 0.14s ease;
    }

    .ps-client-link:hover { background: #F1F5F9; }

    .ps-table-toolbar {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: nowrap;
        flex-shrink: 0;
    }

    @media (max-width: 767px) {
        .ps-table-toolbar { flex-wrap: wrap; width: 100%; }
        .ps-input-inline { width: 100% !important; }
    }

    .ps-table thead th {
        font-size: 0.73rem;
        font-weight: 700;
        color: #64748B;
        background: #F8FAFC;
        border-bottom: 1px solid #E2E8F0;
        padding: 0.72rem 0.9rem;
        white-space: nowrap;
    }

    .ps-table tbody td {
        font-size: 0.82rem;
        padding: 0.82rem 0.9rem;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
    }

    .ps-table tbody tr:last-child td { border-bottom: none; }
    .ps-table tbody tr:hover { background: rgba(37, 99, 235, 0.025); }

    .ps-tip {
        position: absolute;
        pointer-events: none;
        background: #0F172A;
        color: #FFFFFF;
        font-size: 0.72rem;
        font-weight: 600;
        padding: 0.3rem 0.58rem;
        border-radius: 7px;
        white-space: nowrap;
        z-index: 20;
        opacity: 0;
        transition: opacity 0.12s ease;
    }
</style>

<div class="ps-canvas">

    {{-- ── 1. HEADER & FILTER KONTEKSTUAL (1 BARIS) ── --}}
    <div class="ps-header-bar">
        <div class="min-w-0">
            <h1 class="fw-bold mb-0" style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em;">
                Dashboard Manajerial Presales
            </h1>
            <p class="mb-0 text-truncate" style="font-size: 0.8rem; color: var(--muted, #64748B);">
                Ringkasan nilai penawaran, status penagihan termin, piutang klien, dan pipeline CR aktif
            </p>
        </div>

        <form method="GET" action="{{ route('presales.dashboard') }}" class="ps-header-actions">
            <select name="client_id" class="form-select ps-select-inline" onchange="this.form.submit()" aria-label="Filter Klien">
                <option value="">Semua Klien</option>
                @foreach($clientsList as $cl)
                    <option value="{{ $cl->id }}" {{ (int) ($selectedClientId ?? 0) === (int) $cl->id ? 'selected' : '' }}>
                        {{ $cl->company }}
                    </option>
                @endforeach
            </select>

            <select name="project_id" class="form-select ps-select-inline" onchange="this.form.submit()" aria-label="Filter Aplikasi">
                <option value="">Semua Aplikasi</option>
                @foreach($projectsList as $pr)
                    <option value="{{ $pr->id }}" {{ (int) ($selectedProjectId ?? 0) === (int) $pr->id ? 'selected' : '' }}>
                        {{ $pr->nama_proyek }}
                    </option>
                @endforeach
            </select>

            <select name="year" class="form-select ps-select-inline" style="min-width: 128px;" onchange="this.form.submit()" aria-label="Filter Tahun">
                <option value="all" {{ ($selectedYear ?? 'all') === 'all' ? 'selected' : '' }}>Semua Tahun</option>
                @foreach($availableYears ?? [] as $yr)
                    <option value="{{ $yr }}" {{ (string) ($selectedYear ?? '') === (string) $yr ? 'selected' : '' }}>
                        Tahun {{ $yr }}
                    </option>
                @endforeach
            </select>

            <a href="{{ route('presales.persetujuan') }}" class="ps-btn-primary">
                <i class="bi bi-file-earmark-check"></i>
                <span>Siap Quotation ({{ $kpi['menunggu_quotation'] ?? 0 }})</span>
            </a>
        </form>
    </div>

    {{-- ── 2. 5 KARTU KPI MANAJERIAL PRESALES ── --}}
    <div class="ps-kpi-row">
        <button type="button" class="ps-kpi ps-kpi-blue" onclick="filterPresalesTable('all', true)">
            <div class="ps-kpi-ico"><i class="bi bi-kanban"></i></div>
            <div class="min-w-0">
                <div class="ps-kpi-label">Total Pipeline CR</div>
                <div class="ps-kpi-val">{{ $kpi['total_pipeline'] ?? 0 }}</div>
            </div>
        </button>

        <button type="button" class="ps-kpi ps-kpi-amber" onclick="filterPresalesTable('quotation', true)">
            <div class="ps-kpi-ico"><i class="bi bi-hourglass-split"></i></div>
            <div class="min-w-0">
                <div class="ps-kpi-label">Menunggu Quotation</div>
                <div class="ps-kpi-val">{{ $kpi['menunggu_quotation'] ?? 0 }}</div>
            </div>
        </button>

        <button type="button" class="ps-kpi ps-kpi-indigo" onclick="filterPresalesTable('all', true)"
                title="Rp {{ number_format((float) ($kpi['total_nilai'] ?? 0), 0, ',', '.') }}">
            <div class="ps-kpi-ico"><i class="bi bi-briefcase"></i></div>
            <div class="min-w-0">
                <div class="ps-kpi-label">Total Nilai Penawaran</div>
                <div class="ps-kpi-val text-truncate" style="font-size: 1.32rem;">{{ $kpi['total_nilai_compact'] ?? 'Rp 0' }}</div>
            </div>
        </button>

        <button type="button" class="ps-kpi ps-kpi-emerald" onclick="filterPresalesTable('selesai', true)"
                title="Sudah dibayar: Rp {{ number_format((float) ($kpi['total_paid'] ?? 0), 0, ',', '.') }}">
            <div class="ps-kpi-ico"><i class="bi bi-cash-coin"></i></div>
            <div class="min-w-0">
                <div class="ps-kpi-label">Sudah Terbayar ({{ $kpi['paid_pct'] ?? 0 }}%)</div>
                <div class="ps-kpi-val text-truncate" style="font-size: 1.32rem;">{{ $kpi['total_paid_compact'] ?? 'Rp 0' }}</div>
            </div>
        </button>

        <button type="button" class="ps-kpi ps-kpi-teal" onclick="filterPresalesTable('billing_group', true)"
                title="Sisa piutang termin: Rp {{ number_format((float) ($kpi['total_outstanding'] ?? 0), 0, ',', '.') }}">
            <div class="ps-kpi-ico"><i class="bi bi-receipt"></i></div>
            <div class="min-w-0">
                <div class="ps-kpi-label">Sisa Tagihan ({{ $kpi['unpaid_termin'] ?? 0 }} Termin)</div>
                <div class="ps-kpi-val text-truncate" style="font-size: 1.32rem;">{{ $kpi['total_outstanding_compact'] ?? 'Rp 0' }}</div>
            </div>
        </button>
    </div>

    {{-- ── 3. ALUR PIPELINE KOMERSIAL & DELIVERY (TOGGLE 1 BARIS, READ-ONLY) ── --}}
    <div class="ps-card mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h2 class="ps-card-title">Pipeline Komersial &amp; Penagihan</h2>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button" id="resetPsLifecycleBadge" class="btn btn-sm btn-outline-primary d-none" style="border-radius: 999px; font-size: 0.72rem; font-weight: 700; padding: 0.18rem 0.7rem;" onclick="filterPresalesTable('all', false)">
                    <i class="bi bi-x-circle me-1"></i>Tampilkan Semua
                </button>
                <div class="ps-period-switch" role="tablist" aria-label="Pilih tampilan pipeline">
                    <button type="button" class="ps-period-btn is-active" data-ps-lc-tab-btn="main" role="tab" aria-selected="true" onclick="switchPsLifecycleTab('main')">
                        Alur Utama
                    </button>
                    <button type="button" class="ps-period-btn" data-ps-lc-tab-btn="dev" role="tab" aria-selected="false" onclick="switchPsLifecycleTab('dev')">
                        Tahap Development<span class="ps-lc-tab-count">{{ $psDevTotal }}</span>
                    </button>
                </div>
            </div>
        </div>

        <div id="psLcPanelMain" class="ps-lc-grid" role="tabpanel">
            @foreach($pipelineCards as $idx => $pc)
                <div class="ps-lc-item" data-stage-card="{{ $pc['key'] }}"
                     style="background: {{ $pc['bg'] }}; border: 1.5px solid {{ $pc['border'] }};">
                    <div style="color: {{ $pc['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $pc['icon'] }}"></i>
                    </div>
                    <div class="fw-bold mt-1" style="font-size: 1.25rem; line-height: 1.15; color: #0F172A;">
                        {{ $pc['count'] }}
                    </div>
                    <div class="fw-semibold mt-1" style="font-size: 0.72rem; color: #1E293B;">
                        {{ $pc['label'] }}
                    </div>
                    @if(!empty($pc['hint']))
                        <div style="font-size: 0.62rem; color: #6D28D9; font-weight: 700; margin-top: 2px;">{{ $pc['hint'] }}</div>
                    @endif
                    @if($idx < count($pipelineCards) - 1)
                        <span class="ps-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>

        <div id="psLcPanelDev" class="ps-lc-grid-dev d-none" role="tabpanel">
            @foreach($psDevSteps as $idx => $step)
                <div class="ps-lc-item" data-stage-card="{{ $step['key'] }}"
                     style="background: {{ $step['bg'] }}; border: 1.5px solid {{ $step['border'] }};">
                    <div style="color: {{ $step['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $step['icon'] }}"></i>
                    </div>
                    <div class="fw-bold mt-1" style="font-size: 1.25rem; line-height: 1.15; color: #0F172A;">
                        {{ $step['count'] }}
                    </div>
                    <div class="fw-semibold mt-1" style="font-size: 0.72rem; color: #1E293B;">
                        {{ $step['label'] }}
                    </div>
                    @if($idx < count($psDevSteps) - 1)
                        <span class="ps-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- ── 4. DUA GRAFIK MANAJERIAL DALAM 1 BARIS (HARIAN / MINGGUAN / BULANAN / TAHUNAN) ── --}}
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <span class="fw-bold" style="font-size: 0.84rem; color: var(--muted, #64748B);">
            ANALITIK NILAI PENAWARAN &amp; PEMBAYARAN MASUK
        </span>
        <div class="ps-period-switch" role="tablist" aria-label="Pilih Periode Grafik Presales">
            <button type="button" class="ps-period-btn" data-period-btn="daily" onclick="switchPresalesPeriod('daily')">Harian</button>
            <button type="button" class="ps-period-btn" data-period-btn="weekly" onclick="switchPresalesPeriod('weekly')">Mingguan</button>
            <button type="button" class="ps-period-btn is-active" data-period-btn="monthly" onclick="switchPresalesPeriod('monthly')">Bulanan</button>
            <button type="button" class="ps-period-btn" data-period-btn="yearly" onclick="switchPresalesPeriod('yearly')">Tahunan</button>
        </div>
    </div>

    <div class="row g-3 mb-3">
        {{-- Grafik 1: Tren Nilai Penawaran CR --}}
        <div class="col-md-6 col-12">
            <div class="ps-card h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h3 class="ps-card-title">Tren Nilai Penawaran CR</h3>
                        <span id="psOfferSub" style="font-size: 0.72rem; color: var(--muted, #64748B); font-weight: 600;">
                            Rp juta &bull; {{ $defaultOffer['subtitle'] ?? '6 Bulan Terakhir' }}
                        </span>
                    </div>
                    <span id="psOfferBadge" class="badge rounded-pill" style="background: #DBEAFE; color: #1E40AF; font-size: 0.72rem; font-weight: 700; padding: 0.32rem 0.7rem;">
                        Total: {{ $defaultOffer['total_value_compact'] ?? 'Rp 0' }}
                    </span>
                </div>

                <div class="position-relative" data-chart-wrap>
                    <div class="ps-tip" data-chart-tooltip></div>
                    <svg id="svgPsOffer" viewBox="0 0 460 165" class="w-100" style="overflow: visible;">
                        <defs>
                            <linearGradient id="psBlueArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#2563EB" stop-opacity="0.28" />
                                <stop offset="100%" stop-color="#2563EB" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($offerChart['yTicks'] as $tick)
                                <line x1="{{ $offerChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $offerChart['rightX'] }}" y2="{{ $tick['y'] }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $offerChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($offerChart['area'])
                                <path d="{{ $offerChart['area'] }}" fill="url(#psBlueArea)" />
                                <path d="{{ $offerChart['line'] }}" fill="none" stroke="#2563EB" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($offerChart['points'] as $idx => $pt)
                                @php
                                    $m = $offerItems[$idx] ?? ['label' => '', 'full_label' => '', 'value' => 0];
                                    $ptLbl = $pt['val'] >= 10 || $pt['val'] == floor($pt['val']) ? (string) round($pt['val']) : number_format($pt['val'], 1, ',', '.');
                                @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="10.5" font-weight="800" fill="#1E293B" text-anchor="middle">{{ $ptLbl }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#2563EB" stroke-width="2.3" style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: Rp {{ number_format((float) ($m['value'] ?? 0), 0, ',', '.') }}" />
                                <text x="{{ $pt['x'] }}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? '' }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>

        {{-- Grafik 2: Tren Pembayaran Masuk --}}
        <div class="col-md-6 col-12">
            <div class="ps-card h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h3 class="ps-card-title">Tren Pembayaran Masuk</h3>
                        <span id="psPaySub" style="font-size: 0.72rem; color: var(--muted, #64748B); font-weight: 600;">
                            Rp juta &bull; {{ $defaultPay['subtitle'] ?? '6 Bulan Terakhir' }}
                        </span>
                    </div>
                    <span id="psPayBadge" class="badge rounded-pill" style="background: #CCFBF1; color: #0F766E; font-size: 0.72rem; font-weight: 700; padding: 0.32rem 0.7rem;">
                        Lunas: {{ $defaultPay['total_value_compact'] ?? 'Rp 0' }}
                    </span>
                </div>

                <div class="position-relative" data-chart-wrap>
                    <div class="ps-tip" data-chart-tooltip></div>
                    <svg id="svgPsPay" viewBox="0 0 460 165" class="w-100" style="overflow: visible;">
                        <defs>
                            <linearGradient id="psGreenArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#10B981" stop-opacity="0.30" />
                                <stop offset="100%" stop-color="#10B981" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($payChart['yTicks'] as $tick)
                                <line x1="{{ $payChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $payChart['rightX'] }}" y2="{{ $tick['y'] }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $payChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($payChart['area'])
                                <path d="{{ $payChart['area'] }}" fill="url(#psGreenArea)" />
                                <path d="{{ $payChart['line'] }}" fill="none" stroke="#0D9488" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($payChart['points'] as $idx => $pt)
                                @php
                                    $m = $payItems[$idx] ?? ['label' => '', 'full_label' => '', 'value' => 0];
                                    $ptLbl = $pt['val'] >= 10 || $pt['val'] == floor($pt['val']) ? (string) round($pt['val']) : number_format($pt['val'], 1, ',', '.');
                                @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="10.5" font-weight="800" fill="#0F766E" text-anchor="middle">{{ $ptLbl }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#0D9488" stroke-width="2.3" style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: Rp {{ number_format((float) ($m['value'] ?? 0), 0, ',', '.') }}" />
                                <text x="{{ $pt['x'] }}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? '' }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    {{-- ── 5. 3 SECTION MANAJERIAL (PIPELINE PER KLIEN, STATUS TAGIHAN, PRIORITAS TINDAK LANJUT) ── --}}
    <div class="row g-3 mb-3">
        {{-- 1. Nilai Pipeline per Klien --}}
        <div class="col-lg-4 col-md-6 col-12">
            <div class="ps-card h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="ps-card-title">Pipeline per Klien</h3>
                    @if($selectedClientId)
                        <a href="{{ route('presales.dashboard', ['year' => $selectedYear]) }}" style="font-size: 0.78rem; font-weight: 700;">Reset Filter</a>
                    @else
                        <span style="font-size: 0.75rem; color: #64748B;">Klik untuk filter</span>
                    @endif
                </div>

                @if(empty($clientBars))
                    <div class="text-muted small py-3">Belum ada data klien pada pipeline Presales.</div>
                @else
                    <div class="d-flex flex-column gap-2">
                        @foreach($clientBars as $cb)
                            @php
                                $isSelClient = (int) ($selectedClientId ?? 0) === (int) $cb['client_id'];
                                $cUrl = $isSelClient
                                    ? route('presales.dashboard', ['year' => $selectedYear])
                                    : route('presales.dashboard', ['client_id' => $cb['client_id'], 'year' => $selectedYear]);
                            @endphp
                            <a href="{{ $cUrl }}" class="ps-client-link" title="{{ $cb['company'] }} ({{ $cb['count'] }} CR • {{ $cb['value_compact'] }} • Piutang {{ $cb['outstanding_compact'] }})">
                                <span class="text-truncate" style="width: 125px; flex-shrink: 0; font-size: 0.81rem; font-weight: {{ $isSelClient ? '800' : '600' }}; color: {{ $isSelClient ? '#2563EB' : '#1E293B' }};">
                                    {{ $cb['company'] }}
                                </span>
                                <div class="flex-grow-1" style="height: 11px; background: #EFF6FF; border-radius: 999px; overflow: hidden;">
                                    <div style="height: 100%; width: {{ $cb['width_pct'] }}%; background: linear-gradient(90deg, #2563EB 0%, #60A5FA 100%); border-radius: 999px;"></div>
                                </div>
                                <span class="fw-bold text-nowrap" style="font-size: 0.78rem; color: #0F172A;">{{ $cb['value_compact'] }}</span>
                            </a>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- 2. Status Tagihan & Termin --}}
        <div class="col-lg-4 col-md-6 col-12">
            @php
                $totalTermin = (int) ($pay['total_termin'] ?? 0);
                $paidTermin = (int) ($pay['paid_termin'] ?? 0);
                $unpaidTermin = (int) ($pay['unpaid_termin'] ?? 0);
                $paidPct = (int) ($pay['paid_pct'] ?? 0);
                $unpaidPct = (int) ($pay['unpaid_pct'] ?? 0);
                $upcomingUnpaid = $pay['upcoming_unpaid'] ?? [];
                $isAllPaid = $totalTermin > 0 && $unpaidTermin === 0;
            @endphp
            <div class="ps-card h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="ps-card-title">Status Tagihan &amp; Termin</h3>
                    <span class="badge rounded-pill" style="background: {{ $isAllPaid ? '#DCFCE7' : '#F1F5F9' }}; color: {{ $isAllPaid ? '#15803D' : '#1E293B' }}; font-size: 0.74rem; font-weight: 700; padding: 0.3rem 0.7rem;">
                        Total {{ $pay['total_billed_compact'] ?? 'Rp 0' }}
                    </span>
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <div style="background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 10px; padding: 0.62rem 0.75rem;">
                            <div style="font-size: 0.73rem; color: #047857; font-weight: 700;">Sudah Terbayar</div>
                            <div class="fw-bold text-truncate" style="font-size: 0.92rem; color: #065F46;">Rp {{ number_format((float) ($pay['total_paid'] ?? 0), 0, ',', '.') }}</div>
                            <div style="font-size: 0.72rem; color: #047857; font-weight: 600;">{{ $paidTermin }} termin ({{ $paidPct }}%)</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div style="background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 10px; padding: 0.62rem 0.75rem;">
                            <div style="font-size: 0.73rem; color: #334155; font-weight: 700;">Belum Terbayar</div>
                            <div class="fw-bold text-truncate" style="font-size: 0.92rem; color: #0F172A;">Rp {{ number_format((float) ($pay['total_outstanding'] ?? 0), 0, ',', '.') }}</div>
                            <div style="font-size: 0.72rem; color: #475569; font-weight: 600;">{{ $unpaidTermin }} termin ({{ $unpaidPct }}%)</div>
                        </div>
                    </div>
                </div>

                <div class="my-2.5">
                    <div style="height: 7px; background: #E2E8F0; border-radius: 999px; overflow: hidden;">
                        <div style="height: 100%; width: {{ $paidPct }}%; background: #10B981; border-radius: 999px;"></div>
                    </div>
                </div>

                @if(!empty($upcomingUnpaid))
                    <div class="d-flex flex-column gap-2 mt-1">
                        <div style="font-size: 0.72rem; font-weight: 700; color: #475569; text-transform: uppercase;">Termin Belum Terbayar</div>
                        @foreach(array_slice($upcomingUnpaid, 0, 2) as $dueItem)
                            <a href="{{ route('presales.review', ['changeRequest' => $dueItem['change_request_id'], 'tab' => 'payment']) }}" class="ps-mini-row" style="display: block; padding: 0.55rem 0.75rem;">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span class="badge" style="background: #EFF6FF; color: #1D4ED8; font-family: var(--font-mono, monospace); font-size: 0.71rem; font-weight: 700;">
                                        {{ $dueItem['kode_cr'] }} &bull; {{ $dueItem['term_name'] }}
                                    </span>
                                    <span class="d-inline-flex align-items-center gap-2 flex-shrink-0 fw-bold" style="font-size: 0.8rem; color: #0F172A;">
                                        <span>Rp {{ number_format((float) $dueItem['nominal'], 0, ',', '.') }}</span>
                                        <i class="bi bi-arrow-right text-muted"></i>
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="fw-semibold text-truncate" style="font-size: 0.76rem; color: #1E293B;">{{ $dueItem['company'] }} &bull; {{ $dueItem['cr_title'] }}</span>
                                    <span class="flex-shrink-0" style="font-size: 0.72rem; color: {{ !empty($dueItem['is_overdue']) ? '#DC2626' : '#475569' }}; font-weight: 600;">{{ $dueItem['due_label'] }}</span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @elseif($isAllPaid)
                    <div class="mt-2 pt-2 border-top" style="font-size: 0.8rem; color: #15803D; font-weight: 600;">
                        <i class="bi bi-check-circle-fill me-1"></i>Seluruh {{ $totalTermin }} termin telah lunas.
                    </div>
                @else
                    <div class="mt-2 pt-2 border-top" style="font-size: 0.8rem; color: #475569;">
                        Belum ada termin pembayaran yang diterbitkan.
                    </div>
                @endif
            </div>
        </div>

        {{-- 3. Prioritas Tindak Lanjut Presales --}}
        <div class="col-lg-4 col-12">
            @php
                $totalActionCount = count($needQuot) + count($needGr) + ((int) ($overdueInvoicesCount ?? 0) > 0 ? 1 : 0);
            @endphp
            <div class="ps-card h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="ps-card-title">Prioritas Tindak Lanjut</h3>
                    <span class="badge rounded-pill" style="background: {{ $totalActionCount > 0 ? '#FEF3C7' : '#DCFCE7' }}; color: {{ $totalActionCount > 0 ? '#B45309' : '#15803D' }}; font-size: 0.74rem; font-weight: 700; padding: 0.3rem 0.7rem;">
                        {{ $totalActionCount > 0 ? ($totalActionCount . ' Perlu Aksi') : 'Terkendali' }}
                    </span>
                </div>

                <div class="d-flex flex-column gap-2">
                    @foreach($needQuot as $nq)
                        <a href="{{ route('presales.review', ['changeRequest' => $nq['id'], 'tab' => 'quotation']) }}" class="ps-mini-row" style="background: #FFFBEB; border-color: #FDE68A;">
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="badge" style="background: #FEF3C7; color: #92400E; font-size: 0.7rem; font-weight: 700;">Perlu Quotation</span>
                                    <span class="fw-bold text-truncate" style="font-size: 0.8rem; color: #0F172A;">{{ $nq['judul'] }}</span>
                                </div>
                                <div style="font-size: 0.73rem; color: #78350F;">
                                    {{ $nq['kode_cr'] }} &bull; {{ $nq['company'] }} &bull; Est. Rp {{ number_format((float) $nq['saran_harga'], 0, ',', '.') }}
                                </div>
                            </div>
                            <i class="bi bi-arrow-right text-warning ms-2 flex-shrink-0"></i>
                        </a>
                    @endforeach

                    @foreach($needGr as $ng)
                        <a href="{{ route('presales.review', ['changeRequest' => $ng['id'], 'tab' => 'payment']) }}" class="ps-mini-row">
                            <div class="min-w-0 flex-grow-1">
                                <div class="d-flex align-items-center gap-2 mb-1">
                                    <span class="badge" style="background: #ECFEFF; color: #0E7490; font-size: 0.7rem; font-weight: 700;">Perlu Upload GR</span>
                                    <span class="fw-bold text-truncate" style="font-size: 0.8rem; color: #0F172A;">{{ $ng['judul'] }}</span>
                                </div>
                                <div style="font-size: 0.73rem; color: #475569;">
                                    {{ $ng['kode_cr'] }} &bull; {{ $ng['company'] }} &bull; {{ $ng['missing_gr_count'] }} termin menunggu GR
                                </div>
                            </div>
                            <i class="bi bi-arrow-right text-muted ms-2 flex-shrink-0"></i>
                        </a>
                    @endforeach

                    @if(($overdueInvoicesCount ?? 0) > 0 && !empty($firstOverdueEntry))
                        <a href="{{ route('presales.review', ['changeRequest' => $firstOverdueEntry['change_request_id'], 'tab' => 'payment']) }}" class="ps-mini-row" style="background: #FEF2F2; border-color: #FECACA;">
                            <div class="min-w-0 flex-grow-1">
                                <div class="fw-bold text-truncate" style="font-size: 0.8rem; color: #991B1B;">
                                    <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ $overdueInvoicesCount }} Termin Lewat Jatuh Tempo
                                </div>
                                <div class="text-truncate" style="font-size: 0.73rem; color: #B91C1C;">
                                    {{ $firstOverdueEntry['kode_cr'] }} ({{ $firstOverdueEntry['term_name'] }}) &bull; {{ $firstOverdueEntry['due_label'] }}
                                </div>
                            </div>
                            <i class="bi bi-arrow-right text-danger ms-2 flex-shrink-0"></i>
                        </a>
                    @endif

                    @if($totalActionCount === 0)
                        <div class="text-center py-4 text-muted small">
                            <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                            Seluruh quotation dan tagihan termin dalam kondisi terkendali.
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ── 6. TABEL OPERASIONAL: MONITORING QUOTATION & PENAGIHAN CR ── --}}
    <div class="ps-card" id="presalesMonitoringSection">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h2 class="ps-card-title" style="font-size: 1rem;">Monitoring Quotation &amp; Penagihan CR</h2>
                <span class="badge rounded-pill" id="psCountBadge" style="background: #F1F5F9; color: #475569; font-size: 0.72rem; font-weight: 700;">
                    {{ $rows->count() }} CR
                </span>
            </div>

            <div class="ps-table-toolbar">
                <div class="position-relative" style="flex: 0 0 auto;">
                    <i class="bi bi-search position-absolute" style="left: 11px; top: 50%; transform: translateY(-50%); color: #94A3B8; font-size: 0.8rem;"></i>
                    <input type="text" id="psSearchInput" class="form-control ps-input-inline" placeholder="Cari No. CR, judul, klien...">
                </div>

                <select id="psStageSelect" class="form-select ps-select-inline" style="min-width: 170px;" aria-label="Filter Tahapan">
                    <option value="all">Semua Tahapan</option>
                    <option value="quotation">Menunggu Quotation</option>
                    <option value="develop">Develop</option>
                    <option value="sit">SIT</option>
                    <option value="uat">UAT</option>
                    <option value="training">Training</option>
                    <option value="golive">Go-Live</option>
                    <option value="invoice">Invoice</option>
                    <option value="selesai">Selesai</option>
                    <option value="billing_group">Siap / Proses Penagihan</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table ps-table mb-0">
                <thead>
                    <tr>
                        <th>No. CR</th>
                        <th>Change Request / Klien</th>
                        <th>Status</th>
                        <th>Tahapan</th>
                        <th>Nilai Penawaran</th>
                        <th>Status Termin &amp; Sisa Tagihan</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $searchBlob = strtolower($row['kode_cr'] . ' ' . $row['judul'] . ' ' . $row['company'] . ' ' . $row['project_name'] . ' ' . $row['status_text']);
                        @endphp
                        <tr class="ps-monitor-row"
                            data-stage="{{ $row['lifecycle_stage'] }}"
                            data-search="{{ $searchBlob }}">
                            <td class="text-nowrap">
                                <div class="fw-semibold" style="font-family: var(--font-mono, monospace); font-size: 0.8rem;">{{ $row['kode_cr'] }}</div>
                                <div style="font-size: 0.7rem; color: #64748B;">{{ $row['tanggal_pengajuan'] }}</div>
                            </td>

                            <td>
                                <a href="{{ route('presales.review', ['changeRequest' => $row['id'], 'tab' => $row['default_tab']]) }}" class="fw-bold text-decoration-none" style="color: #0F172A;">
                                    {{ $row['judul'] }}
                                </a>
                                @if($row['prioritas'] === 'urgent')
                                    <span class="badge rounded-pill ms-1" style="background: #FEE2E2; color: #DC2626; font-size: 0.64rem;">Urgent</span>
                                @endif
                                <div style="font-size: 0.73rem; color: #64748B;">
                                    {{ $row['company'] }} &bull; {{ $row['project_name'] }}
                                </div>
                            </td>

                            <td class="text-nowrap">
                                <span class="badge rounded-pill px-2.5 py-1 fw-semibold" style="background: {{ $row['status_bg'] }}; color: {{ $row['status_color'] }}; font-size: 0.72rem;">
                                    {{ $row['status_text'] }}
                                </span>
                            </td>

                            <td class="text-nowrap">
                                <span class="badge rounded-pill px-2.5 py-1 fw-semibold" style="background: {{ $row['stage_bg'] }}; color: {{ $row['stage_color'] }}; font-size: 0.72rem;">
                                    {{ $row['stage_label'] }}
                                </span>
                            </td>

                            <td class="text-nowrap">
                                @if($row['harga_penawaran'] > 0)
                                    <div class="fw-bold" style="color: #0F172A;">Rp {{ number_format($row['harga_penawaran'], 0, ',', '.') }}</div>
                                @else
                                    <div class="fw-semibold" style="color: #B45309; font-size: 0.76rem;">Belum Quotation</div>
                                    <div style="font-size: 0.7rem; color: #64748B;">Saran: Rp {{ number_format($row['saran_harga'], 0, ',', '.') }} ({{ $row['total_mandays'] }} md)</div>
                                @endif
                            </td>

                            <td class="text-nowrap">
                                @if($row['invoice_total'] > 0)
                                    <div class="fw-semibold" style="font-size: 0.77rem; color: {{ $row['invoice_paid'] === $row['invoice_total'] ? '#15803D' : '#1E40AF' }};">
                                        {{ $row['invoice_paid'] }}/{{ $row['invoice_total'] }} Termin Lunas
                                    </div>
                                    @if($row['unpaid_amount'] > 0)
                                        <div style="font-size: 0.71rem; color: #B45309;">Sisa Rp {{ number_format($row['unpaid_amount'], 0, ',', '.') }}</div>
                                    @endif
                                @else
                                    <span class="text-muted" style="font-size: 0.75rem;">Belum ada termin</span>
                                @endif
                            </td>

                            <td class="text-end text-nowrap">
                                <a href="{{ route('presales.review', ['changeRequest' => $row['id'], 'tab' => $row['default_tab']]) }}"
                                   class="btn btn-sm fw-semibold {{ $row['needs_quotation'] ? 'btn-primary' : 'btn-light border' }}"
                                   style="border-radius: 8px; font-size: 0.75rem; padding: 0.25rem 0.65rem;">
                                    <span>{{ $row['cta_label'] }}</span>
                                    <i class="bi bi-arrow-right ms-1"></i>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                Belum ada Change Request pada pipeline Presales untuk filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div id="psFilterEmptyState" class="text-center py-4 text-muted d-none" style="font-size: 0.82rem;">
            Tidak ada Change Request yang cocok dengan filter saat ini.
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top flex-wrap gap-2" id="psPaginationFooter">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <label for="psPerPageSelect" class="mb-0" style="font-size: 0.76rem; color: #475569; font-weight: 600;">Baris:</label>
                <select id="psPerPageSelect" class="form-select ps-select-inline" style="min-width: 68px; height: 32px; font-size: 0.76rem; padding: 0 1.6rem 0 0.6rem;">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="25">25</option>
                </select>
                <span id="psSummaryText" style="font-size: 0.76rem; color: #475569; font-weight: 500;"></span>
            </div>
            <nav aria-label="Navigasi Halaman Pipeline Presales">
                <ul class="pagination pagination-sm mb-0" id="psPaginationList" style="gap: 4px;"></ul>
            </nav>
        </div>
    </div>

</div>

<script>
    (function () {
        var offerPeriods = @json($offerPeriods);
        var payPeriods = @json($payPeriods);

        function bindTooltips(scope) {
            (scope || document).querySelectorAll('[data-chart-wrap]').forEach(function (wrap) {
                var tooltip = wrap.querySelector('[data-chart-tooltip]');
                if (!tooltip) return;
                wrap.querySelectorAll('circle[data-tip]').forEach(function (circle) {
                    circle.addEventListener('mouseenter', function () {
                        tooltip.textContent = circle.getAttribute('data-tip') || '';
                        tooltip.style.opacity = '1';
                        var wRect = wrap.getBoundingClientRect();
                        var cRect = circle.getBoundingClientRect();
                        tooltip.style.left = Math.max(4, Math.min(wRect.width - 150, cRect.left - wRect.left - 35)) + 'px';
                        tooltip.style.top = Math.max(0, cRect.top - wRect.top - 32) + 'px';
                    });
                    circle.addEventListener('mouseleave', function () {
                        tooltip.style.opacity = '0';
                    });
                });
            });
        }

        function fmtNum(val) {
            if (val >= 10 || Math.floor(val) === val) return String(Math.round(val));
            return val.toFixed(1).replace('.', ',');
        }

        function fmtRp(val) {
            return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
        }

        function buildSvgMarkup(items, isGreen) {
            var width = 460, height = 165, padLeft = 36, padRight = 20, padTop = 26, padBottom = 28;
            var plotW = width - padLeft - padRight, plotH = height - padTop - padBottom;
            var baseY = padTop + plotH, rightX = width - padRight;
            var values = items.map(function (it) { return Number(it.value_juta || 0); });
            var count = values.length;
            var rawMax = count ? Math.max.apply(null, values) : 0;
            var niceMax = 4;
            if (rawMax > 0 && rawMax <= 10) niceMax = Math.max(4, Math.ceil(rawMax / 2) * 2);
            else if (rawMax > 10) {
                var step = Math.pow(10, Math.floor(Math.log10(rawMax)));
                niceMax = Math.ceil(rawMax / (step / 2)) * (step / 2);
            }

            var html = '';
            for (var t = 0; t <= 4; t++) {
                var tickVal = (niceMax / 4) * t;
                var yTick = (baseY - (t / 4) * plotH).toFixed(1);
                html += '<line x1="' + padLeft + '" y1="' + yTick + '" x2="' + rightX + '" y2="' + yTick + '" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />';
                html += '<text x="' + (padLeft - 8) + '" y="' + (Number(yTick) + 3) + '" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">' + fmtNum(tickVal) + '</text>';
            }

            if (count > 0) {
                var pts = values.map(function (val, idx) {
                    var x = count > 1 ? padLeft + (idx / (count - 1)) * plotW : padLeft + (plotW / 2);
                    var ratio = niceMax > 0 ? Math.min(1, Math.max(0, val / niceMax)) : 0;
                    var y = padTop + plotH - (ratio * plotH);
                    return { x: Number(x.toFixed(1)), y: Number(y.toFixed(1)), val: val };
                });

                var linePath = '';
                pts.forEach(function (pt, i) {
                    if (i === 0) linePath += 'M ' + pt.x + ' ' + pt.y;
                    else {
                        var prev = pts[i - 1];
                        var cpX = ((prev.x + pt.x) / 2).toFixed(1);
                        linePath += ' C ' + cpX + ' ' + prev.y + ', ' + cpX + ' ' + pt.y + ', ' + pt.x + ' ' + pt.y;
                    }
                });
                var areaPath = linePath + ' L ' + pts[count - 1].x + ' ' + baseY + ' L ' + pts[0].x + ' ' + baseY + ' Z';
                var stroke = isGreen ? '#0D9488' : '#2563EB';
                var grad = isGreen ? 'psGreenArea' : 'psBlueArea';
                var txtFill = isGreen ? '#0F766E' : '#1E293B';

                html += '<path d="' + areaPath + '" fill="url(#' + grad + ')" />';
                html += '<path d="' + linePath + '" fill="none" stroke="' + stroke + '" stroke-width="2.6" stroke-linecap="round" />';

                pts.forEach(function (pt, idx) {
                    var m = items[idx] || {};
                    var tip = (m.full_label || m.label || '') + ': ' + fmtRp(m.value);
                    html += '<text x="' + pt.x + '" y="' + (pt.y - 9) + '" font-size="10.5" font-weight="800" fill="' + txtFill + '" text-anchor="middle">' + fmtNum(pt.val) + '</text>';
                    html += '<circle cx="' + pt.x + '" cy="' + pt.y + '" r="4.5" fill="#FFFFFF" stroke="' + stroke + '" stroke-width="2.3" style="cursor:pointer;" data-tip="' + tip.replace(/"/g, '&quot;') + '" />';
                    html += '<text x="' + pt.x + '" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">' + (m.label || '') + '</text>';
                });
            }
            return html;
        }

        window.switchPresalesPeriod = function (key) {
            var ob = offerPeriods[key], pb = payPeriods[key];
            if (!ob || !pb) return;

            document.querySelectorAll('[data-period-btn]').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-period-btn') === key);
            });

            var offerSub = document.getElementById('psOfferSub');
            var offerBadge = document.getElementById('psOfferBadge');
            var paySub = document.getElementById('psPaySub');
            var payBadge = document.getElementById('psPayBadge');
            var offerSvgBody = document.querySelector('#svgPsOffer [data-chart-body]');
            var paySvgBody = document.querySelector('#svgPsPay [data-chart-body]');
            if (offerSub) offerSub.textContent = 'Rp juta \u2022 ' + (ob.subtitle || '');
            if (offerBadge) offerBadge.textContent = 'Total: ' + (ob.total_value_compact || 'Rp 0');
            if (paySub) paySub.textContent = 'Rp juta \u2022 ' + (pb.subtitle || '');
            if (payBadge) payBadge.textContent = 'Lunas: ' + (pb.total_value_compact || 'Rp 0');
            if (offerSvgBody) offerSvgBody.innerHTML = buildSvgMarkup(ob.items || [], false);
            if (paySvgBody) paySvgBody.innerHTML = buildSvgMarkup(pb.items || [], true);
            bindTooltips(document);
        };

        bindTooltips(document);

        var searchInput = document.getElementById('psSearchInput');
        var stageSelect = document.getElementById('psStageSelect');
        var perPageSelect = document.getElementById('psPerPageSelect');
        var paginationList = document.getElementById('psPaginationList');
        var paginationFooter = document.getElementById('psPaginationFooter');
        var resetBadge = document.getElementById('resetPsLifecycleBadge');
        var countBadge = document.getElementById('psCountBadge');
        var emptyState = document.getElementById('psFilterEmptyState');
        var summaryText = document.getElementById('psSummaryText');
        var rows = Array.prototype.slice.call(document.querySelectorAll('.ps-monitor-row'));
        var currentPage = 1;
        var perPage = perPageSelect ? parseInt(perPageSelect.value, 10) || 5 : 5;

        function matchesStage(row, stageVal) {
            if (stageVal === 'all') return true;
            var st = row.getAttribute('data-stage') || '';
            if (stageVal === 'billing_group') return ['golive', 'invoice'].indexOf(st) !== -1;
            return st === stageVal;
        }

        function renderPagination(totalItems, totalPages) {
            if (!paginationList) return;
            paginationList.innerHTML = '';
            if (totalItems === 0) return;

            function makeItem(label, target, disabled, active) {
                var li = document.createElement('li');
                li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'page-link';
                btn.innerHTML = label;
                btn.style.borderRadius = '8px';
                btn.style.fontSize = '0.76rem';
                btn.style.fontWeight = active ? '700' : '600';
                btn.style.minWidth = '32px';
                btn.style.height = '32px';
                btn.style.display = 'inline-flex';
                btn.style.alignItems = 'center';
                btn.style.justifyContent = 'center';
                if (active) {
                    btn.style.backgroundColor = '#0063D7';
                    btn.style.borderColor = '#0063D7';
                    btn.style.color = '#FFFFFF';
                } else {
                    btn.style.color = disabled ? '#94A3B8' : '#334155';
                    btn.style.borderColor = '#E2E8F0';
                }
                if (!disabled && !active) {
                    btn.addEventListener('click', function () {
                        currentPage = target;
                        applyFilter(false);
                    });
                }
                li.appendChild(btn);
                return li;
            }

            paginationList.appendChild(makeItem('&lsaquo;', currentPage - 1, currentPage <= 1, false));
            for (var p = 1; p <= totalPages; p++) {
                paginationList.appendChild(makeItem(String(p), p, false, p === currentPage));
            }
            paginationList.appendChild(makeItem('&rsaquo;', currentPage + 1, currentPage >= totalPages, false));
        }

        function applyFilter(resetPage) {
            if (resetPage !== false) currentPage = 1;

            var q = (searchInput ? searchInput.value : '').trim().toLowerCase();
            var stageVal = stageSelect ? stageSelect.value : 'all';

            if (resetBadge) resetBadge.classList.toggle('d-none', stageVal === 'all');

            var matched = [];
            rows.forEach(function (row) {
                var text = row.getAttribute('data-search') || '';
                if (matchesStage(row, stageVal) && (q === '' || text.indexOf(q) !== -1)) {
                    matched.push(row);
                } else {
                    row.style.display = 'none';
                }
            });

            var totalItems = matched.length;
            var totalPages = Math.max(1, Math.ceil(totalItems / perPage));
            if (currentPage > totalPages) currentPage = totalPages;
            var startIdx = (currentPage - 1) * perPage;
            var endIdx = startIdx + perPage;

            matched.forEach(function (row, idx) {
                row.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
            });

            if (countBadge) countBadge.textContent = totalItems + ' CR';
            if (emptyState) emptyState.classList.toggle('d-none', rows.length === 0 || totalItems > 0);
            if (paginationFooter) paginationFooter.classList.toggle('d-none', rows.length === 0);
            if (summaryText) {
                summaryText.textContent = totalItems === 0
                    ? '0 Change Request ditemukan'
                    : 'Menampilkan ' + (startIdx + 1) + '–' + Math.min(endIdx, totalItems) + ' dari ' + totalItems + ' Change Request';
            }
            renderPagination(totalItems, totalPages);
        }

        window.switchPsLifecycleTab = function (tabKey) {
            var isDev = tabKey === 'dev';
            var mainPanel = document.getElementById('psLcPanelMain');
            var devPanel = document.getElementById('psLcPanelDev');
            if (mainPanel) mainPanel.classList.toggle('d-none', isDev);
            if (devPanel) devPanel.classList.toggle('d-none', !isDev);
            document.querySelectorAll('[data-ps-lc-tab-btn]').forEach(function (btn) {
                var active = btn.getAttribute('data-ps-lc-tab-btn') === (isDev ? 'dev' : 'main');
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        };

        window.filterPresalesTable = function (stageKey, shouldScroll) {
            if (!stageSelect) return;
            var nextVal = (stageSelect.value === stageKey && stageKey !== 'all') ? 'all' : stageKey;
            stageSelect.value = nextVal;
            if (['develop', 'sit', 'uat', 'training', 'golive'].indexOf(nextVal) !== -1) {
                window.switchPsLifecycleTab('dev');
            }
            applyFilter(true);
            if (shouldScroll) {
                var t = document.getElementById('presalesMonitoringSection');
                if (t) t.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        if (searchInput) searchInput.addEventListener('input', function () { applyFilter(true); });
        if (stageSelect) stageSelect.addEventListener('change', function () {
            if (['develop', 'sit', 'uat', 'training', 'golive'].indexOf(stageSelect.value) !== -1) {
                window.switchPsLifecycleTab('dev');
            }
            applyFilter(true);
        });
        if (perPageSelect) perPageSelect.addEventListener('change', function () {
            perPage = parseInt(perPageSelect.value, 10) || 5;
            applyFilter(true);
        });

        applyFilter(true);
    })();
</script>
@endsection
