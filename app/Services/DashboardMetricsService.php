<?php

namespace App\Services;

use App\Models\ChangeRequest;
use App\Models\ChangeRequestStatusLog;
use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class DashboardMetricsService
{
    public const ANALISA_STATUSES = [
        'diajukan',
        'awaiting_pm',
        'analisa',
        'analysis',
        'dianalisis',
        'awaiting_pmh',
        'review_pmh',
        'revision_needed',
        'validated',
        'disetujui',
        'quotation',
    ];

    public const DEV_STATUSES = ['development', 'develop', 'dikerjakan'];
    public const SIT_STATUSES = ['sit'];
    public const UAT_STATUSES = ['uat'];
    public const TRAINING_STATUSES = ['training', 'deploying', 'awaiting_golive_validation'];
    public const GOLIVE_STATUSES = ['golive', 'go-live', 'go_live', 'selesai', 'invoicing'];
    public const CANCELLED_STATUSES = ['ditolak', 'dibatalkan', 'cancelled'];

    private const MONTH_NAMES = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
        5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu',
        9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];

    /**
     * Hitung seluruh metrik dan data diagram dashboard berbasis data nyata di database.
     */
    public function getMetrics(?User $user, string $role = 'client'): array
    {
        $crs = $this->scopedChangeRequests($user, $role);

        $statusCounts = [
            'analisis' => $this->countByStatuses($crs, self::ANALISA_STATUSES),
            'develop' => $this->countByStatuses($crs, self::DEV_STATUSES),
            'sit' => $this->countByStatuses($crs, self::SIT_STATUSES),
            'uat' => $this->countByStatuses($crs, self::UAT_STATUSES),
            'deploying' => $this->countByStatuses($crs, self::TRAINING_STATUSES),
            'golive' => $this->countByStatuses($crs, self::GOLIVE_STATUSES),
        ];

        $figmaTotalCr = $crs->count();
        $figmaDevCr = $statusCounts['develop'];
        $figmaUatCr = $statusCounts['sit'] + $statusCounts['uat'];
        $figmaGoLiveCr = $statusCounts['golive'];

        $normalizedRole = strtolower(trim($role));
        if ($normalizedRole === 'pm_head') {
            $normalizedRole = 'pmh';
        }

        $figmaNeedApprovalCr = match ($normalizedRole) {
            'presales' => $this->countByStatuses($crs, ['validated', 'disetujui', 'quotation']),
            'pmh' => $this->countByStatuses($crs, ['awaiting_pmh', 'review_pmh']),
            default => $this->countByStatuses($crs, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis']),
        };

        $roleMetrics = [
            'total' => $figmaTotalCr,
            'pending_pmh' => $this->countByStatuses($crs, ['awaiting_pmh', 'review_pmh']),
            'pending_golive' => $this->countByStatuses($crs, ['awaiting_golive_validation', 'training', 'uat', 'sit']),
            'approved' => $this->countByStatuses($crs, array_merge(
                ['validated', 'disetujui', 'quotation'],
                self::DEV_STATUSES,
                self::SIT_STATUSES,
                self::UAT_STATUSES,
                self::TRAINING_STATUSES,
                self::GOLIVE_STATUSES
            )),
            'rejected' => $this->countByStatuses($crs, array_merge(['revision_needed'], self::CANCELLED_STATUSES)),
            'in_dev' => $figmaDevCr,
        ];

        if ($normalizedRole === 'presales') {
            $notifPendingCount = $this->countByStatuses($crs, ['validated', 'disetujui', 'quotation']);
            $notifNeedVerifCount = 0;
            $notifDevCount = $figmaDevCr;
        } elseif ($normalizedRole === 'pmh') {
            $notifPendingCount = $this->countByStatuses($crs, ['awaiting_pmh', 'review_pmh']);
            $notifNeedVerifCount = 0;
            $notifDevCount = $figmaDevCr + $figmaUatCr;
        } else {
            $notifPendingCount = $this->countByStatuses($crs, ['diajukan', 'awaiting_pm', 'awaiting_pmh', 'review_pmh']);
            $notifNeedVerifCount = $this->countByStatuses($crs, ['analisa', 'analysis', 'dianalisis']);
            $notifDevCount = $figmaDevCr + $figmaUatCr;
        }

        [$pmMonthlyTrend, $trendPeriodLabel] = $this->buildMonthlyTrend($crs);
        [$dailyTrend, $pmRequestsToday, $pmRequestsYesterday] = $this->buildDailyTrend($crs);

        return compact(
            'statusCounts',
            'figmaTotalCr',
            'figmaNeedApprovalCr',
            'figmaDevCr',
            'figmaUatCr',
            'figmaGoLiveCr',
            'roleMetrics',
            'notifPendingCount',
            'notifNeedVerifCount',
            'notifDevCount',
            'pmMonthlyTrend',
            'trendPeriodLabel',
            'dailyTrend',
            'pmRequestsToday',
            'pmRequestsYesterday'
        );
    }

    private function scopedChangeRequests(?User $user, string $role): Collection
    {
        $normalizedRole = strtolower(trim($role));
        if ($normalizedRole === 'pm_head') {
            $normalizedRole = 'pmh';
        }

        $query = ChangeRequest::query()
            ->select(['id', 'status', 'client_id', 'user_id', 'pm_id', 'tanggal_pengajuan', 'berita_acara_date', 'created_at', 'updated_at'])
            ->whereRaw("LOWER(COALESCE(status, '')) != 'draft'");

        if (in_array($normalizedRole, ['pmh', 'presales'], true)) {
            $query->visibleForRole($normalizedRole);
        } elseif ($normalizedRole === 'client') {
            $clientId = optional($user?->clientPic)->client_id;
            if ($clientId) {
                $query->where('client_id', $clientId);
            } elseif ($user) {
                $query->where('user_id', $user->id);
            }
        }

        return $query->get();
    }

    private function countByStatuses(Collection $crs, array $statuses): int
    {
        return $crs->filter(function (ChangeRequest $cr) use ($statuses) {
            return in_array(strtolower((string) ($cr->status ?? '')), $statuses, true);
        })->count();
    }

    private function buildMonthlyTrend(Collection $crs): array
    {
        $startMonth = Carbon::now()->startOfMonth()->subMonths(5);
        $buckets = [];

        for ($i = 0; $i < 6; $i++) {
            $dt = $startMonth->copy()->addMonths($i);
            $key = $dt->format('Y-m');
            $buckets[$key] = [
                'month' => self::MONTH_NAMES[(int) $dt->month],
                'year' => $dt->year,
                'masuk' => 0,
                'keluar' => 0,
                'batal' => 0,
            ];
        }

        foreach ($crs as $cr) {
            $status = strtolower((string) ($cr->status ?? ''));
            $submittedAt = $cr->tanggal_pengajuan ? Carbon::parse($cr->tanggal_pengajuan) : $cr->created_at;
            if ($submittedAt && isset($buckets[$submittedAt->format('Y-m')])) {
                $buckets[$submittedAt->format('Y-m')]['masuk']++;
            }

            if (in_array($status, self::GOLIVE_STATUSES, true)) {
                $completedAt = $cr->berita_acara_date
                    ? Carbon::parse($cr->berita_acara_date)
                    : ($cr->updated_at ?: $cr->created_at);
                if ($completedAt && isset($buckets[$completedAt->format('Y-m')])) {
                    $buckets[$completedAt->format('Y-m')]['keluar']++;
                }
            }

            if (in_array($status, self::CANCELLED_STATUSES, true)) {
                $cancelledAt = $cr->updated_at ?: $cr->created_at;
                if ($cancelledAt && isset($buckets[$cancelledAt->format('Y-m')])) {
                    $buckets[$cancelledAt->format('Y-m')]['batal']++;
                }
            }
        }

        $trend = array_values($buckets);
        $first = $trend[0];
        $last = $trend[count($trend) - 1];
        $periodLabel = $first['year'] === $last['year']
            ? "{$first['month']} - {$last['month']} {$last['year']}"
            : "{$first['month']} {$first['year']} - {$last['month']} {$last['year']}";

        return [$trend, $periodLabel];
    }

    private function buildDailyTrend(Collection $crs): array
    {
        $today = Carbon::today();
        $yesterdayKey = Carbon::yesterday()->toDateString();
        $todayKey = $today->toDateString();

        $buckets = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $today->copy()->subDays($i);
            $dKey = $d->toDateString();
            $buckets[$dKey] = [
                'label' => $i === 0 ? 'Hari Ini' : ($i === 1 ? 'Kemarin' : $i . ' Hari Lalu'),
                'short_label' => $i === 0 ? 'Hari Ini' : ($i === 1 ? 'Kemarin' : $d->format('d/m')),
                'count' => 0,
            ];
        }

        $todayCount = 0;
        $yesterdayCount = 0;

        foreach ($crs as $cr) {
            $dt = $cr->tanggal_pengajuan ? Carbon::parse($cr->tanggal_pengajuan) : $cr->created_at;
            if (!$dt) {
                continue;
            }
            $dKey = $dt->toDateString();
            if (isset($buckets[$dKey])) {
                $buckets[$dKey]['count']++;
            }
            if ($dKey === $todayKey) {
                $todayCount++;
            } elseif ($dKey === $yesterdayKey) {
                $yesterdayCount++;
            }
        }

        return [array_values($buckets), $todayCount, $yesterdayCount];
    }

    /**
     * Siapkan data lengkap dashboard semi-manajerial dan operasional untuk Client.
     */
    public function getClientDashboardData(?User $user, ?int $projectId = null, ?string $year = null): array
    {
        $baseMetrics = $this->getMetrics($user, 'client');
        $client = $user?->clientPic?->client ?: $user?->client;
        $clientId = $client?->id;

        $baseQuery = ChangeRequest::query()
            ->with(['project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'invoices', 'client'])
            ->whereRaw("LOWER(COALESCE(status, '')) != 'draft'")
            ->latest('id');

        if ($clientId) {
            $baseQuery->where('client_id', $clientId);
        } elseif ($user) {
            $baseQuery->where('user_id', $user->id);
        }

        $allClientCrs = $baseQuery->get();

        $draftCount = ChangeRequest::query()
            ->whereRaw("LOWER(COALESCE(status, '')) = 'draft'")
            ->when($clientId, fn ($q) => $q->where('client_id', $clientId), fn ($q) => $user ? $q->where('user_id', $user->id) : $q)
            ->count();

        $clientProjects = $clientId
            ? Project::where('client_id', $clientId)->orderBy('nama_proyek')->get(['id', 'nama_proyek', 'kode_proyek', 'status', 'is_active'])
            : $allClientCrs->pluck('project')->filter()->unique('id')->sortBy('nama_proyek')->values();

        $availableYears = $allClientCrs
            ->map(fn (ChangeRequest $cr) => ($cr->tanggal_pengajuan ?: $cr->created_at)?->year)
            ->filter()
            ->push((int) Carbon::now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $selectedYear = ($year !== null && $year !== '' && $year !== 'all' && ctype_digit((string) $year))
            ? (int) $year
            : null;
        $selectedProjectId = $projectId ?: null;

        $filteredCrs = $allClientCrs->filter(function (ChangeRequest $cr) use ($selectedProjectId, $selectedYear) {
            if ($selectedProjectId && (int) $cr->project_id !== (int) $selectedProjectId) {
                return false;
            }
            if ($selectedYear) {
                $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
                if (!$dt || (int) $dt->year !== $selectedYear) {
                    return false;
                }
            }

            return true;
        })->values();

        $stageCounts = [
            'diajukan' => 0,
            'review_pm' => 0,
            'approval_pmh' => 0,
            'quotation' => 0,
            'develop' => 0,
            'sit' => 0,
            'uat' => 0,
            'training' => 0,
            'golive' => 0,
            'invoice' => 0,
            'selesai' => 0,
            'ditolak' => 0,
        ];
        $reviewSubCounts = [
            'review_pm' => 0,
            'approval_pmh' => 0,
            'revision' => 0,
            'quotation' => 0,
        ];

        $totalNilaiCr = 0.0;
        $totalTagihanTermin = 0.0;
        $totalPaidAmount = 0.0;
        $totalTerminCount = 0;
        $paidTerminCount = 0;
        $unpaidInvoicesCount = 0;
        $firstUnpaidCrId = null;
        $unpaidEntries = collect();
        $revisionCrs = collect();
        $upcomingOrOverdueCrs = collect();
        $today = Carbon::today();
        $soonLimit = Carbon::today()->addDays(14);

        $monitoringRows = $filteredCrs->map(function (ChangeRequest $cr) use (
            &$stageCounts,
            &$reviewSubCounts,
            &$totalNilaiCr,
            &$totalTagihanTermin,
            &$totalPaidAmount,
            &$totalTerminCount,
            &$paidTerminCount,
            &$unpaidInvoicesCount,
            &$firstUnpaidCrId,
            $unpaidEntries,
            $revisionCrs,
            $upcomingOrOverdueCrs,
            $today,
            $soonLimit
        ) {
            $statusKey = strtolower((string) ($cr->status ?? 'diajukan'));
            $invoices = $cr->invoices;
            $hasInvoices = $invoices->isNotEmpty();
            $paidInvoices = $invoices->filter(fn ($inv) => $inv->hasPaymentProof());
            $unpaidInvoices = $invoices->reject(fn ($inv) => $inv->hasPaymentProof());
            $allPaid = $hasInvoices && $unpaidInvoices->isEmpty();

            $lifecycleStage = $this->resolveClientLifecycleStage($statusKey, $hasInvoices, $allPaid);
            $stageCounts[$lifecycleStage]++;

            if (in_array($statusKey, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis'], true)) {
                $reviewSubCounts['review_pm']++;
            } elseif (in_array($statusKey, ['awaiting_pmh', 'review_pmh'], true)) {
                $reviewSubCounts['approval_pmh']++;
            } elseif ($statusKey === 'revision_needed') {
                $reviewSubCounts['revision']++;
                $revisionCrs->push($cr);
            } elseif (in_array($statusKey, ['validated', 'disetujui', 'quotation'], true)) {
                $reviewSubCounts['quotation']++;
            }

            $crValue = (float) ($cr->harga_penawaran ?? 0);
            $totalNilaiCr += $crValue;

            if ($hasInvoices) {
                foreach ($invoices as $inv) {
                    $nom = (float) ($inv->nominal ?? 0);
                    $totalTerminCount++;
                    $totalTagihanTermin += $nom;
                    if ($inv->hasPaymentProof()) {
                        $paidTerminCount++;
                        $totalPaidAmount += $nom;
                    } else {
                        $unpaidInvoicesCount++;
                        if ($firstUnpaidCrId === null) {
                            $firstUnpaidCrId = $cr->id;
                        }
                        $due = $inv->planned_payment_date ? Carbon::parse($inv->planned_payment_date) : null;
                        $unpaidEntries->push([
                            'change_request_id' => $cr->id,
                            'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                            'cr_title' => $cr->judul ?: 'Change Request',
                            'term_name' => $inv->term_name ?: 'Termin',
                            'nominal' => $nom,
                            'due_date' => $due,
                            'due_label' => $due
                                ? ($due->format('d') . ' ' . self::MONTH_NAMES[(int) $due->month] . ' ' . $due->year)
                                : 'Menunggu Jatuh Tempo',
                            'is_overdue' => $due ? $due->lt($today) : false,
                            'sort_key' => $due ? $due->timestamp : PHP_INT_MAX,
                        ]);
                    }
                }
            }

            $targetDate = $cr->target_selesai ? Carbon::parse($cr->target_selesai) : null;
            $isActiveStage = !in_array($lifecycleStage, ['selesai', 'ditolak'], true);
            $isOverdue = $isActiveStage && $targetDate && $targetDate->lt($today);
            $isSoon = $isActiveStage && $targetDate && !$isOverdue && $targetDate->lte($soonLimit);

            if ($isOverdue || $isSoon) {
                $upcomingOrOverdueCrs->push([
                    'cr' => $cr,
                    'target_date' => $targetDate,
                    'is_overdue' => $isOverdue,
                    'days_diff' => $today->diffInDays($targetDate, false),
                ]);
            }

            $pmNames = $cr->assignedPms()->map(fn ($pm) => $pm->pegawai?->nama_lengkap ?: $pm->name)->filter()->values();
            $pmLabel = $pmNames->isNotEmpty() ? $pmNames->implode(', ') : 'Menunggu Penugasan PM';

            $estimatedValue = $crValue > 0 ? $crValue : $cr->saranHargaPenawaran();
            $badge = $cr->statusBadgeConfig();
            $stageMeta = $this->clientLifecycleStageMeta($lifecycleStage);

            return [
                'id' => $cr->id,
                'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                'judul' => $cr->judul,
                'project_name' => $cr->project?->nama_proyek ?: '-',
                'project_id' => $cr->project_id,
                'pm_label' => $pmLabel,
                'prioritas' => strtolower((string) ($cr->prioritas ?? 'normal')),
                'status_key' => $statusKey,
                'status_text' => $badge['text'],
                'status_bg' => $badge['bg'],
                'status_color' => $badge['color'],
                'lifecycle_stage' => $lifecycleStage,
                'stage_label' => $stageMeta['label'],
                'stage_bg' => $stageMeta['bg'],
                'stage_color' => $stageMeta['color'],
                'progress_pct' => $this->resolveClientProgressPct($statusKey, $allPaid),
                'tanggal_pengajuan' => ($cr->tanggal_pengajuan ?: $cr->created_at)?->translatedFormat('d M Y') ?: '-',
                'target_selesai' => $targetDate?->translatedFormat('d M Y'),
                'is_overdue' => $isOverdue,
                'is_soon' => $isSoon,
                'harga_penawaran' => $crValue,
                'estimated_value' => $estimatedValue,
                'is_estimated' => $crValue <= 0 && $estimatedValue > 0,
                'invoice_total' => $invoices->count(),
                'invoice_paid' => $paidInvoices->count(),
                'unpaid_amount' => (float) $unpaidInvoices->sum('nominal'),
                'revision_note' => $cr->catatan_revisi ?: $cr->reject_reason,
                'can_edit' => in_array($statusKey, ['draft', 'revision_needed'], true),
            ];
        });

        $kpiSummary = [
            'total_pengajuan' => $filteredCrs->count(),
            'dalam_review' => $reviewSubCounts['review_pm'],
            'menunggu_approval' => $reviewSubCounts['approval_pmh'] + $reviewSubCounts['revision'] + $reviewSubCounts['quotation'],
            'revision_count' => $reviewSubCounts['revision'],
            'cr_berjalan' => $stageCounts['develop'] + $stageCounts['sit'] + $stageCounts['uat'] + $stageCounts['training'] + $stageCounts['golive'],
            'payment' => $stageCounts['invoice'],
            'closed' => $stageCounts['selesai'],
            'rejected' => $stageCounts['ditolak'],
            'total_nilai' => $totalNilaiCr,
            'total_nilai_compact' => $this->formatCompactRupiah($totalNilaiCr),
            'total_paid' => $totalPaidAmount,
            'total_outstanding' => max(0.0, $totalTagihanTermin - $totalPaidAmount),
            'unpaid_invoices_count' => $unpaidInvoicesCount,
            'draft_count' => $draftCount,
        ];

        $projectScopedCrs = $selectedProjectId
            ? $allClientCrs->where('project_id', $selectedProjectId)->values()
            : $allClientCrs;

        $monthlySeries = $this->buildClientMonthlyAnalytics($filteredCrs, $selectedYear);
        $trendPeriods = $this->buildClientTrendPeriods($filteredCrs, $projectScopedCrs, $selectedYear);

        $projectBreakdown = $this->buildClientProjectBreakdown($filteredCrs, $clientProjects);

        $actionCenter = [
            'total_items' => $revisionCrs->count() + ($unpaidInvoicesCount > 0 ? 1 : 0) + ($upcomingOrOverdueCrs->isNotEmpty() ? 1 : 0),
            'revision_count' => $revisionCrs->count(),
            'first_revision_cr' => $revisionCrs->first(),
            'unpaid_invoices_count' => $unpaidInvoicesCount,
            'outstanding_amount' => max(0.0, $totalTagihanTermin - $totalPaidAmount),
            'first_unpaid_cr_id' => $firstUnpaidCrId,
            'schedule_alerts_count' => $upcomingOrOverdueCrs->count(),
            'overdue_count' => $upcomingOrOverdueCrs->where('is_overdue', true)->count(),
            'nearest_schedule' => $upcomingOrOverdueCrs->sortBy('days_diff')->first(),
            'in_review_total' => $kpiSummary['dalam_review'] + $kpiSummary['menunggu_approval'],
            'review_sub' => $reviewSubCounts,
            'draft_count' => $draftCount,
        ];

        $totalOutstanding = max(0.0, $totalTagihanTermin - $totalPaidAmount);
        $paidPct = $totalTagihanTermin > 0
            ? (int) min(100, round(($totalPaidAmount / $totalTagihanTermin) * 100))
            : ($totalTerminCount > 0 && $paidTerminCount === $totalTerminCount ? 100 : 0);

        $sortedUnpaid = $unpaidEntries->sortBy('sort_key')->values();
        $paymentSummary = [
            'total_billed' => $totalTagihanTermin,
            'total_billed_compact' => $this->formatCompactRupiah($totalTagihanTermin),
            'total_paid' => $totalPaidAmount,
            'total_outstanding' => $totalOutstanding,
            'total_termin' => $totalTerminCount,
            'paid_termin' => $paidTerminCount,
            'unpaid_termin' => $unpaidInvoicesCount,
            'paid_pct' => $paidPct,
            'unpaid_pct' => $totalTagihanTermin > 0 ? max(0, 100 - $paidPct) : 0,
            'nearest_due' => $sortedUnpaid->first(),
            'upcoming_unpaid' => $sortedUnpaid->take(2)->all(),
        ];

        $recentUpdates = $this->buildClientRecentUpdates($filteredCrs);

        return array_merge($baseMetrics, [
            'clientCompany' => $client?->company ?: ($user?->name ?: 'Klien'),
            'clientProjects' => $clientProjects,
            'availableYears' => $availableYears,
            'selectedProjectId' => $selectedProjectId,
            'selectedYear' => $selectedYear ? (string) $selectedYear : 'all',
            'kpiSummary' => $kpiSummary,
            'stageCounts' => $stageCounts,
            'reviewSubCounts' => $reviewSubCounts,
            'monthlySeries' => $monthlySeries,
            'trendPeriods' => $trendPeriods,
            'projectBreakdown' => $projectBreakdown,
            'actionCenter' => $actionCenter,
            'paymentSummary' => $paymentSummary,
            'recentUpdates' => $recentUpdates,
            'monitoringRows' => $monitoringRows,
        ]);
    }

    private function resolveClientLifecycleStage(string $statusKey, bool $hasInvoices, bool $allPaid): string
    {
        if (in_array($statusKey, self::CANCELLED_STATUSES, true)) {
            return 'ditolak';
        }
        if ($statusKey === 'selesai' || (in_array($statusKey, ['golive', 'go-live', 'go_live', 'invoicing'], true) && $allPaid)) {
            return 'selesai';
        }
        if ($statusKey === 'invoicing' || (in_array($statusKey, ['golive', 'go-live', 'go_live'], true) && $hasInvoices && !$allPaid)) {
            return 'invoice';
        }
        if (in_array($statusKey, ['golive', 'go-live', 'go_live'], true)) {
            return 'golive';
        }
        if (in_array($statusKey, self::TRAINING_STATUSES, true)) {
            return 'training';
        }
        if ($statusKey === 'uat') {
            return 'uat';
        }
        if ($statusKey === 'sit') {
            return 'sit';
        }
        if (in_array($statusKey, self::DEV_STATUSES, true)) {
            return 'develop';
        }
        if (in_array($statusKey, ['validated', 'disetujui', 'quotation', 'presales_review'], true)) {
            return 'quotation';
        }
        if (in_array($statusKey, ['awaiting_pmh', 'review_pmh', 'revision_needed'], true)) {
            return 'approval_pmh';
        }
        if (in_array($statusKey, ['awaiting_pm', 'analisa', 'analysis', 'dianalisis'], true)) {
            return 'review_pm';
        }

        return 'diajukan';
    }

    private function clientLifecycleStageMeta(string $stage): array
    {
        return match ($stage) {
            'review_pm' => ['label' => 'Review PM', 'bg' => '#DBEAFE', 'color' => '#2563EB'],
            'approval_pmh' => ['label' => 'Approval PM Head', 'bg' => '#E0E7FF', 'color' => '#4F46E5'],
            'quotation' => ['label' => 'Quotation', 'bg' => '#FEF9C3', 'color' => '#CA8A04'],
            'develop' => ['label' => 'Develop', 'bg' => '#EDE9FE', 'color' => '#7C3AED'],
            'sit' => ['label' => 'SIT', 'bg' => '#FCE7F3', 'color' => '#DB2777'],
            'uat' => ['label' => 'UAT', 'bg' => '#FEF3C7', 'color' => '#D97706'],
            'training' => ['label' => 'Training', 'bg' => '#CCFBF1', 'color' => '#0F766E'],
            'golive' => ['label' => 'Go-Live', 'bg' => '#D1FAE5', 'color' => '#059669'],
            'invoice' => ['label' => 'Invoice', 'bg' => '#CFFAFE', 'color' => '#0891B2'],
            'selesai' => ['label' => 'Selesai', 'bg' => '#DCFCE7', 'color' => '#15803D'],
            'ditolak' => ['label' => 'Ditolak', 'bg' => '#FEE2E2', 'color' => '#DC2626'],
            default => ['label' => 'Diajukan', 'bg' => '#FEF3C7', 'color' => '#D97706'],
        };
    }

    private function resolveClientProgressPct(string $statusKey, bool $allPaid): int
    {
        if ($statusKey === 'selesai' || $allPaid) {
            return 100;
        }
        if (in_array($statusKey, self::CANCELLED_STATUSES, true)) {
            return 0;
        }

        return match ($statusKey) {
            'diajukan', 'draft' => 14,
            'awaiting_pm', 'analisa', 'analysis', 'dianalisis' => 25,
            'awaiting_pmh', 'review_pmh', 'revision_needed' => 35,
            'validated', 'disetujui', 'quotation' => 45,
            'development', 'develop', 'dikerjakan' => 58,
            'sit' => 70,
            'uat' => 80,
            'training', 'deploying', 'awaiting_golive_validation' => 88,
            'golive', 'go-live', 'go_live', 'invoicing' => 94,
            default => 14,
        };
    }

    private function buildClientMonthlyAnalytics(Collection $crs, ?int $selectedYear): array
    {
        if ($selectedYear) {
            $endMonth = Carbon::create($selectedYear, 12, 1)->startOfMonth();
            $h1Count = $crs->filter(function (ChangeRequest $cr) {
                $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
                return $dt && (int) $dt->month <= 6;
            })->count();
            $h2Count = $crs->count() - $h1Count;
            if ($h1Count > 0 && $h2Count === 0) {
                $endMonth = Carbon::create($selectedYear, 6, 1)->startOfMonth();
            }
        } else {
            $latestCrDate = $crs->map(fn (ChangeRequest $cr) => $cr->tanggal_pengajuan ?: $cr->created_at)->filter()->max();
            $endMonth = ($latestCrDate && $latestCrDate->gt(Carbon::now()) ? $latestCrDate : Carbon::now())->copy()->startOfMonth();
        }

        $startMonth = $endMonth->copy()->subMonths(5);
        $buckets = [];
        for ($i = 0; $i < 6; $i++) {
            $dt = $startMonth->copy()->addMonths($i);
            $key = $dt->format('Y-m');
            $buckets[$key] = [
                'key' => $key,
                'month' => self::MONTH_NAMES[(int) $dt->month],
                'full_label' => self::MONTH_NAMES[(int) $dt->month] . ' ' . $dt->year,
                'count' => 0,
                'value' => 0.0,
                'value_juta' => 0.0,
            ];
        }

        foreach ($crs as $cr) {
            $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
            if (!$dt) {
                continue;
            }
            $key = $dt->format('Y-m');
            if (isset($buckets[$key])) {
                $buckets[$key]['count']++;
                $buckets[$key]['value'] += (float) ($cr->harga_penawaran ?? 0);
            }
        }

        foreach ($buckets as &$b) {
            $b['value_juta'] = round($b['value'] / 1000000, 1);
        }

        return array_values($buckets);
    }

    /**
     * Bangun seri tren Harian, Mingguan, Bulanan, dan Tahunan untuk grafik klien.
     */
    private function buildClientTrendPeriods(Collection $filteredCrs, Collection $projectScopedCrs, ?int $selectedYear): array
    {
        $latestFilteredDate = $filteredCrs
            ->map(fn (ChangeRequest $cr) => $cr->tanggal_pengajuan ?: $cr->created_at)
            ->filter()
            ->max();

        $anchorDate = Carbon::today();
        if ($selectedYear && $selectedYear !== (int) Carbon::now()->year) {
            $anchorDate = $latestFilteredDate
                ? $latestFilteredDate->copy()->startOfDay()
                : Carbon::create($selectedYear, 12, 31)->startOfDay();
        } elseif ($latestFilteredDate && $latestFilteredDate->gt($anchorDate)) {
            $anchorDate = $latestFilteredDate->copy()->startOfDay();
        }

        // 1. Harian (7 hari terakhir)
        $dailyBuckets = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $anchorDate->copy()->subDays($i);
            $key = $d->toDateString();
            $dailyBuckets[$key] = [
                'key' => $key,
                'label' => $d->format('d') . ' ' . self::MONTH_NAMES[(int) $d->month],
                'full_label' => $d->format('d') . ' ' . self::MONTH_NAMES[(int) $d->month] . ' ' . $d->year,
                'count' => 0,
                'value' => 0.0,
                'value_juta' => 0.0,
            ];
        }
        $dailySeries = $this->aggregateCrsIntoBuckets(
            $filteredCrs,
            $dailyBuckets,
            fn (Carbon $dt) => $dt->toDateString()
        );

        // 2. Mingguan (6 minggu terakhir)
        $anchorWeekStart = $anchorDate->copy()->startOfWeek(Carbon::MONDAY);
        $weeklyBuckets = [];
        for ($i = 5; $i >= 0; $i--) {
            $ws = $anchorWeekStart->copy()->subWeeks($i);
            $we = $ws->copy()->endOfWeek(Carbon::SUNDAY);
            $key = $ws->toDateString();
            $weeklyBuckets[$key] = [
                'key' => $key,
                'label' => $ws->format('d') . ' ' . self::MONTH_NAMES[(int) $ws->month],
                'full_label' => 'Minggu ' . $ws->format('d/m') . '–' . $we->format('d/m/Y'),
                'count' => 0,
                'value' => 0.0,
                'value_juta' => 0.0,
            ];
        }
        $weeklySeries = $this->aggregateCrsIntoBuckets(
            $filteredCrs,
            $weeklyBuckets,
            fn (Carbon $dt) => $dt->copy()->startOfWeek(Carbon::MONDAY)->toDateString()
        );

        // 3. Bulanan (6 bulan)
        $monthlySeries = array_map(function ($item) {
            return [
                'key' => $item['key'],
                'label' => $item['month'],
                'full_label' => $item['full_label'],
                'count' => $item['count'],
                'value' => $item['value'],
                'value_juta' => $item['value_juta'],
            ];
        }, $this->buildClientMonthlyAnalytics($filteredCrs, $selectedYear));

        // 4. Tahunan (5 tahun terakhir lintas tahun untuk proyek terpilih)
        $currentYear = (int) Carbon::now()->year;
        $maxCrYear = (int) ($projectScopedCrs
            ->map(fn (ChangeRequest $cr) => ($cr->tanggal_pengajuan ?: $cr->created_at)?->year)
            ->filter()
            ->max() ?? $currentYear);
        $endYear = max($currentYear, $maxCrYear);
        $yearlyBuckets = [];
        for ($yr = $endYear - 4; $yr <= $endYear; $yr++) {
            $key = (string) $yr;
            $yearlyBuckets[$key] = [
                'key' => $key,
                'label' => $key,
                'full_label' => 'Tahun ' . $key,
                'count' => 0,
                'value' => 0.0,
                'value_juta' => 0.0,
            ];
        }
        $yearlySeries = $this->aggregateCrsIntoBuckets(
            $projectScopedCrs,
            $yearlyBuckets,
            fn (Carbon $dt) => (string) $dt->year
        );

        $summarize = function (array $items, string $subtitle) {
            $totalVal = array_sum(array_column($items, 'value'));
            $totalCnt = array_sum(array_column($items, 'count'));

            return [
                'subtitle' => $subtitle,
                'total_count' => $totalCnt,
                'total_value' => $totalVal,
                'total_value_compact' => $this->formatCompactRupiah((float) $totalVal),
                'items' => $items,
            ];
        };

        return [
            'daily' => $summarize($dailySeries, '7 Hari Terakhir'),
            'weekly' => $summarize($weeklySeries, '6 Minggu Terakhir'),
            'monthly' => $summarize($monthlySeries, '6 Bulan Terakhir'),
            'yearly' => $summarize($yearlySeries, '5 Tahun Terakhir'),
        ];
    }

    private function aggregateCrsIntoBuckets(Collection $crs, array $buckets, callable $keyResolver): array
    {
        foreach ($crs as $cr) {
            $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
            if (!$dt) {
                continue;
            }
            $carbonDt = $dt instanceof Carbon ? $dt : Carbon::parse($dt);
            $key = $keyResolver($carbonDt);
            if (isset($buckets[$key])) {
                $buckets[$key]['count']++;
                $buckets[$key]['value'] += (float) ($cr->harga_penawaran ?? 0);
            }
        }

        foreach ($buckets as &$b) {
            $b['value_juta'] = round($b['value'] / 1000000, 1);
        }

        return array_values($buckets);
    }

    private function buildClientProjectBreakdown(Collection $crs, Collection $clientProjects): array
    {
        $counts = $crs->groupBy('project_id')->map(fn ($group) => [
            'count' => $group->count(),
            'active_count' => $group->reject(fn (ChangeRequest $cr) => $cr->isFinished() || in_array(strtolower((string) $cr->status), self::CANCELLED_STATUSES, true))->count(),
            'value' => (float) $group->sum('harga_penawaran'),
        ]);

        $items = $clientProjects->map(function ($project) use ($counts) {
            $stat = $counts->get($project->id, ['count' => 0, 'active_count' => 0, 'value' => 0.0]);
            return [
                'project_id' => $project->id,
                'name' => $project->nama_proyek,
                'count' => $stat['count'],
                'active_count' => $stat['active_count'],
                'value' => $stat['value'],
                'value_compact' => $this->formatCompactRupiah($stat['value']),
            ];
        })->sortByDesc('count')->values();

        $maxCount = max(1, (int) ($items->max('count') ?? 0));

        return $items->take(5)->map(function ($item) use ($maxCount) {
            $item['width_pct'] = $item['count'] > 0 ? max(8, (int) round(($item['count'] / $maxCount) * 100)) : 0;
            return $item;
        })->values()->all();
    }

    private function buildClientRecentUpdates(Collection $crs): array
    {
        if ($crs->isEmpty()) {
            return [];
        }

        $crMap = $crs->keyBy('id');
        $updates = collect();
        $seenCrIds = [];

        $formatIndoTime = function ($dt): string {
            if (!$dt) {
                return '-';
            }
            $c = $dt instanceof Carbon ? $dt : Carbon::parse($dt);

            return $c->format('d') . ' ' . (self::MONTH_NAMES[(int) $c->month] ?? $c->format('M')) . ', ' . $c->format('H:i');
        };

        if (Schema::hasTable('change_request_status_logs')) {
            $logs = ChangeRequestStatusLog::with('user')
                ->whereIn('change_request_id', $crMap->keys()->all())
                ->latest('created_at')
                ->latest('id')
                ->take(20)
                ->get();

            foreach ($logs as $log) {
                $cr = $crMap->get($log->change_request_id);
                if (!$cr || isset($seenCrIds[$cr->id])) {
                    continue;
                }
                $seenCrIds[$cr->id] = true;
                $toKey = strtolower((string) $log->to_status);
                $badge = $this->clientFriendlyStatusMeta($toKey);
                $updates->push([
                    'cr_id' => $cr->id,
                    'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                    'judul' => $cr->judul,
                    'status_label' => $badge['label'],
                    'dot_color' => $badge['color'],
                    'time_label' => $formatIndoTime($log->created_at),
                ]);
                if ($updates->count() >= 3) {
                    break;
                }
            }
        }

        if ($updates->count() < 3) {
            foreach ($crs->sortByDesc('updated_at') as $cr) {
                if (isset($seenCrIds[$cr->id])) {
                    continue;
                }
                $seenCrIds[$cr->id] = true;
                $statusKey = strtolower((string) ($cr->status ?? 'diajukan'));
                $badge = $this->clientFriendlyStatusMeta($cr->isFinished() ? 'selesai' : $statusKey);
                $dt = $cr->updated_at ?: $cr->created_at;
                $updates->push([
                    'cr_id' => $cr->id,
                    'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                    'judul' => $cr->judul,
                    'status_label' => $badge['label'],
                    'dot_color' => $badge['color'],
                    'time_label' => $formatIndoTime($dt),
                ]);
                if ($updates->count() >= 3) {
                    break;
                }
            }
        }

        return $updates->take(3)->values()->all();
    }

    private function clientFriendlyStatusMeta(string $statusKey): array
    {
        return match ($statusKey) {
            'diajukan' => ['label' => 'CR Baru Diajukan', 'color' => '#D97706'],
            'awaiting_pm', 'analisa', 'analysis', 'dianalisis' => ['label' => 'Sedang di-Review PM', 'color' => '#2563EB'],
            'awaiting_pmh', 'review_pmh' => ['label' => 'Menunggu Approval Internal', 'color' => '#4F46E5'],
            'revision_needed' => ['label' => 'Perlu Revisi dari Anda', 'color' => '#EA580C'],
            'validated', 'disetujui', 'quotation', 'presales_review' => ['label' => 'Penawaran / Quotation Disiapkan', 'color' => '#CA8A04'],
            'development', 'develop', 'dikerjakan' => ['label' => 'Masuk Tahap Develop', 'color' => '#7C3AED'],
            'sit' => ['label' => 'Masuk Tahap SIT', 'color' => '#DB2777'],
            'uat' => ['label' => 'Siap Pengujian UAT', 'color' => '#D97706'],
            'training', 'deploying', 'awaiting_golive_validation' => ['label' => 'Tahap Training', 'color' => '#0F766E'],
            'golive', 'go-live', 'go_live' => ['label' => 'Sudah Go-Live', 'color' => '#059669'],
            'invoicing' => ['label' => 'Masuk Tahap Penagihan', 'color' => '#0891B2'],
            'selesai' => ['label' => 'CR Selesai & Lunas', 'color' => '#15803D'],
            'ditolak', 'dibatalkan', 'cancelled' => ['label' => 'Pengajuan Ditolak', 'color' => '#DC2626'],
            default => ['label' => ucfirst(str_replace('_', ' ', $statusKey)), 'color' => '#64748B'],
        };
    }

    private function formatCompactRupiah(float $amount): string
    {
        if ($amount >= 1_000_000_000) {
            return 'Rp ' . rtrim(rtrim(number_format($amount / 1_000_000_000, 2, ',', '.'), '0'), ',') . ' Miliar';
        }
        if ($amount >= 1_000_000) {
            return 'Rp ' . rtrim(rtrim(number_format($amount / 1_000_000, 1, ',', '.'), '0'), ',') . ' Juta';
        }

        return 'Rp ' . number_format($amount, 0, ',', '.');
    }

    /**
     * Siapkan data lengkap dashboard manajerial dan operasional untuk Presales.
     */
    public function getPresalesDashboardData(?User $user, ?int $clientId = null, ?int $projectId = null, ?string $year = null): array
    {
        $baseMetrics = $this->getMetrics($user, 'presales');

        $allPresalesCrs = ChangeRequest::query()
            ->with(['client', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'invoices', 'grs'])
            ->visibleForRole('presales')
            ->latest('id')
            ->get();

        $clientIdsInPipeline = $allPresalesCrs->pluck('client_id')->filter()->unique()->values();
        $clients = $clientIdsInPipeline->isNotEmpty()
            ? Client::whereIn('id', $clientIdsInPipeline)->orderBy('company')->get(['id', 'company'])
            : Client::orderBy('company')->get(['id', 'company']);

        $selectedClientId = $clientId ?: null;
        $selectedProjectId = $projectId ?: null;

        $projectsQuery = Project::query()->orderBy('nama_proyek');
        if ($selectedClientId) {
            $projectsQuery->where('client_id', $selectedClientId);
        } elseif ($clientIdsInPipeline->isNotEmpty()) {
            $projectsQuery->whereIn('id', $allPresalesCrs->pluck('project_id')->filter()->unique()->all());
        }
        $projects = $projectsQuery->get(['id', 'client_id', 'nama_proyek']);

        $availableYears = $allPresalesCrs
            ->map(fn (ChangeRequest $cr) => ($cr->tanggal_pengajuan ?: $cr->created_at)?->year)
            ->filter()
            ->push((int) Carbon::now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $selectedYear = ($year !== null && $year !== '' && $year !== 'all' && ctype_digit((string) $year))
            ? (int) $year
            : null;

        $filteredCrs = $allPresalesCrs->filter(function (ChangeRequest $cr) use ($selectedClientId, $selectedProjectId, $selectedYear) {
            if ($selectedClientId && (int) $cr->client_id !== (int) $selectedClientId) {
                return false;
            }
            if ($selectedProjectId && (int) $cr->project_id !== (int) $selectedProjectId) {
                return false;
            }
            if ($selectedYear) {
                $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
                if (!$dt || (int) $dt->year !== $selectedYear) {
                    return false;
                }
            }

            return true;
        })->values();

        $stageCounts = [
            'quotation' => 0,
            'develop' => 0,
            'sit' => 0,
            'uat' => 0,
            'training' => 0,
            'golive' => 0,
            'invoice' => 0,
            'selesai' => 0,
        ];

        $totalPenawaran = 0.0;
        $totalTagihanTermin = 0.0;
        $totalPaidAmount = 0.0;
        $totalTerminCount = 0;
        $paidTerminCount = 0;
        $unpaidTerminCount = 0;
        $unpaidEntries = collect();
        $needQuotationList = collect();
        $needGrBillingList = collect();
        $today = Carbon::today();

        $monitoringRows = $filteredCrs->map(function (ChangeRequest $cr) use (
            &$stageCounts,
            &$totalPenawaran,
            &$totalTagihanTermin,
            &$totalPaidAmount,
            &$totalTerminCount,
            &$paidTerminCount,
            &$unpaidTerminCount,
            $unpaidEntries,
            $needQuotationList,
            $needGrBillingList,
            $today
        ) {
            $statusKey = strtolower((string) ($cr->status ?? 'validated'));
            $invoices = $cr->invoices;
            $hasInvoices = $invoices->isNotEmpty();
            $paidInvoices = $invoices->filter(fn ($inv) => $inv->hasPaymentProof());
            $unpaidInvoices = $invoices->reject(fn ($inv) => $inv->hasPaymentProof());
            $allPaid = $hasInvoices && $unpaidInvoices->isEmpty();

            $lifecycleStage = $this->resolveClientLifecycleStage($statusKey, $hasInvoices, $allPaid);
            if (isset($stageCounts[$lifecycleStage])) {
                $stageCounts[$lifecycleStage]++;
            }

            $harga = (float) ($cr->harga_penawaran ?? 0);
            $estimasiSaran = $cr->saranHargaPenawaran();
            $totalPenawaran += $harga;
            $totalMandays = (int) ($cr->mindesk_analisis ?? 0) + (int) ($cr->mindesk_development ?? 0) + (int) ($cr->mindesk_testing ?? 0);

            if (in_array($statusKey, ['validated', 'disetujui', 'quotation', 'presales_review'], true) && !$cr->isQuotationLocked()) {
                $needQuotationList->push([
                    'id' => $cr->id,
                    'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                    'judul' => $cr->judul,
                    'company' => $cr->client?->company ?: '-',
                    'mandays' => $totalMandays,
                    'saran_harga' => $estimasiSaran,
                    'prioritas' => strtolower((string) ($cr->prioritas ?? 'normal')),
                ]);
            }

            $crMissingGrCount = 0;
            if ($hasInvoices) {
                foreach ($invoices as $idx => $inv) {
                    $nom = (float) ($inv->nominal ?? 0);
                    $totalTerminCount++;
                    $totalTagihanTermin += $nom;
                    if ($inv->hasPaymentProof()) {
                        $paidTerminCount++;
                        $totalPaidAmount += $nom;
                    } else {
                        $unpaidTerminCount++;
                        if (!$inv->hasUploadedGr()) {
                            $crMissingGrCount++;
                        }
                        $due = $inv->planned_payment_date ? Carbon::parse($inv->planned_payment_date) : null;
                        $unpaidEntries->push([
                            'change_request_id' => $cr->id,
                            'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                            'cr_title' => $cr->judul ?: 'Change Request',
                            'company' => $cr->client?->company ?: '-',
                            'term_name' => 'Termin ' . ($idx + 1),
                            'nominal' => $nom,
                            'has_gr' => $inv->hasUploadedGr(),
                            'due_date' => $due,
                            'due_label' => $due
                                ? ($due->format('d') . ' ' . self::MONTH_NAMES[(int) $due->month] . ' ' . $due->year)
                                : 'Menunggu GR / Invoice',
                            'is_overdue' => $due ? $due->lt($today) : false,
                            'sort_key' => $due ? $due->timestamp : PHP_INT_MAX,
                        ]);
                    }
                }
            }

            if (in_array($lifecycleStage, ['golive', 'invoice'], true) && $crMissingGrCount > 0) {
                $needGrBillingList->push([
                    'id' => $cr->id,
                    'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                    'judul' => $cr->judul,
                    'company' => $cr->client?->company ?: '-',
                    'missing_gr_count' => $crMissingGrCount,
                ]);
            }

            $pmNames = $cr->assignedPms()->map(fn ($pm) => $pm->pegawai?->nama_lengkap ?: $pm->name)->filter()->values();
            $pmLabel = $pmNames->isNotEmpty() ? $pmNames->implode(', ') : '-';
            $badge = $cr->statusBadgeConfig();
            $stageMeta = $this->clientLifecycleStageMeta($lifecycleStage);

            $needsQuotation = in_array($statusKey, ['validated', 'disetujui', 'quotation', 'presales_review'], true);
            $isPaymentFocus = in_array($lifecycleStage, ['golive', 'invoice'], true);

            return [
                'id' => $cr->id,
                'kode_cr' => $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT)),
                'judul' => $cr->judul,
                'company' => $cr->client?->company ?: '-',
                'project_name' => $cr->project?->nama_proyek ?: '-',
                'pm_label' => $pmLabel,
                'prioritas' => strtolower((string) ($cr->prioritas ?? 'normal')),
                'status_key' => $statusKey,
                'status_text' => $badge['text'],
                'status_bg' => $badge['bg'],
                'status_color' => $badge['color'],
                'lifecycle_stage' => $lifecycleStage,
                'stage_label' => $stageMeta['label'],
                'stage_bg' => $stageMeta['bg'],
                'stage_color' => $stageMeta['color'],
                'progress_pct' => $this->resolveClientProgressPct($statusKey, $allPaid),
                'tanggal_pengajuan' => ($cr->tanggal_pengajuan ?: $cr->created_at)?->translatedFormat('d M Y') ?: '-',
                'harga_penawaran' => $harga,
                'saran_harga' => $estimasiSaran,
                'total_mandays' => $totalMandays,
                'invoice_total' => $invoices->count(),
                'invoice_paid' => $paidInvoices->count(),
                'unpaid_amount' => (float) $unpaidInvoices->sum('nominal'),
                'needs_quotation' => $needsQuotation,
                'default_tab' => $needsQuotation ? 'quotation' : ($isPaymentFocus ? 'payment' : 'detail'),
                'cta_label' => $needsQuotation ? 'Quotation' : ($isPaymentFocus ? 'Pembayaran' : 'Detail'),
            ];
        });

        $totalOutstanding = max(0.0, $totalTagihanTermin - $totalPaidAmount);
        $paidPct = $totalTagihanTermin > 0
            ? (int) min(100, round(($totalPaidAmount / $totalTagihanTermin) * 100))
            : ($totalTerminCount > 0 && $paidTerminCount === $totalTerminCount ? 100 : 0);

        $kpiSummary = [
            'total_pipeline' => $filteredCrs->count(),
            'menunggu_quotation' => $stageCounts['quotation'],
            'total_nilai' => $totalPenawaran,
            'total_nilai_compact' => $this->formatCompactRupiah($totalPenawaran),
            'total_paid' => $totalPaidAmount,
            'total_paid_compact' => $this->formatCompactRupiah($totalPaidAmount),
            'total_outstanding' => $totalOutstanding,
            'total_outstanding_compact' => $this->formatCompactRupiah($totalOutstanding),
            'unpaid_termin' => $unpaidTerminCount,
            'paid_termin' => $paidTerminCount,
            'total_termin' => $totalTerminCount,
            'paid_pct' => $paidPct,
        ];

        $scopedWithoutYear = $allPresalesCrs->filter(function (ChangeRequest $cr) use ($selectedClientId, $selectedProjectId) {
            if ($selectedClientId && (int) $cr->client_id !== (int) $selectedClientId) {
                return false;
            }
            if ($selectedProjectId && (int) $cr->project_id !== (int) $selectedProjectId) {
                return false;
            }
            return true;
        })->values();

        $offerTrendPeriods = $this->buildClientTrendPeriods($filteredCrs, $scopedWithoutYear, $selectedYear);
        $paymentTrendPeriods = $this->buildPresalesCashInPeriods($filteredCrs, $scopedWithoutYear, $selectedYear);

        // Breakdown Pipeline per Klien
        $clientStats = $filteredCrs->groupBy('client_id')->map(function (Collection $group) {
            $first = $group->first();
            $val = (float) $group->sum('harga_penawaran');
            $outstanding = (float) $group->sum(fn (ChangeRequest $cr) => $cr->invoices->reject(fn ($i) => $i->hasPaymentProof())->sum('nominal'));
            return [
                'client_id' => $first->client_id,
                'company' => $first->client?->company ?: 'Klien Lainnya',
                'count' => $group->count(),
                'value' => $val,
                'value_compact' => $this->formatCompactRupiah($val),
                'outstanding' => $outstanding,
                'outstanding_compact' => $this->formatCompactRupiah($outstanding),
            ];
        })->sortByDesc('value')->values();
        $maxClientVal = max(1.0, (float) ($clientStats->max('value') ?? 0));
        $clientBreakdown = $clientStats->take(5)->map(function ($item) use ($maxClientVal) {
            $item['width_pct'] = $item['value'] > 0
                ? max(10, (int) round(($item['value'] / $maxClientVal) * 100))
                : ($item['count'] > 0 ? 15 : 0);
            return $item;
        })->all();

        $sortedUnpaid = $unpaidEntries->sortBy('sort_key')->values();
        $paymentSummary = [
            'total_billed' => $totalTagihanTermin,
            'total_billed_compact' => $this->formatCompactRupiah($totalTagihanTermin),
            'total_paid' => $totalPaidAmount,
            'total_outstanding' => $totalOutstanding,
            'total_termin' => $totalTerminCount,
            'paid_termin' => $paidTerminCount,
            'unpaid_termin' => $unpaidTerminCount,
            'paid_pct' => $paidPct,
            'unpaid_pct' => $totalTagihanTermin > 0 ? max(0, 100 - $paidPct) : 0,
            'upcoming_unpaid' => $sortedUnpaid->take(3)->all(),
        ];

        return array_merge($baseMetrics, [
            'clients' => $clients,
            'projects' => $projects,
            'availableYears' => $availableYears,
            'selectedClientId' => $selectedClientId,
            'selectedProjectId' => $selectedProjectId,
            'selectedYear' => $selectedYear ? (string) $selectedYear : 'all',
            'kpiSummary' => $kpiSummary,
            'stageCounts' => $stageCounts,
            'offerTrendPeriods' => $offerTrendPeriods,
            'paymentTrendPeriods' => $paymentTrendPeriods,
            'clientBreakdown' => $clientBreakdown,
            'paymentSummary' => $paymentSummary,
            'needQuotationList' => $needQuotationList->take(3)->values()->all(),
            'needGrBillingList' => $needGrBillingList->take(2)->values()->all(),
            'overdueInvoicesCount' => $unpaidEntries->where('is_overdue', true)->count(),
            'firstOverdueEntry' => $sortedUnpaid->firstWhere('is_overdue', true),
            'monitoringRows' => $monitoringRows,
        ]);
    }

    /**
     * Bangun tren pembayaran masuk (Cash In) Harian/Mingguan/Bulanan/Tahunan untuk dashboard Presales.
     */
    private function buildPresalesCashInPeriods(Collection $filteredCrs, Collection $allPeriodCrs, ?int $selectedYear): array
    {
        $extractPaidEvents = function (Collection $crs): Collection {
            $events = collect();
            foreach ($crs as $cr) {
                foreach ($cr->invoices as $inv) {
                    if (!$inv->hasPaymentProof()) {
                        continue;
                    }
                    $dt = $inv->actual_payment_date ?: ($inv->updated_at ?: $inv->created_at);
                    $events->push([
                        'date' => $dt ? Carbon::parse($dt) : Carbon::now(),
                        'nominal' => (float) ($inv->nominal ?? 0),
                    ]);
                }
            }
            return $events;
        };

        $filteredEvents = $extractPaidEvents($filteredCrs);
        $yearlyEvents = $extractPaidEvents($allPeriodCrs);

        $latestDate = $filteredEvents->pluck('date')->max();
        $anchorDate = Carbon::today();
        if ($selectedYear && $selectedYear !== (int) Carbon::now()->year) {
            $anchorDate = $latestDate ? $latestDate->copy()->startOfDay() : Carbon::create($selectedYear, 12, 31)->startOfDay();
        } elseif ($latestDate && $latestDate->gt($anchorDate)) {
            $anchorDate = $latestDate->copy()->startOfDay();
        }

        $aggregateEvents = function (Collection $events, array $buckets, callable $keyResolver): array {
            foreach ($events as $ev) {
                $key = $keyResolver($ev['date']);
                if (isset($buckets[$key])) {
                    $buckets[$key]['count']++;
                    $buckets[$key]['value'] += $ev['nominal'];
                }
            }
            foreach ($buckets as &$b) {
                $b['value_juta'] = round($b['value'] / 1000000, 1);
            }
            $items = array_values($buckets);
            $totalVal = array_sum(array_column($items, 'value'));
            return [
                'total_value' => $totalVal,
                'total_value_compact' => $this->formatCompactRupiah((float) $totalVal),
                'items' => $items,
            ];
        };

        // Harian
        $dailyBuckets = [];
        for ($i = 6; $i >= 0; $i--) {
            $d = $anchorDate->copy()->subDays($i);
            $k = $d->toDateString();
            $dailyBuckets[$k] = ['label' => $d->format('d') . ' ' . self::MONTH_NAMES[(int) $d->month], 'full_label' => $d->format('d') . ' ' . self::MONTH_NAMES[(int) $d->month] . ' ' . $d->year, 'count' => 0, 'value' => 0.0, 'value_juta' => 0.0];
        }
        $daily = $aggregateEvents($filteredEvents, $dailyBuckets, fn (Carbon $dt) => $dt->toDateString());
        $daily['subtitle'] = '7 Hari Terakhir';

        // Mingguan
        $anchorWeek = $anchorDate->copy()->startOfWeek(Carbon::MONDAY);
        $weeklyBuckets = [];
        for ($i = 5; $i >= 0; $i--) {
            $ws = $anchorWeek->copy()->subWeeks($i);
            $we = $ws->copy()->endOfWeek(Carbon::SUNDAY);
            $k = $ws->toDateString();
            $weeklyBuckets[$k] = ['label' => $ws->format('d') . ' ' . self::MONTH_NAMES[(int) $ws->month], 'full_label' => 'Minggu ' . $ws->format('d/m') . '–' . $we->format('d/m/Y'), 'count' => 0, 'value' => 0.0, 'value_juta' => 0.0];
        }
        $weekly = $aggregateEvents($filteredEvents, $weeklyBuckets, fn (Carbon $dt) => $dt->copy()->startOfWeek(Carbon::MONDAY)->toDateString());
        $weekly['subtitle'] = '6 Minggu Terakhir';

        // Bulanan
        $endMonth = $selectedYear
            ? Carbon::create($selectedYear, 12, 1)->startOfMonth()
            : ($latestDate && $latestDate->gt(Carbon::now()) ? $latestDate : Carbon::now())->copy()->startOfMonth();
        $startMonth = $endMonth->copy()->subMonths(5);
        $monthlyBuckets = [];
        for ($i = 0; $i < 6; $i++) {
            $dt = $startMonth->copy()->addMonths($i);
            $k = $dt->format('Y-m');
            $monthlyBuckets[$k] = ['label' => self::MONTH_NAMES[(int) $dt->month], 'full_label' => self::MONTH_NAMES[(int) $dt->month] . ' ' . $dt->year, 'count' => 0, 'value' => 0.0, 'value_juta' => 0.0];
        }
        $monthly = $aggregateEvents($filteredEvents, $monthlyBuckets, fn (Carbon $dt) => $dt->format('Y-m'));
        $monthly['subtitle'] = '6 Bulan Terakhir';

        // Tahunan
        $currentYear = (int) Carbon::now()->year;
        $maxYr = (int) ($yearlyEvents->pluck('date')->map(fn ($d) => $d->year)->max() ?? $currentYear);
        $endYr = max($currentYear, $maxYr);
        $yearlyBuckets = [];
        for ($yr = $endYr - 4; $yr <= $endYr; $yr++) {
            $k = (string) $yr;
            $yearlyBuckets[$k] = ['label' => $k, 'full_label' => 'Tahun ' . $k, 'count' => 0, 'value' => 0.0, 'value_juta' => 0.0];
        }
        $yearly = $aggregateEvents($yearlyEvents, $yearlyBuckets, fn (Carbon $dt) => (string) $dt->year);
        $yearly['subtitle'] = '5 Tahun Terakhir';

        return compact('daily', 'weekly', 'monthly', 'yearly');
    }
}

