<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Campus;
use App\Models\IncidentReport;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, WorkingHoursSlaService $slaService): Response
    {
        /** @var User $user */
        $user = $request->user()->loadMissing('role');

        $isAdmin = $user->role->role_name === 'ict_admin';
        $isStudent = $user->role->role_name === 'student';
        $isTechnician = ! $isAdmin && $user->isDesignatedTechnician();
        $campus = $user->campus_id !== null
            ? Campus::query()->find($user->campus_id, ['id', 'name'])
            : Campus::query()->where('is_default', true)->first(['id', 'name']);
        $userCampusId = $campus !== null ? $campus->id : Campus::defaultId();
        $campusName = $campus?->name;

        $period = $request->query('period');

        if (! in_array($period, ['month', 'year'], true)) {
            $period = 'month';
        }

        $periodRange = match ($period) {
            'month' => [now()->subDays(29)->startOfDay(), now()->endOfDay()],
            default => [now()->subDays(364)->startOfDay(), now()->endOfDay()],
        };

        $incidentCounts = $isAdmin
            ? $this->summarizeIncidentStatuses(IncidentReport::query(), $periodRange)
            : [];
        $bookingCounts = $isStudent ? [] : $this->summarizeBookingStatuses(
            Booking::query()
                ->when(
                    $isAdmin && $userCampusId !== null,
                    fn (EloquentBuilder $query) => $query->whereHas(
                        'facility',
                        fn (EloquentBuilder $facility) => $facility->where('campus_id', $userCampusId),
                    ),
                )
                ->when(! $isAdmin, fn (EloquentBuilder $query) => $query->where('user_id', $user->id)),
            $periodRange,
        );

        $recentIncidents = null;
        $recentBookings = null;
        $recentJobRequests = [];
        $assignedJobRequests = [];

        if ($isAdmin) {
            $inventoryCounts = array_map('intval', (array) InventoryItem::query()
                ->when($userCampusId !== null, fn (EloquentBuilder $query) => $query->where('campus_id', $userCampusId))
                ->toBase()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw("COALESCE(SUM(CASE WHEN `condition` = 'working' THEN 1 ELSE 0 END), 0) as working")
                ->selectRaw("COALESCE(SUM(CASE WHEN `condition` = 'defective' THEN 1 ELSE 0 END), 0) as defective")
                ->selectRaw("COALESCE(SUM(CASE WHEN `condition` = 'under_repair' THEN 1 ELSE 0 END), 0) as under_repair")
                ->selectRaw('COALESCE(SUM(CASE WHEN expiration_date BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as expiring', [now()->startOfDay(), now()->addDays(30)->endOfDay()])
                ->selectRaw('COALESCE(SUM(CASE WHEN expiration_date < ? THEN 1 ELSE 0 END), 0) as expired', [now()->startOfDay()])
                ->first());

            $ictBaseQuery = JobRequest::query()
                ->when($userCampusId !== null, fn (EloquentBuilder $query) => $query->where('campus_id', $userCampusId));

            $ictRow = (clone $ictBaseQuery)->toBase()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('COALESCE(SUM(CASE WHEN requested_at BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as period_total', $periodRange)
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'incoming' THEN 1 ELSE 0 END), 0) as incoming")
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'needs_info' THEN 1 ELSE 0 END), 0) as needs_info")
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'evaluated' THEN 1 ELSE 0 END), 0) as awaiting_assignment")
                ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('assigned', 'in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as in_progress")
                ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification', 'verified', 'report_pending', 'repair_approved', 'closed') THEN 1 ELSE 0 END), 0) as completed_total")
                ->first();

            $ictTotal = (int) ($ictRow->total ?? 0);
            $ictPeriodTotal = (int) ($ictRow->period_total ?? 0);
            $ictIncoming = (int) ($ictRow->incoming ?? 0);
            $ictNeedsInfo = (int) ($ictRow->needs_info ?? 0);
            $ictAwaitingAssignment = (int) ($ictRow->awaiting_assignment ?? 0);
            $ictInProgress = (int) ($ictRow->in_progress ?? 0);

            $repairApprovalsPending = TechnicalReport::query()
                ->where('approval_status', TechnicalReport::APPROVAL_PENDING)
                ->when(
                    $userCampusId !== null,
                    fn (EloquentBuilder $query) => $query->whereHas('jobRequest', fn (EloquentBuilder $jr) => $jr->where('campus_id', $userCampusId)),
                )
                ->count();

            $ictOverdue = ($ictIncoming + $ictNeedsInfo + $ictAwaitingAssignment + $ictInProgress) > 0
                ? $this->countSlaOverdue(
                    (clone $ictBaseQuery)->whereIn('status', [
                        JobRequest::STATUS_INCOMING,
                        JobRequest::STATUS_NEEDS_INFO,
                        JobRequest::STATUS_EVALUATED,
                        JobRequest::STATUS_ASSIGNED,
                        JobRequest::STATUS_IN_PROGRESS,
                        JobRequest::STATUS_REOPENED,
                    ]),
                    $slaService,
                )
                : 0;

            $stats = [
                'pendingBookings' => $bookingCounts['pending'],
                'openIncidents' => $incidentCounts['open'] + $incidentCounts['under_review'],
                'inventoryTotal' => $inventoryCounts['total'],
                'inventoryExpiryAlerts' => $inventoryCounts['expired'] + $inventoryCounts['expiring'],
                'ictRequestsTotal' => $ictTotal,
                'ictIncoming' => $ictIncoming,
                'ictOverdue' => $ictOverdue,
                'ictRepairApprovals' => $repairApprovalsPending,
            ];

            $inventorySummary = [
                'working' => $inventoryCounts['working'],
                'defective' => $inventoryCounts['defective'],
                'under_repair' => $inventoryCounts['under_repair'],
            ];

            $pendingActions = [
                'ictIncoming' => $ictIncoming,
                'ictAssignment' => $ictAwaitingAssignment,
                'ictRepairApprovals' => $repairApprovalsPending,
                'bookingApprovals' => $stats['pendingBookings'],
                'incidentsUnresolved' => $stats['openIncidents'],
            ];

            $overview = [
                'ictSupport' => [
                    'total' => $ictTotal,
                    'periodTotal' => $ictPeriodTotal,
                    'incoming' => $ictIncoming,
                    'needsInfo' => $ictNeedsInfo,
                    'awaitingAssignment' => $ictAwaitingAssignment,
                    'inProgress' => $ictInProgress,
                    'repairApprovals' => $repairApprovalsPending,
                    'overdue' => $ictOverdue,
                ],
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
                'pendingActions' => ['total' => array_sum($pendingActions)],
            ];

            $inventoryAlerts = [
                'expiringSoon' => $inventoryCounts['expiring'],
                'expired' => $inventoryCounts['expired'],
                'defective' => $inventorySummary['defective'],
                'underRepair' => $inventorySummary['under_repair'],
            ];

            $activitySeries = $this->buildActivitySeries($period, [
                'bookings' => Booking::query()->when(
                    $userCampusId !== null,
                    fn (EloquentBuilder $query) => $query->whereHas(
                        'facility',
                        fn (EloquentBuilder $facility) => $facility->where('campus_id', $userCampusId),
                    ),
                ),
                'jobRequests' => clone $ictBaseQuery,
                'incidents' => IncidentReport::query(),
            ]);

            $recentJobRequests = $ictTotal > 0
                ? (clone $ictBaseQuery)
                    ->with('requester:id,name')
                    ->select(['id', 'form_number', 'requester_id', 'priority_level', 'status', 'problem_description', 'requested_at'])
                    ->latest('requested_at')
                    ->take(5)
                    ->get()
                    ->map(fn (JobRequest $jobRequest): array => [
                        'id' => $jobRequest->id,
                        'form_number' => $jobRequest->form_number,
                        'requester_name' => $jobRequest->requester->name ?? 'Unknown User',
                        'priority' => $jobRequest->priority_level,
                        'status' => $jobRequest->status,
                        'description' => mb_strimwidth((string) $jobRequest->problem_description, 0, 80, '...'),
                        'date' => $jobRequest->requested_at?->toIso8601String(),
                    ])
                    ->all()
                : [];

            $recentIncidents = IncidentReport::with('reporter:id,name')
                ->select(['id', 'reported_by', 'incident_type', 'status', 'incident_date'])
                ->latest()
                ->take(5)
                ->get()
                ->map(fn (IncidentReport $i): array => [
                    'id' => $i->id,
                    'reporter_name' => $i->reporter->name ?? 'Deleted User',
                    'type' => $i->incident_type,
                    'status' => $i->status,
                    'date' => $i->incident_date?->toIso8601String(),
                ])
                ->all();

            $recentBookings = Booking::with(['user:id,name', 'facility:id,facility_name'])
                ->when(
                    $userCampusId !== null,
                    fn (EloquentBuilder $query) => $query->whereHas(
                        'facility',
                        fn (EloquentBuilder $facility) => $facility->where('campus_id', $userCampusId),
                    ),
                )
                ->select(['id', 'user_id', 'facility_id', 'booking_status', 'booking_date'])
                ->latest()
                ->take(5)
                ->get()
                ->map(fn (Booking $b): array => [
                    'id' => $b->id,
                    'user_name' => $b->user->name ?? 'Deleted User',
                    'facility' => $b->facility->facility_name ?? 'Unknown Facility',
                    'status' => $b->booking_status,
                    'date' => $b->booking_date,
                ])
                ->all();
        } else {
            $stats = [];
            $overview = [];
            $pendingActions = [];

            $myRequestsQuery = JobRequest::query()
                ->where('requester_id', $user->id)
                ->when($userCampusId !== null, fn (EloquentBuilder $query) => $query->where('campus_id', $userCampusId));

            $myRequestRow = (clone $myRequestsQuery)->toBase()
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('COALESCE(SUM(CASE WHEN requested_at BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as period_total', $periodRange)
                ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('incoming', 'evaluated', 'assigned', 'in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as active")
                ->selectRaw("COALESCE(SUM(CASE WHEN status = 'needs_info' THEN 1 ELSE 0 END), 0) as needs_info")
                ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification') THEN 1 ELSE 0 END), 0) as to_verify")
                ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('verified', 'report_pending', 'repair_approved', 'closed') THEN 1 ELSE 0 END), 0) as resolved")
                ->first();

            $myTotal = (int) ($myRequestRow->total ?? 0);
            $myPeriodTotal = (int) ($myRequestRow->period_total ?? 0);
            $myActive = (int) ($myRequestRow->active ?? 0);
            $myNeedsInfo = (int) ($myRequestRow->needs_info ?? 0);
            $myToVerify = (int) ($myRequestRow->to_verify ?? 0);
            $myResolved = (int) ($myRequestRow->resolved ?? 0);

            $overview['ictSupport'] = [
                'total' => $myTotal,
                'periodTotal' => $myPeriodTotal,
                'active' => $myActive,
                'needsInfo' => $myNeedsInfo,
                'toVerify' => $myToVerify,
                'resolved' => $myResolved,
            ];

            $pendingActions['ictToVerify'] = $myToVerify;
            $pendingActions['ictNeedsInfo'] = $myNeedsInfo;

            if ($isTechnician) {
                $assignedBase = JobRequest::query()
                    ->where('assigned_staff_id', $user->id)
                    ->when($userCampusId !== null, fn (EloquentBuilder $query) => $query->where('campus_id', $userCampusId));

                $assignedRow = (clone $assignedBase)->toBase()
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw("COALESCE(SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END), 0) as pending_start")
                    ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as in_progress")
                    ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification', 'verified', 'report_pending', 'repair_approved', 'closed') THEN 1 ELSE 0 END), 0) as completed")
                    ->first();

                $assignedPendingStart = (int) ($assignedRow->pending_start ?? 0);
                $assignedInProgress = (int) ($assignedRow->in_progress ?? 0);
                $assignedActive = $assignedPendingStart + $assignedInProgress;
                $assignedCompleted = (int) ($assignedRow->completed ?? 0);
                $assignedOverdue = $assignedActive > 0
                    ? $this->countSlaOverdue(
                        (clone $assignedBase)->whereIn('status', [
                            JobRequest::STATUS_ASSIGNED,
                            JobRequest::STATUS_IN_PROGRESS,
                            JobRequest::STATUS_REOPENED,
                        ]),
                        $slaService,
                    )
                    : 0;

                $overview['assignedTasks'] = [
                    'total' => (int) ($assignedRow->total ?? 0),
                    'active' => $assignedActive,
                    'pendingStart' => $assignedPendingStart,
                    'inProgress' => $assignedInProgress,
                    'completed' => $assignedCompleted,
                    'overdue' => $assignedOverdue,
                ];

                $pendingActions['assignedTechTasks'] = $assignedActive;
                $pendingActions['assignedOverdue'] = $assignedOverdue;

                $assignedJobRequests = $assignedActive > 0
                    ? (clone $assignedBase)
                        ->with(['requester:id,name', 'department:id,name'])
                        ->whereIn('status', [
                            JobRequest::STATUS_ASSIGNED,
                            JobRequest::STATUS_IN_PROGRESS,
                            JobRequest::STATUS_REOPENED,
                        ])
                        ->orderByRaw("CASE priority_level WHEN 'urgent' THEN 1 WHEN 'high' THEN 2 WHEN 'medium' THEN 3 ELSE 4 END ASC")
                        ->oldest('requested_at')
                        ->take(5)
                        ->get()
                        ->map(function (JobRequest $jobRequest) use ($slaService): array {
                            $sla = $slaService->responseSlaSnapshot($jobRequest);

                            return [
                                'id' => $jobRequest->id,
                                'form_number' => $jobRequest->form_number,
                                'requester_name' => $jobRequest->requester->name ?? 'Unknown User',
                                'department_name' => $jobRequest->department?->name,
                                'priority_level' => $jobRequest->priority_level,
                                'status' => $jobRequest->status,
                                'problem_description' => mb_strimwidth((string) $jobRequest->problem_description, 0, 90, '...'),
                                'is_overdue' => $sla['is_overdue'],
                                'due_at' => $sla['due_at'],
                            ];
                        })
                        ->all()
                    : [];
            }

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
                    ->map(fn (Booking $b): array => [
                        'id' => $b->id,
                        'user_name' => $user->name,
                        'facility' => $b->facility->facility_name ?? 'Unknown Facility',
                        'status' => $b->booking_status,
                        'date' => $b->booking_date,
                    ])
                    ->all();
            }

            $overview['pendingActions'] = ['total' => array_sum($pendingActions)];

            $recentJobRequests = ($myTotal > 0 || $isTechnician)
                ? JobRequest::query()
                    ->with('requester:id,name')
                    ->where(function (EloquentBuilder $query) use ($user, $isTechnician): void {
                        $query->where('requester_id', $user->id)
                            ->when($isTechnician, fn (EloquentBuilder $q) => $q->orWhere('assigned_staff_id', $user->id));
                    })
                    ->when($userCampusId !== null, fn (EloquentBuilder $query) => $query->where('campus_id', $userCampusId))
                    ->select(['id', 'form_number', 'requester_id', 'priority_level', 'status', 'problem_description', 'requested_at'])
                    ->latest('requested_at')
                    ->take(5)
                    ->get()
                    ->map(fn (JobRequest $jobRequest): array => [
                        'id' => $jobRequest->id,
                        'form_number' => $jobRequest->form_number,
                        'requester_name' => $jobRequest->requester->name ?? $user->name,
                        'priority' => $jobRequest->priority_level,
                        'status' => $jobRequest->status,
                        'description' => mb_strimwidth((string) $jobRequest->problem_description, 0, 80, '...'),
                        'date' => $jobRequest->requested_at?->toIso8601String(),
                    ])
                    ->all()
                : [];

            $inventoryAlerts = null;
            $activitySeries = $isStudent
                ? null
                : $this->buildActivitySeries($period, [
                    'bookings' => Booking::where('user_id', $user->id),
                    'jobRequests' => JobRequest::query()
                        ->when($userCampusId !== null, fn (EloquentBuilder $query) => $query->where('campus_id', $userCampusId))
                        ->where(function (EloquentBuilder $query) use ($user, $isTechnician): void {
                            $query->where('requester_id', $user->id)
                                ->when($isTechnician, fn (EloquentBuilder $q) => $q->orWhere('assigned_staff_id', $user->id));
                        }),
                ]);

            $recentIncidents = [];
        }

        return Inertia::render('dashboard', [
            'stats' => $stats,
            'isAdmin' => $isAdmin,
            'isTechnician' => $isTechnician,
            'campusName' => $campusName,
            'period' => $period,
            'overview' => $overview,
            'pendingActions' => $pendingActions,
            'assignedJobRequests' => $assignedJobRequests,
            'inventoryAlerts' => $inventoryAlerts,
            'activitySeries' => $activitySeries,
            'recentJobRequests' => $recentJobRequests,
            'recentIncidents' => $recentIncidents,
            'recentBookings' => $recentBookings ?? [],
        ]);
    }

    /**
     * Count open requests exceeding the official working-hours SLA threshold.
     *
     * @param  EloquentBuilder<JobRequest>  $query
     */
    private function countSlaOverdue(EloquentBuilder $query, WorkingHoursSlaService $slaService): int
    {
        return $query
            ->select(['id', 'campus_id', 'requested_at', 'evaluated_at', 'responded_at', 'response_due_at', 'resolution_due_at', 'status', 'needs_temp_replacement'])
            ->get()
            ->filter(fn (JobRequest $jobRequest): bool => $slaService->isResponseOverdue($jobRequest) || $slaService->isResolutionOverdue($jobRequest))
            ->count();
    }

    /**
     * @param  EloquentBuilder<IncidentReport>  $query
     * @param  array{CarbonInterface, CarbonInterface}  $periodRange
     * @return array<string, int>
     */
    private function summarizeIncidentStatuses(EloquentBuilder $query, array $periodRange): array
    {
        return array_map('intval', (array) $query->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as period_total', $periodRange)
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END), 0) as open")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'under_review' THEN 1 ELSE 0 END), 0) as under_review")
            ->first());
    }

    /**
     * @param  EloquentBuilder<Booking>  $query
     * @param  array{CarbonInterface, CarbonInterface}  $periodRange
     * @return array<string, int>
     */
    private function summarizeBookingStatuses(EloquentBuilder $query, array $periodRange): array
    {
        return array_map('intval', (array) $query->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('COALESCE(SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END), 0) as period_total', $periodRange)
            ->selectRaw("COALESCE(SUM(CASE WHEN booking_status = 'pending' THEN 1 ELSE 0 END), 0) as pending")
            ->selectRaw("COALESCE(SUM(CASE WHEN booking_status = 'approved' THEN 1 ELSE 0 END), 0) as approved")
            ->first());
    }

    /**
     * Build the system activity chart buckets for the selected period.
     *
     * @param  array<string, EloquentBuilder<covariant Model>>  $sources
     * @return array<string, list<int>|list<string>>
     */
    private function buildActivitySeries(string $period, array $sources): array
    {
        $byMonth = $period !== 'month';

        if (! $byMonth) {
            $start = now()->subDays(29)->startOfDay();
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
            $buckets = [];

            for ($i = 11; $i >= 0; $i--) {
                $month = now()->subMonths($i);
                $buckets[] = ['label' => $month->format('M'), 'keys' => [$month->format('Y-m')]];
            }
        }

        $counts = [];

        foreach ($sources as $key => $builder) {
            $counts[$key] = $this->countBy($builder, $byMonth, $start);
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
     * @param  EloquentBuilder<covariant Model>  $builder
     * @return Collection<string, int|string>
     */
    private function countBy(EloquentBuilder $builder, bool $byMonth, CarbonInterface $start): Collection
    {
        $driver = DB::connection()->getDriverName();

        $query = $builder
            ->where('created_at', '>=', $start)
            ->toBase();

        if ($driver === 'sqlite') {
            $query->selectRaw($byMonth
                ? "strftime('%Y-%m', created_at) as bucket, COUNT(*) as total"
                : "strftime('%Y-%m-%d', created_at) as bucket, COUNT(*) as total");
        } else {
            $query->selectRaw($byMonth
                ? 'DATE_FORMAT(created_at, "%Y-%m") as bucket, COUNT(*) as total'
                : 'DATE_FORMAT(created_at, "%Y-%m-%d") as bucket, COUNT(*) as total');
        }

        return $query
            ->groupBy('bucket')
            ->pluck('total', 'bucket');
    }
}
