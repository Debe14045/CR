@extends('layouts.app')

@section('title', 'Dashboard PM Head • Monitoring CR')

@section('content')
@php
    $kpi = $kpiSummary ?? [];
    $stages = $stageCounts ?? [];
    $periods = $trendPeriods ?? [];
    $defaultPeriod = $periods['monthly'] ?? ['subtitle' => '6 Bulan Terakhir', 'total_count' => 0, 'total_value_compact' => 'Rp 0', 'items' => []];
    $pms = $pmUsers ?? collect();
    $clientsList = $clients ?? collect();
    $projectsList = $projects ?? collect();
    $decisions = $decisionQueue ?? [];
    $sla = $slaSummary ?? [
        'total_scheduled' => 0,
        'on_time' => 0,
        'on_track' => 0,
        'late' => 0,
        'late_done' => 0,
        'late_active' => 0,
        'no_target' => 0,
        'active_mandays' => 0,
        'on_time_rate_pct' => 0,
        'initial_client_key' => 'all',
        'initial_pm_key' => 'all',
        'records' => [],
        'segments' => [],
    ];
    $slaSegments = $sla['segments'] ?? [];
    $slaTotal = (int) ($sla['total_scheduled'] ?? 0);
    $donutR = 46;
    $donutC = 2 * M_PI * $donutR;
    $donutOffset = 0.0;
    $donutArcs = [];
    if ($slaTotal > 0) {
        foreach ($slaSegments as $seg) {
            $cnt = (int) ($seg['count'] ?? 0);
            if ($cnt <= 0) continue;
            $segLen = ($cnt / $slaTotal) * $donutC;
            $donutArcs[] = [
                'key' => $seg['key'],
                'label' => $seg['label'],
                'count' => $cnt,
                'pct' => (int) ($seg['pct'] ?? 0),
                'color' => $seg['color'],
                'dash' => round($segLen, 2),
                'offset' => round(-$donutOffset, 2),
            ];
            $donutOffset += $segLen;
        }
    }
    $priorityInvs = $priorityInvoices ?? [];
    $bill = $billingSummary ?? [];
    $rows = $monitoringRows ?? collect();

    $buildSmoothSvg = function (array $values, int $width = 460, int $height = 165) {
        $count = count($values);
        if ($count === 0) {
            return ['line' => '', 'area' => '', 'points' => [], 'baseY' => 132, 'padLeft' => 36, 'rightX' => 440, 'yTicks' => []];
        }
        $padLeft = 36; $padRight = 20; $padTop = 26; $padBottom = 28;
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
        $areaPath = $linePath . " L {$points[$count - 1]['x']} {$baseY} L {$points[0]['x']} {$baseY} Z";
        $yTicks = [];
        for ($t = 0; $t <= 4; $t++) {
            $valTick = ($niceMax / 4) * $t;
            $yTicks[] = [
                'y' => round($baseY - ($t / 4) * $plotH, 1),
                'label' => $valTick >= 10 || $valTick == floor($valTick) ? (string) round($valTick) : number_format($valTick, 1, ',', '.'),
            ];
        }
        return ['line' => $linePath, 'area' => $areaPath, 'points' => $points, 'baseY' => $baseY, 'padLeft' => $padLeft, 'rightX' => $width - $padRight, 'yTicks' => $yTicks];
    };

    $trendItems = $defaultPeriod['items'] ?? [];
    $volChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['count'] ?? 0), $trendItems));
    $valChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['value_juta'] ?? 0), $trendItems));

    $pmhDevSteps = [
        ['key' => 'develop', 'label' => 'Develop', 'count' => (int) ($stages['develop'] ?? 0), 'icon' => 'bi-code-slash', 'bg' => '#F5F3FF', 'border' => '#DDD6FE', 'accent' => '#7C3AED'],
        ['key' => 'sit', 'label' => 'SIT', 'count' => (int) ($stages['sit'] ?? 0), 'icon' => 'bi-display', 'bg' => '#FDF2F8', 'border' => '#FBCFE8', 'accent' => '#DB2777'],
        ['key' => 'uat', 'label' => 'UAT', 'count' => (int) ($stages['uat'] ?? 0), 'icon' => 'bi-people', 'bg' => '#FFFBEB', 'border' => '#FDE68A', 'accent' => '#D97706'],
        ['key' => 'training', 'label' => 'Training', 'count' => (int) ($stages['training'] ?? 0), 'icon' => 'bi-mortarboard', 'bg' => '#F0FDFA', 'border' => '#99F6E4', 'accent' => '#0F766E'],
        ['key' => 'golive', 'label' => 'Go-Live', 'count' => (int) ($stages['golive'] ?? 0), 'icon' => 'bi-rocket-takeoff', 'bg' => '#ECFDF5', 'border' => '#A7F3D0', 'accent' => '#059669'],
    ];
    $pmhDevTotal = array_sum(array_column($pmhDevSteps, 'count'));

    $lifecycleCards = [
        ['key' => 'approval_pmh', 'label' => 'Review PMH', 'count' => (int) ($stages['approval_pmh'] ?? 0), 'hint' => null, 'icon' => 'bi-person-check', 'bg' => '#EEF2FF', 'border' => '#C7D2FE', 'accent' => '#4F46E5'],
        ['key' => 'quotation', 'label' => 'Quotation', 'count' => (int) ($stages['quotation'] ?? 0), 'hint' => null, 'icon' => 'bi-file-earmark-spreadsheet', 'bg' => '#FEFCE8', 'border' => '#FEF08A', 'accent' => '#CA8A04'],
        ['key' => 'delivery_group', 'label' => 'Development', 'count' => $pmhDevTotal, 'hint' => '5 Sub-tahap', 'icon' => 'bi-code-slash', 'bg' => '#F5F3FF', 'border' => '#C4B5FD', 'accent' => '#7C3AED'],
        ['key' => 'invoice', 'label' => 'Invoice', 'count' => (int) ($stages['invoice'] ?? 0), 'hint' => null, 'icon' => 'bi-receipt', 'bg' => '#ECFEFF', 'border' => '#A5F3FC', 'accent' => '#0891B2'],
        ['key' => 'selesai', 'label' => 'Selesai', 'count' => (int) ($stages['selesai'] ?? 0), 'hint' => null, 'icon' => 'bi-check-circle', 'bg' => '#DCFCE7', 'border' => '#86EFAC', 'accent' => '#15803D'],
    ];
@endphp

