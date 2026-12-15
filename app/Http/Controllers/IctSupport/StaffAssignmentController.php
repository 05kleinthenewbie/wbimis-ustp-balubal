<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\AssignStaffRequest;
use App\Models\JobRequest;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StaffAssignmentController extends Controller
{
    /**
     * Display the Staff Assignment dispatch workspace for ICT Coordinators (DPM Note 2.2 / Note 3).
     */
    public function index(
        Request $request,
        PriorityEvaluationService $priorityService,
        WorkingHoursSlaService $slaService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isIctCoordinator(), 403, 'Only authorized ICT Coordinators may dispatch technical staff.');
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'evaluated');
        $assignableStatuses = [
            JobRequest::STATUS_EVALUATED,
            JobRequest::STATUS_ASSIGNED,
            JobRequest::STATUS_IN_PROGRESS,
        ];

        $query = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->with([
                'requester:id,name',
                'department:id,name',
                'campus:id,name',
                'assignedStaff:id,name,expertise',
                'services.serviceType.category:id,name',
                'items.inventoryItem:id,property_no,item_name,condition',
            ])
            ->when(
                $statusFilter === 'all',
                fn (Builder $q) => $q->whereIn('status', $assignableStatuses),
                fn (Builder $q) => in_array($statusFilter, $assignableStatuses, true)
                    ? $q->where('status', $statusFilter)
                    : $q->where('status', JobRequest::STATUS_EVALUATED)
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('form_number', 'like', "%{$search}%")
                        ->orWhere('problem_description', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            });

        $priorityService->applyQueueOrdering($query);

        $requests = $query->paginate(15)->withQueryString()->through(
            fn (JobRequest $jr): array => [
                'id' => $jr->id,
                'form_number' => $jr->form_number,
                'status' => $jr->status,
                'priority_level' => $jr->priority_level,
                'priority_basis' => $jr->priority_basis,
                'is_urgent' => $jr->is_urgent,
                'affects_entire_department' => $jr->affects_entire_department,
                'is_repair_request' => $jr->is_repair_request,
                'problem_description' => $jr->problem_description,
                'location' => $jr->location,
                'requested_at' => $jr->requested_at?->toIso8601String(),
                'resolution_due_at' => $jr->resolution_due_at?->toIso8601String(),
                'is_resolution_overdue' => $slaService->isResolutionOverdue($jr),
                'assigned_staff_id' => $jr->assigned_staff_id,
                'requester' => $jr->requester ? ['id' => $jr->requester->id, 'name' => $jr->requester->name] : null,
                'department' => $jr->department ? ['name' => $jr->department->name] : null,
                'campus' => $jr->campus ? ['name' => $jr->campus->name] : null,
                'assigned_staff' => $jr->assignedStaff ? [
                    'id' => $jr->assignedStaff->id,
                    'name' => $jr->assignedStaff->name,
                    'expertise' => $jr->assignedStaff->expertise,
                ] : null,
                'services' => $jr->services->map(fn ($line): array => [
                    'id' => $line->id,
                    'category_name' => $line->serviceType?->category?->name,
                    'service_type_name' => $line->serviceType?->name,
                    'action_requested' => $line->action_requested,
                    'quantity' => $line->quantity,
                ])->values()->all(),
            ]
        );

        $staffList = User::assignableTechnicalStaff($userCampusId)
            ->with(['facultyProfile.department', 'campus:id,name'])
            ->withCount([
                'assignedJobRequests as active_tasks_count' => fn (Builder $q) => $q->whereIn('status', [
                    JobRequest::STATUS_ASSIGNED,
                    JobRequest::STATUS_IN_PROGRESS,
                    JobRequest::STATUS_REOPENED,
                ]),
            ])
            ->orderBy('name')
            ->get()
            ->map(fn (User $member): array => [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'expertise' => $member->expertise,
                'department' => $member->facultyProfile?->department?->name,
                'campus_name' => $member->campus?->name,
                'role_label' => $member->isAdministrator() ? 'ICT Personnel' : 'Designated Technical Staff',
                'active_tasks_count' => (int) ($member->active_tasks_count ?? 0),
            ])->values()->all();

        $statsRow = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->whereIn('status', $assignableStatuses)
            ->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'evaluated' THEN 1 ELSE 0 END), 0) as unassigned")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END), 0) as assigned")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END), 0) as in_progress")
            ->first();

        return Inertia::render('ict-support/staff-assignment', [
            'requests' => $requests,
            'technicalStaff' => $staffList,
            'stats' => [
                'unassigned' => (int) ($statsRow->unassigned ?? 0),
                'assigned' => (int) ($statsRow->assigned ?? 0),
                'in_progress' => (int) ($statsRow->in_progress ?? 0),
            ],
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
        ]);
    }

    /**
     * Dispatch or reassign technical staff to an evaluated job request via Phase 2 workflow service.
     */
    public function assign(
        AssignStaffRequest $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        $validated = $request->validated();
        $staff = User::findOrFail((int) $validated['assigned_staff_id']);

        $updated = $workflow->assignStaff(
            $jobRequest,
            $request->user(),
            $staff,
            $validated['remarks'] ?? null,
        );

        return redirect()
            ->back()
            ->with('status', "Job Request {$updated->form_number} dispatched to {$staff->name}.");
    }
}
