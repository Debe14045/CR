@extends('layouts.app')

@section('title', 'Dashboard Operasional PM • Monitoring CR')

@section('content')
@php
    $kpi = $kpiSummary ?? [];
    $stages = $stageCounts ?? [];
    $periods = $trendPeriods ?? [];
    $defaultPeriod = $periods['monthly'] ?? ['subtitle' => '6 Bulan Terakhir', 'total_count' => 0, 'items' => []];
    $clientsList = $clients ?? collect();
    $projectsList = $projects ?? collect();
    $verifyList = $verifyQueue ?? [];
    $deadlineList = $deadlineQueue ?? [];
    $activityList = $recentActivities ?? [];
    $punct = $punctualitySummary ?? [
        'total_scheduled' => 0,
        'on_time' => 0,
        'on_track' => 0,
        'late' => 0,
        'late_done' => 0,
        'late_active' => 0,
        'no_target' => 0,
        'on_time_rate_pct' => 0,
        'segments' => [],
    ];
    $punctSegments = $punct['segments'] ?? [];
    $punctTotal = (int) ($punct['total_scheduled'] ?? 0);
    $donutR = 54;
    $donutC = 2 * M_PI * $donutR;
    $donutOffset = 0.0;
    $donutArcs = [];
    if ($punctTotal > 0) {
        foreach ($punctSegments as $seg) {
            $cnt = (int) ($seg['count'] ?? 0);
            if ($cnt <= 0) {
                continue;
            }
            $arcLen = ($cnt / $punctTotal) * $donutC;
            $donutArcs[] = [
                'label' => $seg['label'],
                'count' => $cnt,
                'pct' => (int) ($seg['pct'] ?? 0),
                'color' => $seg['color'],
                'dasharray' => round($arcLen, 2) . ' ' . round($donutC, 2),
                'dashoffset' => round(-$donutOffset, 2),
            ];
            $donutOffset += $arcLen;
        }
    }
    $punctRecords = $punct['records'] ?? [];
    $punctProjectsMeta = $punct['projects_meta'] ?? [];
    $initialPunctClientKey = (string) ($punct['initial_client_key'] ?? 'all');
    $initialPunctProjectKey = (string) ($punct['initial_project_key'] ?? 'all');
    $initialPunctProjects = array_values(array_filter(
        $punctProjectsMeta,
        fn ($p) => $initialPunctClientKey === 'all' || (string) ($p['client_id'] ?? '') === $initialPunctClientKey
    ));
    $rows = $monitoringRows ?? collect();

    $hasServerFilter = !empty($selectedClientId) || !empty($selectedProjectId) || (($selectedYear ?? 'all') !== 'all');

    $buildSmoothSvg = function (array $values, int $width = 500, int $height = 172) {
        $count = count($values);
        if ($count === 0) {
            return ['line' => '', 'area' => '', 'points' => [], 'baseY' => 146, 'padLeft' => 22, 'rightX' => 490, 'yTicks' => []];
        }
        $padLeft = 22;
        $padRight = 10;
        $padTop = 22;
        $padBottom = 24;
        $plotW = $width - $padLeft - $padRight;
        $plotH = $height - $padTop - $padBottom;
        $rawMax = max($values);
        if ($rawMax > 10) {
            $step = pow(10, floor(log10($rawMax)));
            $niceMax = ceil($rawMax / ($step / 2)) * ($step / 2);
        } else {
            $niceMax = $rawMax > 0 ? (float) max(4, (int) ceil($rawMax / 2) * 2) : 4.0;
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
            $yTicks[] = ['y' => round($baseY - ($t / 4) * $plotH, 1), 'label' => (string) round($valTick)];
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

    $trendItems = $defaultPeriod['items'] ?? [];
    $trendChart = $buildSmoothSvg(array_map(fn ($m) => (float) ($m['count'] ?? 0), $trendItems));

    $pmDevSteps = [
        ['key' => 'develop', 'label' => 'Develop', 'count' => (int) ($stages['develop'] ?? 0), 'icon' => 'bi-code-slash', 'bg' => '#F5F3FF', 'border' => '#DDD6FE', 'accent' => '#6D28D9'],
        ['key' => 'sit', 'label' => 'SIT', 'count' => (int) ($stages['sit'] ?? 0), 'icon' => 'bi-display', 'bg' => '#FDF2F8', 'border' => '#FBCFE8', 'accent' => '#BE185D'],
        ['key' => 'uat', 'label' => 'UAT', 'count' => (int) ($stages['uat'] ?? 0), 'icon' => 'bi-people', 'bg' => '#FFF7ED', 'border' => '#FED7AA', 'accent' => '#C2410C'],
        ['key' => 'training', 'label' => 'Training', 'count' => (int) ($stages['training'] ?? 0), 'icon' => 'bi-mortarboard', 'bg' => '#F0FDFA', 'border' => '#99F6E4', 'accent' => '#0F766E'],
        ['key' => 'golive', 'label' => 'Go-Live', 'count' => (int) ($stages['golive'] ?? 0), 'icon' => 'bi-rocket-takeoff', 'bg' => '#ECFDF5', 'border' => '#A7F3D0', 'accent' => '#047857'],
    ];
    $pmDevTotal = array_sum(array_column($pmDevSteps, 'count'));

    $pipelineCards = [
        ['key' => 'verifikasi_pm', 'label' => 'Verifikasi PM', 'count' => (int) ($stages['verifikasi_pm'] ?? 0), 'hint' => null, 'icon' => 'bi-clipboard-check', 'bg' => '#FFFBEB', 'border' => '#FDE68A', 'accent' => '#B45309'],
        ['key' => 'approval_pmh', 'label' => 'Review PMH', 'count' => (int) ($stages['approval_pmh'] ?? 0), 'hint' => null, 'icon' => 'bi-person-check', 'bg' => '#EEF2FF', 'border' => '#C7D2FE', 'accent' => '#4338CA'],
        ['key' => 'quotation', 'label' => 'Quotation', 'count' => (int) ($stages['quotation'] ?? 0), 'hint' => null, 'icon' => 'bi-file-earmark-text', 'bg' => '#FEFCE8', 'border' => '#FEF08A', 'accent' => '#A16207'],
        ['key' => 'tech_group', 'label' => 'Development', 'count' => $pmDevTotal, 'hint' => '5 Sub-tahap', 'icon' => 'bi-code-slash', 'bg' => '#F5F3FF', 'border' => '#C4B5FD', 'accent' => '#6D28D9'],
        ['key' => 'selesai', 'label' => 'Selesai', 'count' => (int) ($stages['selesai'] ?? 0), 'hint' => null, 'icon' => 'bi-check-circle', 'bg' => '#DCFCE7', 'border' => '#86EFAC', 'accent' => '#15803D'],
    ];
@endphp

<style>
    .pm-canvas {
        width: 100%;
        padding-bottom: 2.25rem;
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        color: #0F172A;
    }

    .pm-num { font-variant-numeric: tabular-nums; }

    /* ── Header & Filter Bar ── */
    .pm-header-bar {
        display: flex;
        justify-content: space-between;
        align-items: flex-end;
        gap: 1rem 1.25rem;
        flex-wrap: wrap;
        margin-bottom: 1.25rem;
    }
    .pm-title-wrap { min-width: 0; flex: 1 1 260px; }
    .pm-title-row { display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap; }
    .pm-page-title {
        font-size: 1.5rem;
        font-weight: 800;
        letter-spacing: -0.025em;
        color: #0F172A;
        margin: 0;
        line-height: 1.2;
    }
    .pm-page-subtitle {
        font-size: 0.82rem;
        color: #64748B;
        margin: 0.28rem 0 0;
        line-height: 1.4;
    }
    .pm-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.38rem;
        font-size: 0.7rem;
        font-weight: 700;
        padding: 0.24rem 0.62rem;
        border-radius: 999px;
        background: #EFF6FF;
        color: #1E40AF;
        border: 1px solid #BFDBFE;
        white-space: nowrap;
    }
    .pm-live-dot {
        width: 6px;
        height: 6px;
        border-radius: 50%;
        background: #2563EB;
    }

    .pm-header-actions {
        display: flex;
        align-items: center;
        gap: 0.5rem;
        flex-wrap: nowrap;
        flex-shrink: 0;
    }
    .pm-select-inline {
        height: 38px;
        width: auto;
        min-width: 132px;
        max-width: 185px;
        flex: 0 1 auto;
        border-radius: 10px;
        border: 1.5px solid #E2E8F0;
        background-color: #FFFFFF;
        font-size: 0.8rem;
        font-weight: 600;
        color: #1E293B;
        padding: 0 2rem 0 0.8rem;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .pm-select-inline:hover { border-color: #CBD5E1; }
    .pm-select-inline:focus { border-color: #2563EB; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12); outline: none; }

    .pm-btn-reset {
        height: 38px;
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0 0.85rem;
        border-radius: 10px;
        background: #FFFFFF;
        border: 1.5px solid #E2E8F0;
        color: #475569;
        font-size: 0.78rem;
        font-weight: 700;
        text-decoration: none;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .pm-btn-reset:hover { background: #F8FAFC; border-color: #CBD5E1; color: #0F172A; }

    .pm-btn-primary {
        height: 38px;
        display: inline-flex;
        align-items: center;
        gap: 0.42rem;
        padding: 0 1.1rem;
        border-radius: 10px;
        background: #1E40AF;
        color: #FFFFFF;
        font-size: 0.81rem;
        font-weight: 700;
        text-decoration: none;
        border: none;
        box-shadow: 0 2px 8px rgba(30, 64, 175, 0.22);
        white-space: nowrap;
        transition: background 0.15s ease, transform 0.15s ease, box-shadow 0.15s ease;
    }
    .pm-btn-primary:hover {
        background: #1E3A8A;
        color: #FFFFFF;
        transform: translateY(-1px);
        box-shadow: 0 5px 14px rgba(30, 64, 175, 0.28);
    }

    /* ── 5 Solid Flat KPI Cards ── */
    .pm-kpi-row {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.9rem;
        margin-bottom: 1.25rem;
    }
    .pm-kpi {
        position: relative;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 1.15rem 1.2rem;
        border-radius: 14px;
        border: 2px solid transparent;
        width: 100%;
        text-align: left;
        color: #FFFFFF;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.08);
        transition: transform 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
        cursor: pointer;
    }
    .pm-kpi:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(15, 23, 42, 0.14);
    }
    .pm-kpi:focus-visible { outline: 3px solid #93C5FD; outline-offset: 2px; }
    .pm-kpi.is-active {
        box-shadow: 0 0 0 3px #FFFFFF, 0 0 0 5.5px #0F172A, 0 10px 22px rgba(15, 23, 42, 0.16);
    }
    .pm-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
        width: 100%;
    }
    .pm-kpi-label {
        font-size: 0.76rem;
        font-weight: 700;
        color: rgba(255, 255, 255, 0.92);
        line-height: 1.25;
        letter-spacing: 0.01em;
    }
    .pm-kpi-ico {
        width: 34px;
        height: 34px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1rem;
        flex-shrink: 0;
        background: rgba(255, 255, 255, 0.18);
        color: #FFFFFF;
    }
    .pm-kpi-val {
        font-size: 1.9rem;
        font-weight: 800;
        color: #FFFFFF;
        line-height: 1.05;
        letter-spacing: -0.03em;
    }
    .pm-kpi-sub {
        font-size: 0.71rem;
        font-weight: 600;
        color: rgba(255, 255, 255, 0.85);
        margin-top: 0.25rem;
        display: flex;
        align-items: center;
        gap: 0.3rem;
    }
    .pm-kpi-blue { background: #1E40AF; }
    .pm-kpi-amber { background: #D97706; }
    .pm-kpi-red { background: #BE123C; }
    .pm-kpi-indigo { background: #4338CA; }
    .pm-kpi-emerald { background: #047857; }

    /* ── Surfaces / Cards ── */
    .pm-card {
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        padding: 1.15rem 1.25rem;
        box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
    }
    .pm-card-head {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.75rem;
        margin-bottom: 0.95rem;
    }
    .pm-card-title {
        font-size: 0.95rem;
        font-weight: 800;
        color: #0F172A;
        margin: 0;
        letter-spacing: -0.01em;
    }
    .pm-card-sub {
        display: block;
        font-size: 0.73rem;
        color: #64748B;
        font-weight: 500;
        margin-top: 0.15rem;
    }
    .pm-card-footer-link {
        margin-top: 0.85rem;
        padding-top: 0.7rem;
        border-top: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 0.75rem;
        font-weight: 700;
        color: #1E40AF;
        background: transparent;
        border-left: none;
        border-right: none;
        border-bottom: none;
        width: 100%;
        padding-left: 0;
        padding-right: 0;
        cursor: pointer;
        text-decoration: none;
        transition: color 0.14s ease;
    }
    .pm-card-footer-link:hover { color: #1E3A8A; }

    /* ── Operational Flow Stepper (1 Row Toggle: Alur Utama / Tahap Development, Read-Only) ── */
    .pm-lc-grid {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.75rem;
        padding: 2px;
    }
    .pm-lc-item {
        position: relative;
        border-radius: 12px;
        padding: 0.82rem 0.5rem;
        text-align: center;
        cursor: default;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        min-height: 92px;
        min-width: 0;
    }
    .pm-lc-tab-count {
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
    .pm-period-btn.is-active .pm-lc-tab-count {
        background: rgba(255, 255, 255, 0.24);
        color: #FFFFFF;
    }
    .pm-lc-count {
        font-size: 1.3rem;
        font-weight: 800;
        line-height: 1.15;
        color: #0F172A;
        margin-top: 0.25rem;
    }
    .pm-lc-label {
        font-size: 0.69rem;
        font-weight: 700;
        color: #334155;
        margin-top: 0.2rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pm-lc-chevron {
        position: absolute;
        right: -0.52rem;
        top: 50%;
        transform: translateY(-50%);
        color: #CBD5E1;
        font-size: 0.68rem;
        z-index: 2;
        pointer-events: none;
    }

    /* ── 3 Action Panels ── */
    .pm-action-list {
        display: flex;
        flex-direction: column;
        gap: 0.6rem;
        flex: 1 1 auto;
    }
    .pm-action-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        padding: 0.72rem 0.85rem;
        border: 1px solid #E2E8F0;
        border-radius: 11px;
        background: #FFFFFF;
        text-decoration: none;
        color: inherit;
        transition: border-color 0.15s ease, background 0.15s ease, transform 0.15s ease;
    }
    .pm-action-row:hover {
        border-color: #93C5FD;
        background: #F8FAFC;
        color: inherit;
        transform: translateX(2px);
    }
    .pm-action-meta {
        display: flex;
        align-items: center;
        gap: 0.4rem;
        flex-wrap: wrap;
        margin-bottom: 0.22rem;
    }
    .pm-code-chip {
        font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        font-size: 0.69rem;
        font-weight: 700;
        color: #1E40AF;
        background: #EFF6FF;
        padding: 0.14rem 0.42rem;
        border-radius: 5px;
    }
    .pm-code-chip-neutral {
        color: #334155;
        background: #F1F5F9;
    }
    .pm-badge-sm {
        font-size: 0.65rem;
        font-weight: 700;
        padding: 0.15rem 0.48rem;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        gap: 0.22rem;
    }
    .pm-action-title {
        font-size: 0.81rem;
        font-weight: 700;
        color: #0F172A;
        line-height: 1.3;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pm-action-sub {
        font-size: 0.71rem;
        color: #64748B;
        margin-top: 0.16rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .pm-arrow-btn {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: #F8FAFC;
        border: 1px solid #E2E8F0;
        color: #475569;
        font-size: 0.78rem;
        flex-shrink: 0;
        transition: all 0.15s ease;
    }
    .pm-action-row:hover .pm-arrow-btn {
        background: #1E40AF;
        border-color: #1E40AF;
        color: #FFFFFF;
    }

    .pm-workload-item {
        display: block;
        padding: 0.65rem 0.78rem;
        border-radius: 11px;
        border: 1px solid #E2E8F0;
        background: #FFFFFF;
        text-decoration: none;
        color: inherit;
        transition: border-color 0.15s ease, background 0.15s ease;
    }
    .pm-workload-item:hover {
        border-color: #93C5FD;
        background: #F8FAFC;
        color: inherit;
    }
    .pm-workload-item.is-filtered {
        border-color: #1E40AF;
        background: #EFF6FF;
    }
    .pm-bar-track {
        height: 8px;
        background: #F1F5F9;
        border-radius: 999px;
        overflow: hidden;
        margin-top: 0.42rem;
    }
    .pm-bar-fill {
        height: 100%;
        border-radius: 999px;
        transition: width 0.25s ease;
    }

    .pm-empty-panel {
        flex: 1 1 auto;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        text-align: center;
        padding: 1.75rem 1rem;
        background: #F8FAFC;
        border: 1px dashed #CBD5E1;
        border-radius: 12px;
        color: #64748B;
        font-size: 0.8rem;
    }
    .pm-empty-ico {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
        margin-bottom: 0.55rem;
    }

    /* ── Analytics Section ── */
    .pm-section-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin: 0.35rem 0 0.7rem;
    }
    .pm-section-label {
        font-size: 0.74rem;
        font-weight: 800;
        color: #64748B;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }
    .pm-period-switch {
        display: inline-flex;
        background: #FFFFFF;
        border: 1px solid #E2E8F0;
        border-radius: 10px;
        padding: 3px;
        gap: 2px;
        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03);
    }
    .pm-period-btn {
        border: none;
        background: transparent;
        color: #64748B;
        font-size: 0.73rem;
        font-weight: 700;
        padding: 0.3rem 0.78rem;
        border-radius: 7px;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .pm-period-btn:hover { color: #0F172A; background: #F8FAFC; }
    .pm-period-btn.is-active {
        background: #1E40AF;
        color: #FFFFFF;
        box-shadow: 0 1px 4px rgba(30, 64, 175, 0.28);
    }
    .pm-chart-svg {
        width: 100%;
        height: auto;
        max-height: 215px;
        display: block;
        overflow: visible;
    }
    /* ── Activity Timeline Feed ── */
    /* ── Card Mini Pagination (Strict 3 items per page) ── */
    .pm-mini-pag {
        margin-top: 0.75rem;
        padding-top: 0.62rem;
        border-top: 1px solid #F1F5F9;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.5rem;
    }
    .pm-mini-pag-info {
        font-size: 0.71rem;
        font-weight: 600;
        color: #64748B;
    }
    .pm-mini-pag-btns {
        display: inline-flex;
        align-items: center;
        gap: 0.28rem;
    }
    .pm-mini-pag-btn {
        min-width: 26px;
        height: 26px;
        padding: 0 0.42rem;
        border-radius: 7px;
        border: 1px solid #E2E8F0;
        background: #FFFFFF;
        color: #334155;
        font-size: 0.71rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.14s ease;
    }
    .pm-mini-pag-btn:hover:not(:disabled):not(.is-active) {
        background: #F1F5F9;
        border-color: #CBD5E1;
    }
    .pm-mini-pag-btn.is-active {
        background: #1E40AF;
        border-color: #1E40AF;
        color: #FFFFFF;
    }
    .pm-mini-pag-btn:disabled {
        opacity: 0.4;
        cursor: not-allowed;
    }

    .pm-timeline {
        display: flex;
        flex-direction: column;
        gap: 0.55rem;
        flex: 1 1 auto;
    }
    .pm-timeline-item {
        position: relative;
        display: flex;
        align-items: flex-start;
        gap: 0.7rem;
        padding: 0.58rem 0.72rem;
        border: 1px solid #E2E8F0;
        border-radius: 11px;
        background: #FFFFFF;
        text-decoration: none;
        color: inherit;
        transition: border-color 0.15s ease, background 0.15s ease, transform 0.15s ease;
    }
    .pm-timeline-item:hover {
        border-color: #93C5FD;
        background: #F8FAFC;
        color: inherit;
        transform: translateX(2px);
    }
    .pm-timeline-dot {
        width: 10px;
        height: 10px;
        border-radius: 50%;
        flex-shrink: 0;
        margin-top: 0.34rem;
        box-shadow: 0 0 0 3px #F1F5F9;
    }
    .pm-timeline-trans {
        display: inline-flex;
        align-items: center;
        gap: 0.22rem;
        font-size: 0.66rem;
        font-weight: 700;
        color: #1E40AF;
        background: #EFF6FF;
        padding: 0.12rem 0.44rem;
        border-radius: 999px;
    }

    .pm-punct-wrap {
        display: flex;
        align-items: center;
        gap: 1.15rem;
        flex: 1 1 auto;
        justify-content: center;
    }
    .pm-donut-box {
        position: relative;
        width: 138px;
        height: 138px;
        flex-shrink: 0;
    }
    .pm-donut-center {
        position: absolute;
        inset: 0;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
        pointer-events: none;
        text-align: center;
    }
    .pm-donut-pct {
        font-size: 1.45rem;
        font-weight: 800;
        line-height: 1.05;
        color: #0F172A;
        letter-spacing: -0.025em;
    }
    .pm-donut-lbl {
        font-size: 0.65rem;
        font-weight: 700;
        color: #64748B;
        margin-top: 0.14rem;
    }
    .pm-punct-filters {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.5rem;
        margin-bottom: 0.7rem;
    }
    .pm-punct-select {
        height: 32px;
        width: 100%;
        border-radius: 8px;
        border: 1.5px solid #E2E8F0;
        background-color: #F8FAFC;
        font-size: 0.75rem;
        font-weight: 600;
        color: #1E293B;
        padding: 0 1.9rem 0 0.65rem;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .pm-punct-select:focus { border-color: #1E40AF; background-color: #FFFFFF; box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1); }
    @media (max-width: 480px) {
        .pm-punct-filters { grid-template-columns: 1fr; }
    }
    .pm-punct-legend {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        flex: 1 1 auto;
        min-width: 0;
    }
    .pm-punct-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.55rem;
        padding: 0.42rem 0.62rem;
        border-radius: 9px;
        background: #F8FAFC;
        border: 1px solid #F1F5F9;
    }
    .pm-punct-dot {
        width: 9px;
        height: 9px;
        border-radius: 3px;
        flex-shrink: 0;
    }
    @media (max-width: 576px) {
        .pm-punct-wrap { flex-direction: column; }
    }
    .pm-tip {
        position: absolute;
        pointer-events: none;
        z-index: 20;
        padding: 0.36rem 0.65rem;
        border-radius: 8px;
        background: #0F172A;
        color: #FFFFFF;
        font-size: 0.72rem;
        font-weight: 700;
        white-space: nowrap;
        opacity: 0;
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.2);
        transition: opacity 0.12s ease;
    }

    /* ── Work Table ── */
    .pm-table-toolbar {
        padding: 1rem 1.25rem;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.75rem;
        border-bottom: 1px solid #E2E8F0;
    }
    .pm-search-wrap {
        position: relative;
        display: flex;
        align-items: center;
    }
    .pm-search-ico {
        position: absolute;
        left: 10px;
        color: #94A3B8;
        font-size: 0.8rem;
        pointer-events: none;
    }
    .pm-search-input {
        padding-left: 30px;
        padding-right: 26px;
        width: 220px;
        height: 35px;
        border-radius: 9px;
        border: 1.5px solid #E2E8F0;
        font-size: 0.79rem;
    }
    .pm-search-input:focus { border-color: #1E40AF; box-shadow: 0 0 0 3px rgba(30, 64, 175, 0.1); }
    .pm-search-clear {
        position: absolute;
        right: 6px;
        border: none;
        background: transparent;
        color: #94A3B8;
        font-size: 0.85rem;
        padding: 0 4px;
        cursor: pointer;
        display: none;
    }
    .pm-search-clear:hover { color: #0F172A; }
    .pm-filter-select {
        height: 35px;
        border-radius: 9px;
        border: 1.5px solid #E2E8F0;
        font-size: 0.79rem;
        font-weight: 600;
        color: #334155;
    }
    .pm-table {
        min-width: 820px;
    }
    .pm-table thead th {
        font-size: 0.68rem;
        font-weight: 800;
        color: #64748B;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        background: #F8FAFC;
        border-bottom: 1px solid #E2E8F0;
        padding: 0.78rem 0.95rem;
        white-space: nowrap;
    }
    .pm-table tbody td {
        padding: 0.82rem 0.95rem;
        border-bottom: 1px solid #F1F5F9;
        font-size: 0.81rem;
        vertical-align: middle;
    }
    .pm-table tbody tr:last-child td { border-bottom: none; }
    .pm-table tbody tr:hover { background: #F8FAFC; }

    .pm-mini-prog {
        width: 84px;
        height: 6px;
        border-radius: 999px;
        background: #E2E8F0;
        overflow: hidden;
    }
    .pm-mini-prog-fill {
        height: 100%;
        border-radius: 999px;
    }
    .pm-row-cta {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        border-radius: 8px;
        font-size: 0.73rem;
        font-weight: 700;
        padding: 0.36rem 0.78rem;
        text-decoration: none;
        white-space: nowrap;
        transition: all 0.15s ease;
    }
    .pm-row-cta-primary {
        background: #1E40AF;
        color: #FFFFFF;
        border: 1px solid #1E40AF;
    }
    .pm-row-cta-primary:hover { background: #1E3A8A; color: #FFFFFF; }
    .pm-row-cta-soft {
        background: #FFFFFF;
        color: #1E293B;
        border: 1px solid #CBD5E1;
    }
    .pm-row-cta-soft:hover { background: #F1F5F9; color: #0F172A; border-color: #94A3B8; }

    .pm-pag-btn {
        min-width: 32px;
        height: 32px;
        padding: 0 0.5rem;
        border-radius: 8px;
        font-size: 0.76rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #E2E8F0;
        background: #FFFFFF;
        color: #334155;
        cursor: pointer;
        transition: all 0.14s ease;
    }
    .pm-pag-btn:hover:not(:disabled):not(.is-active) { background: #F1F5F9; border-color: #CBD5E1; }
    .pm-pag-btn.is-active { background: #1E40AF; border-color: #1E40AF; color: #FFFFFF; }
    .pm-pag-btn:disabled { opacity: 0.45; cursor: not-allowed; }

    @media (max-width: 1200px) {
        .pm-kpi-row { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 991px) {
        .pm-lc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .pm-lc-chevron { display: none; }
    }
    @media (max-width: 768px) {
        .pm-header-actions { flex-wrap: wrap; width: 100%; }
        .pm-select-inline { flex: 1 1 140px; max-width: none; }
        .pm-kpi-row { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .pm-search-input { width: 100%; }
    }
    @media (max-width: 575px) {
        .pm-lc-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
</style>

<div class="pm-canvas">

    {{-- ── 1. HEADER & FILTER OPERASIONAL ── --}}
    <div class="pm-header-bar">
        <div class="pm-title-wrap">
            <div class="pm-title-row">
                <h1 class="pm-page-title">Dashboard Operasional PM</h1>
                <span class="pm-live-pill pm-num">
                    <span class="pm-live-dot"></span>
                    <span>{{ $kpi['total_aktif'] ?? 0 }} CR Aktif</span>
                    @if(($kpi['overdue_count'] ?? 0) > 0)
                        <span>&bull;</span>
                        <span style="color: #BE123C;">{{ $kpi['overdue_count'] }} Overdue</span>
                    @endif
                </span>
            </div>
            <p class="pm-page-subtitle">
                Pantau antrean verifikasi, revisi, target deadline, beban mandays aplikasi, dan eksekusi harian Change Request.
            </p>
        </div>

        <form method="GET" action="{{ route('pm.dashboard') }}" class="pm-header-actions">
            <select name="client_id" class="form-select pm-select-inline" onchange="this.form.submit()" aria-label="Filter Klien">
                <option value="">Semua Klien</option>
                @foreach($clientsList as $cl)
                    <option value="{{ $cl->id }}" {{ (int) ($selectedClientId ?? 0) === (int) $cl->id ? 'selected' : '' }}>
                        {{ $cl->company }}
                    </option>
                @endforeach
            </select>

            <select name="project_id" class="form-select pm-select-inline" onchange="this.form.submit()" aria-label="Filter Aplikasi">
                <option value="">Semua Aplikasi</option>
                @foreach($projectsList as $pr)
                    <option value="{{ $pr->id }}" {{ (int) ($selectedProjectId ?? 0) === (int) $pr->id ? 'selected' : '' }}>
                        {{ $pr->nama_proyek }}
                    </option>
                @endforeach
            </select>

            <select name="year" class="form-select pm-select-inline" style="min-width: 126px;" onchange="this.form.submit()" aria-label="Filter Tahun">
                <option value="all" {{ ($selectedYear ?? 'all') === 'all' ? 'selected' : '' }}>Semua Tahun</option>
                @foreach($availableYears ?? [] as $yr)
                    <option value="{{ $yr }}" {{ (string) ($selectedYear ?? '') === (string) $yr ? 'selected' : '' }}>
                        Tahun {{ $yr }}
                    </option>
                @endforeach
            </select>

            @if($hasServerFilter)
                <a href="{{ route('pm.dashboard') }}" class="pm-btn-reset" title="Hapus semua filter">
                    <i class="bi bi-arrow-counterclockwise"></i>
                    <span>Reset</span>
                </a>
            @endif

            <a href="{{ route('change-requests.create') }}" class="pm-btn-primary">
                <i class="bi bi-plus-lg"></i>
                <span>Ajukan CR</span>
            </a>
        </form>
    </div>

    {{-- ── 2. 5 KARTU KPI OPERASIONAL (SOLID FLAT) ── --}}
    <div class="pm-kpi-row">
        <button type="button" class="pm-kpi pm-kpi-blue is-active" data-kpi-stage="all" onclick="filterPmTable('all', false)">
            <div class="pm-kpi-top">
                <span class="pm-kpi-label">Total CR Aktif</span>
                <span class="pm-kpi-ico"><i class="bi bi-layers"></i></span>
            </div>
            <div>
                <div class="pm-kpi-val pm-num">{{ $kpi['total_aktif'] ?? 0 }}</div>
                <div class="pm-kpi-sub pm-num">
                    <i class="bi {{ ($kpi['overdue_count'] ?? 0) > 0 ? 'bi-exclamation-circle-fill' : 'bi-check-circle' }}"></i>
                    <span>{{ ($kpi['overdue_count'] ?? 0) > 0 ? ($kpi['overdue_count'] . ' lewat deadline') : 'Semua sesuai jadwal' }}</span>
                </div>
            </div>
        </button>

        <button type="button" class="pm-kpi pm-kpi-amber" data-kpi-stage="verifikasi_pm" onclick="filterPmTable('verifikasi_pm', true)">
            <div class="pm-kpi-top">
                <span class="pm-kpi-label">Perlu Verifikasi</span>
                <span class="pm-kpi-ico"><i class="bi bi-clipboard-check"></i></span>
            </div>
            <div>
                <div class="pm-kpi-val pm-num">{{ $kpi['perlu_verifikasi'] ?? 0 }}</div>
                <div class="pm-kpi-sub">
                    <i class="bi bi-hourglass-split"></i>
                    <span>Menunggu analisa PM</span>
                </div>
            </div>
        </button>

        <button type="button" class="pm-kpi pm-kpi-red" data-kpi-stage="revisi" onclick="filterPmTable('revisi', true)">
            <div class="pm-kpi-top">
                <span class="pm-kpi-label">Revisi / Ditolak</span>
                <span class="pm-kpi-ico"><i class="bi bi-arrow-counterclockwise"></i></span>
            </div>
            <div>
                <div class="pm-kpi-val pm-num">{{ $kpi['revisi_ditolak'] ?? 0 }}</div>
                <div class="pm-kpi-sub">
                    <i class="bi bi-flag"></i>
                    <span>Perlu tindak lanjut</span>
                </div>
            </div>
        </button>

        <button type="button" class="pm-kpi pm-kpi-indigo" data-kpi-stage="tech_group" onclick="filterPmTable('tech_group', true)">
            <div class="pm-kpi-top">
                <span class="pm-kpi-label">Sedang Dikerjakan</span>
                <span class="pm-kpi-ico"><i class="bi bi-code-slash"></i></span>
            </div>
            <div>
                <div class="pm-kpi-val pm-num">{{ $kpi['sedang_dikerjakan'] ?? 0 }}</div>
                <div class="pm-kpi-sub pm-num">
                    <i class="bi bi-clock-history"></i>
                    <span>{{ $kpi['active_mandays'] ?? 0 }} mandays aktif</span>
                </div>
            </div>
        </button>

        <button type="button" class="pm-kpi pm-kpi-emerald" data-kpi-stage="done_group" onclick="filterPmTable('done_group', true)">
            <div class="pm-kpi-top">
                <span class="pm-kpi-label">Go-Live &amp; Selesai</span>
                <span class="pm-kpi-ico"><i class="bi bi-rocket-takeoff"></i></span>
            </div>
            <div>
                <div class="pm-kpi-val pm-num">{{ $kpi['golive_selesai'] ?? 0 }}</div>
                <div class="pm-kpi-sub">
                    <i class="bi bi-patch-check"></i>
                    <span>Tercapai / selesai</span>
                </div>
            </div>
        </button>
    </div>

    {{-- ── 3. ALUR OPERASIONAL CHANGE REQUEST (TOGGLE 1 BARIS, READ-ONLY) ── --}}
    <div class="pm-card mb-3">
        <div class="pm-card-head flex-wrap gap-2" style="margin-bottom: 0.85rem; align-items: center;">
            <div>
                <h2 class="pm-card-title">Alur Operasional Change Request</h2>
                <span class="pm-card-sub">Ringkasan jumlah CR pada setiap tahapan</span>
            </div>
            <div class="d-flex align-items-center flex-wrap gap-2">
                <button type="button" id="resetPmStageBtn" class="btn btn-sm btn-outline-primary d-none"
                        style="border-radius: 999px; font-size: 0.72rem; font-weight: 700; padding: 0.22rem 0.75rem;"
                        onclick="filterPmTable('all', false)">
                    <i class="bi bi-x-circle me-1"></i>Tampilkan Semua
                </button>
                <div class="pm-period-switch" role="tablist" aria-label="Pilih tampilan alur operasional">
                    <button type="button" class="pm-period-btn is-active" data-pm-lc-tab-btn="main" role="tab" aria-selected="true" onclick="switchPmLifecycleTab('main')">
                        Alur Utama
                    </button>
                    <button type="button" class="pm-period-btn" data-pm-lc-tab-btn="dev" role="tab" aria-selected="false" onclick="switchPmLifecycleTab('dev')">
                        Tahap Development<span class="pm-lc-tab-count">{{ $pmDevTotal }}</span>
                    </button>
                </div>
            </div>
        </div>

        <div id="pmLcPanelMain" class="pm-lc-grid" role="tabpanel">
            @foreach($pipelineCards as $idx => $pc)
                <div class="pm-lc-item"
                     data-stage-card="{{ $pc['key'] }}"
                     style="background: {{ $pc['bg'] }}; border: 1.5px solid {{ $pc['border'] }};">
                    <div style="color: {{ $pc['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $pc['icon'] }}"></i>
                    </div>
                    <div class="pm-lc-count pm-num">{{ $pc['count'] }}</div>
                    <div class="pm-lc-label">{{ $pc['label'] }}</div>
                    @if(!empty($pc['hint']))
                        <div style="font-size: 0.62rem; color: #6D28D9; font-weight: 700; margin-top: 2px;">{{ $pc['hint'] }}</div>
                    @endif
                    @if($idx < count($pipelineCards) - 1)
                        <span class="pm-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>

        <div id="pmLcPanelDev" class="pm-lc-grid d-none" role="tabpanel">
            @foreach($pmDevSteps as $idx => $step)
                <div class="pm-lc-item"
                     data-stage-card="{{ $step['key'] }}"
                     style="background: {{ $step['bg'] }}; border: 1.5px solid {{ $step['border'] }};">
                    <div style="color: {{ $step['accent'] }}; font-size: 0.98rem;">
                        <i class="bi {{ $step['icon'] }}"></i>
                    </div>
                    <div class="pm-lc-count pm-num">{{ $step['count'] }}</div>
                    <div class="pm-lc-label">{{ $step['label'] }}</div>
                    @if($idx < count($pmDevSteps) - 1)
                        <span class="pm-lc-chevron"><i class="bi bi-chevron-right"></i></span>
                    @endif
                </div>
            @endforeach
        </div>
    </div>

    {{-- ── 4. ANALITIK OPERASIONAL & KETEPATAN WAKTU ── --}}
    <div class="pm-section-bar">
        <span class="pm-section-label">Analitik Operasional &amp; Ketepatan Waktu</span>
        <div class="pm-period-switch" role="tablist" aria-label="Pilih periode grafik">
            <button type="button" class="pm-period-btn" data-period-btn="daily" onclick="switchPmPeriod('daily')">Harian</button>
            <button type="button" class="pm-period-btn" data-period-btn="weekly" onclick="switchPmPeriod('weekly')">Mingguan</button>
            <button type="button" class="pm-period-btn is-active" data-period-btn="monthly" onclick="switchPmPeriod('monthly')">Bulanan</button>
            <button type="button" class="pm-period-btn" data-period-btn="yearly" onclick="switchPmPeriod('yearly')">Tahunan</button>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6 col-12">
            <div class="pm-card h-100 d-flex flex-column" style="padding-left: 1rem; padding-right: 1rem;">
                <div class="pm-card-head" style="margin-bottom: 0.45rem; padding: 0 0.15rem;">
                    <div>
                        <h3 class="pm-card-title">Volume Pengajuan CR Masuk</h3>
                        <span id="pmTrendSub" class="pm-card-sub">
                            Jumlah CR &bull; {{ $defaultPeriod['subtitle'] ?? '6 Bulan Terakhir' }}
                        </span>
                    </div>
                    <span id="pmTrendBadge" class="pm-badge-sm pm-num" style="background: #EFF6FF; color: #1E40AF; padding: 0.28rem 0.68rem; font-size: 0.71rem;">
                        Total: {{ $defaultPeriod['total_count'] ?? 0 }} CR
                    </span>
                </div>

                <div class="position-relative flex-grow-1 d-flex align-items-center" data-chart-wrap>
                    <div class="pm-tip" data-chart-tooltip></div>
                    <svg id="svgPmTrend" viewBox="0 0 500 172" class="pm-chart-svg">
                        <defs>
                            <linearGradient id="pmBlueArea" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#1E40AF" stop-opacity="0.22" />
                                <stop offset="100%" stop-color="#1E40AF" stop-opacity="0.01" />
                            </linearGradient>
                        </defs>
                        <g data-chart-body>
                            @foreach($trendChart['yTicks'] as $tick)
                                <line x1="{{ $trendChart['padLeft'] }}" y1="{{ $tick['y'] }}" x2="{{ $trendChart['rightX'] }}" y2="{{ $tick['y'] }}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />
                                <text x="{{ $trendChart['padLeft'] - 6 }}" y="{{ $tick['y'] + 3.5 }}" font-size="10.5" fill="#94A3B8" text-anchor="end" font-weight="600">{{ $tick['label'] }}</text>
                            @endforeach
                            @if($trendChart['area'])
                                <path d="{{ $trendChart['area'] }}" fill="url(#pmBlueArea)" />
                                <path d="{{ $trendChart['line'] }}" fill="none" stroke="#1E40AF" stroke-width="2.6" stroke-linecap="round" />
                            @endif
                            @foreach($trendChart['points'] as $idx => $pt)
                                @php $m = $trendItems[$idx] ?? ['label' => '', 'full_label' => '', 'count' => 0]; @endphp
                                <text x="{{ $pt['x'] }}" y="{{ $pt['y'] - 9 }}" font-size="11" font-weight="800" fill="#0F172A" text-anchor="middle">{{ (int) $pt['val'] }}</text>
                                <circle cx="{{ $pt['x'] }}" cy="{{ $pt['y'] }}" r="4.6" fill="#FFFFFF" stroke="#1E40AF" stroke-width="2.4" style="cursor: pointer;" data-tip="{{ $m['full_label'] }}: {{ (int) ($m['count'] ?? 0) }} CR" />
                                <text x="{{ $pt['x'] }}" y="164" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">{{ $m['label'] ?? '' }}</text>
                            @endforeach
                        </g>
                    </svg>
                </div>
            </div>
        </div>

        {{-- Grafik Ketepatan Waktu Pengerjaan (Filter PT & Proyek) --}}
        <div class="col-lg-6 col-12">
            <div class="pm-card h-100 d-flex flex-column">
                <div class="pm-card-head" style="margin-bottom: 0.65rem;">
                    <div>
                        <h3 class="pm-card-title">Ketepatan Waktu Pengerjaan</h3>
                        <span class="pm-card-sub">Per PT &amp; proyek terhadap target selesai</span>
                    </div>
                    <span id="pmPunctBadge" class="pm-badge-sm pm-num" style="background: {{ ($punct['late'] ?? 0) > 0 ? '#FFE4E6' : '#ECFDF5' }}; color: {{ ($punct['late'] ?? 0) > 0 ? '#BE123C' : '#047857' }};">
                        {{ $punctTotal }} CR Berjadwal
                    </span>
                </div>

                <div class="pm-punct-filters">
                    <select id="pmPunctClientSelect" class="form-select pm-punct-select" onchange="onPmPunctClientChange(this.value)" aria-label="Filter PT ketepatan waktu">
                        <option value="all" {{ $initialPunctClientKey === 'all' ? 'selected' : '' }}>Semua PT</option>
                        @foreach($clientsList as $clOpt)
                            <option value="{{ $clOpt->id }}" {{ $initialPunctClientKey === (string) $clOpt->id ? 'selected' : '' }}>
                                {{ $clOpt->company }}
                            </option>
                        @endforeach
                    </select>
                    <select id="pmPunctProjectSelect" class="form-select pm-punct-select" onchange="renderPmPunctuality()" aria-label="Filter proyek ketepatan waktu">
                        <option value="all" {{ $initialPunctProjectKey === 'all' ? 'selected' : '' }}>Semua Proyek</option>
                        @foreach($initialPunctProjects as $prOpt)
                            <option value="{{ $prOpt['id'] }}" {{ $initialPunctProjectKey === (string) $prOpt['id'] ? 'selected' : '' }}>
                                {{ $prOpt['name'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="pm-punct-wrap">
                    <div class="pm-donut-box position-relative" data-chart-wrap>
                        <div class="pm-tip" data-chart-tooltip></div>
                        <svg viewBox="0 0 148 148" class="w-100 h-100" style="transform: rotate(-90deg);">
                            <circle cx="74" cy="74" r="{{ $donutR }}" fill="none" stroke="#E2E8F0" stroke-width="18" />
                            <g id="pmPunctArcs">
                                @foreach($donutArcs as $arc)
                                    <circle cx="74" cy="74" r="{{ $donutR }}"
                                            fill="none"
                                            stroke="{{ $arc['color'] }}"
                                            stroke-width="18"
                                            stroke-dasharray="{{ $arc['dasharray'] }}"
                                            stroke-dashoffset="{{ $arc['dashoffset'] }}"
                                            style="cursor: pointer; transition: opacity 0.15s ease;"
                                            onmouseenter="this.style.opacity='0.82';"
                                            onmouseleave="this.style.opacity='1';"
                                            data-tip="{{ $arc['label'] }}: {{ $arc['count'] }} CR ({{ $arc['pct'] }}%)" />
                                @endforeach
                            </g>
                        </svg>
                        <div class="pm-donut-center" id="pmPunctCenter">
                            @if($punctTotal > 0)
                                <div class="pm-donut-pct pm-num">{{ $punct['on_time_rate_pct'] ?? 0 }}%</div>
                                <div class="pm-donut-lbl">Sesuai Target</div>
                            @else
                                <div class="pm-donut-pct pm-num" style="font-size: 1.2rem; color: #94A3B8;">—</div>
                                <div class="pm-donut-lbl">Belum Ada Data</div>
                            @endif
                        </div>
                    </div>

                    <div class="pm-punct-legend" id="pmPunctLegend">
                        @foreach($punctSegments as $seg)
                            <div class="pm-punct-row">
                                <div class="d-flex align-items-center min-w-0" style="gap: 0.5rem;">
                                    <span class="pm-punct-dot" style="background: {{ $seg['color'] }};"></span>
                                    <div class="min-w-0">
                                        <div class="fw-bold" style="font-size: 0.76rem; color: #0F172A; line-height: 1.2;">{{ $seg['label'] }}</div>
                                        <div class="text-muted text-truncate" style="font-size: 0.66rem;">{{ $seg['desc'] }}</div>
                                    </div>
                                </div>
                                <div class="d-flex align-items-center flex-shrink-0" style="gap: 0.38rem;">
                                    <span class="text-muted pm-num" style="font-size: 0.69rem; font-weight: 700;">{{ $seg['pct'] }}%</span>
                                    <span class="pm-badge-sm pm-num" style="background: {{ $seg['bg'] }}; color: {{ $seg['color'] }}; min-width: 44px; justify-content: center;">
                                        {{ $seg['count'] }} CR
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <div id="pmPunctFooter" class="d-flex justify-content-between align-items-center flex-wrap"
                     style="gap: 0.35rem; margin-top: 0.7rem; padding-top: 0.6rem; border-top: 1px solid #F1F5F9; font-size: 0.69rem; color: #64748B;">
                    <span class="pm-num">
                        @if(($punct['late'] ?? 0) > 0)
                            Terlambat: <strong style="color: #BE123C;">{{ $punct['late_active'] ?? 0 }} aktif</strong> &bull; <strong style="color: #BE123C;">{{ $punct['late_done'] ?? 0 }} selesai</strong>
                        @elseif($punctTotal > 0)
                            Semua CR berjadwal sesuai target.
                        @else
                            Belum ada CR berjadwal di proyek ini.
                        @endif
                    </span>
                    @if(($punct['no_target'] ?? 0) > 0)
                        <span class="pm-num">{{ $punct['no_target'] }} belum ada target</span>
                    @endif
                </div>
            </div>
        </div>
    </div>

    {{-- ── 5. 3 PANEL AKSI OPERASIONAL HARIAN ── --}}
    <div class="row g-3 mb-3">
        {{-- Panel 1: Antrean Verifikasi & Revisi --}}
        <div class="col-lg-4 col-12">
            <div class="pm-card h-100 d-flex flex-column">
                <div class="pm-card-head">
                    <div>
                        <h3 class="pm-card-title">Antrean Verifikasi &amp; Revisi</h3>
                        <span class="pm-card-sub">Prioritas analisa &amp; perbaikan CR</span>
                    </div>
                    <span class="pm-badge-sm pm-num" style="background: {{ count($verifyList) > 0 ? '#FEF3C7' : '#ECFDF5' }}; color: {{ count($verifyList) > 0 ? '#B45309' : '#047857' }};">
                        {{ count($verifyList) > 0 ? count($verifyList) . ' Prioritas' : 'Bersih' }}
                    </span>
                </div>

                @if(!empty($verifyList))
                    <div class="pm-action-list" id="pmCardList-verify">
                        @foreach($verifyList as $item)
                            <a href="{{ route('change-requests.show', $item['id']) }}"
                               class="pm-action-row"
                               data-card-item="verify"
                               style="{{ $loop->index >= 3 ? 'display: none;' : '' }}">
                                <div class="min-w-0 flex-grow-1">
                                    <div class="pm-action-meta">
                                        <span class="pm-code-chip">{{ $item['kode_cr'] }}</span>
                                        <span class="pm-badge-sm" style="background: {{ $item['kind'] === 'revisi' ? '#FFE4E6' : '#FEF3C7' }}; color: {{ $item['kind'] === 'revisi' ? '#BE123C' : '#B45309' }};">
                                            {{ $item['label'] }}
                                        </span>
                                    </div>
                                    <div class="pm-action-title">{{ $item['judul'] }}</div>
                                    <div class="pm-action-sub">{{ $item['company'] }} &bull; {{ $item['project_name'] }}</div>
                                </div>
                                <span class="pm-arrow-btn"><i class="bi bi-arrow-right"></i></span>
                            </a>
                        @endforeach
                    </div>
                    <div class="pm-mini-pag">
                        <span class="pm-mini-pag-info pm-num" id="pmCardInfo-verify">1–{{ min(3, count($verifyList)) }} dari {{ count($verifyList) }}</span>
                        <div class="pm-mini-pag-btns" id="pmCardBtns-verify"></div>
                    </div>
                @else
                    <div class="pm-empty-panel">
                        <div class="pm-empty-ico" style="background: #ECFDF5; color: #047857;">
                            <i class="bi bi-check2-circle"></i>
                        </div>
                        <div class="fw-bold text-dark mb-1" style="font-size: 0.84rem;">Antrean Kosong</div>
                        <div>Semua Change Request sudah selesai diverifikasi.</div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Panel 2: Deadline Terdekat & Overdue --}}
        <div class="col-lg-4 col-12">
            <div class="pm-card h-100 d-flex flex-column">
                <div class="pm-card-head">
                    <div>
                        <h3 class="pm-card-title">Deadline Terdekat &amp; Overdue</h3>
                        <span class="pm-card-sub">Urutan target selesai paling mendesak</span>
                    </div>
                    @if(($kpi['overdue_count'] ?? 0) > 0)
                        <span class="pm-badge-sm pm-num" style="background: #FFE4E6; color: #BE123C;">
                            <i class="bi bi-exclamation-triangle-fill"></i>{{ $kpi['overdue_count'] }} Overdue
                        </span>
                    @else
                        <span class="pm-badge-sm" style="background: #ECFDF5; color: #047857;">
                            <i class="bi bi-check-circle-fill"></i>On Track
                        </span>
                    @endif
                </div>

                @if(!empty($deadlineList))
                    <div class="pm-action-list" id="pmCardList-deadline">
                        @foreach($deadlineList as $dl)
                            <a href="{{ route('change-requests.show', $dl['id']) }}"
                               class="pm-action-row"
                               data-card-item="deadline"
                               style="{{ $loop->index >= 3 ? 'display: none;' : '' }}">
                                <div class="min-w-0 flex-grow-1">
                                    <div class="pm-action-meta">
                                        <span class="pm-code-chip pm-code-chip-neutral">{{ $dl['kode_cr'] }}</span>
                                        @if($dl['is_overdue'])
                                            <span class="pm-badge-sm pm-num" style="background: #FFE4E6; color: #BE123C;">
                                                Terlambat {{ abs($dl['days_left']) }} hr
                                            </span>
                                        @elseif($dl['is_soon'])
                                            <span class="pm-badge-sm pm-num" style="background: #FEF3C7; color: #B45309;">
                                                H-{{ $dl['days_left'] }}
                                            </span>
                                        @else
                                            <span class="pm-badge-sm" style="background: #E0F2FE; color: #0369A1;">
                                                {{ $dl['stage_label'] }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="pm-action-title">{{ $dl['judul'] }}</div>
                                    <div class="pm-action-sub">Target {{ $dl['target_label'] }} &bull; {{ $dl['company'] }}</div>
                                </div>
                                <span class="pm-arrow-btn"><i class="bi bi-arrow-right"></i></span>
                            </a>
                        @endforeach
                    </div>
                    <div class="pm-mini-pag">
                        <span class="pm-mini-pag-info pm-num" id="pmCardInfo-deadline">1–{{ min(3, count($deadlineList)) }} dari {{ count($deadlineList) }}</span>
                        <div class="pm-mini-pag-btns" id="pmCardBtns-deadline"></div>
                    </div>
                @else
                    <div class="pm-empty-panel">
                        <div class="pm-empty-ico" style="background: #EFF6FF; color: #1E40AF;">
                            <i class="bi bi-calendar-check"></i>
                        </div>
                        <div class="fw-bold text-dark mb-1" style="font-size: 0.84rem;">Tidak Ada Deadline Aktif</div>
                        <div>Belum ada target penyelesaian mendesak saat ini.</div>
                    </div>
                @endif
            </div>
        </div>

        {{-- Panel 3: Aktivitas & Perubahan Status Terbaru (Di samping Deadline) --}}
        <div class="col-lg-4 col-12">
            <div class="pm-card h-100 d-flex flex-column">
                <div class="pm-card-head">
                    <div>
                        <h3 class="pm-card-title">Aktivitas &amp; Perubahan Status</h3>
                        <span class="pm-card-sub">Log pergerakan progres CR terbaru</span>
                    </div>
                    <span class="pm-badge-sm pm-num" style="background: #EFF6FF; color: #1E40AF;">
                        {{ count($activityList) }} Log
                    </span>
                </div>

                @if(!empty($activityList))
                    <div class="pm-timeline" id="pmCardList-activity">
                        @foreach($activityList as $act)
                            <a href="{{ route('change-requests.show', $act['cr_id']) }}"
                               class="pm-timeline-item"
                               data-card-item="activity"
                               style="{{ $loop->index >= 3 ? 'display: none;' : '' }}">
                                <span class="pm-timeline-dot" style="background: {{ $act['dot_color'] }};"></span>
                                <div class="min-w-0 flex-grow-1">
                                    <div class="d-flex justify-content-between align-items-center" style="gap: 0.4rem;">
                                        <span class="pm-code-chip pm-code-chip-neutral">{{ $act['kode_cr'] }}</span>
                                        <span class="text-muted pm-num flex-shrink-0" style="font-size: 0.66rem; font-weight: 600;">{{ $act['time_label'] }}</span>
                                    </div>
                                    <div class="d-flex align-items-center flex-wrap" style="gap: 0.35rem; margin-top: 0.25rem;">
                                        <span class="pm-timeline-trans">
                                            @if($act['from_label'])
                                                <span>{{ $act['from_label'] }}</span>
                                                <i class="bi bi-arrow-right"></i>
                                            @endif
                                            <span>{{ $act['to_label'] }}</span>
                                        </span>
                                        <span class="text-muted text-truncate" style="font-size: 0.69rem; font-weight: 600;">{{ $act['actor'] }}</span>
                                    </div>
                                    <div class="pm-action-title" style="font-size: 0.77rem; margin-top: 0.2rem;">{{ $act['judul'] }}</div>
                                    @if($act['notes'] !== '')
                                        <div class="pm-action-sub" style="font-size: 0.68rem;">{{ $act['notes'] }}</div>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                    <div class="pm-mini-pag">
                        <span class="pm-mini-pag-info pm-num" id="pmCardInfo-activity">1–{{ min(3, count($activityList)) }} dari {{ count($activityList) }}</span>
                        <div class="pm-mini-pag-btns" id="pmCardBtns-activity"></div>
                    </div>
                @else
                    <div class="pm-empty-panel">
                        <div class="pm-empty-ico" style="background: #EFF6FF; color: #1E40AF;">
                            <i class="bi bi-clock-history"></i>
                        </div>
                        <div class="fw-bold text-dark mb-1" style="font-size: 0.84rem;">Belum Ada Log Aktivitas</div>
                        <div>Riwayat perubahan status CR akan muncul otomatis di sini.</div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- ── 6. TABEL OPERASIONAL DAFTAR KERJA CR ── --}}
    <div class="pm-card p-0 overflow-hidden" id="pmWorkTableCard">
        <div class="pm-table-toolbar">
            <div>
                <div class="d-flex align-items-center" style="gap: 0.55rem;">
                    <h3 class="pm-card-title">Daftar Kerja Change Request</h3>
                    <span class="pm-badge-sm pm-num" id="pmRowCountBadge" style="background: #EFF6FF; color: #1E40AF; font-size: 0.72rem; padding: 0.22rem 0.62rem;">
                        {{ $rows->count() }} CR
                    </span>
                </div>
                <span class="pm-card-sub">Klik aksi untuk melakukan verifikasi, revisi, atau pembaruan progres teknis</span>
            </div>

            <div class="d-flex align-items-center flex-wrap" style="gap: 0.5rem;">
                <div class="pm-search-wrap">
                    <i class="bi bi-search pm-search-ico"></i>
                    <input type="text" id="pmSearchInput" class="form-control pm-search-input" placeholder="Cari kode, judul, klien..." oninput="onPmSearchInput()">
                    <button type="button" id="pmSearchClear" class="pm-search-clear" title="Hapus pencarian" onclick="clearPmSearch()">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
                <select id="pmStageSelect" class="form-select pm-filter-select" style="width: 162px;" onchange="onPmStageSelectChange()">
                    <option value="all">Semua Tahapan</option>
                    <option value="verifikasi_pm">Verifikasi PM</option>
                    <option value="revisi">Revisi / Ditolak</option>
                    <option value="approval_pmh">Review PMH</option>
                    <option value="quotation">Quotation</option>
                    <option value="tech_group">Sedang Dikerjakan</option>
                    <option value="develop">Develop</option>
                    <option value="sit">SIT</option>
                    <option value="uat">UAT</option>
                    <option value="training">Training</option>
                    <option value="done_group">Go-Live &amp; Selesai</option>
                    <option value="golive">Go-Live</option>
                    <option value="selesai">Selesai</option>
                </select>
                <select id="pmPrioSelect" class="form-select pm-filter-select" style="width: 142px;" onchange="pmCurrentPage = 1; applyPmFilters();">
                    <option value="all">Semua Prioritas</option>
                    <option value="high">High / Urgent</option>
                    <option value="normal">Normal</option>
                    <option value="low">Low</option>
                </select>
                <button type="button" id="pmResetAllFiltersBtn" class="pm-btn-reset d-none" style="height: 35px; font-size: 0.75rem;" onclick="resetAllPmTableFilters()">
                    <i class="bi bi-x-circle"></i>
                    <span>Reset</span>
                </button>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table mb-0 pm-table">
                <thead>
                    <tr>
                        <th style="width: 128px;">No. CR</th>
                        <th>Nama CR / Klien &amp; Aplikasi</th>
                        <th class="text-center" style="width: 108px;">Prioritas</th>
                        <th class="text-center" style="width: 138px;">Tahapan</th>
                        <th class="text-center" style="width: 96px;">Mandays</th>
                        <th style="width: 160px;">Target Selesai</th>
                        <th style="width: 122px;">Progres</th>
                        <th class="text-center" style="width: 112px;">Aksi</th>
                    </tr>
                </thead>
                <tbody id="pmTableBody">
                    @foreach($rows as $r)
                        @php
                            $pColor = in_array($r['prioritas'], ['high', 'urgent'], true)
                                ? ['bg' => '#FFE4E6', 'color' => '#BE123C', 'txt' => ucfirst($r['prioritas'])]
                                : ($r['prioritas'] === 'low'
                                    ? ['bg' => '#F1F5F9', 'color' => '#475569', 'txt' => 'Low']
                                    : ['bg' => '#EFF6FF', 'color' => '#1E40AF', 'txt' => 'Normal']);
                            $progColor = (int) $r['progress_pct'] >= 100
                                ? '#047857'
                                : ($r['is_overdue'] ? '#BE123C' : '#1E40AF');
                            $isClosedRow = $r['pm_stage'] === 'selesai' || $r['pm_stage'] === 'revisi';
                        @endphp
                        <tr class="pm-data-row"
                            data-stage="{{ $r['pm_stage'] }}"
                            data-prio="{{ in_array($r['prioritas'], ['high', 'urgent'], true) ? 'high' : ($r['prioritas'] === 'low' ? 'low' : 'normal') }}"
                            data-search="{{ strtolower($r['kode_cr'] . ' ' . $r['judul'] . ' ' . $r['company'] . ' ' . $r['project_name']) }}">
                            <td class="pm-num" style="white-space: nowrap;">
                                <span class="pm-code-chip pm-code-chip-neutral">{{ $r['kode_cr'] }}</span>
                            </td>
                            <td>
                                <div class="fw-bold" style="color: #0F172A; line-height: 1.3;">{{ $r['judul'] }}</div>
                                <div class="text-muted" style="font-size: 0.72rem; margin-top: 0.14rem;">
                                    {{ $r['company'] }} &bull; {{ $r['project_name'] }}
                                </div>
                            </td>
                            <td class="text-center">
                                <span class="pm-badge-sm" style="background: {{ $pColor['bg'] }}; color: {{ $pColor['color'] }};">
                                    {{ $pColor['txt'] }}
                                </span>
                            </td>
                            <td class="text-center">
                                <span class="pm-badge-sm" style="background: {{ $r['stage_bg'] }}; color: {{ $r['stage_color'] }}; padding: 0.3rem 0.65rem;">
                                    {{ $r['stage_label'] }}
                                </span>
                            </td>
                            <td class="text-center fw-bold pm-num" style="color: #334155;">{{ $r['mandays'] }} MD</td>
                            <td class="pm-num">
                                <div class="fw-semibold" style="color: {{ $r['is_overdue'] ? '#BE123C' : '#0F172A' }}; font-size: 0.78rem;">
                                    {{ $r['target_label'] }}
                                </div>
                                @if($r['is_overdue'] && $r['days_left'] !== null)
                                    <span class="pm-badge-sm" style="background: #FFE4E6; color: #BE123C; margin-top: 0.18rem; padding: 0.1rem 0.42rem;">
                                        Terlambat {{ abs($r['days_left']) }} hr
                                    </span>
                                @elseif(!$isClosedRow && $r['days_left'] !== null && $r['days_left'] >= 0 && $r['days_left'] <= 7)
                                    <span class="pm-badge-sm" style="background: #FEF3C7; color: #B45309; margin-top: 0.18rem; padding: 0.1rem 0.42rem;">
                                        H-{{ $r['days_left'] }}
                                    </span>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex align-items-center" style="gap: 0.45rem;">
                                    <div class="pm-mini-prog flex-shrink-0">
                                        <div class="pm-mini-prog-fill" style="width: {{ $r['progress_pct'] }}%; background: {{ $progColor }};"></div>
                                    </div>
                                    <span class="fw-bold pm-num" style="font-size: 0.72rem; color: #334155;">{{ $r['progress_pct'] }}%</span>
                                </div>
                            </td>
                            <td class="text-center">
                                <a href="{{ route('change-requests.show', $r['id']) }}"
                                   class="pm-row-cta {{ $r['is_need_action'] ? 'pm-row-cta-primary' : 'pm-row-cta-soft' }}">
                                    <span>{{ $r['cta_label'] }}</span>
                                    <i class="bi bi-arrow-right-short"></i>
                                </a>
                            </td>
                        </tr>
                    @endforeach

                    <tr id="pmNoMatchRow" style="{{ $rows->isEmpty() ? '' : 'display: none;' }}">
                        <td colspan="8" class="text-center py-5">
                            <div class="d-inline-flex flex-column align-items-center" style="max-width: 340px;">
                                <div class="pm-empty-ico" style="background: #F1F5F9; color: #64748B;">
                                    <i class="bi bi-inbox"></i>
                                </div>
                                <div class="fw-bold text-dark mb-1" style="font-size: 0.88rem;">Tidak Ada Change Request yang Cocok</div>
                                <div class="text-muted small mb-3">Coba ubah kata kunci pencarian atau reset filter tahapan/prioritas.</div>
                                @if($rows->isNotEmpty())
                                    <button type="button" class="pm-btn-reset" onclick="resetAllPmTableFilters()">
                                        <i class="bi bi-arrow-counterclockwise"></i>
                                        <span>Reset Filter Tabel</span>
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="px-4 py-3 d-flex justify-content-between align-items-center flex-wrap" style="gap: 0.65rem; background: #F8FAFC; border-top: 1px solid #E2E8F0;">
            <span class="small text-muted fw-semibold pm-num" id="pmPageInfo">Menampilkan 0 Change Request</span>
            <div class="d-flex align-items-center" style="gap: 0.35rem;" id="pmPagination"></div>
        </div>
    </div>
</div>

<script>
    const PM_PERIODS = @json($periods);
    const PM_PUNCT_RECORDS = @json($punctRecords);
    const PM_PUNCT_PROJECTS = @json($punctProjectsMeta);
    const PM_DONUT_R = {{ $donutR }};
    const PM_DONUT_C = {{ round($donutC, 4) }};
    let pmCurrentPage = 1;
    const PM_PER_PAGE = 5;

    function onPmPunctClientChange(clientId) {
        const projSel = document.getElementById('pmPunctProjectSelect');
        if (projSel) {
            const currentProj = projSel.value;
            const filteredProjs = PM_PUNCT_PROJECTS.filter(p => clientId === 'all' || String(p.client_id) === String(clientId));
            let html = '<option value="all">Semua Proyek</option>';
            let stillValid = currentProj === 'all';
            filteredProjs.forEach(p => {
                if (String(p.id) === String(currentProj)) stillValid = true;
                const escOpt = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                html += `<option value="${escOpt(p.id)}">${escOpt(p.name)}</option>`;
            });
            projSel.innerHTML = html;
            projSel.value = stillValid ? currentProj : 'all';
        }
        renderPmPunctuality();
    }

    function renderPmPunctuality() {
        const clientId = document.getElementById('pmPunctClientSelect')?.value || 'all';
        const projectId = document.getElementById('pmPunctProjectSelect')?.value || 'all';

        let onTime = 0, onTrack = 0, lateDone = 0, lateActive = 0, noTarget = 0;
        PM_PUNCT_RECORDS.forEach(rec => {
            if (clientId !== 'all' && String(rec.client_id) !== String(clientId)) return;
            if (projectId !== 'all' && String(rec.project_id) !== String(projectId)) return;
            if (rec.bucket === 'on_time') onTime++;
            else if (rec.bucket === 'on_track') onTrack++;
            else if (rec.bucket === 'late_done') lateDone++;
            else if (rec.bucket === 'late_active') lateActive++;
            else if (rec.bucket === 'no_target') noTarget++;
        });

        const late = lateDone + lateActive;
        const total = onTime + onTrack + late;
        const ratePct = total > 0 ? Math.round(((onTime + onTrack) / total) * 100) : 0;
        const pctOnTime = total > 0 ? Math.round((onTime / total) * 100) : 0;
        const pctOnTrack = total > 0 ? Math.round((onTrack / total) * 100) : 0;
        const pctLate = total > 0 ? Math.max(0, 100 - pctOnTime - pctOnTrack) : 0;

        const segments = [
            { label: 'Tepat Waktu', desc: 'Selesai / Go-Live ≤ target', count: onTime, pct: pctOnTime, color: '#047857', bg: '#ECFDF5' },
            { label: 'Sesuai Jadwal', desc: 'Aktif, target belum lewat', count: onTrack, pct: pctOnTrack, color: '#1E40AF', bg: '#EFF6FF' },
            { label: 'Terlambat', desc: 'Lewat target selesai', count: late, pct: pctLate, color: '#BE123C', bg: '#FFE4E6' },
        ];

        const badge = document.getElementById('pmPunctBadge');
        if (badge) {
            badge.textContent = total + ' CR Berjadwal';
            badge.style.background = late > 0 ? '#FFE4E6' : '#ECFDF5';
            badge.style.color = late > 0 ? '#BE123C' : '#047857';
        }

        const arcsGroup = document.getElementById('pmPunctArcs');
        if (arcsGroup) {
            let offset = 0;
            let arcsHtml = '';
            segments.forEach(seg => {
                if (seg.count <= 0 || total <= 0) return;
                const arcLen = (seg.count / total) * PM_DONUT_C;
                const tip = `${seg.label}: ${seg.count} CR (${seg.pct}%)`.replace(/"/g, '&quot;');
                arcsHtml += `<circle cx="74" cy="74" r="${PM_DONUT_R}" fill="none" stroke="${seg.color}" stroke-width="18" stroke-dasharray="${arcLen.toFixed(2)} ${PM_DONUT_C.toFixed(2)}" stroke-dashoffset="${(-offset).toFixed(2)}" style="cursor:pointer;transition:opacity 0.15s ease;" onmouseenter="this.style.opacity='0.82';" onmouseleave="this.style.opacity='1';" data-tip="${tip}" />`;
                offset += arcLen;
            });
            arcsGroup.innerHTML = arcsHtml;
        }

        const center = document.getElementById('pmPunctCenter');
        if (center) {
            center.innerHTML = total > 0
                ? `<div class="pm-donut-pct pm-num">${ratePct}%</div><div class="pm-donut-lbl">Sesuai Target</div>`
                : `<div class="pm-donut-pct pm-num" style="font-size:1.2rem;color:#94A3B8;">—</div><div class="pm-donut-lbl">Belum Ada Data</div>`;
        }

        const legend = document.getElementById('pmPunctLegend');
        if (legend) {
            legend.innerHTML = segments.map(seg => `
                <div class="pm-punct-row">
                    <div class="d-flex align-items-center min-w-0" style="gap:0.5rem;">
                        <span class="pm-punct-dot" style="background:${seg.color};"></span>
                        <div class="min-w-0">
                            <div class="fw-bold" style="font-size:0.76rem;color:#0F172A;line-height:1.2;">${seg.label}</div>
                            <div class="text-muted text-truncate" style="font-size:0.66rem;">${seg.desc}</div>
                        </div>
                    </div>
                    <div class="d-flex align-items-center flex-shrink-0" style="gap:0.38rem;">
                        <span class="text-muted pm-num" style="font-size:0.69rem;font-weight:700;">${seg.pct}%</span>
                        <span class="pm-badge-sm pm-num" style="background:${seg.bg};color:${seg.color};min-width:44px;justify-content:center;">${seg.count} CR</span>
                    </div>
                </div>
            `).join('');
        }

        const footer = document.getElementById('pmPunctFooter');
        if (footer) {
            const left = late > 0
                ? `Terlambat: <strong style="color:#BE123C;">${lateActive} aktif</strong> &bull; <strong style="color:#BE123C;">${lateDone} selesai</strong>`
                : (total > 0 ? 'Semua CR berjadwal sesuai target.' : 'Belum ada CR berjadwal sesuai filter.');
            const right = noTarget > 0
                ? `<span class="pm-num">${noTarget} belum ada target</span>`
                : '';
            footer.innerHTML = `<span class="pm-num">${left}</span>${right}`;
        }

        bindPmTooltips();
    }

    function buildSmoothSvgMarkup(values) {
        const w = 500, h = 172, padL = 22, padR = 10, padT = 22, padB = 24;
        const plotW = w - padL - padR, plotH = h - padT - padB, baseY = padT + plotH;
        const n = values.length;
        if (!n) return null;
        const rawMax = Math.max(...values, 0);
        let niceMax = rawMax > 0 ? Math.max(4, Math.ceil(rawMax / 2) * 2) : 4;
        if (rawMax > 10) {
            const step = Math.pow(10, Math.floor(Math.log10(rawMax)));
            niceMax = Math.ceil(rawMax / (step / 2)) * (step / 2);
        }
        const pts = values.map((v, i) => ({
            x: +(n > 1 ? padL + (i / (n - 1)) * plotW : padL + plotW / 2).toFixed(1),
            y: +(padT + plotH - (niceMax > 0 ? Math.min(1, Math.max(0, v / niceMax)) : 0) * plotH).toFixed(1),
            val: v
        }));
        let out = '';
        for (let t = 0; t <= 4; t++) {
            const yt = +(baseY - (t / 4) * plotH).toFixed(1);
            const vt = Math.round((niceMax / 4) * t);
            out += `<line x1="${padL}" y1="${yt}" x2="${w - padR}" y2="${yt}" stroke="#E2E8F0" stroke-width="1" stroke-dasharray="3,3" />`;
            out += `<text x="${padL - 6}" y="${yt + 3.5}" font-size="10.5" fill="#94A3B8" text-anchor="end" font-weight="600">${vt}</text>`;
        }
        let line = '';
        pts.forEach((p, i) => {
            if (i === 0) line += `M ${p.x} ${p.y}`;
            else {
                const pv = pts[i - 1];
                const cx = +((pv.x + p.x) / 2).toFixed(1);
                line += ` C ${cx} ${pv.y}, ${cx} ${p.y}, ${p.x} ${p.y}`;
            }
        });
        out += `<path d="${line} L ${pts[n - 1].x} ${baseY} L ${pts[0].x} ${baseY} Z" fill="url(#pmBlueArea)" />`;
        out += `<path d="${line}" fill="none" stroke="#1E40AF" stroke-width="2.6" stroke-linecap="round" />`;
        return { out, pts };
    }

    function switchPmPeriod(periodKey) {
        const data = PM_PERIODS[periodKey];
        if (!data) return;
        document.querySelectorAll('.pm-period-btn').forEach(btn => btn.classList.toggle('is-active', btn.dataset.periodBtn === periodKey));
        const sub = document.getElementById('pmTrendSub');
        const badge = document.getElementById('pmTrendBadge');
        if (sub) sub.textContent = 'Jumlah CR • ' + (data.subtitle || '');
        if (badge) badge.textContent = 'Total: ' + (data.total_count || 0) + ' CR';

        const svgBody = document.querySelector('#svgPmTrend [data-chart-body]');
        if (!svgBody) return;
        const items = data.items || [];
        const built = buildSmoothSvgMarkup(items.map(i => Number(i.count || 0)));
        if (!built) return;
        let html = built.out;
        built.pts.forEach((p, idx) => {
            const it = items[idx] || {};
            const tip = `${it.full_label || ''}: ${it.count || 0} CR`.replace(/"/g, '&quot;');
            html += `<text x="${p.x}" y="${p.y - 9}" font-size="11" font-weight="800" fill="#0F172A" text-anchor="middle">${Math.round(p.val)}</text>`;
            html += `<circle cx="${p.x}" cy="${p.y}" r="4.6" fill="#FFFFFF" stroke="#1E40AF" stroke-width="2.4" style="cursor:pointer;" data-tip="${tip}" />`;
            html += `<text x="${p.x}" y="164" font-size="10.5" font-weight="600" fill="#64748B" text-anchor="middle">${it.label || ''}</text>`;
        });
        svgBody.innerHTML = html;
        bindPmTooltips();
    }

    function bindPmTooltips() {
        document.querySelectorAll('[data-chart-wrap]').forEach(wrap => {
            const tip = wrap.querySelector('[data-chart-tooltip]');
            if (!tip) return;
            wrap.querySelectorAll('[data-tip]').forEach(el => {
                const placeTip = (ev) => {
                    const wr = wrap.getBoundingClientRect();
                    if (wrap.classList.contains('pm-donut-box') && ev) {
                        tip.style.left = Math.max(0, Math.min(wr.width - 120, ev.clientX - wr.left - 55)) + 'px';
                        tip.style.top = Math.max(-28, ev.clientY - wr.top - 34) + 'px';
                    } else {
                        const r = el.getBoundingClientRect();
                        tip.style.left = Math.max(8, Math.min(wr.width - 150, r.left - wr.left - 35)) + 'px';
                        tip.style.top = Math.max(0, r.top - wr.top - 34) + 'px';
                    }
                };
                el.onmouseenter = (ev) => {
                    tip.textContent = el.getAttribute('data-tip') || '';
                    placeTip(ev);
                    tip.style.opacity = '1';
                };
                el.onmousemove = (ev) => {
                    if (wrap.classList.contains('pm-donut-box')) placeTip(ev);
                };
                el.onmouseleave = () => { tip.style.opacity = '0'; };
            });
        });
    }

    function switchPmLifecycleTab(tabKey) {
        const isDev = tabKey === 'dev';
        document.getElementById('pmLcPanelMain')?.classList.toggle('d-none', isDev);
        document.getElementById('pmLcPanelDev')?.classList.toggle('d-none', !isDev);
        document.querySelectorAll('[data-pm-lc-tab-btn]').forEach(btn => {
            const active = btn.dataset.pmLcTabBtn === (isDev ? 'dev' : 'main');
            btn.classList.toggle('is-active', active);
            btn.setAttribute('aria-selected', active ? 'true' : 'false');
        });
    }

    function syncPmVisualSelections(stage) {
        document.querySelectorAll('[data-kpi-stage]').forEach(el => el.classList.toggle('is-active', el.dataset.kpiStage === stage));
        const resetStageBtn = document.getElementById('resetPmStageBtn');
        if (resetStageBtn) resetStageBtn.classList.toggle('d-none', stage === 'all');
    }

    function filterPmTable(stage, scrollToTable) {
        const sel = document.getElementById('pmStageSelect');
        if (sel) sel.value = stage;
        if (['develop', 'sit', 'uat', 'training', 'golive'].includes(stage)) {
            switchPmLifecycleTab('dev');
        }
        pmCurrentPage = 1;
        syncPmVisualSelections(stage);
        applyPmFilters();
        if (scrollToTable) {
            document.getElementById('pmWorkTableCard')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    function onPmStageSelectChange() {
        const st = document.getElementById('pmStageSelect')?.value || 'all';
        if (['develop', 'sit', 'uat', 'training', 'golive'].includes(st)) {
            switchPmLifecycleTab('dev');
        }
        pmCurrentPage = 1;
        syncPmVisualSelections(st);
        applyPmFilters();
    }

    function onPmSearchInput() {
        const input = document.getElementById('pmSearchInput');
        const clearBtn = document.getElementById('pmSearchClear');
        if (clearBtn) clearBtn.style.display = (input && input.value.length > 0) ? 'inline-block' : 'none';
        pmCurrentPage = 1;
        applyPmFilters();
    }

    function clearPmSearch() {
        const input = document.getElementById('pmSearchInput');
        if (input) input.value = '';
        onPmSearchInput();
        input?.focus();
    }

    function resetAllPmTableFilters() {
        const input = document.getElementById('pmSearchInput');
        const sel = document.getElementById('pmStageSelect');
        const prio = document.getElementById('pmPrioSelect');
        const clearBtn = document.getElementById('pmSearchClear');
        if (input) input.value = '';
        if (sel) sel.value = 'all';
        if (prio) prio.value = 'all';
        if (clearBtn) clearBtn.style.display = 'none';
        pmCurrentPage = 1;
        syncPmVisualSelections('all');
        applyPmFilters();
    }

    function renderPmPagination(totalPages, totalRows) {
        const pag = document.getElementById('pmPagination');
        if (!pag) return;
        pag.innerHTML = '';
        if (totalRows <= 0) return;

        const addBtn = (label, page, disabled, active, aria) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pm-pag-btn' + (active ? ' is-active' : '');
            btn.innerHTML = label;
            btn.disabled = disabled;
            if (aria) btn.setAttribute('aria-label', aria);
            btn.onclick = () => {
                if (disabled || page === pmCurrentPage) return;
                pmCurrentPage = page;
                applyPmFilters();
            };
            pag.appendChild(btn);
        };

        addBtn('<i class="bi bi-chevron-left"></i>', pmCurrentPage - 1, pmCurrentPage <= 1, false, 'Halaman sebelumnya');

        const pages = [];
        for (let p = 1; p <= totalPages; p++) {
            if (p === 1 || p === totalPages || (p >= pmCurrentPage - 1 && p <= pmCurrentPage + 1)) {
                pages.push(p);
            } else if (pages[pages.length - 1] !== '...') {
                pages.push('...');
            }
        }
        pages.forEach(item => {
            if (item === '...') {
                const dots = document.createElement('span');
                dots.className = 'px-1 text-muted small';
                dots.textContent = '…';
                pag.appendChild(dots);
            } else {
                addBtn(String(item), item, false, item === pmCurrentPage, 'Halaman ' + item);
            }
        });

        addBtn('<i class="bi bi-chevron-right"></i>', pmCurrentPage + 1, pmCurrentPage >= totalPages, false, 'Halaman berikutnya');
    }

    function applyPmFilters() {
        const q = (document.getElementById('pmSearchInput')?.value || '').trim().toLowerCase();
        const st = document.getElementById('pmStageSelect')?.value || 'all';
        const pr = document.getElementById('pmPrioSelect')?.value || 'all';
        const rows = Array.from(document.querySelectorAll('.pm-data-row'));
        const noMatchRow = document.getElementById('pmNoMatchRow');
        const resetAllBtn = document.getElementById('pmResetAllFiltersBtn');

        const hasFilter = q !== '' || st !== 'all' || pr !== 'all';
        if (resetAllBtn) resetAllBtn.classList.toggle('d-none', !hasFilter);

        const matched = rows.filter(row => {
            const rStage = row.dataset.stage || '';
            const rPrio = row.dataset.prio || '';
            const rSearch = row.dataset.search || '';
            let stageOk = true;
            if (st === 'tech_group') stageOk = ['develop', 'sit', 'uat', 'training'].includes(rStage);
            else if (st === 'done_group') stageOk = ['golive', 'selesai'].includes(rStage);
            else if (st !== 'all') stageOk = rStage === st;
            const prioOk = pr === 'all' || rPrio === pr;
            const searchOk = q === '' || rSearch.includes(q);
            return stageOk && prioOk && searchOk;
        });

        const total = matched.length;
        const totalPages = Math.max(1, Math.ceil(total / PM_PER_PAGE));
        if (pmCurrentPage > totalPages) pmCurrentPage = totalPages;
        const start = (pmCurrentPage - 1) * PM_PER_PAGE;
        const end = start + PM_PER_PAGE;

        rows.forEach(r => r.style.display = 'none');
        matched.slice(start, end).forEach(r => r.style.display = '');
        if (noMatchRow) noMatchRow.style.display = total === 0 ? '' : 'none';

        const badge = document.getElementById('pmRowCountBadge');
        if (badge) badge.textContent = total + ' CR';
        const info = document.getElementById('pmPageInfo');
        if (info) {
            info.textContent = total === 0
                ? 'Tidak ada Change Request yang cocok'
                : `Menampilkan ${start + 1}–${Math.min(end, total)} dari ${total} Change Request`;
        }

        renderPmPagination(totalPages, total);
    }

    const PM_CARD_PER_PAGE = 3;
    const pmCardPages = { verify: 1, deadline: 1, activity: 1 };

    function renderPmCardPagination(cardKey) {
        const items = Array.from(document.querySelectorAll(`[data-card-item="${cardKey}"]`));
        const info = document.getElementById(`pmCardInfo-${cardKey}`);
        const btns = document.getElementById(`pmCardBtns-${cardKey}`);
        const total = items.length;
        if (total === 0) return;

        const totalPages = Math.max(1, Math.ceil(total / PM_CARD_PER_PAGE));
        if (pmCardPages[cardKey] > totalPages) pmCardPages[cardKey] = totalPages;
        if (pmCardPages[cardKey] < 1) pmCardPages[cardKey] = 1;

        const page = pmCardPages[cardKey];
        const start = (page - 1) * PM_CARD_PER_PAGE;
        const end = start + PM_CARD_PER_PAGE;

        items.forEach((el, idx) => {
            el.style.display = (idx >= start && idx < end) ? '' : 'none';
        });

        if (info) {
            info.textContent = `${start + 1}–${Math.min(end, total)} dari ${total}`;
        }

        if (btns) {
            btns.innerHTML = '';
            const addMiniBtn = (label, targetPage, disabled, active, aria) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'pm-mini-pag-btn' + (active ? ' is-active' : '');
                b.innerHTML = label;
                b.disabled = disabled;
                if (aria) b.setAttribute('aria-label', aria);
                b.onclick = () => {
                    if (disabled || targetPage === pmCardPages[cardKey]) return;
                    pmCardPages[cardKey] = targetPage;
                    renderPmCardPagination(cardKey);
                };
                btns.appendChild(b);
            };

            addMiniBtn('<i class="bi bi-chevron-left"></i>', page - 1, page <= 1, false, 'Halaman sebelumnya');
            const nums = [];
            for (let p = 1; p <= totalPages; p++) {
                if (p === 1 || p === totalPages || (p >= page - 1 && p <= page + 1)) nums.push(p);
                else if (nums[nums.length - 1] !== '...') nums.push('...');
            }
            nums.forEach(n => {
                if (n === '...') {
                    const dots = document.createElement('span');
                    dots.className = 'px-1 text-muted small';
                    dots.textContent = '…';
                    btns.appendChild(dots);
                } else {
                    addMiniBtn(String(n), n, false, n === page, 'Halaman ' + n);
                }
            });
            addMiniBtn('<i class="bi bi-chevron-right"></i>', page + 1, page >= totalPages, false, 'Halaman berikutnya');
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        ['verify', 'deadline', 'activity'].forEach(renderPmCardPagination);
        bindPmTooltips();
        applyPmFilters();
    });
</script>
@endsection