<style>
    .pmh-canvas { width: 100%; padding-bottom: 2rem; font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif; color: #0F172A; }
    .pmh-header-bar { display: flex; justify-content: space-between; align-items: center; gap: 0.85rem 1.25rem; flex-wrap: wrap; margin-bottom: 1.1rem; }
    .pmh-header-actions { display: flex; align-items: center; justify-content: flex-end; gap: 0.5rem; flex-wrap: nowrap; flex-shrink: 0; margin-left: auto; }
    .pmh-select-inline {
        height: 40px; width: auto; min-width: 122px; max-width: 170px; flex: 0 1 auto; border-radius: 10px;
        border: 1.5px solid #E2E8F0; background-color: #FFFFFF; font-size: 0.8rem; font-weight: 600;
        color: #0F172A; padding: 0 1.95rem 0 0.78rem; box-shadow: 0 1px 2px rgba(15,23,42,0.04);
    }
    .pmh-btn-primary {
        height: 40px; display: inline-flex; align-items: center; gap: 0.45rem; padding: 0 1.15rem;
        border-radius: 10px; background: #1D4ED8; color: #FFFFFF; font-size: 0.82rem; font-weight: 700;
        text-decoration: none; border: none; box-shadow: 0 4px 12px rgba(29,78,216,0.22); white-space: nowrap; transition: background 0.15s ease, transform 0.15s ease;
    }
    .pmh-btn-primary:hover { background: #1E40AF; color: #FFFFFF; transform: translateY(-1px); }

    .pmh-kpi-row { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 0.85rem; margin-bottom: 1.1rem; }
    .pmh-kpi {
        display: flex; align-items: center; gap: 0.85rem; padding: 1.15rem 1.2rem;
        border-radius: 14px; border: none; width: 100%; text-align: left; color: #FFFFFF;
        box-shadow: 0 4px 12px rgba(15,23,42,0.08); transition: transform 0.16s ease, box-shadow 0.16s ease; cursor: pointer;
    }
    .pmh-kpi:hover { transform: translateY(-2px); box-shadow: 0 8px 18px rgba(15,23,42,0.14); }
    .pmh-kpi-ico { width: 44px; height: 44px; border-radius: 12px; display: flex; align-items: center; justify-content: center; font-size: 1.2rem; flex-shrink: 0; background: rgba(255,255,255,0.18); color: #FFFFFF; }
    .pmh-kpi-label { font-size: 0.72rem; font-weight: 700; color: rgba(255,255,255,0.88); line-height: 1.25; }
    .pmh-kpi-val { font-size: 1.52rem; font-weight: 800; color: #FFFFFF; line-height: 1.15; letter-spacing: -0.02em; }
    .pmh-kpi-sub { font-size: 0.67rem; font-weight: 600; color: rgba(255,255,255,0.82); margin-top: 0.12rem; }
    .pmh-kpi-blue { background: #1D4ED8; }
    .pmh-kpi-amber { background: #D97706; }
    .pmh-kpi-purple { background: #7C3AED; }
    .pmh-kpi-emerald { background: #059669; }
    .pmh-kpi-teal { background: #0F766E; }

    .pmh-card { background: #FFFFFF; border: 1px solid #E2E8F0; border-radius: 16px; padding: 1.1rem 1.25rem; box-shadow: 0 1px 3px rgba(15,23,42,0.03); }
    .pmh-card-title { font-size: 0.94rem; font-weight: 800; color: #0F172A; margin: 0; }
    .pmh-lc-grid { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 0.75rem; padding: 2px; }
    .pmh-lc-item {
        position: relative; border-radius: 12px; padding: 0.82rem 0.5rem; text-align: center; cursor: default;
        display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 92px; min-width: 0;
    }
    .pmh-lc-chevron { position: absolute; right: -0.52rem; top: 50%; transform: translateY(-50%); color: #CBD5E1; font-size: 0.72rem; z-index: 2; pointer-events: none; }
    .pmh-lc-tab-count {
        display: inline-flex; align-items: center; justify-content: center; margin-left: 0.3rem;
        padding: 0.05rem 0.42rem; border-radius: 999px; font-size: 0.66rem; font-weight: 800;
        background: rgba(100, 116, 139, 0.14); color: inherit;
    }
    .pmh-period-btn.is-active .pmh-lc-tab-count { background: rgba(255, 255, 255, 0.24); color: #FFFFFF; }

    .pmh-period-switch { display: inline-flex; background: #F1F5F9; border: 1px solid #E2E8F0; border-radius: 10px; padding: 3px; gap: 2px; }
    .pmh-period-btn {
        border: none; background: transparent; color: #64748B; font-size: 0.74rem; font-weight: 700;
        padding: 0.3rem 0.72rem; border-radius: 7px; cursor: pointer; transition: all 0.15s ease;
    }
    .pmh-period-btn.is-active { background: #1D4ED8; color: #FFFFFF; box-shadow: 0 1px 4px rgba(29,78,216,0.28); }

    .pmh-action-row {
        display: flex; align-items: center; justify-content: space-between; gap: 0.65rem;
        padding: 0.62rem 0.78rem; border: 1px solid #E2E8F0; border-radius: 10px;
        text-decoration: none; color: inherit; transition: border-color 0.15s ease, background 0.15s ease;
    }
    .pmh-action-row:hover { border-color: #93C5FD; background: #F8FAFC; color: inherit; }
    .pmh-bar-track { height: 9px; background: #F1F5F9; border-radius: 999px; overflow: hidden; margin-top: 0.32rem; }
    .pmh-bar-fill { height: 100%; border-radius: 999px; transition: width 0.25s ease; }

    .pmh-sla-filters { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 0.45rem; margin-bottom: 0.75rem; }
    .pmh-sla-select {
        width: 100%; height: 32px; border-radius: 8px; border: 1px solid #CBD5E1; background-color: #FFFFFF;
        font-size: 0.73rem; font-weight: 600; color: #0F172A; padding: 0 1.7rem 0 0.6rem;
    }
    .pmh-sla-select:focus { border-color: #1D4ED8; box-shadow: 0 0 0 3px rgba(29,78,216,0.12); outline: none; }
    .pmh-sla-wrap { display: flex; flex-direction: column; align-items: stretch; gap: 0.65rem; }
    .pmh-donut-box { position: relative; width: 112px; height: 112px; flex-shrink: 0; margin: 0 auto; }
    .pmh-donut-center {
        position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center;
        pointer-events: none; text-align: center;
    }
    .pmh-sla-legend { width: 100%; min-width: 0; display: flex; flex-direction: column; gap: 0.36rem; }
    .pmh-sla-row {
        display: flex; align-items: center; justify-content: space-between; gap: 0.5rem;
        padding: 0.38rem 0.65rem; border: 1px solid #E2E8F0; border-radius: 10px; background: #FFFFFF;
    }
    .pmh-sla-dot { width: 8px; height: 8px; border-radius: 999px; flex-shrink: 0; }
    .pmh-sla-foot {
        margin-top: 0.75rem; padding-top: 0.6rem; border-top: 1px solid #F1F5F9;
        display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.35rem;
        font-size: 0.7rem; color: #64748B; font-weight: 600;
    }

    .pmh-bill-box { padding: 0.65rem 0.8rem; border-radius: 10px; height: 100%; }
    .pmh-inv-list { display: flex; flex-direction: column; gap: 0.42rem; margin-bottom: 0.7rem; }
    .pmh-inv-row {
        display: flex; align-items: center; justify-content: space-between; gap: 0.55rem;
        padding: 0.5rem 0.68rem; border: 1px solid #E2E8F0; border-radius: 10px; background: #FFFFFF;
        text-decoration: none; color: inherit; transition: border-color 0.15s ease, background 0.15s ease;
    }
    .pmh-inv-row:hover { border-color: #93C5FD; background: #F8FAFC; color: inherit; }
    .pmh-code-chip {
        display: inline-flex; align-items: center; font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        font-size: 0.66rem; font-weight: 700; color: #1E40AF; background: #EFF6FF;
        border: 1px solid #BFDBFE; border-radius: 6px; padding: 0.08rem 0.38rem; white-space: nowrap;
    }
    .pmh-num { font-variant-numeric: tabular-nums; }

    .pmh-table thead th {
        font-size: 0.69rem; font-weight: 800; color: #64748B; text-transform: uppercase; letter-spacing: 0.04em;
        background: #F8FAFC; border-bottom: 1px solid #E2E8F0; padding: 0.72rem 0.85rem; white-space: nowrap;
    }
    .pmh-table tbody td { padding: 0.75rem 0.85rem; border-bottom: 1px solid #F1F5F9; font-size: 0.81rem; vertical-align: middle; }
    .pmh-table tbody tr:hover { background: #F8FAFC; }
    .pmh-tip {
        position: absolute; pointer-events: none; z-index: 20; padding: 0.35rem 0.6rem; border-radius: 8px;
        background: #0F172A; color: #FFFFFF; font-size: 0.72rem; font-weight: 700; white-space: nowrap; opacity: 0; transition: opacity 0.12s ease;
    }
    .pmh-pag-btn {
        min-width: 32px; height: 32px; padding: 0 0.5rem; border-radius: 8px; font-size: 0.76rem; font-weight: 700;
        display: inline-flex; align-items: center; justify-content: center; border: 1px solid #E2E8F0;
        background: #FFFFFF; color: #334155; cursor: pointer; transition: all 0.14s ease;
    }
    .pmh-pag-btn:hover:not(:disabled):not(.is-active) { background: #F1F5F9; border-color: #CBD5E1; }
    .pmh-pag-btn.is-active { background: #1D4ED8; border-color: #1D4ED8; color: #FFFFFF; }
    .pmh-pag-btn:disabled { opacity: 0.45; cursor: not-allowed; }
    @media (max-width: 1200px) {
        .pmh-kpi-row { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 991px) {
        .pmh-lc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .pmh-lc-chevron { display: none; }
    }
    @media (max-width: 768px) {
        .pmh-header-actions { flex-wrap: wrap; width: 100%; justify-content: flex-start; margin-left: 0; }
        .pmh-select-inline { flex: 1 1 140px; max-width: none; }
        .pmh-kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 575px) {
        .pmh-lc-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>

<div class="pmh-canvas">

    {{-- ── 1. HEADER & FILTER SEMI MANAJERIAL ── --}}
    <div class="pmh-header-bar">
        <div class="min-w-0">
            <h1 class="fw-bold mb-0" style="font-size: 1.45rem; font-weight: 800; letter-spacing: -0.02em;">
                Dashboard PM Head
            </h1>
            <p class="mb-0 text-truncate" style="font-size: 0.8rem; color: #64748B;">
                Ringkasan portofolio, performa tim PM, keputusan persetujuan CR, dan eskalasi penagihan klien
            </p>
        </div>

        <form method="GET" action="{{ route('pmh.dashboard') }}" class="pmh-header-actions">
            <select name="pm_id" class="form-select pmh-select-inline" onchange="this.form.submit()" aria-label="Filter PM">
                <option value="">Semua PM</option>
                @foreach($pms as $pmUser)
                    <option value="{{ $pmUser->id }}" {{ (int) ($selectedPmId ?? 0) === (int) $pmUser->id ? 'selected' : '' }}>
                        {{ $pmUser->pegawai?->nama_lengkap ?: $pmUser->name }}
                    </option>
                @endforeach
            </select>

            <select name="client_id" class="form-select pmh-select-inline" onchange="this.form.submit()" aria-label="Filter Klien">
                <option value="">Semua Klien</option>
                @foreach($clientsList as $cl)
                    <option value="{{ $cl->id }}" {{ (int) ($selectedClientId ?? 0) === (int) $cl->id ? 'selected' : '' }}>
                        {{ $cl->company }}
                    </option>
                @endforeach
            </select>

            <select name="project_id" class="form-select pmh-select-inline" onchange="this.form.submit()" aria-label="Filter Aplikasi">
                <option value="">Semua Aplikasi</option>
                @foreach($projectsList as $pr)
                    <option value="{{ $pr->id }}" {{ (int) ($selectedProjectId ?? 0) === (int) $pr->id ? 'selected' : '' }}>
                        {{ $pr->nama_proyek }}
                    </option>
                @endforeach
            </select>

            <select name="year" class="form-select pmh-select-inline" style="min-width: 122px;" onchange="this.form.submit()" aria-label="Filter Tahun">
                <option value="all" {{ ($selectedYear ?? 'all') === 'all' ? 'selected' : '' }}>Semua Tahun</option>
                @foreach($availableYears ?? [] as $yr)
                    <option value="{{ $yr }}" {{ (string) ($selectedYear ?? '') === (string) $yr ? 'selected' : '' }}>
                        Tahun {{ $yr }}
                    </option>
                @endforeach
            </select>

            <a href="{{ route('pmh.persetujuan') }}" class="pmh-btn-primary">
                <i class="bi bi-check2-square"></i>
                <span>Butuh Approval ({{ $kpi['menunggu_approval'] ?? 0 }})</span>
            </a>
        </form>
    </div>

    {{-- ── 2. 5 KARTU KPI SEMI MANAJERIAL ── --}}
    <div class="pmh-kpi-row">
        <button type="button" class="pmh-kpi pmh-kpi-blue" onclick="filterPmhTable('all', false)">
            <div class="pmh-kpi-ico"><i class="bi bi-kanban"></i></div>
            <div class="min-w-0">
                <div class="pmh-kpi-label">Total CR Portofolio</div>
                <div class="pmh-kpi-val">{{ $kpi['total_portfolio'] ?? 0 }}</div>
                <div class="pmh-kpi-sub">Semua CR terverifikasi PM</div>
            </div>
        </button>

        <button type="button" class="pmh-kpi pmh-kpi-amber" onclick="filterPmhTable('approval_pmh', true)">
            <div class="pmh-kpi-ico"><i class="bi bi-hourglass-split"></i></div>
            <div class="min-w-0">
                <div class="pmh-kpi-label">Menunggu Approval</div>
                <div class="pmh-kpi-val">{{ $kpi['menunggu_approval'] ?? 0 }}</div>
                <div class="pmh-kpi-sub">Keputusan PM Head</div>
            </div>
        </button>

        <button type="button" class="pmh-kpi pmh-kpi-purple" onclick="filterPmhTable('delivery_group', true)">
            <div class="pmh-kpi-ico"><i class="bi bi-code-slash"></i></div>
            <div class="min-w-0">
                <div class="pmh-kpi-label">Delivery Aktif</div>
                <div class="pmh-kpi-val">{{ $kpi['delivery_aktif'] ?? 0 }}</div>
                <div class="pmh-kpi-sub">{{ $kpi['overdue_delivery'] ?? 0 }} lewat deadline</div>
            </div>
        </button>

        <button type="button" class="pmh-kpi pmh-kpi-emerald" onclick="filterPmhTable('done_group', true)">
            <div class="pmh-kpi-ico"><i class="bi bi-rocket-takeoff"></i></div>
            <div class="min-w-0">
                <div class="pmh-kpi-label">Go-Live &amp; Selesai</div>
                <div class="pmh-kpi-val">{{ $kpi['golive_selesai'] ?? 0 }}</div>
                <div class="pmh-kpi-sub">Produksi &amp; closed</div>
            </div>
        </button>

        <button type="button" class="pmh-kpi pmh-kpi-teal" onclick="filterPmhTable('invoice', true)"
                title="Rp {{ number_format((float) ($kpi['total_nilai'] ?? 0), 0, ',', '.') }}">
            <div class="pmh-kpi-ico"><i class="bi bi-briefcase"></i></div>
            <div class="min-w-0">
                <div class="pmh-kpi-label">Nilai Portofolio</div>
                <div class="pmh-kpi-val text-truncate" style="font-size: 1.32rem;">{{ $kpi['total_nilai_compact'] ?? 'Rp 0' }}</div>
                <div class="pmh-kpi-sub">{{ $bill['paid_pct'] ?? 0 }}% nominal lunas</div>
            </div>
        </button>
    </div>

    {{-- ── 3. CHANGE REQUEST LIFECYCLE (TOGGLE 1 BARIS, READ-ONLY) ── --}}
    <div class="pmh-card mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
            <h2 class="pmh-card-title">Change Request Lifecycle</h2>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button" id="resetPmhStageBtn" class="btn btn-sm btn-outline-primary d-none" style="border-radius: 999px; font-size: 0.72rem; font-weight: 700; padding: 0.18rem 0.7rem;" onclick="filterPmhTable('all', false)">
                    <i class="bi bi-x-circle me-1"></i>Tampilkan Semua
                </button>
                <div class="pmh-period-switch" role="tablist" aria-label="Pilih tampilan lifecycle">
                    <button type="button" class="pmh-period-btn is-active" data-pmh-lc-tab-btn="main" role="tab" aria-selected="true" onclick="switchPmhLifecycleTab('main')">
                        Alur Utama
                    </button>
                    <button type="button" class="pmh-period-btn" data-pmh-lc-tab-btn="dev" role="tab" aria-selected="false" onclick="switchPmhLifecycleTab('dev')">
                        Tahap Development<span class="pmh-lc-tab-count">{{ $pmhDevTotal }}</span>
                    </button>
                </div>
            </div>
        </div>

        <div id="pmhLcPanelMain" class="pmh-lc-grid" role="tabpanel">
            @foreach($lifecycleCards as $idx => $lc)
                <div class="pmh-lc-item" data-stage-card="{{ $lc['key'] }}"
                     style="background: {{ $lc['bg'] }}; border: 1.5px solid {{ $lc['border'] }};">
                    <div style="color: {{ $lc['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $lc['icon'] }}"></i>
                    </div>
                    <div class="fw-bold mt-1" style="font-size: 1.24rem; line-height: 1.15; color: #0F172A;">{{ $lc['count'] }}</div>
                    <div class="fw-semibold mt-1" style="font-size: 0.71rem; color: #1E293B;">{{ $lc['label'] }}</div>
                    @if(!empty($lc['hint']))
                        <div style="font-size: 0.62rem; color: #6D28D9; font-weight: 700; margin-top: 2px;">{{ $lc['hint'] }}</div>
                    @endif
                    @if($idx < count($lifecycleCards) - 1)
                        <span class="pmh-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>

        <div id="pmhLcPanelDev" class="pmh-lc-grid d-none" role="tabpanel">
            @foreach($pmhDevSteps as $idx => $step)
                <div class="pmh-lc-item" data-stage-card="{{ $step['key'] }}"
                     style="background: {{ $step['bg'] }}; border: 1.5px solid {{ $step['border'] }};">
                    <div style="color: {{ $step['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $step['icon'] }}"></i>
                    </div>
                    <div class="fw-bold mt-1" style="font-size: 1.24rem; line-height: 1.15; color: #0F172A;">{{ $step['count'] }}</div>
                    <div class="fw-semibold mt-1" style="font-size: 0.71rem; color: #1E293B;">{{ $step['label'] }}</div>
                    @if($idx < count($pmhDevSteps) - 1)
                        <span class="pmh-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- ── 4. 2 GRAFIK TREN (1 BARIS, HARIAN/MINGGUAN/BULANAN/TAHUNAN) ── --}}
    <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
        <span class="fw-bold" style="font-size: 0.82rem; color: #64748B;">ANALITIK VOLUME &amp; NILAI PORTOFOLIO CR</span>
        <div class="pmh-period-switch" role="tablist">
            <button type="button" class="pmh-period-btn" data-period-btn="daily" onclick="switchPmhPeriod('daily')">Harian</button>
            <button type="button" class="pmh-period-btn" data-period-btn="weekly" onclick="switchPmhPeriod('weekly')">Mingguan</button>
            <button type="button" class="pmh-period-btn is-active" data-period-btn="monthly" onclick="switchPmhPeriod('monthly')">Bulanan</button>
            <button type="button" class="pmh-period-btn" data-period-btn="yearly" onclick="switchPmhPeriod('yearly')">Tahunan</button>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-6 col-12">
            <div class="pmh-card h-100">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h3 class="pmh-card-title">Tren Volume CR Portofolio</h3>
                        <span id="pmhVolSub" style="font-size: 0.72rem; color: #64748B; font-weight: 600;">
                            Jumlah CR &bull; {{ $defaultPeriod['subtitle'] ?? '6 Bulan Terakhir' }}
                        </span>
                    </div>
                    <span id="pmhVolBadge" class="badge rounded-pill" style="background: #DBEAFE; color: #1E40AF; font-size: 0.72rem; font-weight: 700; padding: 0.3rem 0.7rem;">
                        Total: {{ $defaultPeriod['total_count'] ?? 0 }} CR
                    </span>
                </div>
                <div class="position-relative" data-chart-wrap>
                    <div class="pmh-tip" data-chart-tooltip></div>
                    <svg id="svgPmhVol" viewBox="0 0 460 165" class="w-100" style="overflow: visible;">
                        <defs>
                            <linearGradient id="pmhBlueArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#1D4ED8" stop-opacity="0.26" />
                                <stop offset="100%" stop-color="#1D4ED8" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($volChart['yTicks'] as $tick)
                                <line x1="{{ $volChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $volChart['rightX'] }}" y2="{{ $tick['y'] }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $volChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($volChart['area'])
                                <path d="{{ $volChart['area'] }}" fill="url(#pmhBlueArea)" />
                                <path d="{{ $volChart['line'] }}" fill="none" stroke="#1D4ED8" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($volChart['points'] as $idx => $pt)
                                @php $m = $trendItems[$idx] ?? ['label' => '', 'full_label' => '', 'count' => 0]; @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="10.5" font-weight="800" fill="#1E293B" text-anchor="middle">{{ (int) $pt['val'] }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#1D4ED8" stroke-width="2.3" style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: {{ (int) ($m['count'] ?? 0) }} CR" />
                                <text x="{{ $pt['x'] }}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? '' }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>

        <div class="col-md-6 col-12">
            <div class="pmh-card h-100">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h3 class="pmh-card-title">Tren Nilai Penawaran CR</h3>
                        <span id="pmhValSub" style="font-size: 0.72rem; color: #64748B; font-weight: 600;">
                            Rp juta &bull; {{ $defaultPeriod['subtitle'] ?? '6 Bulan Terakhir' }}
                        </span>
                    </div>
                    <span id="pmhValBadge" class="badge rounded-pill" style="background: #CCFBF1; color: #0F766E; font-size: 0.72rem; font-weight: 700; padding: 0.3rem 0.7rem;">
                        Total: {{ $defaultPeriod['total_value_compact'] ?? 'Rp 0' }}
                    </span>
                </div>
                <div class="position-relative" data-chart-wrap>
                    <div class="pmh-tip" data-chart-tooltip></div>
                    <svg id="svgPmhVal" viewBox="0 0 460 165" class="w-100" style="overflow: visible;">
                        <defs>
                            <linearGradient id="pmhTealArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#0F766E" stop-opacity="0.26" />
                                <stop offset="100%" stop-color="#0F766E" stop-opacity="0.02" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($valChart['yTicks'] as $tick)
                                <line x1="{{ $valChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $valChart['rightX'] }}" y2="{{ $tick['y'] }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $valChart['padLeft'] - 8 }}" y="{{ $tick['y'] + 3 }}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($valChart['area'])
                                <path d="{{ $valChart['area'] }}" fill="url(#pmhTealArea)" />
                                <path d="{{ $valChart['line'] }}" fill="none" stroke="#0F766E" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($valChart['points'] as $idx => $pt)
                                @php
                                    $m = $trendItems[$idx] ?? ['label' => '', 'full_label' => '', 'value' => 0];
                                    $ptLbl = $pt['val'] >= 10 || $pt['val'] == floor($pt['val']) ? (string) round($pt['val']) : number_format($pt['val'], 1, ',', '.');
                                @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="10.5" font-weight="800" fill="#1E293B" text-anchor="middle">{{ $ptLbl }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.5" fill="#FFFFFF" stroke="#0F766E" stroke-width="2.3" style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: Rp {{ number_format((float) ($m['value'] ?? 0), 0, ',', '.') }}" />
                                <text x="{{ $pt['x'] }}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? '' }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>
    </div>

    {{-- ── 5. 3 PANEL SEMI MANAJERIAL & OPERASIONAL ── --}}
    <div class="row g-3 mb-3">
        {{-- Panel 1: Antrean Keputusan PM Head (Operasional) --}}
        <div class="col-lg-4 col-12">
            <div class="pmh-card h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                    <h3 class="pmh-card-title">Antrean Keputusan PM Head</h3>
                    <span class="badge rounded-pill flex-shrink-0" style="background: #FEF3C7; color: #B45309; font-size: 0.7rem; font-weight: 700; padding: 0.28rem 0.65rem;">
                        {{ $kpi['menunggu_approval'] ?? 0 }} Menunggu
                    </span>
                </div>
                <div class="d-flex flex-column gap-2 flex-grow-1">
                    @forelse($decisions as $dc)
                        <a href="{{ $dc['review_url'] }}" class="pmh-action-row">
                            <div class="min-w-0">
                                <div class="d-flex align-items-center flex-wrap" style="gap: 0.38rem;">
                                    <span class="pmh-code-chip">{{ $dc['kode_cr'] }}</span>
                                    <span class="badge" style="background: #EEF2FF; color: #4F46E5; font-size: 0.64rem;">{{ $dc['kind_label'] }}</span>
                                </div>
                                <div class="fw-bold text-truncate" style="font-size: 0.8rem; color: #0F172A; margin-top: 0.2rem;">{{ $dc['judul'] }}</div>
                                <div class="text-muted text-truncate" style="font-size: 0.71rem;">{{ $dc['company'] }} &bull; PM: {{ $dc['pm_label'] }}</div>
                            </div>
                            <span class="btn btn-sm text-white fw-bold flex-shrink-0" style="background: #1D4ED8; border-radius: 8px; font-size: 0.72rem; padding: 0.25rem 0.65rem;">Review</span>
                        </a>
                    @empty
                        <div class="text-center text-muted small my-auto py-4">
                            <i class="bi bi-check2-all fs-4 d-block mb-1 text-success"></i>
                            Tidak ada CR menunggu keputusan.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>

        {{-- Panel 2: Ketepatan Waktu & SLA Delivery (Manajerial) --}}
        <div class="col-lg-4 col-12">
            <div class="pmh-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                        <div>
                            <h3 class="pmh-card-title">Ketepatan Waktu &amp; SLA Delivery</h3>
                            <div style="font-size: 0.71rem; color: #64748B; font-weight: 600;">Kepatuhan target selesai portofolio</div>
                        </div>
                        <span id="pmhSlaCountBadge" class="badge rounded-pill flex-shrink-0" style="background: {{ ($sla['late'] ?? 0) > 0 ? '#FFE4E6' : '#ECFDF5' }}; color: {{ ($sla['late'] ?? 0) > 0 ? '#BE123C' : '#047857' }}; font-size: 0.69rem; font-weight: 700; padding: 0.28rem 0.62rem;">
                            {{ $slaTotal }} CR Berjadwal
                        </span>
                    </div>

                    <div class="pmh-sla-filters">
                        <select id="pmhSlaClientSelect" class="form-select pmh-sla-select" aria-label="Filter PT SLA" onchange="renderPmhSla()">
                            <option value="all" {{ ($sla['initial_client_key'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua PT</option>
                            @foreach($clientsList as $cl)
                                <option value="{{ $cl->id }}" {{ (string) ($sla['initial_client_key'] ?? 'all') === (string) $cl->id ? 'selected' : '' }}>
                                    {{ $cl->company }}
                                </option>
                            @endforeach
                        </select>
                        <select id="pmhSlaPmSelect" class="form-select pmh-sla-select" aria-label="Filter PM SLA" onchange="renderPmhSla()">
                            <option value="all" {{ ($sla['initial_pm_key'] ?? 'all') === 'all' ? 'selected' : '' }}>Semua PM</option>
                            @foreach($pms as $pmUser)
                                <option value="{{ $pmUser->id }}" {{ (string) ($sla['initial_pm_key'] ?? 'all') === (string) $pmUser->id ? 'selected' : '' }}>
                                    {{ $pmUser->pegawai?->nama_lengkap ?: $pmUser->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="pmh-sla-wrap">
                        <div class="pmh-donut-box" data-chart-wrap>
                            <div class="pmh-tip" data-chart-tooltip></div>
                            <svg id="svgPmhSla" viewBox="0 0 116 116" class="w-100 h-100" style="transform: rotate(-90deg);">
                                <circle cx="58" cy="58" r="{{ $donutR }}" fill="none" stroke="#F1F5F9" stroke-width="14" />
                                <g id="pmhSlaArcs">
                                    @foreach($donutArcs as $arc)
                                        <circle cx="58" cy="58" r="{{ $donutR }}" fill="none"
                                                stroke="{{ $arc['color'] }}" stroke-width="14" stroke-linecap="butt"
                                                stroke-dasharray="{{ $arc['dash'] }} {{ round($donutC, 2) }}"
                                                stroke-dashoffset="{{ $arc['offset'] }}"
                                                style="cursor: pointer;"
                                                data-tip="{{ $arc['label'] }}: {{ $arc['count'] }} CR ({{ $arc['pct'] }}%)" />
                                    @endforeach
                                </g>
                            </svg>
                            <div class="pmh-donut-center">
                                <span id="pmhSlaRate" class="fw-bold pmh-num" style="font-size: 1.25rem; line-height: 1.1; color: #0F172A;">{{ $slaTotal > 0 ? ($sla['on_time_rate_pct'] ?? 0) . '%' : '—' }}</span>
                                <span id="pmhSlaCenterSub" style="font-size: 0.62rem; font-weight: 700; color: #64748B; margin-top: 2px;">{{ $slaTotal > 0 ? 'Sesuai Target' : 'Belum Ada' }}</span>
                            </div>
                        </div>

                        <div class="pmh-sla-legend" id="pmhSlaLegend">
                            @foreach($slaSegments as $seg)
                                <div class="pmh-sla-row">
                                    <div class="d-flex align-items-center min-w-0" style="gap: 0.42rem;">
                                        <span class="pmh-sla-dot" style="background: {{ $seg['color'] }};"></span>
                                        <div class="min-w-0">
                                            <div class="fw-bold text-truncate" style="font-size: 0.74rem; color: #0F172A; line-height: 1.2;">{{ $seg['label'] }}</div>
                                            <div class="text-truncate" style="font-size: 0.63rem; color: #64748B; line-height: 1.2;">{{ $seg['desc'] }}</div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center flex-shrink-0" style="gap: 0.32rem;">
                                        <span class="pmh-num fw-semibold" style="font-size: 0.69rem; color: #64748B;">{{ $seg['pct'] }}%</span>
                                        <span class="badge rounded-pill pmh-num" style="background: {{ $seg['bg'] }}; color: {{ $seg['color'] }}; font-size: 0.67rem; font-weight: 800; padding: 0.22rem 0.46rem;">{{ $seg['count'] }} CR</span>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <div class="pmh-sla-foot" id="pmhSlaFoot">
                    <span>Aktif: <strong class="pmh-num" style="color: #0F172A;">{{ (int) ($sla['active_mandays'] ?? 0) }} MD</strong></span>
                    <span>Terlambat: <strong class="pmh-num" style="color: #BE123C;">{{ (int) ($sla['late_active'] ?? 0) }} aktif</strong> &bull; <strong class="pmh-num" style="color: #475569;">{{ (int) ($sla['late_done'] ?? 0) }} selesai</strong></span>
                </div>
            </div>
        </div>

        {{-- Panel 3: Prioritas Tagihan & Eskalasi (Semi Manajerial) --}}
        <div class="col-lg-4 col-12">
            <div class="pmh-card h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-3 gap-2">
                        <h3 class="pmh-card-title">Prioritas Tagihan &amp; Eskalasi</h3>
                        <span class="badge rounded-pill flex-shrink-0" style="background: #EFF6FF; color: #1D4ED8; font-size: 0.7rem; font-weight: 700; padding: 0.28rem 0.65rem;">
                            Total {{ $bill['total_billed_compact'] ?? 'Rp 0' }}
                        </span>
                    </div>

                    <div class="row g-2 mb-2">
                        <div class="col-6">
                            <div class="pmh-bill-box" style="background: #ECFDF5; border: 1px solid #A7F3D0;">
                                <div style="font-size: 0.68rem; font-weight: 700; color: #059669;">Sudah Lunas</div>
                                <div class="fw-bold pmh-num" style="font-size: 0.9rem; color: #047857; margin-top: 0.12rem;">Rp {{ number_format((float) ($bill['total_paid'] ?? 0), 0, ',', '.') }}</div>
                                <div style="font-size: 0.67rem; color: #059669; margin-top: 0.08rem;">{{ $bill['paid_termin'] ?? 0 }} termin ({{ $bill['paid_pct'] ?? 0 }}%)</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="pmh-bill-box" style="background: #F8FAFC; border: 1px solid #E2E8F0;">
                                <div style="font-size: 0.68rem; font-weight: 700; color: #64748B;">Belum Dibayar</div>
                                <div class="fw-bold pmh-num" style="font-size: 0.9rem; color: #0F172A; margin-top: 0.12rem;">Rp {{ number_format((float) ($bill['total_outstanding'] ?? 0), 0, ',', '.') }}</div>
                                <div style="font-size: 0.67rem; color: #64748B; margin-top: 0.08rem;">{{ $bill['unpaid_termin'] ?? 0 }} termin ({{ $bill['unpaid_pct'] ?? 0 }}%)</div>
                            </div>
                        </div>
                    </div>

                    <div class="pmh-bar-track mb-3" style="height: 8px; margin-top: 0.45rem;">
                        <div class="pmh-bar-fill" style="width: {{ $bill['paid_pct'] ?? 0 }}%; background: #059669;"></div>
                    </div>

                    <div class="pmh-inv-list">
                        @forelse($priorityInvs as $inv)
                            <a href="{{ $inv['action_url'] }}" class="pmh-inv-row">
                                <div class="min-w-0">
                                    <div class="d-flex align-items-center flex-wrap" style="gap: 0.3rem;">
                                        <span class="pmh-code-chip">{{ $inv['kode_cr'] }}</span>
                                        <span class="badge" style="background: #F1F5F9; color: #334155; font-size: 0.62rem; font-weight: 700;">{{ $inv['term_name'] }}</span>
                                        @if($inv['is_overdue'])
                                            <span class="badge" style="background: #FFE4E6; color: #BE123C; font-size: 0.61rem; font-weight: 700;">Telat {{ $inv['days_overdue'] }}h</span>
                                        @elseif($inv['has_gr'])
                                            <span class="badge" style="background: #DBEAFE; color: #1E40AF; font-size: 0.61rem; font-weight: 700;">GR Siap</span>
                                        @else
                                            <span class="badge" style="background: #FEF3C7; color: #B45309; font-size: 0.61rem; font-weight: 700;">Menunggu GR</span>
                                        @endif
                                        @if($inv['is_assisted'])
                                            <span class="badge" style="background: #ECFDF5; color: #047857; font-size: 0.61rem; font-weight: 700;">Dibantu</span>
                                        @endif
                                    </div>
                                    <div class="text-muted text-truncate" style="font-size: 0.68rem; margin-top: 0.18rem;">
                                        {{ $inv['company'] }} &bull; {{ $inv['due_label'] }}
                                    </div>
                                </div>
                                <div class="d-flex align-items-center flex-shrink-0" style="gap: 0.35rem;">
                                    <span class="fw-bold pmh-num" style="font-size: 0.74rem; color: {{ $inv['is_overdue'] ? '#BE123C' : '#0F172A' }}; white-space: nowrap;">
                                        Rp {{ number_format((float) $inv['nominal'], 0, ',', '.') }}
                                    </span>
                                    <i class="bi bi-chevron-right text-muted" style="font-size: 0.7rem;"></i>
                                </div>
                            </a>
                        @empty
                            <div class="text-center text-muted small py-2" style="background: #F8FAFC; border: 1px dashed #CBD5E1; border-radius: 10px;">
                                <i class="bi bi-check-circle text-success me-1"></i>Seluruh tagihan sudah lunas.
                            </div>
                        @endforelse
                    </div>
                </div>

                <a href="{{ route('pmh.outstanding-payment') }}" class="pmh-action-row" style="background: {{ ($bill['overdue_invoices'] ?? 0) > 0 ? '#FEF2F2' : '#F8FAFC' }}; border-color: {{ ($bill['overdue_invoices'] ?? 0) > 0 ? '#FECACA' : '#E2E8F0' }};">
                    <div>
                        <div class="fw-bold" style="font-size: 0.78rem; color: {{ ($bill['overdue_invoices'] ?? 0) > 0 ? '#991B1B' : '#0F172A' }};">
                            {{ ($bill['overdue_invoices'] ?? 0) > 0 ? ($bill['overdue_invoices'] . ' Termin Lewat Jatuh Tempo') : 'Kelola Bantuan Penagihan' }}
                        </div>
                        <div class="text-muted" style="font-size: 0.69rem;">Buka daftar Outstanding Payment</div>
                    </div>
                    <i class="bi bi-arrow-right" style="color: {{ ($bill['overdue_invoices'] ?? 0) > 0 ? '#991B1B' : '#64748B' }};"></i>
                </a>
            </div>
        </div>
    </div>

    {{-- ── 6. TABEL MONITORING PORTOFOLIO CR ── --}}
    <div class="pmh-card p-0 overflow-hidden" id="pmhTableCard">
        <div class="p-3 px-4 d-flex justify-content-between align-items-center flex-wrap gap-2" style="border-bottom: 1px solid #E2E8F0;">
            <div class="d-flex align-items-center gap-2">
                <h3 class="pmh-card-title">Monitoring Portofolio Change Request</h3>
                <span class="badge rounded-pill" id="pmhRowCountBadge" style="background: #EFF6FF; color: #1D4ED8; font-size: 0.72rem; font-weight: 700;">{{ $rows->count() }} CR</span>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <div class="position-relative">
                    <i class="bi bi-search text-muted" style="position: absolute; left: 10px; top: 50%; transform: translateY(-50%); font-size: 0.8rem;"></i>
                    <input type="text" id="pmhSearchInput" class="form-control form-control-sm" placeholder="Cari CR / klien / PM..." style="padding-left: 30px; width: 215px; border-radius: 8px;" oninput="pmhCurrentPage = 1; applyPmhFilters();">
                </div>
                <select id="pmhStageSelect" class="form-select form-select-sm" style="width: 165px; border-radius: 8px;" onchange="if(['develop','sit','uat','training','golive'].includes(this.value)){switchPmhLifecycleTab('dev');} document.getElementById('resetPmhStageBtn')?.classList.toggle('d-none', this.value === 'all'); pmhCurrentPage = 1; applyPmhFilters();">
                    <option value="all">Semua Tahapan</option>
                    <option value="approval_pmh">Review PMH</option>
                    <option value="quotation">Quotation</option>
                    <option value="delivery_group">Delivery Aktif</option>
                    <option value="develop">Develop</option>
                    <option value="sit">SIT</option>
                    <option value="uat">UAT</option>
                    <option value="training">Training</option>
                    <option value="done_group">Go-Live &amp; Selesai</option>
                    <option value="invoice">Invoice</option>
                    <option value="selesai">Selesai</option>
                </select>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table mb-0 pmh-table">
                <thead>
                    <tr>
                        <th>No. CR</th>
                        <th>Nama CR / Klien &amp; Aplikasi</th>
                        <th>PM Penanggung Jawab</th>
                        <th class="text-center">Tahapan</th>
                        <th>Target / Progres</th>
                        <th class="text-end">Nilai CR</th>
                        <th class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $r)
                        <tr class="pmh-data-row"
                            data-stage="{{ $r['lifecycle_stage'] }}"
                            data-search="{{ strtolower($r['kode_cr'] . ' ' . $r['judul'] . ' ' . $r['company'] . ' ' . $r['project_name'] . ' ' . $r['pm_label']) }}">
                            <td class="font-monospace fw-bold" style="color: #0F172A; font-size: 0.78rem; white-space: nowrap;">{{ $r['kode_cr'] }}</td>
                            <td>
                                <div class="fw-bold" style="color: #0F172A;">{{ $r['judul'] }}</div>
                                <div class="text-muted" style="font-size: 0.72rem;">{{ $r['company'] }} &bull; {{ $r['project_name'] }}</div>
                            </td>
                            <td style="font-size: 0.78rem; font-weight: 600; color: #334155;">{{ $r['pm_label'] }}</td>
                            <td class="text-center">
                                <span class="badge fw-bold" style="background: {{ $r['stage_bg'] }}; color: {{ $r['stage_color'] }}; font-size: 0.7rem; padding: 0.34rem 0.65rem; border-radius: 999px;">
                                    {{ $r['stage_label'] }}
                                </span>
                            </td>
                            <td>
                                <div class="fw-semibold" style="color: {{ $r['is_overdue'] ? '#DC2626' : '#0F172A' }}; font-size: 0.78rem;">{{ $r['progress_pct'] }}%</div>
                                <div class="text-muted" style="font-size: 0.7rem;">{{ $r['target_label'] }}</div>
                            </td>
                            <td class="text-end">
                                @if($r['harga_penawaran'] > 0)
                                    <div class="fw-bold" style="color: #0F172A; font-size: 0.8rem;">Rp {{ number_format((float) $r['harga_penawaran'], 0, ',', '.') }}</div>
                                    <div class="text-muted" style="font-size: 0.68rem;">{{ $r['invoice_paid'] }}/{{ $r['invoice_total'] }} termin lunas</div>
                                @else
                                    <span class="text-muted small">Menunggu Quotation</span>
                                @endif
                            </td>
                            <td class="text-center">
                                <a href="{{ $r['action_url'] }}"
                                   class="btn btn-sm fw-bold"
                                   style="border-radius: 8px; font-size: 0.74rem; padding: 0.32rem 0.72rem; {{ $r['is_pending_decision'] ? 'background: #1D4ED8; color: #FFFFFF; border: none;' : 'background: #F1F5F9; color: #0F172A; border: 1px solid #E2E8F0;' }}">
                                    {{ $r['cta_label'] }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted small">Belum ada Change Request pada portofolio PM Head.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 d-flex justify-content-between align-items-center flex-wrap gap-2" style="background: #F8FAFC; border-top: 1px solid #E2E8F0;">
            <span class="small text-muted fw-semibold" id="pmhPageInfo">Menampilkan 0 Change Request</span>
            <div class="d-flex align-items-center gap-1" id="pmhPagination"></div>
        </div>
    </div>
</div>

<script>
    const PMH_PERIODS = @json($periods);
    const PMH_SLA_RECORDS = @json($sla['records'] ?? []);
    const PMH_DONUT_C = {{ round($donutC, 4) }};
    let pmhCurrentPage = 1;
    const PMH_PER_PAGE = 5;

    function renderPmhSla() {
        const cKey = document.getElementById('pmhSlaClientSelect')?.value || 'all';
        const pKey = document.getElementById('pmhSlaPmSelect')?.value || 'all';

        let onTime = 0, onTrack = 0, lateDone = 0, lateActive = 0, activeMd = 0;
        PMH_SLA_RECORDS.forEach(rec => {
            if (cKey !== 'all' && String(rec.client_id) !== cKey) return;
            if (pKey !== 'all' && !(rec.pm_ids || []).map(String).includes(pKey)) return;
            if (rec.is_active) activeMd += Number(rec.mandays || 0);
            if (rec.bucket === 'on_time') onTime++;
            else if (rec.bucket === 'on_track') onTrack++;
            else if (rec.bucket === 'late_done') lateDone++;
            else if (rec.bucket === 'late_active') lateActive++;
        });

        const late = lateDone + lateActive;
        const total = onTime + onTrack + late;
        const rate = total > 0 ? Math.round(((onTime + onTrack) / total) * 100) : 0;
        const pctOnTime = total > 0 ? Math.round((onTime / total) * 100) : 0;
        const pctOnTrack = total > 0 ? Math.round((onTrack / total) * 100) : 0;
        const pctLate = total > 0 ? Math.max(0, 100 - pctOnTime - pctOnTrack) : 0;

        const badge = document.getElementById('pmhSlaCountBadge');
        if (badge) {
            badge.textContent = `${total} CR Berjadwal`;
            badge.style.background = late > 0 ? '#FFE4E6' : '#ECFDF5';
            badge.style.color = late > 0 ? '#BE123C' : '#047857';
        }
        const rateEl = document.getElementById('pmhSlaRate');
        if (rateEl) rateEl.textContent = total > 0 ? `${rate}%` : '—';
        const subEl = document.getElementById('pmhSlaCenterSub');
        if (subEl) subEl.textContent = total > 0 ? 'Sesuai Target' : 'Belum Ada';

        const segs = [
            { label: 'Tepat Waktu', desc: 'Selesai / Go-Live ≤ target', count: onTime, pct: pctOnTime, color: '#047857', bg: '#ECFDF5' },
            { label: 'Sesuai Jadwal', desc: 'Aktif, target belum lewat', count: onTrack, pct: pctOnTrack, color: '#1D4ED8', bg: '#EFF6FF' },
            { label: 'Terlambat', desc: 'Lewat target selesai', count: late, pct: pctLate, color: '#BE123C', bg: '#FFE4E6' },
        ];

        const arcsGroup = document.getElementById('pmhSlaArcs');
        if (arcsGroup) {
            let offset = 0, svgHtml = '';
            if (total > 0) {
                segs.forEach(s => {
                    if (s.count <= 0) return;
                    const len = (s.count / total) * PMH_DONUT_C;
                    const tip = `${s.label}: ${s.count} CR (${s.pct}%)`.replace(/"/g, '&quot;');
                    svgHtml += `<circle cx="58" cy="58" r="46" fill="none" stroke="${s.color}" stroke-width="14" stroke-linecap="butt" stroke-dasharray="${len.toFixed(2)} ${PMH_DONUT_C.toFixed(2)}" stroke-dashoffset="${(-offset).toFixed(2)}" style="cursor:pointer;" data-tip="${tip}" />`;
                    offset += len;
                });
            }
            arcsGroup.innerHTML = svgHtml;
        }

        const legendEl = document.getElementById('pmhSlaLegend');
        if (legendEl) {
            legendEl.innerHTML = segs.map(s => `
                <div class="pmh-sla-row">
                    <div class="d-flex align-items-center min-w-0" style="gap: 0.42rem;">
                        <span class="pmh-sla-dot" style="background: ${s.color};"></span>
                        <div class="min-w-0">
                            <div class="fw-bold text-truncate" style="font-size: 0.74rem; color: #0F172A; line-height: 1.2;">${s.label}</div>
                            <div class="text-truncate" style="font-size: 0.63rem; color: #64748B; line-height: 1.2;">${s.desc}</div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center flex-shrink-0" style="gap: 0.32rem;">
                        <span class="pmh-num fw-semibold" style="font-size: 0.69rem; color: #64748B;">${s.pct}%</span>
                        <span class="badge rounded-pill pmh-num" style="background: ${s.bg}; color: ${s.color}; font-size: 0.67rem; font-weight: 800; padding: 0.22rem 0.46rem;">${s.count} CR</span>
                    </div>
                </div>
            `).join('');
        }

        const footEl = document.getElementById('pmhSlaFoot');
        if (footEl) {
            footEl.innerHTML = `<span>Aktif: <strong class="pmh-num" style="color: #0F172A;">${activeMd} MD</strong></span><span>Terlambat: <strong class="pmh-num" style="color: #BE123C;">${lateActive} aktif</strong> &bull; <strong class="pmh-num" style="color: #475569;">${lateDone} selesai</strong></span>`;
        }
        bindPmhTooltips();
    }

    function buildPmhSvg(values, stroke, gradId) {
        const w = 460, h = 165, padL = 36, padR = 20, padT = 26, padB = 28;
        const plotW = w - padL - padR, plotH = h - padT - padB, baseY = padT + plotH;
        const n = values.length;
        if (!n) return { out: '', pts: [] };
        const rawMax = Math.max(...values, 0);
        let niceMax = 4;
        if (rawMax > 0 && rawMax <= 10) niceMax = Math.max(4, Math.ceil(rawMax / 2) * 2);
        else if (rawMax > 10) { const step = Math.pow(10, Math.floor(Math.log(rawMax) / Math.LN10)); niceMax = Math.ceil(rawMax / (step / 2)) * (step / 2); }
        const pts = values.map((v, i) => ({
            x: +(n > 1 ? padL + (i / (n - 1)) * plotW : padL + plotW / 2).toFixed(1),
            y: +(padT + plotH - (niceMax > 0 ? Math.min(1, Math.max(0, v / niceMax)) : 0) * plotH).toFixed(1),
            val: v
        }));
        let out = '';
        for (let t = 0; t <= 4; t++) {
            const yt = +(baseY - (t / 4) * plotH).toFixed(1);
            const vt = (niceMax / 4) * t;
            const lbl = vt >= 10 || vt === Math.floor(vt) ? String(Math.round(vt)) : vt.toFixed(1).replace('.', ',');
            out += `<line x1="${padL}" y1="${yt}" x2="${w - padR}" y2="${yt}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />`;
            out += `<text x="${padL - 8}" y="${yt + 3}" font-size="10" fill="#94A3B8" text-anchor="end" font-weight="600">${lbl}</text>`;
        }
        let line = '';
        pts.forEach((p, i) => {
            if (i === 0) line += `M ${p.x} ${p.y}`;
            else { const pv = pts[i - 1]; const cx = +((pv.x + p.x) / 2).toFixed(1); line += ` C ${cx} ${pv.y}, ${cx} ${p.y}, ${p.x} ${p.y}`; }
        });
        out += `<path d="${line} L ${pts[n - 1].x} ${baseY} L ${pts[0].x} ${baseY} Z" fill="url(#${gradId})" />`;
        out += `<path d="${line}" fill="none" stroke="${stroke}" stroke-width="2.6" stroke-linecap="round" />`;
        return { out, pts };
    }

    function switchPmhPeriod(periodKey) {
        const data = PMH_PERIODS[periodKey];
        if (!data) return;
        document.querySelectorAll('.pmh-period-btn').forEach(btn => btn.classList.toggle('is-active', btn.dataset.periodBtn === periodKey));
        const items = data.items || [];

        const volSub = document.getElementById('pmhVolSub');
        const volBadge = document.getElementById('pmhVolBadge');
        const valSub = document.getElementById('pmhValSub');
        const valBadge = document.getElementById('pmhValBadge');
        if (volSub) volSub.textContent = 'Jumlah CR • ' + (data.subtitle || '');
        if (volBadge) volBadge.textContent = 'Total: ' + (data.total_count || 0) + ' CR';
        if (valSub) valSub.textContent = 'Rp juta • ' + (data.subtitle || '');
        if (valBadge) valBadge.textContent = 'Total: ' + (data.total_value_compact || 'Rp 0');

        const volBody = document.querySelector('#svgPmhVol [data-chart-body]');
        if (volBody) {
            const b1 = buildPmhSvg(items.map(i => Number(i.count || 0)), '#1D4ED8', 'pmhBlueArea');
            let html = b1.out;
            b1.pts.forEach((p, idx) => {
                const it = items[idx] || {};
                const tip = `${it.full_label || ''}: ${it.count || 0} CR`.replace(/"/g, '&quot;');
                html += `<text x="${p.x}" y="${p.y - 9}" font-size="10.5" font-weight="800" fill="#1E293B" text-anchor="middle">${Math.round(p.val)}</text>`;
                html += `<circle cx="${p.x}" cy="${p.y}" r="4.5" fill="#FFFFFF" stroke="#1D4ED8" stroke-width="2.3" style="cursor:pointer;" data-tip="${tip}" />`;
                html += `<text x="${p.x}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">${it.label || ''}</text>`;
            });
            volBody.innerHTML = html;
        }

        const valBody = document.querySelector('#svgPmhVal [data-chart-body]');
        if (valBody) {
            const b2 = buildPmhSvg(items.map(i => Number(i.value_juta || 0)), '#0F766E', 'pmhTealArea');
            let html = b2.out;
            b2.pts.forEach((p, idx) => {
                const it = items[idx] || {};
                const lbl = p.val >= 10 || p.val === Math.floor(p.val) ? String(Math.round(p.val)) : p.val.toFixed(1).replace('.', ',');
                const rp = Number(it.value || 0).toLocaleString('id-ID');
                const tip = `${it.full_label || ''}: Rp ${rp}`.replace(/"/g, '&quot;');
                html += `<text x="${p.x}" y="${p.y - 9}" font-size="10.5" font-weight="800" fill="#1E293B" text-anchor="middle">${lbl}</text>`;
                html += `<circle cx="${p.x}" cy="${p.y}" r="4.5" fill="#FFFFFF" stroke="#0F766E" stroke-width="2.3" style="cursor:pointer;" data-tip="${tip}" />`;
                html += `<text x="${p.x}" y="156" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">${it.label || ''}</text>`;
            });
            valBody.innerHTML = html;
        }
        bindPmhTooltips();
    }

    function bindPmhTooltips() {
        document.querySelectorAll('[data-chart-wrap]').forEach(wrap => {
            const tip = wrap.querySelector('[data-chart-tooltip]');
            if (!tip) return;
            const isDonut = wrap.classList.contains('pmh-donut-box');
            wrap.querySelectorAll('[data-tip]').forEach(el => {
                if (isDonut) {
                    el.onmousemove = (e) => {
                        tip.textContent = el.getAttribute('data-tip') || '';
                        const wr = wrap.getBoundingClientRect();
                        const x = e.clientX - wr.left;
                        const y = e.clientY - wr.top;
                        tip.style.left = Math.max(-10, Math.min(wr.width - 110, x - 45)) + 'px';
                        tip.style.top = Math.max(-10, y - 34) + 'px';
                        tip.style.opacity = '1';
                    };
                    el.onmouseleave = () => { tip.style.opacity = '0'; };
                } else {
                    el.onmouseenter = () => {
                        tip.textContent = el.getAttribute('data-tip') || '';
                        const r = el.getBoundingClientRect(), wr = wrap.getBoundingClientRect();
                        tip.style.left = Math.max(8, Math.min(wr.width - 140, r.left - wr.left - 35)) + 'px';
                        tip.style.top = Math.max(0, r.top - wr.top - 32) + 'px';
                        tip.style.opacity = '1';
                    };
                    el.onmouseleave = () => { tip.style.opacity = '0'; };
                }
            });
        });
    }

    function switchPmhLifecycleTab(tabKey) {
        const isDev = tabKey === 'dev';
        document.getElementById('pmhLcPanelMain')?.classList.toggle('d-none', isDev);
        document.getElementById('pmhLcPanelDev')?.classList.toggle('d-none', !isDev);
        document.querySelectorAll('[data-pmh-lc-tab-btn]').forEach(btn => {
            const active = btn.dataset.pmhLcTabBtn === (isDev ? 'dev' : 'main');
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    function filterPmhTable(stage, scrollToTable) {
        const sel = document.getElementById('pmhStageSelect');
        if (sel) sel.value = stage;
        if (['develop', 'sit', 'uat', 'training', 'golive'].includes(stage)) {
            switchPmhLifecycleTab('dev');
        }
        const resetBtn = document.getElementById('resetPmhStageBtn');
        if (resetBtn) resetBtn.classList.toggle('d-none', stage === 'all');
        pmhCurrentPage = 1;
        applyPmhFilters();
        if (scrollToTable) {
            document.getElementById('pmhTableCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function applyPmhFilters() {
        const q = (document.getElementById('pmhSearchInput')?.value || '').trim().toLowerCase();
        const st = document.getElementById('pmhStageSelect')?.value || 'all';
        const rows = Array.from(document.querySelectorAll('.pmh-data-row'));

        const matched = rows.filter(row => {
            const rStage = row.dataset.stage || '';
            const rSearch = row.dataset.search || '';
            let stageOk = true;
            if (st === 'delivery_group') stageOk = ['develop', 'sit', 'uat', 'training'].includes(rStage);
            else if (st === 'done_group') stageOk = ['golive', 'invoice', 'selesai'].includes(rStage);
            else if (st !== 'all') stageOk = rStage === st;
            const searchOk = q === '' || rSearch.includes(q);
            return stageOk && searchOk;
        });

        const total = matched.length;
        const totalPages = Math.max(1, Math.ceil(total / PMH_PER_PAGE));
        if (pmhCurrentPage > totalPages) pmhCurrentPage = totalPages;
        const start = (pmhCurrentPage - 1) * PMH_PER_PAGE;
        const end = start + PMH_PER_PAGE;

        rows.forEach(r => r.style.display = 'none');
        matched.slice(start, end).forEach(r => r.style.display = '');

        const badge = document.getElementById('pmhRowCountBadge');
        if (badge) badge.textContent = total + ' CR';
        const info = document.getElementById('pmhPageInfo');
        if (info) info.textContent = total === 0 ? 'Tidak ada Change Request yang cocok' : `Menampilkan ${start + 1}–${Math.min(end, total)} dari ${total} Change Request`;

        const pag = document.getElementById('pmhPagination');
        if (pag) {
            pag.innerHTML = '';
            if (total > 0) {
                const addPmhBtn = (label, targetPage, disabled, active, aria) => {
                    const btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'pmh-pag-btn' + (active ? ' is-active' : '');
                    btn.innerHTML = label;
                    btn.disabled = disabled;
                    if (aria) btn.setAttribute('aria-label', aria);
                    btn.onclick = () => {
                        if (disabled || targetPage === pmhCurrentPage) return;
                        pmhCurrentPage = targetPage;
                        applyPmhFilters();
                    };
                    pag.appendChild(btn);
                };

                addPmhBtn('<i class="bi bi-chevron-left"></i>', pmhCurrentPage - 1, pmhCurrentPage <= 1, false, 'Halaman sebelumnya');
                const pages = [];
                for (let p = 1; p <= totalPages; p++) {
                    if (p === 1 || p === totalPages || (p >= pmhCurrentPage - 1 && p <= pmhCurrentPage + 1)) pages.push(p);
                    else if (pages[pages.length - 1] !== '...') pages.push('...');
                }
                pages.forEach(item => {
                    if (item === '...') {
                        const dots = document.createElement('span');
                        dots.className = 'px-1 text-muted small';
                        dots.textContent = '…';
                        pag.appendChild(dots);
                    } else {
                        addPmhBtn(String(item), item, false, item === pmhCurrentPage, 'Halaman ' + item);
                    }
                });
                addPmhBtn('<i class="bi bi-chevron-right"></i>', pmhCurrentPage + 1, pmhCurrentPage >= totalPages, false, 'Halaman berikutnya');
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        bindPmhTooltips();
        applyPmhFilters();
    });
</script>
@endsection
