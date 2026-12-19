<?php

namespace App\Services;

use App\Models\ChangeRequest;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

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
        $query = $this->scopedChangeRequests($user, $role);
        $counts = $this->statusCounts($query);

        $statusCounts = [
            'analisis' => $this->countByStatuses($counts, self::ANALISA_STATUSES),
            'develop' => $this->countByStatuses($counts, self::DEV_STATUSES),
            'sit' => $this->countByStatuses($counts, self::SIT_STATUSES),
            'uat' => $this->countByStatuses($counts, self::UAT_STATUSES),
            'deploying' => $this->countByStatuses($counts, self::TRAINING_STATUSES),
            'golive' => $this->countByStatuses($counts, self::GOLIVE_STATUSES),
        ];

        $figmaTotalCr = array_sum($counts);
        $figmaDevCr = $statusCounts['develop'];
        $figmaUatCr = $statusCounts['sit'] + $statusCounts['uat'];
        $figmaGoLiveCr = $statusCounts['golive'];

        $figmaNeedApprovalCr = match ($role) {
            'presales' => $this->countByStatuses($counts, ['validated', 'disetujui', 'quotation']),
            'pmh' => $this->countByStatuses($counts, ['awaiting_pmh', 'review_pmh', 'diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis']),
            default => $this->countByStatuses($counts, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis']),
        };

        $roleMetrics = [
            'total' => $figmaTotalCr,
            'pending_pmh' => $this->countByStatuses($counts, ['awaiting_pmh', 'review_pmh']),
            'pending_pm' => $this->countByStatuses($counts, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis']),
            'pending_golive' => $this->countByStatuses($counts, ['awaiting_golive_validation', 'training', 'uat', 'sit']),
            'approved' => $this->countByStatuses($counts, array_merge(
                ['validated', 'disetujui', 'quotation'],
                self::DEV_STATUSES,
                self::SIT_STATUSES,
                self::UAT_STATUSES,
                self::TRAINING_STATUSES,
                self::GOLIVE_STATUSES
            )),
            'rejected' => $this->countByStatuses($counts, array_merge(['revision_needed'], self::CANCELLED_STATUSES)),
            'in_dev' => $figmaDevCr,
        ];

        if ($role === 'presales') {
            $notifPendingCount = $this->countByStatuses($counts, ['validated', 'disetujui', 'quotation']);
            $notifNeedVerifCount = $this->countByStatuses($counts, ['diajukan', 'awaiting_pm', 'analisa', 'analysis', 'dianalisis', 'awaiting_pmh', 'review_pmh']);
            $notifDevCount = $figmaDevCr;
        } else {
            $notifPendingCount = $this->countByStatuses($counts, ['diajukan', 'awaiting_pm', 'awaiting_pmh', 'review_pmh']);
            $notifNeedVerifCount = $this->countByStatuses($counts, ['analisa', 'analysis', 'dianalisis']);
            $notifDevCount = $figmaDevCr + $figmaUatCr;
        }

        [$pmMonthlyTrend, $trendPeriodLabel] = $this->buildMonthlyTrend($query);
        [$dailyTrend, $pmRequestsToday, $pmRequestsYesterday] = $this->buildDailyTrend($query);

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

    private function scopedChangeRequests(?User $user, string $role): Builder
    {
        $query = ChangeRequest::query()->toBase()
            ->whereRaw("LOWER(COALESCE(status, '')) != 'draft'");

        if ($role === 'client') {
            $clientId = $user?->clientPic?->client_id;
            if ($clientId) {
                $query->where('client_id', $clientId);
            } elseif ($user) {
                $query->where('user_id', $user->id);
            }
        }

        return $query;
    }

    /** Jumlah CR per status, dihitung database dengan GROUP BY: ['uat' => 3, ...]. */
    private function statusCounts(Builder $query): array
    {
        return (clone $query)
            ->selectRaw('LOWER(status) AS status_key, COUNT(*) AS total')
            ->groupByRaw('LOWER(status)')
            ->pluck('total', 'status_key')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    private function countByStatuses(array $counts, array $statuses): int
    {
        return array_sum(array_intersect_key($counts, array_flip($statuses)));
    }

    /** Jumlah CR per tanggal sejak $since: ['2026-12-16' => 4, ...]. */
    private function countByDate(Builder $query, string $dateSql, Carbon $since, ?array $statuses = null): array
    {
        return (clone $query)
            ->when($statuses, fn ($q) => $q->whereIn(DB::raw('LOWER(status)'), $statuses))
            ->whereRaw("{$dateSql} >= ?", [$since->toDateString()])
            ->selectRaw("{$dateSql} AS tanggal, COUNT(*) AS total")
            ->groupByRaw($dateSql)
            ->pluck('total', 'tanggal')
            ->all();
    }

    private function buildMonthlyTrend(Builder $query): array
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

        // Selesai memakai tanggal berita acara; bila kosong, tanggal perubahan terakhir.
        $series = [
            'masuk' => $this->countByDate($query, 'tanggal_pengajuan', $startMonth),
            'keluar' => $this->countByDate($query, 'COALESCE(berita_acara_date, DATE(updated_at))', $startMonth, self::GOLIVE_STATUSES),
            'batal' => $this->countByDate($query, 'DATE(updated_at)', $startMonth, self::CANCELLED_STATUSES),
        ];

        foreach ($series as $name => $dates) {
            foreach ($dates as $date => $total) {
                $month = substr($date, 0, 7);
                if (isset($buckets[$month])) {
                    $buckets[$month][$name] += (int) $total;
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

    private function buildDailyTrend(Builder $query): array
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

        foreach ($this->countByDate($query, 'tanggal_pengajuan', $today->copy()->subDays(6)) as $date => $total) {
            $key = substr($date, 0, 10);
            if (isset($buckets[$key])) {
                $buckets[$key]['count'] = (int) $total;
            }
        }

        return [array_values($buckets), $buckets[$todayKey]['count'], $buckets[$yesterdayKey]['count']];
    }
}
