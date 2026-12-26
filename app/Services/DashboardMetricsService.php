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
        } elseif ($normalizedRole === 'pm' && $user) {
            $query->forPm($user);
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
            $invoices = $cr->invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled')->values();
            $hasInvoices = $invoices->isNotEmpty();
            $paidInvoices = $invoices->filter(fn ($inv) => $inv->isPaid());
            $unpaidInvoices = $invoices->reject(fn ($inv) => $inv->isPaid());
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
                    'days_diff' => (int) $today->diffInDays($targetDate, false),
                ]);
            }

            $pmNames = $cr->assignedPms()->map(fn ($pm) => $pm->pegawai?->name ?: $pm->name)->filter()->values();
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
            $h2Count = $crs->filter(function (ChangeRequest $cr) {
                $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
                return $dt && (int) $dt->month > 6;
            })->count();
            if ($h1Count > 0 && $h2Count === 0) {
                $endMonth = Carbon::create($selectedYear, 6, 1)->startOfMonth();
            } elseif ($selectedYear === (int) Carbon::now()->year && (int) Carbon::now()->month < 12) {
                $endMonth = Carbon::now()->copy()->startOfMonth();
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
            $invoices = $cr->invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled')->values();
            $hasInvoices = $invoices->isNotEmpty();
            $paidInvoices = $invoices->filter(fn ($inv) => $inv->isPaid());
            $unpaidInvoices = $invoices->reject(fn ($inv) => $inv->isPaid());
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
                $activeInvs = $invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled')->sortBy('id')->values();
                foreach ($activeInvs as $idx => $inv) {
                    $nom = (float) ($inv->nominal ?? 0);
                    $totalTerminCount++;
                    $totalTagihanTermin += $nom;
                    if ($inv->isPaid()) {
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

            $pmNames = $cr->assignedPms()->map(fn ($pm) => $pm->pegawai?->name ?: $pm->name)->filter()->values();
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
            $outstanding = (float) $group->sum(fn (ChangeRequest $cr) => $cr->invoices->filter(fn ($i) => strtolower((string) ($i->payment_status ?? 'pending')) !== 'cancelled')->reject(fn ($i) => $i->isPaid())->sum('nominal'));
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
                    if (!$inv->isPaid()) {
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
        if ($selectedYear) {
            $endMonth = ($selectedYear === (int) Carbon::now()->year && (int) Carbon::now()->month < 12)
                ? Carbon::now()->copy()->startOfMonth()
                : Carbon::create($selectedYear, 12, 1)->startOfMonth();
        } else {
            $endMonth = ($latestDate && $latestDate->gt(Carbon::now()) ? $latestDate : Carbon::now())->copy()->startOfMonth();
        }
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

    /**
     * Siapkan data dashboard OPERASIONAL untuk Project Manager (PM).
     */
    public function getPmDashboardData(?User $user, ?int $clientId = null, ?int $projectId = null, ?string $year = null): array
    {
        $baseMetrics = $this->getMetrics($user, 'pm');

        $allPmCrsQuery = ChangeRequest::query()
            ->with(['client', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'invoices'])
            ->whereRaw("LOWER(COALESCE(status, '')) != 'draft'");
        if ($user) {
            $allPmCrsQuery->forPm($user);
        }
        $allPmCrs = $allPmCrsQuery->latest('id')->get();

        $clients = Client::whereIn('id', $allPmCrs->pluck('client_id')->filter()->unique()->all())
            ->orderBy('company')
            ->get(['id', 'company']);

        $selectedClientId = $clientId ?: null;
        $selectedProjectId = $projectId ?: null;

        $pmProjectIds = $allPmCrs->pluck('project_id')->filter()->unique()->all();
        $projectsQuery = Project::query()->orderBy('nama_proyek');
        if ($user) {
            $uid = (int) $user->id;
            $projectsQuery->where(function ($q) use ($uid, $pmProjectIds) {
                $q->where('pm_id', $uid)
                  ->orWhereHas('pms', fn ($pq) => $pq->where('users.id', $uid));
                if (!empty($pmProjectIds)) {
                    $q->orWhereIn('id', $pmProjectIds);
                }
            });
        }
        if ($selectedClientId) {
            $projectsQuery->where('client_id', $selectedClientId);
        }
        $projects = $projectsQuery->get(['id', 'client_id', 'nama_proyek']);

        $availableYears = $allPmCrs
            ->map(fn (ChangeRequest $cr) => ($cr->tanggal_pengajuan ?: $cr->created_at)?->year)
            ->filter()
            ->push((int) Carbon::now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $selectedYear = ($year !== null && $year !== '' && $year !== 'all' && ctype_digit((string) $year))
            ? (int) $year
            : null;

        $filteredCrs = $allPmCrs->filter(function (ChangeRequest $cr) use ($selectedClientId, $selectedProjectId, $selectedYear) {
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
            'verifikasi_pm' => 0,
            'approval_pmh' => 0,
            'quotation' => 0,
            'develop' => 0,
            'sit' => 0,
            'uat' => 0,
            'training' => 0,
            'golive' => 0,
            'selesai' => 0,
        ];

        $kpiNeedVerify = 0;
        $kpiRevision = 0;
        $kpiActiveDev = 0;
        $kpiGoLiveDone = 0;
        $totalActiveMandays = 0;
        $overdueCount = 0;

        $verifyQueue = collect();
        $deadlineQueue = collect();
        $today = Carbon::today();

        $monitoringRows = $filteredCrs->map(function (ChangeRequest $cr) use (
            &$stageCounts,
            &$kpiNeedVerify,
            &$kpiRevision,
            &$kpiActiveDev,
            &$kpiGoLiveDone,
            &$totalActiveMandays,
            &$overdueCount,
            $verifyQueue,
            $deadlineQueue,
            $today
        ) {
            $statusKey = strtolower((string) ($cr->status ?? 'diajukan'));
            $invoices = $cr->invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled')->values();
            $hasInvoices = $invoices->isNotEmpty();
            $allPaid = $hasInvoices && $invoices->every(fn ($inv) => $inv->isPaid());
            $rawStage = $this->resolveClientLifecycleStage($statusKey, $hasInvoices, $allPaid);

            // Pemetaan tahap operasional PM
            $pmStage = match (true) {
                in_array($statusKey, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis'], true) => 'verifikasi_pm',
                in_array($statusKey, ['revision_needed', 'ditolak', 'rejected'], true) => 'revisi',
                $rawStage === 'invoice' => 'golive',
                isset($stageCounts[$rawStage]) => $rawStage,
                default => 'verifikasi_pm',
            };
            if (isset($stageCounts[$pmStage])) {
                $stageCounts[$pmStage]++;
            }

            $mandays = (int) ($cr->mindesk_analisis ?? 0) + (int) ($cr->mindesk_development ?? 0) + (int) ($cr->mindesk_testing ?? 0);
            $isNeedVerify = in_array($statusKey, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis'], true);
            $isRevision = in_array($statusKey, ['revision_needed', 'ditolak', 'rejected'], true);
            $isActiveTech = in_array($rawStage, ['develop', 'sit', 'uat', 'training'], true);
            $isDoneOrGoLive = in_array($rawStage, ['golive', 'invoice', 'selesai'], true);
            $isClosed = ($rawStage === 'selesai') || in_array($statusKey, self::CANCELLED_STATUSES, true);

            if ($isNeedVerify) {
                $kpiNeedVerify++;
            }
            if ($isRevision) {
                $kpiRevision++;
            }
            if ($isActiveTech) {
                $kpiActiveDev++;
                $totalActiveMandays += $mandays;
            }
            if ($isDoneOrGoLive) {
                $kpiGoLiveDone++;
            }

            $kodeCr = $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT));
            $prioritas = strtolower((string) ($cr->prioritas ?? 'normal'));
            $targetDt = $cr->target_selesai ? Carbon::parse($cr->target_selesai)->startOfDay() : null;
            $daysLeft = $targetDt ? (int) $today->diffInDays($targetDt, false) : null;
            $isOverdue = !$isClosed && $daysLeft !== null && $daysLeft < 0;
            if ($isOverdue) {
                $overdueCount++;
            }

            if ($isNeedVerify || $isRevision) {
                $verifyQueue->push([
                    'id' => $cr->id,
                    'kode_cr' => $kodeCr,
                    'judul' => $cr->judul,
                    'company' => $cr->client?->company ?: '-',
                    'project_name' => $cr->project?->nama_proyek ?: '-',
                    'prioritas' => $prioritas,
                    'kind' => $isRevision ? 'revisi' : 'verifikasi',
                    'label' => $isRevision ? 'Revisi / Ditolak' : 'Perlu Verifikasi',
                    'sort_prio' => $isRevision ? 0 : ($prioritas === 'high' || $prioritas === 'urgent' ? 1 : 2),
                ]);
            }

            if (!$isClosed && $targetDt) {
                $deadlineQueue->push([
                    'id' => $cr->id,
                    'kode_cr' => $kodeCr,
                    'judul' => $cr->judul,
                    'company' => $cr->client?->company ?: '-',
                    'stage_label' => $this->clientLifecycleStageMeta($rawStage)['label'],
                    'target_label' => $targetDt->format('d') . ' ' . self::MONTH_NAMES[(int) $targetDt->month] . ' ' . $targetDt->year,
                    'days_left' => $daysLeft,
                    'is_overdue' => $isOverdue,
                    'is_soon' => !$isOverdue && $daysLeft <= 7,
                    'sort_ts' => $targetDt->timestamp,
                ]);
            }

            $badge = $cr->statusBadgeConfig();
            $stageMeta = $pmStage === 'verifikasi_pm'
                ? ['label' => 'Verifikasi PM', 'bg' => '#FEF3C7', 'color' => '#B45309']
                : ($pmStage === 'revisi'
                    ? ['label' => 'Revisi / Ditolak', 'bg' => '#FEE2E2', 'color' => '#DC2626']
                    : $this->clientLifecycleStageMeta($rawStage));

            $ctaLabel = $isNeedVerify ? 'Verifikasi' : ($isRevision ? 'Revisi' : ($isActiveTech ? 'Update' : 'Detail'));

            return [
                'id' => $cr->id,
                'kode_cr' => $kodeCr,
                'judul' => $cr->judul,
                'company' => $cr->client?->company ?: '-',
                'project_id' => $cr->project_id,
                'project_name' => $cr->project?->nama_proyek ?: '-',
                'prioritas' => $prioritas,
                'status_key' => $statusKey,
                'status_text' => $badge['text'],
                'status_bg' => $badge['bg'],
                'status_color' => $badge['color'],
                'pm_stage' => $pmStage,
                'stage_label' => $stageMeta['label'],
                'stage_bg' => $stageMeta['bg'],
                'stage_color' => $stageMeta['color'],
                'mandays' => $mandays,
                'target_label' => $targetDt ? ($targetDt->format('d') . ' ' . self::MONTH_NAMES[(int) $targetDt->month] . ' ' . $targetDt->year) : '-',
                'is_overdue' => $isOverdue,
                'days_left' => $daysLeft,
                'progress_pct' => $this->resolveClientProgressPct($statusKey, $allPaid),
                'cta_label' => $ctaLabel,
                'is_need_action' => $isNeedVerify || $isRevision,
            ];
        });

        // Beban Mandays per Aplikasi / Proyek
        $projectStats = $filteredCrs->groupBy('project_id')->map(function (Collection $group) {
            $first = $group->first();
            $mandays = $group->sum(fn (ChangeRequest $cr) => (int) ($cr->mindesk_analisis ?? 0) + (int) ($cr->mindesk_development ?? 0) + (int) ($cr->mindesk_testing ?? 0));
            $activeCount = $group->reject(fn (ChangeRequest $cr) => in_array(strtolower((string) $cr->status), ['selesai', 'ditolak', 'rejected', 'cancelled'], true))->count();
            return [
                'project_id' => $first->project_id,
                'name' => $first->project?->nama_proyek ?: 'Proyek Lainnya',
                'count' => $group->count(),
                'active_count' => $activeCount,
                'mandays' => (int) $mandays,
            ];
        })->sortByDesc('active_count')->values();
        $maxProjCount = max(1, (int) ($projectStats->max('count') ?? 0));
        $projectWorkload = $projectStats->take(5)->map(function ($item) use ($maxProjCount) {
            $item['width_pct'] = $item['count'] > 0 ? max(12, (int) round(($item['count'] / $maxProjCount) * 100)) : 0;
            return $item;
        })->all();

        // Distribusi tahap teknis (Develop / SIT / UAT / Training / Go-Live)
        $techDistribution = [
            ['label' => 'Develop', 'count' => $stageCounts['develop'], 'color' => '#7C3AED', 'bg' => '#F5F3FF'],
            ['label' => 'SIT', 'count' => $stageCounts['sit'], 'color' => '#DB2777', 'bg' => '#FDF2F8'],
            ['label' => 'UAT', 'count' => $stageCounts['uat'], 'color' => '#D97706', 'bg' => '#FFFBEB'],
            ['label' => 'Training', 'count' => $stageCounts['training'], 'color' => '#0F766E', 'bg' => '#F0FDFA'],
            ['label' => 'Go-Live', 'count' => $stageCounts['golive'], 'color' => '#059669', 'bg' => '#ECFDF5'],
        ];
        $maxTech = max(1, (int) collect($techDistribution)->max('count'));
        foreach ($techDistribution as &$td) {
            $td['width_pct'] = $td['count'] > 0 ? max(14, (int) round(($td['count'] / $maxTech) * 100)) : 0;
        }
        unset($td);

        // Ketepatan Waktu Pengerjaan (On-Time Delivery / Punctuality) — keseluruhan & per proyek
        $computePunctuality = function (Collection $crs) use ($today): array {
            $onTimeCount = 0;
            $onTrackCount = 0;
            $lateCount = 0;
            $lateDoneCount = 0;
            $lateActiveCount = 0;
            $noTargetCount = 0;

            foreach ($crs as $crItem) {
                $st = strtolower((string) ($crItem->status ?? 'diajukan'));
                if (in_array($st, self::CANCELLED_STATUSES, true)) {
                    continue;
                }
                if (!$crItem->target_selesai) {
                    $noTargetCount++;
                    continue;
                }

                $targetDt = Carbon::parse($crItem->target_selesai)->startOfDay();
                $isFinished = in_array($st, ['golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true);

                if ($isFinished) {
                    $actualDt = Carbon::parse($crItem->berita_acara_date ?: ($crItem->updated_at ?: Carbon::now()))->startOfDay();
                    if ($actualDt->lte($targetDt)) {
                        $onTimeCount++;
                    } else {
                        $lateCount++;
                        $lateDoneCount++;
                    }
                } else {
                    if ($today->gt($targetDt)) {
                        $lateCount++;
                        $lateActiveCount++;
                    } else {
                        $onTrackCount++;
                    }
                }
            }

            $totalScheduled = $onTimeCount + $onTrackCount + $lateCount;
            $onTimeRatePct = $totalScheduled > 0
                ? (int) round((($onTimeCount + $onTrackCount) / $totalScheduled) * 100)
                : 0;
            $pctOnTime = $totalScheduled > 0 ? (int) round(($onTimeCount / $totalScheduled) * 100) : 0;
            $pctOnTrack = $totalScheduled > 0 ? (int) round(($onTrackCount / $totalScheduled) * 100) : 0;
            $pctLate = $totalScheduled > 0 ? max(0, 100 - $pctOnTime - $pctOnTrack) : 0;

            return [
                'total_scheduled' => $totalScheduled,
                'on_time' => $onTimeCount,
                'on_track' => $onTrackCount,
                'late' => $lateCount,
                'late_done' => $lateDoneCount,
                'late_active' => $lateActiveCount,
                'no_target' => $noTargetCount,
                'on_time_rate_pct' => $onTimeRatePct,
                'segments' => [
                    [
                        'key' => 'on_time',
                        'label' => 'Tepat Waktu',
                        'desc' => 'Selesai / Go-Live ≤ target',
                        'count' => $onTimeCount,
                        'pct' => $pctOnTime,
                        'color' => '#047857',
                        'bg' => '#ECFDF5',
                    ],
                    [
                        'key' => 'on_track',
                        'label' => 'Sesuai Jadwal',
                        'desc' => 'Aktif, target belum lewat',
                        'count' => $onTrackCount,
                        'pct' => $pctOnTrack,
                        'color' => '#1E40AF',
                        'bg' => '#EFF6FF',
                    ],
                    [
                        'key' => 'late',
                        'label' => 'Terlambat',
                        'desc' => 'Lewat target selesai',
                        'count' => $lateCount,
                        'pct' => $pctLate,
                        'color' => '#BE123C',
                        'bg' => '#FFE4E6',
                    ],
                ],
            ];
        };

        $punctYearScopedCrs = $allPmCrs->filter(function (ChangeRequest $cr) use ($selectedYear) {
            if ($selectedYear) {
                $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
                if (!$dt || (int) $dt->year !== $selectedYear) {
                    return false;
                }
            }
            return true;
        })->values();

        $punctRecords = [];
        foreach ($punctYearScopedCrs as $crItem) {
            $st = strtolower((string) ($crItem->status ?? 'diajukan'));
            if (in_array($st, self::CANCELLED_STATUSES, true)) {
                continue;
            }
            if (!$crItem->target_selesai) {
                $bucket = 'no_target';
            } else {
                $targetDt = Carbon::parse($crItem->target_selesai)->startOfDay();
                $isFinished = in_array($st, ['golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true);
                if ($isFinished) {
                    $actualDt = Carbon::parse($crItem->berita_acara_date ?: ($crItem->updated_at ?: Carbon::now()))->startOfDay();
                    $bucket = $actualDt->lte($targetDt) ? 'on_time' : 'late_done';
                } else {
                    $bucket = $today->gt($targetDt) ? 'late_active' : 'on_track';
                }
            }
            $punctRecords[] = [
                'client_id' => (string) ($crItem->client_id ?? ''),
                'project_id' => (string) ($crItem->project_id ?? ''),
                'bucket' => $bucket,
            ];
        }

        $punctProjectIds = $allPmCrs->pluck('project_id')->filter()->unique()->all();
        $punctProjectsMeta = Project::query()
            ->when(!empty($punctProjectIds), fn ($q) => $q->whereIn('id', $punctProjectIds))
            ->orderBy('nama_proyek')
            ->get(['id', 'client_id', 'nama_proyek'])
            ->map(fn ($p) => [
                'id' => (string) $p->id,
                'client_id' => (string) ($p->client_id ?? ''),
                'name' => $p->nama_proyek,
            ])
            ->values()
            ->all();

        $initialPunctClientKey = $selectedClientId ? (string) $selectedClientId : 'all';
        $initialPunctProjectKey = $selectedProjectId ? (string) $selectedProjectId : 'all';

        $punctualitySummary = $computePunctuality($filteredCrs);
        $punctualitySummary['initial_client_key'] = $initialPunctClientKey;
        $punctualitySummary['initial_project_key'] = $initialPunctProjectKey;
        $punctualitySummary['records'] = $punctRecords;
        $punctualitySummary['projects_meta'] = $punctProjectsMeta;

        // Aktivitas & Perubahan Status Terbaru (5 log terakhir sesuai scope filter)
        $recentActivities = [];
        $filteredCrIds = $filteredCrs->pluck('id')->all();
        if (!empty($filteredCrIds) && Schema::hasTable('change_request_status_logs')) {
            $statusLabel = function (?string $raw): string {
                $k = strtolower(trim((string) $raw));
                if ($k === '') {
                    return 'Baru';
                }
                return match ($k) {
                    'draft' => 'Draft',
                    'diajukan' => 'Diajukan',
                    'awaiting_pm', 'analisa', 'analysis', 'dianalisis' => 'Review PM',
                    'awaiting_pmh', 'review_pmh' => 'Review PMH',
                    'revision_needed' => 'Revisi',
                    'ditolak', 'rejected', 'cancelled' => 'Ditolak',
                    'validated', 'disetujui', 'quotation', 'presales_review' => 'Quotation',
                    'development', 'develop', 'dikerjakan' => 'Develop',
                    'sit' => 'SIT',
                    'uat' => 'UAT',
                    'training', 'deploying', 'awaiting_golive_validation' => 'Training',
                    'golive', 'go-live', 'go_live' => 'Go-Live',
                    'invoicing' => 'Invoice',
                    'selesai' => 'Selesai',
                    default => ucwords(str_replace(['_', '-'], ' ', $k)),
                };
            };

            $dotColor = function (?string $toStatus): string {
                $k = strtolower(trim((string) $toStatus));
                return match (true) {
                    in_array($k, ['selesai', 'golive', 'go-live', 'go_live'], true) => '#047857',
                    in_array($k, ['ditolak', 'rejected', 'cancelled', 'revision_needed'], true) => '#BE123C',
                    in_array($k, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis', 'uat'], true) => '#D97706',
                    in_array($k, ['development', 'develop', 'dikerjakan', 'sit'], true) => '#4338CA',
                    default => '#1E40AF',
                };
            };

            $logs = ChangeRequestStatusLog::query()
                ->with(['changeRequest:id,kode_cr,judul', 'user:id,name'])
                ->whereIn('change_request_id', $filteredCrIds)
                ->latest('id')
                ->take(30)
                ->get();

            $recentActivities = $logs->map(function (ChangeRequestStatusLog $log) use ($statusLabel, $dotColor) {
                $cr = $log->changeRequest;
                $dt = $log->created_at ? Carbon::parse($log->created_at) : null;
                $from = $log->from_status ? $statusLabel($log->from_status) : null;
                $to = $statusLabel($log->to_status);
                return [
                    'cr_id' => $log->change_request_id,
                    'kode_cr' => $cr?->kode_cr ?: ('CR-' . str_pad((string) $log->change_request_id, 4, '0', STR_PAD_LEFT)),
                    'judul' => $cr?->judul ?: 'Change Request',
                    'from_label' => $from,
                    'to_label' => $to,
                    'dot_color' => $dotColor($log->to_status),
                    'actor' => $log->user?->name ?: 'Sistem',
                    'notes' => trim((string) ($log->notes ?? '')),
                    'time_label' => $dt ? ($dt->format('d') . ' ' . self::MONTH_NAMES[(int) $dt->month] . ', ' . $dt->format('H:i')) : '-',
                ];
            })->all();
        }

        $scopedWithoutYear = $allPmCrs->filter(function (ChangeRequest $cr) use ($selectedClientId, $selectedProjectId) {
            if ($selectedClientId && (int) $cr->client_id !== (int) $selectedClientId) {
                return false;
            }
            if ($selectedProjectId && (int) $cr->project_id !== (int) $selectedProjectId) {
                return false;
            }
            return true;
        })->values();

        $trendPeriods = $this->buildClientTrendPeriods($filteredCrs, $scopedWithoutYear, $selectedYear);

        return array_merge($baseMetrics, [
            'clients' => $clients,
            'projects' => $projects,
            'availableYears' => $availableYears,
            'selectedClientId' => $selectedClientId,
            'selectedProjectId' => $selectedProjectId,
            'selectedYear' => $selectedYear ? (string) $selectedYear : 'all',
            'kpiSummary' => [
                'total_aktif' => $filteredCrs->count(),
                'perlu_verifikasi' => $kpiNeedVerify,
                'revisi_ditolak' => $kpiRevision,
                'sedang_dikerjakan' => $kpiActiveDev,
                'golive_selesai' => $kpiGoLiveDone,
                'active_mandays' => $totalActiveMandays,
                'overdue_count' => $overdueCount,
            ],
            'stageCounts' => $stageCounts,
            'verifyQueue' => $verifyQueue->sortBy('sort_prio')->take(50)->values()->all(),
            'deadlineQueue' => $deadlineQueue->sortBy('sort_ts')->take(50)->values()->all(),
            'recentActivities' => $recentActivities,
            'projectWorkload' => $projectWorkload,
            'techDistribution' => $techDistribution,
            'punctualitySummary' => $punctualitySummary,
            'trendPeriods' => $trendPeriods,
            'monitoringRows' => $monitoringRows,
        ]);
    }

    /**
     * Siapkan data dashboard SEMI MANAJERIAL & OPERASIONAL untuk PM Head.
     */
    public function getPmhDashboardData(?User $user, ?int $pmId = null, ?int $clientId = null, ?int $projectId = null, ?string $year = null): array
    {
        $baseMetrics = $this->getMetrics($user, 'pmh');

        $allPmhCrs = ChangeRequest::query()
            ->with(['client', 'project.pm.pegawai', 'project.pms.pegawai', 'pm.pegawai', 'pms.pegawai', 'user', 'invoices'])
            ->visibleForRole('pmh')
            ->latest('id')
            ->get();

        $pmUsers = User::projectManagers();

        $clientIds = $allPmhCrs->pluck('client_id')->filter()->unique()->values();
        $clients = $clientIds->isNotEmpty()
            ? Client::whereIn('id', $clientIds)->orderBy('company')->get(['id', 'company'])
            : Client::orderBy('company')->get(['id', 'company']);

        $selectedPmId = $pmId ?: null;
        $selectedClientId = $clientId ?: null;
        $selectedProjectId = $projectId ?: null;

        $projectsQuery = Project::query()->orderBy('nama_proyek');
        if ($selectedClientId) {
            $projectsQuery->where('client_id', $selectedClientId);
        } elseif ($allPmhCrs->pluck('project_id')->filter()->isNotEmpty()) {
            $projectsQuery->whereIn('id', $allPmhCrs->pluck('project_id')->filter()->unique()->all());
        }
        $projects = $projectsQuery->get(['id', 'client_id', 'nama_proyek']);

        $availableYears = $allPmhCrs
            ->map(fn (ChangeRequest $cr) => ($cr->tanggal_pengajuan ?: $cr->created_at)?->year)
            ->filter()
            ->push((int) Carbon::now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        $selectedYear = ($year !== null && $year !== '' && $year !== 'all' && ctype_digit((string) $year))
            ? (int) $year
            : null;

        $matchesPm = function (ChangeRequest $cr, ?int $targetPmId): bool {
            if (!$targetPmId) {
                return true;
            }
            if ((int) $cr->pm_id === $targetPmId) {
                return true;
            }
            if ($cr->assignedPms()->contains(fn ($pm) => (int) $pm->id === $targetPmId)) {
                return true;
            }
            return false;
        };

        $filteredCrs = $allPmhCrs->filter(function (ChangeRequest $cr) use ($selectedPmId, $selectedClientId, $selectedProjectId, $selectedYear, $matchesPm) {
            if (!$matchesPm($cr, $selectedPmId)) {
                return false;
            }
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
            'approval_pmh' => 0,
            'quotation' => 0,
            'develop' => 0,
            'sit' => 0,
            'uat' => 0,
            'training' => 0,
            'golive' => 0,
            'invoice' => 0,
            'selesai' => 0,
        ];

        $kpiNeedApproval = 0;
        $kpiDeliveryActive = 0;
        $kpiGoLiveDone = 0;
        $totalNilai = 0.0;
        $overdueDeliveryCount = 0;

        $totalBilled = 0.0;
        $totalPaid = 0.0;
        $totalTermin = 0;
        $paidTermin = 0;
        $unpaidTermin = 0;
        $overdueInvoices = 0;

        $decisionQueue = collect();
        $pmWorkloadBuckets = [];
        $today = Carbon::today();

        $monitoringRows = $filteredCrs->map(function (ChangeRequest $cr) use (
            &$stageCounts,
            &$kpiNeedApproval,
            &$kpiDeliveryActive,
            &$kpiGoLiveDone,
            &$totalNilai,
            &$overdueDeliveryCount,
            &$totalBilled,
            &$totalPaid,
            &$totalTermin,
            &$paidTermin,
            &$unpaidTermin,
            &$overdueInvoices,
            $decisionQueue,
            &$pmWorkloadBuckets,
            $today
        ) {
            $statusKey = strtolower((string) ($cr->status ?? 'awaiting_pmh'));
            $invoices = $cr->invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled')->values();
            $hasInvoices = $invoices->isNotEmpty();
            $paidInvoices = $invoices->filter(fn ($inv) => $inv->isPaid());
            $allPaid = $hasInvoices && $paidInvoices->count() === $invoices->count();

            $lifecycleStage = $this->resolveClientLifecycleStage($statusKey, $hasInvoices, $allPaid);
            if (isset($stageCounts[$lifecycleStage])) {
                $stageCounts[$lifecycleStage]++;
            }

            $isPendingDecision = in_array($statusKey, ['awaiting_pmh', 'review_pmh', 'awaiting_golive_validation'], true);
            $isActiveDelivery = in_array($lifecycleStage, ['develop', 'sit', 'uat', 'training'], true);
            $isGoLiveDone = in_array($lifecycleStage, ['golive', 'invoice', 'selesai'], true);
            $isClosed = ($lifecycleStage === 'selesai') || in_array($statusKey, self::CANCELLED_STATUSES, true);

            if ($isPendingDecision) {
                $kpiNeedApproval++;
            }
            if ($isActiveDelivery) {
                $kpiDeliveryActive++;
            }
            if ($isGoLiveDone) {
                $kpiGoLiveDone++;
            }

            $harga = (float) ($cr->harga_penawaran ?? 0);
            $totalNilai += $harga;
            $mandays = (int) ($cr->mindesk_analisis ?? 0) + (int) ($cr->mindesk_development ?? 0) + (int) ($cr->mindesk_testing ?? 0);

            foreach ($invoices as $inv) {
                $nom = (float) ($inv->nominal ?? 0);
                $totalTermin++;
                $totalBilled += $nom;
                if ($inv->isPaid()) {
                    $paidTermin++;
                    $totalPaid += $nom;
                } else {
                    $unpaidTermin++;
                    if ($inv->planned_payment_date && Carbon::parse($inv->planned_payment_date)->lt($today)) {
                        $overdueInvoices++;
                    }
                }
            }

            $targetDt = $cr->target_selesai ? Carbon::parse($cr->target_selesai)->startOfDay() : null;
            $isOverdue = !$isClosed && $targetDt && $targetDt->lt($today);
            if ($isOverdue && $isActiveDelivery) {
                $overdueDeliveryCount++;
            }

            $assignedPms = $cr->assignedPms();
            $pmNames = $assignedPms->map(fn ($pm) => $pm->pegawai?->name ?: $pm->name)->filter()->values();
            $pmLabel = $pmNames->isNotEmpty() ? $pmNames->implode(', ') : '-';
            $primaryPmId = $assignedPms->first()?->id;

            foreach ($assignedPms as $pmObj) {
                $pid = (int) $pmObj->id;
                if (!isset($pmWorkloadBuckets[$pid])) {
                    $pmWorkloadBuckets[$pid] = [
                        'pm_id' => $pid,
                        'name' => $pmObj->pegawai?->name ?: $pmObj->name,
                        'total_cr' => 0,
                        'active_cr' => 0,
                        'mandays' => 0,
                        'overdue' => 0,
                    ];
                }
                $pmWorkloadBuckets[$pid]['total_cr']++;
                if (!$isClosed) {
                    $pmWorkloadBuckets[$pid]['active_cr']++;
                    $pmWorkloadBuckets[$pid]['mandays'] += $mandays;
                }
                if ($isOverdue) {
                    $pmWorkloadBuckets[$pid]['overdue']++;
                }
            }

            $kodeCr = $cr->kode_cr ?: ('CR-' . str_pad((string) $cr->id, 4, '0', STR_PAD_LEFT));
            if ($isPendingDecision) {
                $decisionQueue->push([
                    'id' => $cr->id,
                    'kode_cr' => $kodeCr,
                    'judul' => $cr->judul,
                    'company' => $cr->client?->company ?: '-',
                    'pm_label' => $pmLabel,
                    'mandays' => $mandays,
                    'kind_label' => $statusKey === 'awaiting_golive_validation' ? 'Validasi Go-Live' : 'Approval CR',
                    'review_url' => route('pmh.review', $cr->id),
                ]);
            }

            $badge = $cr->statusBadgeConfig();
            $stageMeta = $this->clientLifecycleStageMeta($lifecycleStage);

            return [
                'id' => $cr->id,
                'kode_cr' => $kodeCr,
                'judul' => $cr->judul,
                'company' => $cr->client?->company ?: '-',
                'project_name' => $cr->project?->nama_proyek ?: '-',
                'pm_id' => $primaryPmId,
                'pm_label' => $pmLabel,
                'status_key' => $statusKey,
                'status_text' => $badge['text'],
                'status_bg' => $badge['bg'],
                'status_color' => $badge['color'],
                'lifecycle_stage' => $lifecycleStage,
                'stage_label' => $stageMeta['label'],
                'stage_bg' => $stageMeta['bg'],
                'stage_color' => $stageMeta['color'],
                'target_label' => $targetDt ? ($targetDt->format('d') . ' ' . self::MONTH_NAMES[(int) $targetDt->month] . ' ' . $targetDt->year) : '-',
                'is_overdue' => (bool) $isOverdue,
                'progress_pct' => $this->resolveClientProgressPct($statusKey, $allPaid),
                'harga_penawaran' => $harga,
                'invoice_total' => $invoices->count(),
                'invoice_paid' => $paidInvoices->count(),
                'is_pending_decision' => $isPendingDecision,
                'action_url' => $isPendingDecision ? route('pmh.review', $cr->id) : route('change-requests.show', $cr->id),
                'cta_label' => $isPendingDecision ? 'Review' : 'Detail',
            ];
        });

        $pmWorkload = collect($pmWorkloadBuckets)->sortByDesc('active_cr')->values();
        $maxPmActive = max(1, (int) ($pmWorkload->max('active_cr') ?? 0));
        $pmWorkload = $pmWorkload->take(5)->map(function ($item) use ($maxPmActive) {
            $item['width_pct'] = $item['active_cr'] > 0 ? max(12, (int) round(($item['active_cr'] / $maxPmActive) * 100)) : 0;
            return $item;
        })->all();

        $totalOutstanding = max(0.0, $totalBilled - $totalPaid);
        $paidPct = $totalBilled > 0
            ? (int) min(100, round(($totalPaid / $totalBilled) * 100))
            : ($totalTermin > 0 && $paidTermin === $totalTermin ? 100 : 0);

        // Ketepatan Waktu & Kesehatan SLA Delivery (portofolio PM Head, filter PT & PM)
        $pmhYearScoped = $allPmhCrs->filter(function (ChangeRequest $cr) use ($selectedYear) {
            if ($selectedYear) {
                $dt = $cr->tanggal_pengajuan ?: $cr->created_at;
                if (!$dt || (int) $dt->year !== $selectedYear) {
                    return false;
                }
            }
            return true;
        })->values();

        $slaRecords = [];
        foreach ($pmhYearScoped as $crItem) {
            $st = strtolower((string) ($crItem->status ?? 'awaiting_pmh'));
            if (in_array($st, self::CANCELLED_STATUSES, true)) {
                continue;
            }
            $md = (int) ($crItem->mindesk_analisis ?? 0) + (int) ($crItem->mindesk_development ?? 0) + (int) ($crItem->mindesk_testing ?? 0);
            $isFinished = in_array($st, ['golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true);
            if (!$crItem->target_selesai) {
                $bucket = 'no_target';
            } else {
                $targetDt = Carbon::parse($crItem->target_selesai)->startOfDay();
                if ($isFinished) {
                    $actualDt = Carbon::parse($crItem->berita_acara_date ?: ($crItem->updated_at ?: Carbon::now()))->startOfDay();
                    $bucket = $actualDt->lte($targetDt) ? 'on_time' : 'late_done';
                } else {
                    $bucket = $today->gt($targetDt) ? 'late_active' : 'on_track';
                }
            }
            $assignedIds = $crItem->assignedPms()->pluck('id')->map(fn ($id) => (string) $id)->values()->all();
            if (empty($assignedIds) && $crItem->pm_id) {
                $assignedIds = [(string) $crItem->pm_id];
            }
            $slaRecords[] = [
                'client_id' => (string) ($crItem->client_id ?? ''),
                'pm_ids' => $assignedIds,
                'mandays' => $md,
                'is_active' => !$isFinished,
                'bucket' => $bucket,
            ];
        }

        $computePmhSla = function (Collection $crs) use ($today): array {
            $onTime = 0; $onTrack = 0; $lateDone = 0; $lateActive = 0; $noTarget = 0; $activeMd = 0;
            foreach ($crs as $crItem) {
                $st = strtolower((string) ($crItem->status ?? 'awaiting_pmh'));
                if (in_array($st, self::CANCELLED_STATUSES, true)) {
                    continue;
                }
                $md = (int) ($crItem->mindesk_analisis ?? 0) + (int) ($crItem->mindesk_development ?? 0) + (int) ($crItem->mindesk_testing ?? 0);
                $isFinished = in_array($st, ['golive', 'go-live', 'go_live', 'invoicing', 'selesai'], true);
                if (!$isFinished) {
                    $activeMd += $md;
                }
                if (!$crItem->target_selesai) {
                    $noTarget++;
                    continue;
                }
                $targetDt = Carbon::parse($crItem->target_selesai)->startOfDay();
                if ($isFinished) {
                    $actualDt = Carbon::parse($crItem->berita_acara_date ?: ($crItem->updated_at ?: Carbon::now()))->startOfDay();
                    if ($actualDt->lte($targetDt)) {
                        $onTime++;
                    } else {
                        $lateDone++;
                    }
                } else {
                    if ($today->gt($targetDt)) {
                        $lateActive++;
                    } else {
                        $onTrack++;
                    }
                }
            }
            $late = $lateDone + $lateActive;
            $total = $onTime + $onTrack + $late;
            $rate = $total > 0 ? (int) round((($onTime + $onTrack) / $total) * 100) : 0;
            $pctOnTime = $total > 0 ? (int) round(($onTime / $total) * 100) : 0;
            $pctOnTrack = $total > 0 ? (int) round(($onTrack / $total) * 100) : 0;
            $pctLate = $total > 0 ? max(0, 100 - $pctOnTime - $pctOnTrack) : 0;

            return [
                'total_scheduled' => $total,
                'on_time' => $onTime,
                'on_track' => $onTrack,
                'late' => $late,
                'late_done' => $lateDone,
                'late_active' => $lateActive,
                'no_target' => $noTarget,
                'active_mandays' => $activeMd,
                'on_time_rate_pct' => $rate,
                'segments' => [
                    ['key' => 'on_time', 'label' => 'Tepat Waktu', 'desc' => 'Selesai / Go-Live ≤ target', 'count' => $onTime, 'pct' => $pctOnTime, 'color' => '#047857', 'bg' => '#ECFDF5'],
                    ['key' => 'on_track', 'label' => 'Sesuai Jadwal', 'desc' => 'Aktif, target belum lewat', 'count' => $onTrack, 'pct' => $pctOnTrack, 'color' => '#1D4ED8', 'bg' => '#EFF6FF'],
                    ['key' => 'late', 'label' => 'Terlambat', 'desc' => 'Lewat target selesai', 'count' => $late, 'pct' => $pctLate, 'color' => '#BE123C', 'bg' => '#FFE4E6'],
                ],
            ];
        };

        $slaSummary = $computePmhSla($filteredCrs);
        $slaSummary['initial_client_key'] = $selectedClientId ? (string) $selectedClientId : 'all';
        $slaSummary['initial_pm_key'] = $selectedPmId ? (string) $selectedPmId : 'all';
        $slaSummary['records'] = $slaRecords;

        // Daftar Prioritas Tagihan & Bantuan Penagihan (maks 3 teratas untuk panel PM Head)
        $priorityInvoices = collect();
        foreach ($filteredCrs as $crItem) {
            $kode = $crItem->kode_cr ?: ('CR-' . str_pad((string) $crItem->id, 4, '0', STR_PAD_LEFT));
            $orderedInvs = $crItem->invoices->filter(fn ($inv) => strtolower((string) ($inv->payment_status ?? 'pending')) !== 'cancelled')->sortBy('id')->values();
            foreach ($orderedInvs as $idx => $inv) {
                if ($inv->isPaid()) {
                    continue;
                }
                $dueDt = $inv->planned_payment_date ? Carbon::parse($inv->planned_payment_date)->startOfDay() : null;
                $isOverdue = $dueDt ? $dueDt->lt($today) : false;
                $daysOverdue = $isOverdue ? (int) $dueDt->diffInDays($today) : 0;
                $priorityInvoices->push([
                    'cr_id' => $crItem->id,
                    'kode_cr' => $kode,
                    'term_name' => 'Termin ' . ($idx + 1),
                    'company' => $crItem->client?->company ?: '-',
                    'nominal' => (float) ($inv->nominal ?? 0),
                    'due_label' => $dueDt
                        ? ($dueDt->format('d') . ' ' . self::MONTH_NAMES[(int) $dueDt->month] . ' ' . $dueDt->year)
                        : 'Menunggu GR',
                    'is_overdue' => $isOverdue,
                    'days_overdue' => $daysOverdue,
                    'has_gr' => $inv->hasUploadedGr(),
                    'is_assisted' => !empty($inv->assisted_by),
                    'sort_group' => $isOverdue ? 0 : ($dueDt ? 1 : 2),
                    'sort_ts' => $dueDt ? $dueDt->timestamp : PHP_INT_MAX,
                    'action_url' => route('change-requests.show', ['changeRequest' => $crItem->id, 'tab' => 'payment']),
                ]);
            }
        }
        $priorityInvoicesList = $priorityInvoices
            ->sortBy([['sort_group', 'asc'], ['sort_ts', 'asc'], ['nominal', 'desc']])
            ->take(3)
            ->values()
            ->all();

        $scopedWithoutYear = $allPmhCrs->filter(function (ChangeRequest $cr) use ($selectedPmId, $selectedClientId, $selectedProjectId, $matchesPm) {
            if (!$matchesPm($cr, $selectedPmId)) {
                return false;
            }
            if ($selectedClientId && (int) $cr->client_id !== (int) $selectedClientId) {
                return false;
            }
            if ($selectedProjectId && (int) $cr->project_id !== (int) $selectedProjectId) {
                return false;
            }
            return true;
        })->values();

        $trendPeriods = $this->buildClientTrendPeriods($filteredCrs, $scopedWithoutYear, $selectedYear);

        return array_merge($baseMetrics, [
            'pmUsers' => $pmUsers,
            'clients' => $clients,
            'projects' => $projects,
            'availableYears' => $availableYears,
            'selectedPmId' => $selectedPmId,
            'selectedClientId' => $selectedClientId,
            'selectedProjectId' => $selectedProjectId,
            'selectedYear' => $selectedYear ? (string) $selectedYear : 'all',
            'kpiSummary' => [
                'total_portfolio' => $filteredCrs->count(),
                'menunggu_approval' => $kpiNeedApproval,
                'delivery_aktif' => $kpiDeliveryActive,
                'overdue_delivery' => $overdueDeliveryCount,
                'golive_selesai' => $kpiGoLiveDone,
                'total_nilai' => $totalNilai,
                'total_nilai_compact' => $this->formatCompactRupiah($totalNilai),
            ],
            'stageCounts' => $stageCounts,
            'trendPeriods' => $trendPeriods,
            'decisionQueue' => $decisionQueue->take(4)->values()->all(),
            'pmWorkload' => $pmWorkload,
            'slaSummary' => $slaSummary,
            'priorityInvoices' => $priorityInvoicesList,
            'billingSummary' => [
                'total_billed' => $totalBilled,
                'total_billed_compact' => $this->formatCompactRupiah($totalBilled),
                'total_paid' => $totalPaid,
                'total_outstanding' => $totalOutstanding,
                'total_termin' => $totalTermin,
                'paid_termin' => $paidTermin,
                'unpaid_termin' => $unpaidTermin,
                'overdue_invoices' => $overdueInvoices,
                'paid_pct' => $paidPct,
                'unpaid_pct' => $totalBilled > 0 ? max(0, 100 - $paidPct) : 0,
            ],
            'monitoringRows' => $monitoringRows,
        ]);
    }
}

