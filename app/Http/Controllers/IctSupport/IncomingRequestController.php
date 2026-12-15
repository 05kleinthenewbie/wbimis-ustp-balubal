<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Models\IctServiceCategory;
use App\Models\JobRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class IncomingRequestController extends Controller
{
    /**
     * Display the incoming job requests intake queue for authorized ICT personnel (DPM Note 1).
     */
    public function index(
        Request $request,
        PriorityEvaluationService $priorityService,
        WorkingHoursSlaService $slaService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isAdministrator(), 403, 'Only authorized ICT personnel may access incoming job requests.');
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'incoming_all');
        $priorityFilter = (string) $request->query('priority', 'all');
        $categoryId = $request->query('category_id');
        $overdueOnly = $request->boolean('overdue');

        $queueStatuses = [JobRequest::STATUS_INCOMING, JobRequest::STATUS_NEEDS_INFO];

        $query = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->with([
                'requester:id,name,email',
                'department:id,name',
                'campus:id,code,name',
                'receivedBy:id,name',
                'services.serviceType.category:id,name',
            ])
            ->when(
                $statusFilter === 'incoming_all',
                fn (Builder $q) => $q->whereIn('status', $queueStatuses),
                fn (Builder $q) => in_array($statusFilter, $queueStatuses, true)
                    ? $q->where('status', $statusFilter)
                    : $q->whereIn('status', $queueStatuses)
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('form_number', 'like', "%{$search}%")
                        ->orWhere('problem_description', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(
                $priorityFilter !== 'all' && in_array($priorityFilter, JobRequest::PRIORITIES, true),
                fn (Builder $q) => $q->whereRaw("COALESCE(priority_level, suggested_priority, 'low') = ?", [$priorityFilter])
            )
            ->when(
                filled($categoryId) && is_numeric($categoryId),
                fn (Builder $q) => $q->whereHas(
                    'services.serviceType',
                    fn (Builder $tq) => $tq->where('category_id', (int) $categoryId)
                )
            )
            ->when($overdueOnly, function (Builder $q): void {
                $q->whereNull('responded_at')
                    ->whereNotNull('response_due_at')
                    ->where('response_due_at', '<', now());
            });

        $priorityService->applyQueueOrdering($query);

        $requests = $query->paginate(15)->withQueryString()->through(
            fn (JobRequest $jr): array => [
                'id' => $jr->id,
                'form_number' => $jr->form_number,
                'status' => $jr->status,
                'suggested_priority' => $jr->suggested_priority,
                'priority_level' => $jr->priority_level,
                'priority_basis' => $jr->priority_basis,
                'is_urgent' => $jr->is_urgent,
                'affects_entire_department' => $jr->affects_entire_department,
                'is_repair_request' => $jr->is_repair_request,
                'request_channel' => $jr->request_channel,
                'problem_description' => $jr->problem_description,
                'location' => $jr->location,
                'info_requested_note' => $jr->info_requested_note,
                'requested_at' => $jr->requested_at?->toIso8601String(),
                'response_due_at' => $jr->response_due_at?->toIso8601String(),
                'responded_at' => $jr->responded_at?->toIso8601String(),
                'is_response_overdue' => $slaService->isResponseOverdue($jr),
                'requester' => $jr->requester ? [
                    'id' => $jr->requester->id,
                    'name' => $jr->requester->name,
                    'email' => $jr->requester->email,
                ] : null,
                'department' => $jr->department ? [
                    'id' => $jr->department->id,
                    'name' => $jr->department->name,
                ] : null,
                'campus' => $jr->campus ? [
                    'id' => $jr->campus->id,
                    'name' => $jr->campus->name,
                ] : null,
                'received_by' => $jr->receivedBy ? ['name' => $jr->receivedBy->name] : null,
                'services' => $jr->services->map(fn ($line): array => [
                    'id' => $line->id,
                    'category_name' => $line->serviceType?->category?->name,
                    'service_type_name' => $line->serviceType?->name,
                    'action_requested' => $line->action_requested,
                    'quantity' => $line->quantity,
                ])->values()->all(),
                'can' => [
                    'acknowledge' => $user->can('acknowledge', $jr),
                    'requestInfo' => $user->can('requestInfo', $jr),
                    'evaluatePriority' => $user->can('evaluatePriority', $jr),
                    'reject' => $user->can('reject', $jr),
                ],
            ]
        );

        $statsRow = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->whereIn('status', $queueStatuses)
            ->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'incoming' THEN 1 ELSE 0 END), 0) as incoming")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'needs_info' THEN 1 ELSE 0 END), 0) as needs_info")
            ->selectRaw("COALESCE(SUM(CASE WHEN is_urgent = 1 OR suggested_priority = 'urgent' THEN 1 ELSE 0 END), 0) as urgent")
            ->first();

        $overdueCount = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->whereIn('status', $queueStatuses)
            ->whereNull('responded_at')
            ->whereNotNull('response_due_at')
            ->get()
            ->filter(fn (JobRequest $jr): bool => $slaService->isResponseOverdue($jr))
            ->count();

        return Inertia::render('ict-support/incoming', [
            'requests' => $requests,
            'stats' => [
                'total' => (int) ($statsRow->total ?? 0),
                'incoming' => (int) ($statsRow->incoming ?? 0),
                'needs_info' => (int) ($statsRow->needs_info ?? 0),
                'urgent' => (int) ($statsRow->urgent ?? 0),
                'overdue' => $overdueCount,
            ],
            'categories' => IctServiceCategory::active()->get(['id', 'name']),
            'priorities' => JobRequest::PRIORITIES,
            'slaReference' => SystemSetting::slaReference($userCampusId),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'priority' => $priorityFilter,
                'category_id' => filled($categoryId) ? (string) $categoryId : 'all',
                'overdue' => $overdueOnly,
            ],
        ]);
    }

    /**
     * Acknowledge receipt of an incoming request within the 24h working-hours SLA.
     */
    public function acknowledge(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('acknowledge', $jobRequest);

        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $workflow->acknowledgeIncoming(
            $jobRequest,
            $request->user(),
            $validated['remarks'] ?? null,
        );

        return redirect()
            ->back()
            ->with('status', "Job Request {$updated->form_number} acknowledged.");
    }

    /**
     * Return an incoming request to the requester for missing details (incoming -> needs_info).
     */
    public function requestInfo(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('requestInfo', $jobRequest);

        $validated = $request->validate([
            'info_requested_note' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $updated = $workflow->requestMoreInfo(
            $jobRequest,
            $request->user(),
            $validated['info_requested_note'],
        );

        return redirect()
            ->back()
            ->with('status', "Requested additional details for {$updated->form_number}.");
    }

    /**
     * Reject an invalid request prior to evaluation/dispatch.
     */
    public function reject(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('reject', $jobRequest);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:3', 'max:1000'],
        ]);

        $updated = $workflow->reject(
            $jobRequest,
            $request->user(),
            $validated['rejection_reason'],
        );

        return redirect()
            ->back()
            ->with('status', "Job Request {$updated->form_number} rejected.");
    }
}
