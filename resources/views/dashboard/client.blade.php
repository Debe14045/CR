@extends('layouts.app')

@section('title', 'Dashboard Change Request • ' . ($clientCompany ?? 'Klien'))

@section('content')
@php
    $kpi = $kpiSummary ?? [];
    $stages = $stageCounts ?? [];
    $reviewSub = $reviewSubCounts ?? [];
    $periods = $trendPeriods ?? [];
    $monthlyDefault = $periods['monthly'] ?? [
        'subtitle' => '6 Bulan Terakhir',
        'total_count' => 0,
        'total_value' => 0,
        'total_value_compact' => 'Rp 0',
        'items' => $monthlySeries ?? [],
    ];
    $projectsChart = $projectBreakdown ?? [];
    $actions = $actionCenter ?? [];
    $pay = $paymentSummary ?? [];
    $updates = $recentUpdates ?? [];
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

    $defaultItems = $monthlyDefault['items'] ?? [];
    $countChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['count'] ?? 0), $defaultItems));
    $valueChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['value_juta'] ?? 0), $defaultItems));

    $devSteps = [
        [
            'key' => 'develop',
            'label' => 'Develop',
            'count' => (int) ($stages['develop'] ?? 0),
            'icon' => 'bi-code-slash',
            'bg' => '#EDE9FE',
            'border' => '#C4B5FD',
            'accent' => '#7C3AED',
        ],
        [
            'key' => 'sit',
            'label' => 'SIT',
            'count' => (int) ($stages['sit'] ?? 0),
            'icon' => 'bi-display',
            'bg' => '#FCE7F3',
            'border' => '#F9A8D4',
            'accent' => '#DB2777',
        ],
        [
            'key' => 'uat',
            'label' => 'UAT',
            'count' => (int) ($stages['uat'] ?? 0),
            'icon' => 'bi-people',
            'bg' => '#FEF3C7',
            'border' => '#FCD34D',
            'accent' => '#D97706',
        ],
        [
            'key' => 'training',
            'label' => 'Training',
            'count' => (int) ($stages['training'] ?? 0),
            'icon' => 'bi-mortarboard',
            'bg' => '#CCFBF1',
            'border' => '#5EEAD4',
            'accent' => '#0F766E',
        ],
        [
            'key' => 'golive',
            'label' => 'Go-Live',
            'count' => (int) ($stages['golive'] ?? 0),
            'icon' => 'bi-rocket-takeoff',
            'bg' => '#DCFCE7',
            'border' => '#86EFAC',
            'accent' => '#059669',
        ],
    ];
    $devTotal = array_sum(array_column($devSteps, 'count'));

    $lifecycleCards = [
        [
            'key' => 'diajukan',
            'label' => 'Diajukan',
            'count' => (int) ($stages['diajukan'] ?? 0),
            'hint' => null,
            'icon' => 'bi-file-earmark-plus',
            'bg' => '#FFFBEB',
            'border' => '#FDE68A',
            'accent' => '#D97706',
        ],
        [
            'key' => 'review_pm',
            'label' => 'Review PM',
            'count' => (int) ($stages['review_pm'] ?? 0),
            'hint' => null,
            'icon' => 'bi-search',
            'bg' => '#EFF6FF',
            'border' => '#BFDBFE',
            'accent' => '#2563EB',
        ],
        [
            'key' => 'approval_pmh',
            'label' => 'Approval PM Head',
            'count' => (int) ($stages['approval_pmh'] ?? 0),
            'hint' => ($reviewSub['revision'] ?? 0) > 0 ? ($reviewSub['revision'] . ' Revisi') : null,
            'icon' => 'bi-shield-check',
            'bg' => '#EEF2FF',
            'border' => '#C7D2FE',
            'accent' => '#4F46E5',
        ],
        [
            'key' => 'quotation',
            'label' => 'Quotation',
            'count' => (int) ($stages['quotation'] ?? 0),
            'hint' => null,
            'icon' => 'bi-file-earmark-spreadsheet',
            'bg' => '#FEFCE8',
            'border' => '#FEF08A',
            'accent' => '#CA8A04',
        ],
        [
            'key' => 'running',
            'label' => 'Development',
            'count' => $devTotal,
            'hint' => '5 Sub-tahap',
            'icon' => 'bi-code-slash',
            'bg' => '#F5F3FF',
            'border' => '#C4B5FD',
            'accent' => '#7C3AED',
        ],
        [
            'key' => 'invoice',
            'label' => 'Invoice',
            'count' => (int) ($stages['invoice'] ?? 0),
            'hint' => null,
            'icon' => 'bi-receipt',
            'bg' => '#ECFEFF',
            'border' => '#A5F3FC',
            'accent' => '#0891B2',
        ],
        [
            'key' => 'selesai',
            'label' => 'Selesai',
            'count' => (int) ($stages['selesai'] ?? 0),
            'hint' => null,
            'icon' => 'bi-check-circle',
            'bg' => '#DCFCE7',
            'border' => '#86EFAC',
            'accent' => '#15803D',
        ],
        [
            'key' => 'ditolak',
            'label' => 'Ditolak',
            'count' => (int) ($stages['ditolak'] ?? 0),
            'hint' => null,
            'icon' => 'bi-x-circle',
            'bg' => '#FEF2F2',
            'border' => '#FECACA',
            'accent' => '#DC2626',
        ],
    ];
@endphp

