<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\IncidentReport;
use App\Models\InventoryItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user()->loadMissing('role');

        $isAdmin = $user->role->role_name === 'ict_admin';
        $isStudent = $user->role->role_name === 'student';

        $period = $request->query('period');

        if (! in_array($period, ['month', 'year'], true)) {
            $period = 'month';
        }

        $periodRange = match ($period) {
            'month' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            default => [now()->subDays(364)->startOfDay(), now()->endOfDay()],
        };

        $incidentCounts = $isAdmin ? $this->summarizeStatuses(
            IncidentReport::query(),
            'status', ['open', 'under_review'], $periodRange,
        ) : [];
        $bookingCounts = $isStudent ? [] : $this->summarizeStatuses(
            Booking::query()->when(! $isAdmin, fn ($query) => $query->where('user_id', $user->id)),
            'booking_status', ['pending', 'approved'], $periodRange,
        );

        $recentIncidents = null;
        $recentBookings = null;

        if ($isAdmin) {
            $inventoryCounts = array_map('intval', (array) InventoryItem::query()->toBase()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw("COALESCE(SUM(CASE WHEN `condition` = 'working' THEN 1 ELSE 0 END), 0) as working")
                ->selectRaw("COALESCE(SUM(CASE WHEN `condition` = 'defective' THEN 1 ELSE 0 END), 0) as defective")
                ->selectRaw("COALESCE(SUM(CASE WHEN `condition` = 'under_repair' THEN 1 ELSE 0 END), 0) as under_repair")
                ->selectRaw('COALESCE(SUM(CASE WHEN expiration_date BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as expiring', [now()->startOfDay(), now()->addDays(30)->endOfDay()])
                ->selectRaw('COALESCE(SUM(CASE WHEN expiration_date < ? THEN 1 ELSE 0 END), 0) as expired', [now()->startOfDay()])
                ->first());

            $stats = [
                'pendingBookings' => $bookingCounts['pending'],
                'openIncidents' => $incidentCounts['open'] + $incidentCounts['under_review'],
                'inventoryTotal' => $inventoryCounts['total'],
                'inventoryExpiryAlerts' => $inventoryCounts['expired'] + $inventoryCounts['expiring'],
            ];

            $inventorySummary = [
                'working' => $inventoryCounts['working'],
                'defective' => $inventoryCounts['defective'],
                'under_repair' => $inventoryCounts['under_repair'],
            ];

            $overview = [
                'inventory' => [
                    'total' => $inventoryCounts['total'],
                    'defective' => $inventorySummary['defective'],
                ],
                'bookings' => [
                    'total' => $bookingCounts['period_total'],
                    'pending' => $stats['pendingBookings'],
                ],
                'incidents' => [
                    'total' => $incidentCounts['period_total'],
                    'unresolved' => $stats['openIncidents'],
                ],
            ];

            $pendingActions = [
                'bookingApprovals' => $stats['pendingBookings'],
                'incidentsUnresolved' => $stats['openIncidents'],
            ];

            $overview['pendingActions'] = ['total' => array_sum($pendingActions)];

            $inventoryAlerts = [
                'expiringSoon' => $inventoryCounts['expiring'],
                'expired' => $inventoryCounts['expired'],
                'defective' => $inventorySummary['defective'],
                'underRepair' => $inventorySummary['under_repair'],
            ];

            $activitySeries = $this->buildActivitySeries($period, [
                'bookings' => Booking::query(),
                'incidents' => IncidentReport::query(),
            ]);

            $recentIncidents = IncidentReport::with('reporter:id,name')
                ->select(['id', 'reported_by', 'incident_type', 'status', 'incident_date'])
                ->latest()
                ->take(5)
                ->get()
                ->map(fn (IncidentReport $i) => [
                    'id' => $i->id,
                    'reporter_name' => $i->reporter?->name ?? 'Deleted User',
                    'type' => $i->incident_type,
                    'status' => $i->status,
                    'date' => $i->incident_date?->toIso8601String(),
                ]);

            $recentBookings = Booking::with(['user:id,name', 'facility:id,facility_name'])
                ->select(['id', 'user_id', 'facility_id', 'booking_status', 'booking_date'])
                ->latest()
                ->take(5)
                ->get()
                ->map(fn (Booking $b) => [
                    'id' => $b->id,
                    'user_name' => $b->user?->name ?? 'Deleted User',
                    'facility' => $b->facility?->facility_name ?? 'Unknown Facility',
                    'status' => $b->booking_status,
                    'date' => $b->booking_date,
                ]);
        } else {
            $stats = [];
            $overview = [];
            $pendingActions = [];

            if (! $isStudent) {
                $pendingBookings = $bookingCounts['pending'];
                $approvedBookings = $bookingCounts['approved'];
                $upcomingBookings = Booking::where('user_id', $user->id)
                    ->where('booking_status', 'approved')
                    ->where('booking_date', '>=', now()->toDateString())
                    ->count();

                $stats = [
                    'myBookings' => $bookingCounts['total'],
                    'pendingBookings' => $pendingBookings,
                    'approvedBookings' => $approvedBookings,
                    'upcomingBookings' => $upcomingBookings,
                ];

                $overview['bookings'] = [
                    'total' => $bookingCounts['period_total'],
                    'pending' => $pendingBookings,
                    'approved' => $approvedBookings,
                ];

                $pendingActions['bookingApprovals'] = $pendingBookings;

                $recentBookings = Booking::with('facility:id,facility_name')
                    ->where('user_id', $user->id)
                    ->select(['id', 'facility_id', 'booking_status', 'booking_date'])
                    ->latest()
                    ->take(5)
                    ->get()
                    ->map(fn (Booking $b) => [
                        'id' => $b->id,
                        'user_name' => $user->name,
                        'facility' => $b->facility?->facility_name ?? 'Unknown Facility',
                        'status' => $b->booking_status,
                        'date' => $b->booking_date,
                    ]);
            }

            $overview['pendingActions'] = ['total' => array_sum($pendingActions)];

            $inventoryAlerts = null;
            $activitySeries = $isStudent
                ? null
                : $this->buildActivitySeries($period, [
                    'bookings' => Booking::where('user_id', $user->id),
                ]);

            $recentIncidents = [];
        }

        return Inertia::render('dashboard', [
            'stats' => $stats,
            'isAdmin' => $isAdmin,
            'period' => $period,
            'overview' => $overview,
            'pendingActions' => $pendingActions,
            'inventoryAlerts' => $inventoryAlerts,
            'activitySeries' => $activitySeries,
            'recentIncidents' => $recentIncidents ?? collect(),
            'recentBookings' => $recentBookings ?? collect(),
        ]);
    }

    /**
     * @param  list<string>  $statuses
     * @param  array{CarbonInterface, CarbonInterface}  $periodRange
     * @return array<string, int>
     */
    private function summarizeStatuses(EloquentBuilder $query, string $statusColumn, array $statuses, array $periodRange): array
    {
        $summary = $query->toBase()->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as period_total', $periodRange);
        $column = $summary->getGrammar()->wrap($statusColumn);

        foreach ($statuses as $status) {
            $alias = $summary->getGrammar()->wrap($status);
            $summary->selectRaw("COALESCE(SUM(CASE WHEN {$column} = ? THEN 1 ELSE 0 END), 0) as {$alias}", [$status]);
        }

        return array_map('intval', (array) $summary->first());
    }

    /**
     * Build the system activity chart buckets for the selected period.
     *
     * @param  array<string, EloquentBuilder>  $sources
     * @return array{labels: string[]} & array<string, int[]>
     */
    private function buildActivitySeries(string $period, array $sources): array
    {
        $driver = DB::connection()->getDriverName();

        $dayExpression = $driver === 'sqlite'
            ? "strftime('%Y-%m-%d', created_at)"
            : 'DATE_FORMAT(created_at, "%Y-%m-%d")';

        $monthExpression = $driver === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : 'DATE_FORMAT(created_at, "%Y-%m")';

        if ($period === 'month') {
            $start = now()->subDays(29)->startOfDay();
            $expression = $dayExpression;
            $buckets = [];

            for ($i = 5; $i >= 0; $i--) {
                $bucketEnd = now()->subDays($i * 5);
                $bucketStart = $bucketEnd->copy()->subDays(4);
                $keys = [];

                for ($day = $bucketStart->copy(); $day->lte($bucketEnd); $day = $day->addDay()) {
                    $keys[] = $day->format('Y-m-d');
                }

                $buckets[] = ['label' => $bucketStart->format('M j'), 'keys' => $keys];
            }
        } else {
            $start = now()->subMonths(11)->startOfMonth();
            $expression = $monthExpression;
            $buckets = [];

            for ($i = 11; $i >= 0; $i--) {
                $month = now()->subMonths($i);
                $buckets[] = ['label' => $month->format('M'), 'keys' => [$month->format('Y-m')]];
            }
        }

        $counts = [];

        foreach ($sources as $key => $builder) {
            $counts[$key] = $this->countBy($builder, $expression, $start);
        }

        $labels = [];
        $series = array_fill_keys(array_keys($sources), []);

        foreach ($buckets as $bucket) {
            $labels[] = $bucket['label'];

            foreach (array_keys($sources) as $key) {
                $total = 0;

                foreach ($bucket['keys'] as $bucketKey) {
                    $total += (int) $counts[$key]->get($bucketKey, 0);
                }

                $series[$key][] = $total;
            }
        }

        return ['labels' => $labels] + $series;
    }

    /**
     * Count builder rows grouped by a driver-specific date expression.
     *
     * @return Collection<string, int>
     */
    private function countBy(EloquentBuilder $builder, string $dateExpression, CarbonInterface $start): Collection
    {
        return $builder
            ->where('created_at', '>=', $start)
            ->toBase()
            ->selectRaw("{$dateExpression} as bucket, COUNT(*) as total")
            ->groupBy('bucket')
            ->pluck('total', 'bucket');
    }
}
