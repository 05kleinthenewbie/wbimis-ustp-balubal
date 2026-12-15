<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Models\Campus;
use App\Models\DefectiveEquipment;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\SystemSetting;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IctDashboardController extends Controller
{
    /**
     * Render the role-scoped ICT Technical Support & Services management dashboard.
     */
    public function __invoke(Request $request, WorkingHoursSlaService $slaService): Response
    {
        Gate::authorize('viewAny', JobRequest::class);

        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdministrator();
        $isDesignatedTech = $user->isDesignatedTechnician();
        $userCampusId = $user->resolvedCampusId();

        $scopeFilter = static function (Builder $query) use ($user, $isAdmin, $isDesignatedTech, $userCampusId): void {
            if ($isAdmin) {
                if ($userCampusId !== null) {
                    $query->where('job_requests.campus_id', $userCampusId);
                }

                return;
            }

            if ($isDesignatedTech) {
                if ($userCampusId !== null) {
                    $query->where('job_requests.campus_id', $userCampusId);
                }

                $query->where(function (Builder $inner) use ($user): void {
                    $inner->where('requester_id', $user->id)
                        ->orWhere('assigned_staff_id', $user->id);
                });

                return;
            }

            $query->where('requester_id', $user->id);
        };

        $baseQuery = JobRequest::query();
        $scopeFilter($baseQuery);

        $statusCountsRow = (clone $baseQuery)->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('incoming', 'needs_info') THEN 1 ELSE 0 END), 0) as pending_requests")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'incoming' THEN 1 ELSE 0 END), 0) as awaiting_evaluation")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'evaluated' THEN 1 ELSE 0 END), 0) as awaiting_assignment")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('assigned', 'in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as in_progress")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification') THEN 1 ELSE 0 END), 0) as awaiting_verification")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification', 'verified', 'report_pending', 'repair_approved', 'closed') THEN 1 ELSE 0 END), 0) as completed_requests")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END), 0) as closed_requests")
            ->first();

        $openRequests = (clone $baseQuery)
            ->with([
                'requester' => fn ($q) => $q->without(['role', 'studentProfile', 'facultyProfile'])->select(['id', 'name']),
                'department:id,name',
                'assignedStaff' => fn ($q) => $q->without(['role', 'studentProfile', 'facultyProfile'])->select(['id', 'name']),
            ])
            ->whereNotIn('status', [JobRequest::STATUS_CLOSED, JobRequest::STATUS_REJECTED])
            ->latest('requested_at')
            ->get();

        $overdueCount = 0;
        $approachingCount = 0;
        $slaWatchlist = [];
        $now = CarbonImmutable::now();
        $slaConfig = SystemSetting::slaReference($userCampusId);

        foreach ($openRequests as $jr) {
            $snapshot = $slaService->responseSlaSnapshot($jr, $now, $slaConfig);
            $isResOverdue = $slaService->isResolutionOverdue($jr, $now);

            if ($snapshot['is_overdue'] || $isResOverdue) {
                $overdueCount++;
            } elseif ($snapshot['is_approaching']) {
                $approachingCount++;
            }

            if ($snapshot['is_overdue'] || $snapshot['is_approaching'] || $isResOverdue || $jr->needs_temp_replacement) {
                $slaWatchlist[] = [
                    'id' => $jr->id,
                    'form_number' => $jr->form_number,
                    'status' => $jr->status,
                    'priority_level' => $jr->priority_level,
                    'requester_name' => $isAdmin || $jr->requester_id === $user->id
                        ? ($jr->requester->name ?? 'N/A')
                        : 'Assigned Task',
                    'department_name' => $jr->department?->name,
                    'sla_status' => $snapshot['status'],
                    'elapsed_working_hours' => $snapshot['elapsed_working_hours'],
                    'remaining_working_hours' => $snapshot['remaining_working_hours'],
                    'is_overdue' => $snapshot['is_overdue'] || $isResOverdue,
                    'is_approaching' => $snapshot['is_approaching'],
                    'needs_temp_replacement' => $jr->needs_temp_replacement,
                    'due_at' => $snapshot['due_at'],
                ];
            }
        }

        $repairApprovalCount = $isAdmin
            ? TechnicalReport::query()
                ->where('approval_status', TechnicalReport::APPROVAL_PENDING)
                ->when(
                    $userCampusId !== null,
                    fn (Builder $q) => $q->whereHas('jobRequest', fn (Builder $jr) => $jr->where('campus_id', $userCampusId))
                )
                ->count()
            : ($isDesignatedTech
                ? TechnicalReport::query()
                    ->where('approval_status', TechnicalReport::APPROVAL_PENDING)
                    ->where(function (Builder $q) use ($user): void {
                        $q->where('submitted_by_id', $user->id)
                            ->orWhereHas('jobRequest', fn (Builder $jr) => $jr->where('assigned_staff_id', $user->id));
                    })
                    ->count()
                : 0);

        $equipmentUnderRepair = $isAdmin
            ? InventoryItem::query()
                ->where('condition', 'under_repair')
                ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
                ->count()
            : ($isDesignatedTech
                ? InventoryItem::query()
                    ->where('condition', 'under_repair')
                    ->whereHas('jobRequests', fn (Builder $jr) => $jr->where('assigned_staff_id', $user->id))
                    ->count()
                : 0);

        $defectiveLinkedCount = $isAdmin
            ? DefectiveEquipment::query()
                ->whereNotNull('job_request_id')
                ->when(
                    $userCampusId !== null,
                    fn (Builder $q) => $q->whereHas('jobRequest', fn (Builder $jr) => $jr->where('campus_id', $userCampusId))
                )
                ->count()
            : ($isDesignatedTech
                ? DefectiveEquipment::query()
                    ->whereNotNull('job_request_id')
                    ->whereHas('jobRequest', fn (Builder $jr) => $jr->where('assigned_staff_id', $user->id))
                    ->count()
                : 0);

        $byStatusRows = (clone $baseQuery)->toBase()
            ->selectRaw('status, COUNT(*) as aggregate_count')
            ->groupBy('status')
            ->orderByDesc('aggregate_count')
            ->get();

        $byStatus = [];
        foreach ($byStatusRows as $row) {
            $byStatus[] = [
                'status' => (string) $row->status,
                'count' => (int) $row->aggregate_count,
            ];
        }

        $categoryRows = (clone $baseQuery)->toBase()
            ->join('job_request_services', 'job_requests.id', '=', 'job_request_services.job_request_id')
            ->join('ict_service_types', 'job_request_services.service_type_id', '=', 'ict_service_types.id')
            ->join('ict_service_categories', 'ict_service_types.category_id', '=', 'ict_service_categories.id')
            ->selectRaw('ict_service_categories.name as category_name, COUNT(DISTINCT job_requests.id) as aggregate_count')
            ->groupBy('ict_service_categories.id', 'ict_service_categories.name')
            ->orderByDesc('aggregate_count')
            ->get();

        $byCategory = [];
        foreach ($categoryRows as $row) {
            $byCategory[] = [
                'name' => (string) $row->category_name,
                'count' => (int) $row->aggregate_count,
            ];
        }

        $departmentRows = (clone $baseQuery)->toBase()
            ->leftJoin('departments', 'job_requests.department_id', '=', 'departments.id')
            ->selectRaw("COALESCE(departments.name, 'Unspecified / Student') as department_name, COUNT(*) as aggregate_count")
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('aggregate_count')
            ->limit(8)
            ->get();

        $byDepartment = [];
        foreach ($departmentRows as $row) {
            $byDepartment[] = [
                'name' => (string) $row->department_name,
                'count' => (int) $row->aggregate_count,
            ];
        }

        $monthlyTrends = $this->buildMonthlyTrends($baseQuery, $now);

        $technicianWorkload = [];
        if ($isAdmin) {
            $staffModels = User::assignableTechnicalStaff($userCampusId)
                ->without(['role', 'studentProfile', 'facultyProfile'])
                ->withCount([
                    'assignedJobRequests as active_count' => fn (Builder $q) => $q->whereIn('status', [
                        JobRequest::STATUS_ASSIGNED,
                        JobRequest::STATUS_IN_PROGRESS,
                        JobRequest::STATUS_REOPENED,
                    ]),
                    'assignedJobRequests as completed_count' => fn (Builder $q) => $q->whereIn('status', [
                        JobRequest::STATUS_COMPLETED,
                        JobRequest::STATUS_PENDING_VERIFICATION,
                        JobRequest::STATUS_VERIFIED,
                        JobRequest::STATUS_REPORT_PENDING,
                        JobRequest::STATUS_REPAIR_APPROVED,
                        JobRequest::STATUS_CLOSED,
                    ]),
                ])
                ->orderByDesc('active_count')
                ->limit(10)
                ->get();

            foreach ($staffModels as $staff) {
                $technicianWorkload[] = [
                    'id' => $staff->id,
                    'name' => $staff->name,
                    'expertise' => $staff->expertise,
                    'active' => (int) ($staff->active_count ?? 0),
                    'completed' => (int) ($staff->completed_count ?? 0),
                ];
            }
        } elseif ($isDesignatedTech) {
            $activeOwn = JobRequest::query()
                ->where('assigned_staff_id', $user->id)
                ->whereIn('status', [JobRequest::STATUS_ASSIGNED, JobRequest::STATUS_IN_PROGRESS, JobRequest::STATUS_REOPENED])
                ->count();
            $completedOwn = JobRequest::query()
                ->where('assigned_staff_id', $user->id)
                ->whereIn('status', [
                    JobRequest::STATUS_COMPLETED,
                    JobRequest::STATUS_PENDING_VERIFICATION,
                    JobRequest::STATUS_VERIFIED,
                    JobRequest::STATUS_REPORT_PENDING,
                    JobRequest::STATUS_REPAIR_APPROVED,
                    JobRequest::STATUS_CLOSED,
                ])
                ->count();

            $technicianWorkload[] = [
                'id' => $user->id,
                'name' => $user->name,
                'expertise' => $user->expertise,
                'active' => $activeOwn,
                'completed' => $completedOwn,
            ];
        }

        return Inertia::render('ict-support/dashboard', [
            'roleScope' => $isAdmin ? 'admin' : ($isDesignatedTech ? 'technician' : 'requester'),
            'campusName' => $userCampusId !== null
                ? Campus::query()->whereKey($userCampusId)->value('name')
                : null,
            'kpis' => [
                'total_requests' => (int) ($statusCountsRow->total ?? 0),
                'pending_requests' => (int) ($statusCountsRow->pending_requests ?? 0),
                'awaiting_evaluation' => (int) ($statusCountsRow->awaiting_evaluation ?? 0),
                'awaiting_assignment' => (int) ($statusCountsRow->awaiting_assignment ?? 0),
                'in_progress' => (int) ($statusCountsRow->in_progress ?? 0),
                'awaiting_verification' => (int) ($statusCountsRow->awaiting_verification ?? 0),
                'completed_requests' => (int) ($statusCountsRow->completed_requests ?? 0),
                'closed_requests' => (int) ($statusCountsRow->closed_requests ?? 0),
                'repair_approval_pending' => $repairApprovalCount,
                'overdue_requests' => $overdueCount,
                'approaching_sla' => $approachingCount,
                'equipment_under_repair' => $equipmentUnderRepair,
                'defective_linked_equipment' => $defectiveLinkedCount,
            ],
            'charts' => [
                'byStatus' => $byStatus,
                'byCategory' => $byCategory,
                'byDepartment' => $byDepartment,
                'monthlyTrends' => $monthlyTrends,
                'technicianWorkload' => $technicianWorkload,
            ],
            'slaWatchlist' => array_slice($slaWatchlist, 0, 10),
            'can' => [
                'viewIncoming' => $isAdmin,
                'evaluatePriority' => $user->isIctCoordinator(),
                'assignStaff' => $user->isIctCoordinator(),
                'approveRepairs' => $user->isIctDirector(),
                'viewTechnicalServices' => $isAdmin || $isDesignatedTech,
                'viewReports' => $isAdmin || $isDesignatedTech,
            ],
        ]);
    }

    /**
     * Build 6-month submitted vs completed/closed request trend from actual records.
     *
     * @param  Builder<JobRequest>  $baseQuery
     * @return list<array{month: string, submitted: int, completed: int, closed: int}>
     */
    private function buildMonthlyTrends(Builder $baseQuery, CarbonImmutable $now): array
    {
        $start = $now->subMonths(5)->startOfMonth();
        $rows = (clone $baseQuery)
            ->where(function (Builder $q) use ($start): void {
                $q->where('requested_at', '>=', $start)
                    ->orWhere('completed_at', '>=', $start)
                    ->orWhere('closed_at', '>=', $start);
            })
            ->get(['requested_at', 'completed_at', 'closed_at']);

        $buckets = [];
        for ($i = 5; $i >= 0; $i--) {
            $month = $now->subMonths($i);
            $key = $month->format('Y-m');
            $buckets[$key] = [
                'month' => $month->format('M Y'),
                'submitted' => 0,
                'completed' => 0,
                'closed' => 0,
            ];
        }

        foreach ($rows as $row) {
            if ($row->requested_at !== null) {
                $key = $row->requested_at->format('Y-m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['submitted']++;
                }
            }

            if ($row->completed_at !== null) {
                $key = $row->completed_at->format('Y-m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['completed']++;
                }
            }

            if ($row->closed_at !== null) {
                $key = $row->closed_at->format('Y-m');
                if (isset($buckets[$key])) {
                    $buckets[$key]['closed']++;
                }
            }
        }

        return array_values($buckets);
    }
}