<style>
    .cd-canvas {
        width: 100%;
        padding-bottom: 1.5rem;
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        color: var(--heading, #0F172A);
    }

    /* Header & inline toolbar fixes (prevent Bootstrap width:100% from stacking controls) */
    .cd-header-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        padding-bottom: 1rem;
        margin-bottom: 1.25rem;
        border-bottom: 1.5px solid var(--line, #E2E8F0);
    }

    .cd-header-actions {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: nowrap;
        flex-shrink: 0;
    }

    .cd-select-inline {
        width: auto !important;
        min-width: 145px;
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

    .cd-input-inline {
        width: 220px !important;
        height: 36px;
        padding-left: 1.95rem;
        border-radius: 9px;
        font-size: 0.81rem;
        flex: 0 0 auto;
    }

    .cd-btn-primary {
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

    .cd-btn-primary:hover {
        background: #0052B5;
    }

    @media (max-width: 991px) {
        .cd-header-bar {
            flex-direction: column;
            align-items: flex-start;
        }
        .cd-header-actions {
            flex-wrap: wrap;
        }
    }

    .cd-kpi-row {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr)) minmax(220px, 1.32fr);
        gap: 1rem;
        margin-bottom: 1.25rem;
    }

    @media (max-width: 1199px) {
        .cd-kpi-row { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 767px) {
        .cd-kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 479px) {
        .cd-kpi-row { grid-template-columns: 1fr; }
    }

    .cd-kpi {
        border-radius: 16px;
        padding: 1.18rem 1.25rem;
        display: flex;
        align-items: center;
        gap: 0.95rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
        transition: transform 0.16s ease, box-shadow 0.16s ease, filter 0.16s ease;
        cursor: pointer;
        text-align: left;
        width: 100%;
    }

    .cd-kpi:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
    }

    .cd-kpi-blue {
        background: #EFF6FF;
        border: 1.5px solid #BFDBFE;
    }
    .cd-kpi-blue .cd-kpi-ico { background: #DBEAFE; color: #1D4ED8; }
    .cd-kpi-blue .cd-kpi-val { color: #1E3A8A; }

    .cd-kpi-amber {
        background: #FFFBEB;
        border: 1.5px solid #FDE68A;
    }
    .cd-kpi-amber .cd-kpi-ico { background: #FEF3C7; color: #B45309; }
    .cd-kpi-amber .cd-kpi-val { color: #92400E; }

    .cd-kpi-indigo {
        background: #EEF2FF;
        border: 1.5px solid #C7D2FE;
    }
    .cd-kpi-indigo .cd-kpi-ico { background: #E0E7FF; color: #4338CA; }
    .cd-kpi-indigo .cd-kpi-val { color: #312E81; }

    .cd-kpi-emerald {
        background: #DCFCE7;
        border: 1.5px solid #86EFAC;
    }
    .cd-kpi-emerald .cd-kpi-ico { background: #BBF7D0; color: #15803D; }
    .cd-kpi-emerald .cd-kpi-val { color: #14532D; }

    .cd-kpi-teal {
        background: #CCFBF1;
        border: 1.5px solid #5EEAD4;
    }
    .cd-kpi-teal .cd-kpi-ico { background: #99F6E4; color: #0F766E; }
    .cd-kpi-teal .cd-kpi-val { color: #115E59; }

    body.dark-theme .cd-kpi {
        background: var(--panel);
        border-color: var(--line);
    }
    body.dark-theme .cd-kpi .cd-kpi-val {
        color: var(--heading);
    }

    .cd-kpi-ico {
        width: 46px;
        height: 46px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        flex-shrink: 0;
    }

    .cd-kpi-label {
        font-size: 0.82rem;
        color: #475569;
        font-weight: 700;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
        line-height: 1.25;
    }

    body.dark-theme .cd-kpi-label {
        color: var(--muted);
    }

    .cd-kpi-val {
        font-size: 1.75rem;
        font-weight: 800;
        line-height: 1.15;
        margin-top: 3px;
    }

    .cd-card {
        background: var(--panel, #FFFFFF);
        border: 1px solid var(--line, #E2E8F0);
        border-radius: 16px;
        padding: 1.2rem 1.3rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }

    .cd-card-title {
        font-size: 0.95rem;
        font-weight: 800;
        color: var(--heading, #0F172A);
        margin: 0;
    }

    /* Period Switcher */
    .cd-period-switch {
        display: inline-flex;
        align-items: center;
        background: var(--panel-secondary, #F1F5F9);
        border: 1px solid var(--line, #E2E8F0);
        border-radius: 10px;
        padding: 3px;
        gap: 2px;
    }

    .cd-period-btn {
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

    .cd-period-btn:hover {
        color: var(--heading, #0F172A);
        background: var(--panel-secondary, #F1F5F9);
    }

    .cd-period-btn.is-active {
        background: #0063D7;
        color: #FFFFFF;
        box-shadow: 0 2px 6px rgba(0, 99, 215, 0.22);
    }

    /* Lifecycle toggle: 1 baris Alur Utama (8 kartu) atau Tahap Development (5 kartu) */
    .cd-lc-grid {
        display: grid;
        grid-template-columns: repeat(8, minmax(0, 1fr));
        gap: 0.65rem;
        padding: 2px;
    }

    .cd-lc-grid-dev {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.75rem;
        padding: 2px;
    }

    .cd-lc-item {
        border-radius: 12px;
        padding: 0.78rem 0.42rem;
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

    .cd-lc-chevron {
        position: absolute;
        right: -0.52rem;
        top: 50%;
        transform: translateY(-50%);
        color: #94A3B8;
        font-size: 0.64rem;
        pointer-events: none;
        z-index: 2;
    }

    .cd-lc-tab-count {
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

    .cd-period-btn.is-active .cd-lc-tab-count {
        background: rgba(255, 255, 255, 0.24);
        color: #FFFFFF;
    }

    @media (max-width: 991px) {
        .cd-lc-grid {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }
        .cd-lc-grid-dev {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
        .cd-lc-chevron {
            display: none;
        }
    }

    @media (max-width: 575px) {
        .cd-lc-grid,
        .cd-lc-grid-dev {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    /* Action center & project list */
    .cd-mini-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.6rem;
        padding: 0.6rem 0.8rem;
        border-radius: 10px;
        border: 1px solid var(--line, #E5EAF2);
        background: var(--panel, #FFFFFF);
        text-decoration: none;
        color: inherit;
        transition: border-color 0.14s ease, background-color 0.14s ease;
        cursor: pointer;
    }

    .cd-mini-row:hover {
        border-color: #93C5FD;
        background: #F8FAFC;
    }

    body.dark-theme .cd-mini-row:hover {
        background: var(--panel-secondary);
    }

    .cd-proj-link {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        padding: 0.36rem 0.5rem;
        border-radius: 8px;
        text-decoration: none;
        color: inherit;
        transition: background-color 0.14s ease;
    }

    .cd-proj-link:hover {
        background: var(--panel-secondary, #F1F5F9);
    }

    /* Table */
    .cd-table-toolbar {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: nowrap;
        flex-shrink: 0;
    }

    @media (max-width: 767px) {
        .cd-table-toolbar {
            flex-wrap: wrap;
            width: 100%;
        }
        .cd-input-inline {
            width: 100% !important;
        }
    }

    .cd-table thead th {
        font-size: 0.73rem;
        font-weight: 700;
        color: var(--muted, #64748B);
        background: var(--panel-secondary, #F8FAFC);
        border-bottom: 1px solid var(--line, #E5EAF2);
        padding: 0.72rem 0.9rem;
        white-space: nowrap;
    }

    .cd-table tbody td {
        font-size: 0.82rem;
        padding: 0.82rem 0.9rem;
        border-bottom: 1px solid var(--line-soft, #F1F5F9);
        vertical-align: middle;
    }

    .cd-table tbody tr:last-child td {
        border-bottom: none;
    }

    .cd-table tbody tr:hover {
        background: rgba(37, 99, 235, 0.025);
    }

    .cd-tip {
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

<div class="cd-canvas">

    {{-- ── 1. HEADER BERSIH (SEMUA KONTROL 1 BARIS) ── --}}
    <div class="cd-header-bar">
        <div class="min-w-0">
            <h1 class="fw-bold mb-0" style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em;">
                Dashboard Change Request
            </h1>
            <p class="mb-0 text-truncate" style="font-size: 0.8rem; color: var(--muted, #64748B);">
                {{ $clientCompany ?? 'Klien' }} &bull; Ringkasan status, nilai, dan progres CR Anda
            </p>
        </div>

        <form method="GET" action="{{ route('client.dashboard') }}" class="cd-header-actions">
            <select name="project_id" class="form-select cd-select-inline" onchange="this.form.submit()" aria-label="Filter Aplikasi">
                <option value="">Semua Aplikasi</option>
                @foreach($clientProjects ?? [] as $proj)
                    <option value="{{ $proj->id }}" {{ (int) ($selectedProjectId ?? 0) === (int) $proj->id ? 'selected' : '' }}>
                        {{ $proj->nama_proyek }}
                    </option>
                @endforeach
            </select>

            <select name="year" class="form-select cd-select-inline" style="min-width: 132px;" onchange="this.form.submit()" aria-label="Filter Tahun">
                <option value="all" {{ ($selectedYear ?? 'all') === 'all' ? 'selected' : '' }}>Semua Tahun</option>
                @foreach($availableYears ?? [] as $yr)
                    <option value="{{ $yr }}" {{ (string) ($selectedYear ?? '') === (string) $yr ? 'selected' : '' }}>
                        Tahun {{ $yr }}
                    </option>
                @endforeach
            </select>

            <a href="{{ route('change-requests.create') }}" class="cd-btn-primary">
                <i class="bi bi-plus-lg"></i>
                <span>Pengajuan CR</span>
            </a>
        </form>
    </div>

    {{-- ── 2. 5 KARTU KPI UTAMA ── --}}
    <div class="cd-kpi-row">
        <button type="button" class="cd-kpi cd-kpi-blue" onclick="filterMonitoringByStage('all', true)">
            <div class="cd-kpi-ico">
                <i class="bi bi-file-earmark-text"></i>
            </div>
            <div class="min-w-0">
                <div class="cd-kpi-label">Total Pengajuan</div>
                <div class="cd-kpi-val">{{ $kpi['total_pengajuan'] ?? 0 }}</div>
            </div>
        </button>

        <button type="button" class="cd-kpi cd-kpi-amber" onclick="filterMonitoringByStage('{{ ($kpi['revision_count'] ?? 0) > 0 ? 'revision' : 'approval_group' }}', true)">
            <div class="cd-kpi-ico">
                <i class="bi bi-person-check"></i>
            </div>
            <div class="min-w-0">
                <div class="cd-kpi-label">Menunggu Approval</div>
                <div class="cd-kpi-val">{{ $kpi['menunggu_approval'] ?? 0 }}</div>
            </div>
        </button>

        <button type="button" class="cd-kpi cd-kpi-indigo" onclick="filterMonitoringByStage('running', true)">
            <div class="cd-kpi-ico">
                <i class="bi bi-code-slash"></i>
            </div>
            <div class="min-w-0">
                <div class="cd-kpi-label">CR Berjalan</div>
                <div class="cd-kpi-val">{{ $kpi['cr_berjalan'] ?? 0 }}</div>
            </div>
        </button>

        <button type="button" class="cd-kpi cd-kpi-emerald" onclick="filterMonitoringByStage('selesai', true)">
            <div class="cd-kpi-ico">
                <i class="bi bi-check-circle"></i>
            </div>
            <div class="min-w-0">
                <div class="cd-kpi-label">Selesai</div>
                <div class="cd-kpi-val">{{ $kpi['closed'] ?? 0 }}</div>
            </div>
        </button>

        <button type="button" class="cd-kpi cd-kpi-teal" onclick="document.getElementById('monitoringTableSection').scrollIntoView({behavior:'smooth'})"
                title="Total Nilai: Rp {{ number_format((float) ($kpi['total_nilai'] ?? 0), 0, ',', '.') }}">
            <div class="cd-kpi-ico">
                <i class="bi bi-wallet2"></i>
            </div>
            <div class="min-w-0">
                <div class="cd-kpi-label">Total Nilai CR</div>
                <div class="cd-kpi-val text-truncate" style="font-size: 1.4rem;">
                    {{ $kpi['total_nilai_compact'] ?? 'Rp 0' }}
                </div>
            </div>
        </button>
    </div>

    {{-- ── 3. CHANGE REQUEST LIFECYCLE ── --}}
    <div class="cd-card mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h2 class="cd-card-title">Change Request Lifecycle</h2>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button" id="resetLifecycleBadge" class="btn btn-sm btn-outline-primary d-none" style="border-radius: 999px; font-size: 0.72rem; font-weight: 700; padding: 0.18rem 0.7rem;" onclick="filterMonitoringByStage('all', false)">
                    <i class="bi bi-x-circle me-1"></i>Tampilkan Semua
                </button>
                <div class="cd-period-switch" role="tablist" aria-label="Pilih Tampilan Lifecycle">
                    <button type="button" class="cd-period-btn is-active" data-lc-tab-btn="main" role="tab" aria-selected="true" onclick="switchLifecycleTab('main')">
                        Alur Utama
                    </button>
                    <button type="button" class="cd-period-btn" data-lc-tab-btn="dev" role="tab" aria-selected="false" onclick="switchLifecycleTab('dev')">
                        Tahap Development<span class="cd-lc-tab-count">{{ $devTotal }}</span>
                    </button>
                </div>
            </div>
        </div>

        <div id="lcPanelMain" class="cd-lc-grid" role="tabpanel">
            @foreach($lifecycleCards as $idx => $lc)
                <div class="cd-lc-item" data-stage-card="{{ $lc['key'] }}"
                     style="background: {{ $lc['bg'] }}; border: 1.5px solid {{ $lc['border'] }};">
                    <div style="color: {{ $lc['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $lc['icon'] }}"></i>
                    </div>
                    <div class="fw-bold mt-1" style="font-size: 1.24rem; line-height: 1.15; color: #0F172A;">
                        {{ $lc['count'] }}
                    </div>
                    <div class="fw-semibold mt-1" style="font-size: 0.7rem; line-height: 1.2; color: #1E293B;">
                        {{ $lc['label'] }}
                    </div>
                    @if(!empty($lc['hint']))
                        <div style="font-size: 0.62rem; color: {{ $lc['key'] === 'running' ? '#6D28D9' : '#B45309' }}; font-weight: 700; margin-top: 2px;">{{ $lc['hint'] }}</div>
                    @endif
                    @if($idx < count($lifecycleCards) - 2)
                        <span class="cd-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>

        <div id="lcPanelDev" class="cd-lc-grid-dev d-none" role="tabpanel">
            @foreach($devSteps as $idx => $step)
                <div class="cd-lc-item" data-stage-card="{{ $step['key'] }}"
                     style="background: {{ $step['bg'] }}; border: 1.5px solid {{ $step['border'] }};">
                    <div style="color: {{ $step['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $step['icon'] }}"></i>
                    </div>
                    <div class="fw-bold mt-1" style="font-size: 1.24rem; line-height: 1.15; color: #0F172A;">
                        {{ $step['count'] }}
                    </div>
                    <div class="fw-semibold mt-1" style="font-size: 0.72rem; line-height: 1.2; color: #1E293B;">
                        {{ $step['label'] }}
                    </div>
                    @if($idx < count($devSteps) - 1)
                        <span class="cd-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- ── 4. DUA GRAFIK DALAM 1 BARIS + PILIHAN PERIODE (HARIAN / MINGGUAN / BULANAN / TAHUNAN) ── --}}
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <span class="fw-bold" style="font-size: 0.84rem; color: var(--muted, #64748B); letter-spacing: 0.01em;">
            GRAFIK TREN PENGAJUAN &amp; NILAI CR
        </span>
        <div class="cd-period-switch" role="tablist" aria-label="Pilih Periode Grafik">
            <button type="button" class="cd-period-btn" data-period-btn="daily" onclick="switchTrendPeriod('daily')">Harian</button>
            <button type="button" class="cd-period-btn" data-period-btn="weekly" onclick="switchTrendPeriod('weekly')">Mingguan</button>
            <button type="button" class="cd-period-btn is-active" data-period-btn="monthly" onclick="switchTrendPeriod('monthly')">Bulanan</button>
            <button type="button" class="cd-period-btn" data-period-btn="yearly" onclick="switchTrendPeriod('yearly')">Tahunan</button>
        </div>
    </div>

    <div class="row g-3 mb-3">
        {{-- Grafik 1: Tren Pengajuan CR --}}
        <div class="col-md-6 col-12">
            <div class="cd-card h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h3 class="cd-card-title">Tren Pengajuan CR</h3>
                    <span id="trendCountSubtitle" style="font-size: 0.72rem; color: var(--muted, #64748B); font-weight: 600;">
                        {{ $monthlyDefault['subtitle'] ?? '6 Bulan Terakhir' }}
                    </span>
                </div>

                <div class="position-relative" data-chart-wrap>
                    <div class="cd-tip" data-chart-tooltip></div>
                    <svg id="svgTrendCount" viewBox="0 0 460 165" class="w-100" style="overflow: visible;">
                        <defs>
                            <linearGradient id="cdBlueArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#2563EB" stop-opacity="0.28" />
                                <stop offset="100%" stop-color="#2563EB" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($countChart['yTicks'] as $tick)
                                <line x1="{{ $countChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $countChart['rightX'] }}" y2="{{ $tick['y'] }}"
                                      stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $countChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($countChart['area'])
                                <path d="{{ $countChart['area'] }}" fill="url(#cdBlueArea)" />
                                <path d="{{ $countChart['line'] }}" fill="none" stroke="#2563EB" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($countChart['points'] as $idx => $pt)
                                @php $m = $defaultItems[$idx] ?? ['label' => '', 'full_label' => '']; @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="10.5" font-weight="800" fill="#1E293B" text-anchor="middle">{{ (int) $pt['val'] }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#2563EB" stroke-width="2.3"
                                        style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: {{ (int) $pt['val'] }} CR" />
                                <text x="{{ $pt['x'] }}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? ($m['month'] ?? '') }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>

        {{-- Grafik 2: Tren Nilai CR --}}
        <div class="col-md-6 col-12">
            <div class="cd-card h-100 d-flex flex-column justify-content-between">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h3 class="cd-card-title">Tren Nilai CR</h3>
                        <span id="trendValueSubtitle" style="font-size: 0.72rem; color: var(--muted, #64748B); font-weight: 600;">
                            Rp juta &bull; {{ $monthlyDefault['subtitle'] ?? '6 Bulan Terakhir' }}
                        </span>
                    </div>
                    <span id="trendValueTotalBadge" class="badge rounded-pill" style="background: #CCFBF1; color: #0F766E; font-size: 0.72rem; font-weight: 700; padding: 0.32rem 0.7rem;">
                        Total: {{ $monthlyDefault['total_value_compact'] ?? ($kpi['total_nilai_compact'] ?? 'Rp 0') }}
                    </span>
                </div>

                <div class="position-relative" data-chart-wrap>
                    <div class="cd-tip" data-chart-tooltip></div>
                    <svg id="svgTrendValue" viewBox="0 0 460 165" class="w-100" style="overflow: visible;">
                        <defs>
                            <linearGradient id="cdGreenArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#10B981" stop-opacity="0.30" />
                                <stop offset="100%" stop-color="#10B981" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($valueChart['yTicks'] as $tick)
                                <line x1="{{ $valueChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $valueChart['rightX'] }}" y2="{{ $tick['y'] }}"
                                      stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $valueChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($valueChart['area'])
                                <path d="{{ $valueChart['area'] }}" fill="url(#cdGreenArea)" />
                                <path d="{{ $valueChart['line'] }}" fill="none" stroke="#0D9488" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($valueChart['points'] as $idx => $pt)
                                @php
                                    $m = $defaultItems[$idx] ?? ['label' => '', 'full_label' => '', 'value' => 0];
                                    $ptLabel = $pt['val'] >= 10 || $pt['val'] == floor($pt['val'])
                                        ? (string) round($pt['val'])
                                        : number_format($pt['val'], 1, ',', '.');
                                @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="10.5" font-weight="800" fill="#0F766E" text-anchor="middle">{{ $ptLabel }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#0D9488" stroke-width="2.3"
                                        style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: Rp {{ number_format((float) ($m['value'] ?? 0), 0, ',', '.') }}" />
                                <text x="{{ $pt['x'] }}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? ($m['month'] ?? '') }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    {{-- ── 5. BARIS DISTRIBUSI APLIKASI, STATUS TAGIHAN, & UPDATE PROGRES (3 SECTION SEIMBANG) ── --}}
    <div class="row g-3 mb-3">
        {{-- 1. CR per Aplikasi --}}
        <div class="col-lg-4 col-md-6 col-12">
            <div class="cd-card h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="cd-card-title">CR per Aplikasi</h3>
                    @if($selectedProjectId)
                        <a href="{{ route('client.dashboard', ['year' => $selectedYear]) }}" style="font-size: 0.78rem; font-weight: 700;">Reset Filter</a>
                    @else
                        <span style="font-size: 0.75rem; color: #64748B; font-weight: 500;">Klik untuk filter</span>
                    @endif
                </div>

                @if(empty($projectsChart))
                    <div class="text-muted small py-3">Belum ada aplikasi terhubung.</div>
                @else
                    <div class="d-flex flex-column gap-2">
                        @foreach($projectsChart as $pItem)
                            @php
                                $isSelectedProj = (int) ($selectedProjectId ?? 0) === (int) $pItem['project_id'];
                                $targetUrl = $isSelectedProj
                                    ? route('client.dashboard', ['year' => $selectedYear])
                                    : route('client.dashboard', ['project_id' => $pItem['project_id'], 'year' => $selectedYear]);
                            @endphp
                            <a href="{{ $targetUrl }}" class="cd-proj-link" title="{{ $pItem['name'] }} ({{ $pItem['count'] }} CR • {{ $pItem['value_compact'] ?? 'Rp 0' }})">
                                <span class="text-truncate" style="width: 140px; flex-shrink: 0; font-size: 0.82rem; font-weight: {{ $isSelectedProj ? '800' : '600' }}; color: {{ $isSelectedProj ? '#2563EB' : '#1E293B' }};">
                                    {{ $pItem['name'] }}
                                </span>
                                <div class="flex-grow-1" style="height: 11px; background: #EFF6FF; border-radius: 999px; overflow: hidden;">
                                    <div style="height: 100%; width: {{ $pItem['width_pct'] }}%; background: linear-gradient(90deg, #2563EB 0%, #60A5FA 100%); border-radius: 999px;"></div>
                                </div>
                                <span class="fw-bold" style="width: 24px; text-align: right; font-size: 0.84rem; color: #0F172A;">{{ $pItem['count'] }}</span>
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
            <div class="cd-card h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h3 class="cd-card-title">Status Tagihan &amp; Termin</h3>
                    <span class="badge rounded-pill"
                          style="background: {{ $isAllPaid ? '#DCFCE7' : '#F1F5F9' }}; color: {{ $isAllPaid ? '#15803D' : '#1E293B' }}; font-size: 0.74rem; font-weight: 700; padding: 0.3rem 0.7rem;">
                        Total {{ $pay['total_billed_compact'] ?? 'Rp 0' }}
                    </span>
                </div>

                <div class="row g-2">
                    <div class="col-6">
                        <div style="background: #ECFDF5; border: 1px solid #A7F3D0; border-radius: 10px; padding: 0.65rem 0.8rem;">
                            <div style="font-size: 0.74rem; color: #047857; font-weight: 700;">Sudah Lunas</div>
                            <div class="fw-bold text-truncate mt-0.5" style="font-size: 0.94rem; color: #065F46;" title="Rp {{ number_format((float) ($pay['total_paid'] ?? 0), 0, ',', '.') }}">
                                Rp {{ number_format((float) ($pay['total_paid'] ?? 0), 0, ',', '.') }}
                            </div>
                            <div style="font-size: 0.73rem; color: #047857; font-weight: 600;">{{ $paidTermin }} termin ({{ $paidPct }}%)</div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div style="background: #F8FAFC; border: 1px solid #CBD5E1; border-radius: 10px; padding: 0.65rem 0.8rem;">
                            <div style="font-size: 0.74rem; color: #334155; font-weight: 700;">Belum Dibayar</div>
                            <div class="fw-bold text-truncate mt-0.5" style="font-size: 0.94rem; color: #0F172A;" title="Rp {{ number_format((float) ($pay['total_outstanding'] ?? 0), 0, ',', '.') }}">
                                Rp {{ number_format((float) ($pay['total_outstanding'] ?? 0), 0, ',', '.') }}
                            </div>
                            <div style="font-size: 0.73rem; color: #475569; font-weight: 600;">{{ $unpaidTermin }} termin ({{ $unpaidPct }}%)</div>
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
                        <div style="font-size: 0.73rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.03em;">
                            Tagihan Mendatang
                        </div>
                        @foreach($upcomingUnpaid as $dueItem)
                            <a href="{{ route('change-requests.show', $dueItem['change_request_id']) }}" class="cd-mini-row" style="padding: 0.6rem 0.8rem; display: block;">
                                <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                                    <span class="badge" style="background: #EFF6FF; color: #1D4ED8; font-family: var(--font-mono, monospace); font-size: 0.72rem; font-weight: 700;">
                                        {{ $dueItem['kode_cr'] }} &bull; {{ $dueItem['term_name'] }}
                                    </span>
                                    <span class="d-inline-flex align-items-center gap-2 flex-shrink-0 fw-bold" style="font-size: 0.82rem; color: #0F172A;">
                                        <span>Rp {{ number_format((float) $dueItem['nominal'], 0, ',', '.') }}</span>
                                        <i class="bi bi-arrow-right text-muted" style="font-size: 0.8rem;"></i>
                                    </span>
                                </div>
                                <div class="d-flex justify-content-between align-items-center gap-2">
                                    <span class="fw-semibold text-truncate" style="font-size: 0.78rem; color: #1E293B;">{{ $dueItem['cr_title'] }}</span>
                                    <span class="flex-shrink-0" style="font-size: 0.73rem; color: {{ !empty($dueItem['is_overdue']) ? '#DC2626' : '#475569' }}; font-weight: 600;">
                                        {{ $dueItem['due_label'] }}
                                    </span>
                                </div>
                            </a>
                        @endforeach
                    </div>
                @elseif($isAllPaid)
                    <div class="mt-2 pt-2 border-top" style="font-size: 0.8rem; color: #15803D; font-weight: 600;">
                        <i class="bi bi-check-circle-fill me-1"></i>Seluruh {{ $totalTermin }} termin pembayaran telah lunas.
                    </div>
                @else
                    <div class="mt-2 pt-2 border-top" style="font-size: 0.8rem; color: #475569;">
                        <i class="bi bi-info-circle me-1"></i>Belum ada termin invoice yang diterbitkan.
                    </div>
                @endif
            </div>
        </div>

        {{-- 3. Update & Tindak Lanjut CR --}}
        <div class="col-lg-4 col-12">
            @php
                $needClientActionCount = (int) ($actions['revision_count'] ?? 0) + (int) ($actions['overdue_count'] ?? 0);
            @endphp
            <div class="cd-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h3 class="cd-card-title">Update &amp; Tindak Lanjut</h3>
                        <span class="badge rounded-pill" style="background: {{ $needClientActionCount > 0 ? '#FEF3C7' : '#EFF6FF' }}; color: {{ $needClientActionCount > 0 ? '#B45309' : '#1D4ED8' }}; font-size: 0.74rem; font-weight: 700; padding: 0.3rem 0.7rem;">
                            {{ $needClientActionCount > 0 ? ($needClientActionCount . ' Perlu Aksi') : 'Progres Terbaru' }}
                        </span>
                    </div>

                    <div class="d-flex flex-column gap-2">
                        @if(($actions['revision_count'] ?? 0) > 0 && ($actions['first_revision_cr'] ?? null))
                            @php $revCr = $actions['first_revision_cr']; @endphp
                            <a href="{{ route('change-requests.show', $revCr->id) }}" class="cd-mini-row" style="background: #FFFBEB; border-color: #FDE68A; padding: 0.62rem 0.85rem;">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <i class="bi bi-exclamation-circle-fill text-warning flex-shrink-0"></i>
                                    <div class="min-w-0">
                                        <div class="fw-bold text-truncate" style="font-size: 0.82rem; color: #92400E;">
                                            Revisi: {{ $revCr->judul }}
                                        </div>
                                        <div class="text-truncate" style="font-size: 0.74rem; color: #B45309; font-weight: 600;">
                                            Mohon lengkapi catatan perbaikan ({{ $actions['revision_count'] }} CR)
                                        </div>
                                    </div>
                                </div>
                                <i class="bi bi-arrow-right text-warning ms-2 flex-shrink-0"></i>
                            </a>
                        @endif

                        @if(($actions['schedule_alerts_count'] ?? 0) > 0 && ($actions['nearest_schedule']['cr'] ?? null))
                            @php $ns = $actions['nearest_schedule']; @endphp
                            <a href="{{ route('change-requests.show', $ns['cr']->id) }}" class="cd-mini-row" style="padding: 0.62rem 0.85rem;">
                                <div class="d-flex align-items-center gap-2 min-w-0">
                                    <i class="bi bi-calendar-event {{ $ns['is_overdue'] ? 'text-danger' : 'text-primary' }} flex-shrink-0"></i>
                                    <div class="min-w-0">
                                        <div class="fw-bold text-truncate" style="font-size: 0.82rem; color: #0F172A;">
                                            {{ $ns['is_overdue'] ? 'Lewat Target:' : 'Jadwal Go-Live:' }} {{ $ns['cr']->judul }}
                                        </div>
                                        <div class="text-truncate" style="font-size: 0.74rem; color: #475569; font-weight: 500;">
                                            {{ $ns['cr']->kode_cr }} &bull; Target {{ $ns['target_date']?->translatedFormat('d M Y') }}
                                        </div>
                                    </div>
                                </div>
                                <i class="bi bi-arrow-right text-muted ms-2 flex-shrink-0"></i>
                            </a>
                        @endif

                        @forelse($updates as $upd)
                            <a href="{{ route('change-requests.show', $upd['cr_id']) }}" class="cd-mini-row" style="padding: 0.62rem 0.85rem;">
                                <div class="min-w-0 flex-grow-1">
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="badge flex-shrink-0" style="background: #F1F5F9; color: #334155; font-family: var(--font-mono, monospace); font-size: 0.71rem; font-weight: 700;">
                                            {{ $upd['kode_cr'] }}
                                        </span>
                                        <span class="fw-bold text-truncate" style="font-size: 0.82rem; color: #0F172A;">
                                            {{ $upd['judul'] }}
                                        </span>
                                    </div>
                                    <div class="d-flex align-items-center gap-2" style="font-size: 0.74rem;">
                                        <span style="width: 7px; height: 7px; border-radius: 50%; background: {{ $upd['dot_color'] }}; flex-shrink: 0;"></span>
                                        <span class="fw-semibold" style="color: {{ $upd['dot_color'] }};">{{ $upd['status_label'] }}</span>
                                        <span style="color: #94A3B8;">&bull;</span>
                                        <span style="color: #475569;">{{ $upd['time_label'] }}</span>
                                    </div>
                                </div>
                                <i class="bi bi-arrow-right text-muted ms-2 flex-shrink-0"></i>
                            </a>
                        @empty
                            <div class="text-muted small py-2">Belum ada aktivitas status terbaru.</div>
                        @endforelse
                    </div>
                </div>

                @if(($actions['draft_count'] ?? 0) > 0)
                    <a href="{{ route('change-requests.index', ['view' => 'draft']) }}"
                       class="mt-2 pt-2 border-top d-flex justify-content-between align-items-center text-decoration-none"
                       style="font-size: 0.73rem; font-weight: 700; color: #2563EB;">
                        <span>{{ $actions['draft_count'] }} Draft CR belum diajukan</span>
                        <i class="bi bi-arrow-right"></i>
                    </a>
                @endif
            </div>
        </div>
    </div>

    {{-- ── 6. MONITORING CHANGE REQUEST (CARI CR & FILTER 1 BARIS) ── --}}
    <div class="cd-card" id="monitoringTableSection">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <div class="d-flex align-items-center gap-2">
                <h2 class="cd-card-title" style="font-size: 1rem;">Monitoring Change Request</h2>
                <span class="badge rounded-pill" id="monitoringCountBadge" style="background: #F1F5F9; color: #475569; font-size: 0.72rem; font-weight: 700;">
                    {{ $rows->count() }} CR
                </span>
            </div>

            <div class="cd-table-toolbar">
                <div class="position-relative" style="flex: 0 0 auto;">
                    <i class="bi bi-search position-absolute" style="left: 11px; top: 50%; transform: translateY(-50%); color: #94A3B8; font-size: 0.8rem;"></i>
                    <input type="text" id="monitoringSearchInput" class="form-control cd-input-inline" placeholder="Cari CR...">
                </div>

                <select id="monitoringStageSelect" class="form-select cd-select-inline" style="min-width: 175px;" aria-label="Filter Tahapan">
                    <option value="all">Semua Tahapan</option>
                    <option value="diajukan">Diajukan</option>
                    <option value="review_pm">Review PM</option>
                    <option value="approval_pmh">Approval PM Head</option>
                    <option value="revision">Revisi PM Head</option>
                    <option value="quotation">Quotation</option>
                    <option value="develop">Develop</option>
                    <option value="sit">SIT</option>
                    <option value="uat">UAT</option>
                    <option value="training">Training</option>
                    <option value="golive">Go-Live</option>
                    <option value="invoice">Invoice</option>
                    <option value="selesai">Selesai</option>
                    <option value="ditolak">Ditolak</option>
                    <option value="running">CR Berjalan (Dev–Go-Live)</option>
                    <option value="approval_group">Menunggu Approval</option>
                    <option value="review_group">Dalam Review &amp; Approval</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table cd-table mb-0">
                <thead>
                    <tr>
                        <th>No. CR</th>
                        <th>Nama Change Request / Aplikasi</th>
                        <th>Status Pengajuan</th>
                        <th>Tahapan</th>
                        <th>Target / Progres</th>
                        <th>Nilai CR</th>
                        <th class="text-end">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        @php
                            $searchBlob = strtolower($row['kode_cr'] . ' ' . $row['judul'] . ' ' . $row['project_name'] . ' ' . $row['pm_label'] . ' ' . $row['status_text']);
                        @endphp
                        <tr class="cr-monitor-row"
                            data-stage="{{ $row['lifecycle_stage'] }}"
                            data-status="{{ $row['status_key'] }}"
                            data-search="{{ $searchBlob }}">
                            <td class="text-nowrap">
                                <span class="fw-semibold" style="font-family: var(--font-mono, monospace); font-size: 0.8rem;">
                                    {{ $row['kode_cr'] }}
                                </span>
                            </td>

                            <td>
                                <a href="{{ route('change-requests.show', $row['id']) }}" class="fw-bold text-decoration-none" style="color: var(--heading, #0F172A);">
                                    {{ $row['judul'] }}
                                </a>
                                @if($row['prioritas'] === 'urgent')
                                    <span class="badge rounded-pill ms-1" style="background: #FEE2E2; color: #DC2626; font-size: 0.64rem;">Urgent</span>
                                @endif
                                <div style="font-size: 0.73rem; color: var(--muted, #64748B);">
                                    {{ $row['project_name'] }} &bull; PM: {{ $row['pm_label'] }}
                                </div>
                            </td>

                            <td class="text-nowrap">
                                <span class="badge rounded-pill px-2.5 py-1 fw-semibold"
                                      style="background: {{ $row['status_bg'] }}; color: {{ $row['status_color'] }}; font-size: 0.72rem;">
                                    {{ $row['status_text'] }}
                                </span>
                            </td>

                            <td class="text-nowrap">
                                <span class="badge rounded-pill px-2.5 py-1 fw-semibold"
                                      style="background: {{ $row['stage_bg'] }}; color: {{ $row['stage_color'] }}; font-size: 0.72rem;">
                                    {{ $row['stage_label'] }}
                                </span>
                            </td>

                            <td class="text-nowrap">
                                <div class="fw-semibold" style="font-size: 0.78rem;">{{ $row['progress_pct'] }}%</div>
                                @if($row['target_selesai'])
                                    <div style="font-size: 0.7rem; color: {{ $row['is_overdue'] ? '#DC2626' : 'var(--muted, #64748B)' }};">
                                        {{ $row['target_selesai'] }}{{ $row['is_overdue'] ? ' (Lewat)' : '' }}
                                    </div>
                                @endif
                            </td>

                            <td class="text-nowrap">
                                @if($row['harga_penawaran'] > 0)
                                    <div class="fw-bold">Rp {{ number_format($row['harga_penawaran'], 0, ',', '.') }}</div>
                                @elseif($row['is_estimated'])
                                    <div class="fw-semibold" style="color: #0369A1; font-size: 0.78rem;">Est. Rp {{ number_format($row['estimated_value'], 0, ',', '.') }}</div>
                                @else
                                    <span class="text-muted" style="font-size: 0.76rem;">Menunggu estimasi</span>
                                @endif
                                @if($row['invoice_total'] > 0)
                                    <div style="font-size: 0.69rem; color: {{ $row['invoice_paid'] === $row['invoice_total'] ? '#15803D' : '#4F46E5' }}; font-weight: 600;">
                                        {{ $row['invoice_paid'] }}/{{ $row['invoice_total'] }} Termin Lunas
                                    </div>
                                @endif
                            </td>

                            <td class="text-end text-nowrap">
                                @if($row['can_edit'])
                                    <a href="{{ route('change-requests.edit', $row['id']) }}" class="btn btn-sm btn-outline-warning fw-semibold d-inline-flex align-items-center gap-1 me-1" style="border-radius: 8px; font-size: 0.74rem; padding: 0.25rem 0.56rem;" title="Edit CR">
                                        <i class="bi bi-pencil"></i>
                                        <span>Edit</span>
                                    </a>
                                @endif
                                <a href="{{ route('change-requests.show', $row['id']) }}" class="btn btn-sm btn-outline-primary fw-semibold d-inline-flex align-items-center gap-1" style="border-radius: 8px; font-size: 0.74rem; padding: 0.25rem 0.65rem;" title="Detail CR">
                                    <i class="bi bi-eye"></i>
                                    <span>Detail</span>
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                Belum ada Change Request pada filter yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div id="monitoringFilterEmptyState" class="text-center py-4 text-muted d-none" style="font-size: 0.82rem;">
            Tidak ada Change Request yang cocok dengan filter saat ini.
        </div>

        <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top flex-wrap gap-2" id="monitoringPaginationFooter">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <label for="monitoringPerPageSelect" class="mb-0" style="font-size: 0.76rem; color: #475569; font-weight: 600;">Baris:</label>
                <select id="monitoringPerPageSelect" class="form-select cd-select-inline" style="min-width: 68px; height: 32px; font-size: 0.76rem; padding: 0 1.6rem 0 0.6rem;">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="25">25</option>
                </select>
                <span id="monitoringSummaryText" style="font-size: 0.76rem; color: #475569; font-weight: 500;"></span>
            </div>
            <nav aria-label="Navigasi Halaman CR">
                <ul class="pagination pagination-sm mb-0" id="monitoringPaginationList" style="gap: 4px;"></ul>
            </nav>
        </div>
    </div>

</div>

<script>
    (function () {
        var trendPeriods = @json($trendPeriods ?? []);

        function bindChartTooltips(scope) {
            (scope || document).querySelectorAll('[data-chart-wrap]').forEach(function (wrap) {
                var tooltip = wrap.querySelector('[data-chart-tooltip]');
                if (!tooltip) return;

                wrap.querySelectorAll('circle[data-tip]').forEach(function (circle) {
                    circle.addEventListener('mouseenter', function () {
                        tooltip.textContent = circle.getAttribute('data-tip') || '';
                        tooltip.style.opacity = '1';
                        var wrapRect = wrap.getBoundingClientRect();
                        var cRect = circle.getBoundingClientRect();
                        tooltip.style.left = Math.max(4, Math.min(wrapRect.width - 150, cRect.left - wrapRect.left - 35)) + 'px';
                        tooltip.style.top = Math.max(0, cRect.top - wrapRect.top - 32) + 'px';
                    });
                    circle.addEventListener('mouseleave', function () {
                        tooltip.style.opacity = '0';
                    });
                });
            });
        }

        function formatNumId(val) {
            if (val >= 10 || Math.floor(val) === val) {
                return String(Math.round(val));
            }
            return val.toFixed(1).replace('.', ',');
        }

        function formatRupiah(val) {
            return 'Rp ' + Math.round(Number(val || 0)).toLocaleString('id-ID');
        }

        function buildSvgMarkup(items, isValue) {
            var width = 460;
            var height = 165;
            var padLeft = 36;
            var padRight = 20;
            var padTop = 26;
            var padBottom = 28;
            var plotW = width - padLeft - padRight;
            var plotH = height - padTop - padBottom;
            var baseY = padTop + plotH;
            var rightX = width - padRight;

            var values = items.map(function (it) {
                return Number(isValue ? (it.value_juta || 0) : (it.count || 0));
            });
            var count = values.length;
            var rawMax = count ? Math.max.apply(null, values) : 0;
            var niceMax = 4;
            if (rawMax > 0 && rawMax <= 10) {
                niceMax = Math.max(4, Math.ceil(rawMax / 2) * 2);
            } else if (rawMax > 10) {
                var step = Math.pow(10, Math.floor(Math.log10(rawMax)));
                niceMax = Math.ceil(rawMax / (step / 2)) * (step / 2);
            }

            var html = '';
            for (var t = 0; t <= 4; t++) {
                var tickVal = (niceMax / 4) * t;
                var yTick = (baseY - (t / 4) * plotH).toFixed(1);
                html += '<line x1="' + padLeft + '" y1="' + yTick + '" x2="' + rightX + '" y2="' + yTick + '" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />';
                html += '<text x="' + (padLeft - 8) + '" y="' + (Number(yTick) + 3) + '" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">' + formatNumId(tickVal) + '</text>';
            }

            if (count > 0) {
                var points = values.map(function (val, idx) {
                    var x = count > 1 ? padLeft + (idx / (count - 1)) * plotW : padLeft + (plotW / 2);
                    var ratio = niceMax > 0 ? Math.min(1, Math.max(0, val / niceMax)) : 0;
                    var y = padTop + plotH - (ratio * plotH);
                    return { x: Number(x.toFixed(1)), y: Number(y.toFixed(1)), val: val };
                });

                var linePath = '';
                points.forEach(function (pt, i) {
                    if (i === 0) {
                        linePath += 'M ' + pt.x + ' ' + pt.y;
                    } else {
                        var prev = points[i - 1];
                        var cpX = ((prev.x + pt.x) / 2).toFixed(1);
                        linePath += ' C ' + cpX + ' ' + prev.y + ', ' + cpX + ' ' + pt.y + ', ' + pt.x + ' ' + pt.y;
                    }
                });
                var areaPath = linePath + ' L ' + points[count - 1].x + ' ' + baseY + ' L ' + points[0].x + ' ' + baseY + ' Z';

                var strokeColor = isValue ? '#0D9488' : '#2563EB';
                var gradId = isValue ? 'cdGreenArea' : 'cdBlueArea';
                var textFill = isValue ? '#0F766E' : '#1E293B';

                html += '<path d="' + areaPath + '" fill="url(#' + gradId + ')" />';
                html += '<path d="' + linePath + '" fill="none" stroke="' + strokeColor + '" stroke-width="2.6" stroke-linecap="round" />';

                points.forEach(function (pt, idx) {
                    var m = items[idx] || {};
                    var valText = isValue ? formatNumId(pt.val) : String(Math.round(pt.val));
                    var tipText = (m.full_label || m.label || '') + ': ' + (isValue ? formatRupiah(m.value) : (Math.round(pt.val) + ' CR'));
                    html += '<text x="' + pt.x + '" y="' + (pt.y - 9) + '" font-size="10.5" font-weight="800" fill="' + textFill + '" text-anchor="middle">' + valText + '</text>';
                    html += '<circle cx="' + pt.x + '" cy="' + pt.y + '" r="4.5" fill="#FFFFFF" stroke="' + strokeColor + '" stroke-width="2.3" style="cursor:pointer;" data-tip="' + tipText.replace(/"/g, '&quot;') + '" />';
                    html += '<text x="' + pt.x + '" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">' + (m.label || '') + '</text>';
                });
            }

            return html;
        }

        window.switchTrendPeriod = function (periodKey) {
            var bucket = trendPeriods[periodKey];
            if (!bucket) return;

            document.querySelectorAll('[data-period-btn]').forEach(function (btn) {
                btn.classList.toggle('is-active', btn.getAttribute('data-period-btn') === periodKey);
            });

            var countSub = document.getElementById('trendCountSubtitle');
            var valueSub = document.getElementById('trendValueSubtitle');
            var valueBadge = document.getElementById('trendValueTotalBadge');
            if (countSub) countSub.textContent = bucket.subtitle || '';
            if (valueSub) valueSub.textContent = 'Rp juta \u2022 ' + (bucket.subtitle || '');
            if (valueBadge) valueBadge.textContent = 'Total: ' + (bucket.total_value_compact || 'Rp 0');

            var svgCountBody = document.querySelector('#svgTrendCount [data-chart-body]');
            var svgValueBody = document.querySelector('#svgTrendValue [data-chart-body]');
            var items = bucket.items || [];
            if (svgCountBody) svgCountBody.innerHTML = buildSvgMarkup(items, false);
            if (svgValueBody) svgValueBody.innerHTML = buildSvgMarkup(items, true);

            bindChartTooltips(document);
        };

        bindChartTooltips(document);

        var searchInput = document.getElementById('monitoringSearchInput');
        var stageSelect = document.getElementById('monitoringStageSelect');
        var perPageSelect = document.getElementById('monitoringPerPageSelect');
        var paginationList = document.getElementById('monitoringPaginationList');
        var paginationFooter = document.getElementById('monitoringPaginationFooter');
        var resetBadge = document.getElementById('resetLifecycleBadge');
        var countBadge = document.getElementById('monitoringCountBadge');
        var emptyState = document.getElementById('monitoringFilterEmptyState');
        var summaryText = document.getElementById('monitoringSummaryText');
        var rows = Array.prototype.slice.call(document.querySelectorAll('.cr-monitor-row'));
        var currentPage = 1;
        var perPage = perPageSelect ? parseInt(perPageSelect.value, 10) || 5 : 5;

        function matchesStage(row, stageVal) {
            if (stageVal === 'all') return true;
            var rowStage = row.getAttribute('data-stage') || '';
            var rowStatus = row.getAttribute('data-status') || '';
            if (stageVal === 'revision') return rowStatus === 'revision_needed';
            if (stageVal === 'running') return ['develop', 'sit', 'uat', 'training', 'golive'].indexOf(rowStage) !== -1;
            if (stageVal === 'approval_group') return ['approval_pmh', 'quotation'].indexOf(rowStage) !== -1;
            if (stageVal === 'review_group') return ['diajukan', 'review_pm', 'approval_pmh', 'quotation'].indexOf(rowStage) !== -1;
            return rowStage === stageVal;
        }

        function renderPaginationControls(totalItems, totalPages) {
            if (!paginationList) return;
            paginationList.innerHTML = '';

            if (totalItems === 0) {
                return;
            }

            function createPageItem(label, targetPage, disabled, active) {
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
                        currentPage = targetPage;
                        applyMonitoringFilter(false);
                    });
                }
                li.appendChild(btn);
                return li;
            }

            paginationList.appendChild(createPageItem('&lsaquo;', currentPage - 1, currentPage <= 1, false));
            for (var p = 1; p <= totalPages; p++) {
                paginationList.appendChild(createPageItem(String(p), p, false, p === currentPage));
            }
            paginationList.appendChild(createPageItem('&rsaquo;', currentPage + 1, currentPage >= totalPages, false));
        }

        function applyMonitoringFilter(resetPage) {
            if (resetPage !== false) {
                currentPage = 1;
            }

            var q = (searchInput ? searchInput.value : '').trim().toLowerCase();
            var stageVal = stageSelect ? stageSelect.value : 'all';

            document.querySelectorAll('[data-stage-dot]').forEach(function (dot) {
                var key = dot.getAttribute('data-stage-dot');
                dot.classList.toggle('is-active', stageVal !== 'all' && key === stageVal);
            });

            if (resetBadge) resetBadge.classList.toggle('d-none', stageVal === 'all');

            var matched = [];
            rows.forEach(function (row) {
                var text = row.getAttribute('data-search') || '';
                var ok = matchesStage(row, stageVal) && (q === '' || text.indexOf(q) !== -1);
                if (ok) matched.push(row);
                else row.style.display = 'none';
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
                if (totalItems === 0) {
                    summaryText.textContent = '0 Change Request ditemukan';
                } else {
                    var fromNum = startIdx + 1;
                    var toNum = Math.min(endIdx, totalItems);
                    summaryText.textContent = 'Menampilkan ' + fromNum + '–' + toNum + ' dari ' + totalItems + ' Change Request';
                }
            }

            renderPaginationControls(totalItems, totalPages);
        }

        window.switchLifecycleTab = function (tabKey) {
            var isDev = tabKey === 'dev';
            var mainPanel = document.getElementById('lcPanelMain');
            var devPanel = document.getElementById('lcPanelDev');
            if (mainPanel) mainPanel.classList.toggle('d-none', isDev);
            if (devPanel) devPanel.classList.toggle('d-none', !isDev);

            document.querySelectorAll('[data-lc-tab-btn]').forEach(function (btn) {
                var active = btn.getAttribute('data-lc-tab-btn') === (isDev ? 'dev' : 'main');
                btn.classList.toggle('is-active', active);
                btn.setAttribute('aria-selected', active ? 'true' : 'false');
            });
        };

        window.filterMonitoringByStage = function (stageKey, shouldScroll) {
            if (!stageSelect) return;
            var nextVal = (stageSelect.value === stageKey && stageKey !== 'all') ? 'all' : stageKey;
            stageSelect.value = nextVal;
            if (['develop', 'sit', 'uat', 'training', 'golive'].indexOf(nextVal) !== -1) {
                window.switchLifecycleTab('dev');
            }
            applyMonitoringFilter(true);
            if (shouldScroll) {
                var target = document.getElementById('monitoringTableSection');
                if (target) target.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };

        if (searchInput) searchInput.addEventListener('input', function () { applyMonitoringFilter(true); });
        if (stageSelect) stageSelect.addEventListener('change', function () {
            if (['develop', 'sit', 'uat', 'training', 'golive'].indexOf(stageSelect.value) !== -1) {
                window.switchLifecycleTab('dev');
            }
            applyMonitoringFilter(true);
        });
        if (perPageSelect) perPageSelect.addEventListener('change', function () {
            perPage = parseInt(perPageSelect.value, 10) || 5;
            applyMonitoringFilter(true);
        });

        applyMonitoringFilter(true);
    })();
</script>
@endsection
