<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\EvaluatePriorityRequest;
use App\Models\JobRequest;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\IctSupport\PriorityEvaluationService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PriorityEvaluationController extends Controller
{
    /**
     * Display the ICT Coordinator / Head, TSU Priority Evaluation workspace (DPM Note 2).
     */
    public function index(
        Request $request,
        PriorityEvaluationService $priorityService,
        WorkingHoursSlaService $slaService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        abort_unless($user->isIctCoordinator(), 403, 'Only authorized ICT Coordinators may evaluate request priority.');
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'pending');
        $selectedId = $request->query('request');

        $evaluatableStatuses = [
            JobRequest::STATUS_INCOMING,
            JobRequest::STATUS_EVALUATED,
            JobRequest::STATUS_ASSIGNED,
        ];

        $query = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->with([
                'requester:id,name,email',
                'department:id,name',
                'campus:id,code,name',
                'evaluatedBy:id,name',
                'services.serviceType.category:id,name',
                'items.inventoryItem:id,property_no,item_name,brand,model,serial_no,condition',
                'attachments.uploadedBy:id,name',
            ])
            ->when(
                $statusFilter === 'pending',
                fn (Builder $q) => $q->where('status', JobRequest::STATUS_INCOMING),
                fn (Builder $q) => in_array($statusFilter, $evaluatableStatuses, true)
                    ? $q->where('status', $statusFilter)
                    : $q->whereIn('status', $evaluatableStatuses)
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('form_number', 'like', "%{$search}%")
                        ->orWhere('problem_description', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            });

        $priorityService->applyQueueOrdering($query);

        $requests = $query->paginate(12)->withQueryString()->through(
            function (JobRequest $jr, int $index) use ($priorityService, $slaService, $user): array {
                $backendSuggestion = $priorityService->analyze(
                    $jr->problem_description,
                    $jr->affects_entire_department,
                    $jr->is_urgent,
                );

                return [
                    'id' => $jr->id,
                    'queue_position' => $index + 1,
                    'form_number' => $jr->form_number,
                    'status' => $jr->status,
                    'suggested_priority' => $jr->suggested_priority ?? $backendSuggestion['priority'],
                    'suggested_basis' => $jr->priority_basis ?: $backendSuggestion['basis'],
                    'priority_level' => $jr->priority_level,
                    'priority_basis' => $jr->priority_basis,
                    'is_urgent' => $jr->is_urgent,
                    'affects_entire_department' => $jr->affects_entire_department,
                    'is_repair_request' => $jr->is_repair_request,
                    'problem_description' => $jr->problem_description,
                    'location' => $jr->location,
                    'request_channel' => $jr->request_channel,
                    'requested_at' => $jr->requested_at?->toIso8601String(),
                    'response_due_at' => $jr->response_due_at?->toIso8601String(),
                    'responded_at' => $jr->responded_at?->toIso8601String(),
                    'evaluated_at' => $jr->evaluated_at?->toIso8601String(),
                    'out_of_commission_since' => $jr->out_of_commission_since?->format('Y-m-d'),
                    'needs_temp_replacement' => $jr->needs_temp_replacement,
                    'is_response_overdue' => $slaService->isResponseOverdue($jr),
                    'qualifies_for_temp_replacement' => $slaService->qualifiesForTemporaryReplacement($jr),
                    'requester' => $jr->requester ? [
                        'id' => $jr->requester->id,
                        'name' => $jr->requester->name,
                        'email' => $jr->requester->email,
                        'contact' => $jr->requester_contact,
                    ] : null,
                    'department' => $jr->department ? ['name' => $jr->department->name] : null,
                    'campus' => $jr->campus ? ['name' => $jr->campus->name] : null,
                    'evaluated_by' => $jr->evaluatedBy ? ['name' => $jr->evaluatedBy->name] : null,
                    'services' => $jr->services->map(fn ($line): array => [
                        'id' => $line->id,
                        'category_name' => $line->serviceType?->category?->name,
                        'service_type_name' => $line->serviceType?->name,
                        'action_requested' => $line->action_requested,
                        'quantity' => $line->quantity,
                        'requires_repair_report' => (bool) $line->serviceType?->requires_repair_report,
                    ])->values()->all(),
                    'items' => $jr->items->map(fn ($row): array => [
                        'id' => $row->id,
                        'inventory_item_id' => $row->inventory_item_id,
                        'reported_issue' => $row->reported_issue,
                        'inventory_item' => $row->inventoryItem ? [
                            'id' => $row->inventoryItem->id,
                            'property_no' => $row->inventoryItem->property_no,
                            'item_name' => $row->inventoryItem->item_name,
                            'condition' => $row->inventoryItem->condition,
                        ] : null,
                    ])->values()->all(),
                    'attachments' => $jr->attachments->map(fn ($att): array => [
                        'id' => $att->id,
                        'original_name' => $att->original_name,
                        'file_size' => $att->file_size,
                        'download_url' => route('ict-support.requests.attachments.download', [$jr->id, $att->id], false),
                    ])->values()->all(),
                    'can' => [
                        'evaluatePriority' => $user->can('evaluatePriority', $jr),
                        'reject' => $user->can('reject', $jr),
                    ],
                ];
            }
        );

        $statsRow = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->whereIn('status', $evaluatableStatuses)
            ->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'incoming' THEN 1 ELSE 0 END), 0) as pending")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'evaluated' THEN 1 ELSE 0 END), 0) as evaluated")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('incoming', 'evaluated', 'assigned') AND (is_urgent = 1 OR priority_level = 'urgent' OR suggested_priority = 'urgent') THEN 1 ELSE 0 END), 0) as urgent")
            ->selectRaw('COALESCE(SUM(CASE WHEN needs_temp_replacement = 1 THEN 1 ELSE 0 END), 0) as temp_replacement')
            ->first();

        return Inertia::render('ict-support/priority-evaluation', [
            'requests' => $requests,
            'selectedRequestId' => is_numeric($selectedId) ? (int) $selectedId : null,
            'stats' => [
                'pending' => (int) ($statsRow->pending ?? 0),
                'evaluated' => (int) ($statsRow->evaluated ?? 0),
                'urgent' => (int) ($statsRow->urgent ?? 0),
                'temp_replacement' => (int) ($statsRow->temp_replacement ?? 0),
            ],
            'priorities' => JobRequest::PRIORITIES,
            'slaReference' => SystemSetting::slaReference($userCampusId),
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
            ],
        ]);
    }

    /**
     * Save official coordinator priority evaluation via Phase 2 PriorityEvaluationService.
     */
    public function evaluate(
        EvaluatePriorityRequest $request,
        JobRequest $jobRequest,
        PriorityEvaluationService $priorityService,
    ): RedirectResponse {
        $validated = $request->validated();

        $updated = $priorityService->evaluate(
            $jobRequest,
            $request->user(),
            $validated['priority_level'],
            $validated['priority_basis'],
            (bool) ($validated['is_urgent'] ?? false),
            array_key_exists('affects_entire_department', $validated)
                ? (bool) $validated['affects_entire_department']
                : null,
            filled($validated['out_of_commission_since'] ?? null)
                ? CarbonImmutable::parse($validated['out_of_commission_since'])
                : null,
            isset($validated['estimated_downtime_days'])
                ? (int) $validated['estimated_downtime_days']
                : null,
        );

        return redirect()
            ->route('ict-support.priority-evaluation.index', ['request' => $updated->id, 'status' => 'all'])
            ->with('status', "Priority evaluated for {$updated->form_number} (".ucfirst((string) $updated->priority_level).').');
    }
}
