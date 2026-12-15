<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\LogTechnicalServiceRequest;
use App\Http\Requests\IctSupport\UpdateEquipmentConditionRequest;
use App\Models\IctServiceCategory;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestAttachment;
use App\Models\JobRequestLog;
use App\Models\SystemSetting;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TechnicalServiceController extends Controller
{
    /**
     * Display the Technical Services workspace queue for authorized ICT staff and designated technicians.
     */
    public function index(
        Request $request,
        PriorityEvaluationService $priorityService,
        WorkingHoursSlaService $slaService,
    ): Response {
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->isAdministrator() || $user->isDesignatedTechnician(),
            403,
            'Only authorized ICT technical staff may access Technical Services.',
        );

        $isAdmin = $user->isAdministrator();
        $userCampusId = $user->resolvedCampusId();
        $scope = (string) $request->query('scope', $isAdmin ? 'all' : 'mine');
        if (! $isAdmin || ! in_array($scope, ['mine', 'all'], true)) {
            $scope = 'mine';
        }

        $serviceStatuses = [
            JobRequest::STATUS_ASSIGNED,
            JobRequest::STATUS_IN_PROGRESS,
            JobRequest::STATUS_REOPENED,
            JobRequest::STATUS_COMPLETED,
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REPORT_PENDING,
            JobRequest::STATUS_REPAIR_APPROVED,
        ];

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'active');
        $priorityFilter = (string) $request->query('priority', 'all');
        $categoryId = $request->query('category_id');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $baseQuery = JobRequest::query()
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->when(
                $scope === 'mine',
                fn (Builder $q) => $q->where('assigned_staff_id', $user->id),
                fn (Builder $q) => $q->whereNotNull('assigned_staff_id')
            );

        $filteredQuery = (clone $baseQuery)
            ->with([
                'requester:id,name',
                'department:id,name',
                'campus:id,name',
                'assignedStaff:id,name,expertise',
                'services.serviceType.category:id,name',
                'items.inventoryItem:id,property_no,item_name,condition',
            ])
            ->when(
                $statusFilter === 'active',
                fn (Builder $q) => $q->whereIn('status', [
                    JobRequest::STATUS_ASSIGNED,
                    JobRequest::STATUS_IN_PROGRESS,
                    JobRequest::STATUS_REOPENED,
                ]),
                fn (Builder $q) => $statusFilter === 'all'
                    ? $q->whereIn('status', $serviceStatuses)
                    : (in_array($statusFilter, $serviceStatuses, true)
                        ? $q->where('status', $statusFilter)
                        : $q->whereIn('status', $serviceStatuses))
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
                fn (Builder $q) => $q->where('priority_level', $priorityFilter)
            )
            ->when(
                filled($categoryId) && is_numeric($categoryId),
                fn (Builder $q) => $q->whereHas(
                    'services.serviceType',
                    fn (Builder $tq) => $tq->where('category_id', (int) $categoryId)
                )
            )
            ->when($dateFrom !== '', fn (Builder $q) => $q->whereDate('assigned_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn (Builder $q) => $q->whereDate('assigned_at', '<=', $dateTo));

        $priorityService->applyQueueOrdering($filteredQuery);

        $requests = $filteredQuery->paginate(15)->withQueryString()->through(
            fn (JobRequest $jr): array => [
                'id' => $jr->id,
                'form_number' => $jr->form_number,
                'status' => $jr->status,
                'priority_level' => $jr->priority_level,
                'is_urgent' => $jr->is_urgent,
                'affects_entire_department' => $jr->affects_entire_department,
                'is_repair_request' => $jr->is_repair_request,
                'problem_description' => $jr->problem_description,
                'location' => $jr->location,
                'assigned_at' => $jr->assigned_at?->toIso8601String(),
                'resolution_due_at' => $jr->resolution_due_at?->toIso8601String(),
                'is_resolution_overdue' => $slaService->isResolutionOverdue($jr),
                'needs_temp_replacement' => $jr->needs_temp_replacement,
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
                'items_count' => $jr->items->count(),
            ]
        );

        $statsRow = (clone $baseQuery)
            ->whereIn('status', $serviceStatuses)
            ->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'assigned' THEN 1 ELSE 0 END), 0) as pending_acceptance")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as in_progress")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification', 'verified', 'report_pending', 'repair_approved') THEN 1 ELSE 0 END), 0) as handed_off")
            ->selectRaw('COALESCE(SUM(CASE WHEN is_repair_request = 1 THEN 1 ELSE 0 END), 0) as repair_jobs')
            ->first();

        return Inertia::render('ict-support/technical-services/index', [
            'requests' => $requests,
            'stats' => [
                'pending_acceptance' => (int) ($statsRow->pending_acceptance ?? 0),
                'in_progress' => (int) ($statsRow->in_progress ?? 0),
                'handed_off' => (int) ($statsRow->handed_off ?? 0),
                'repair_jobs' => (int) ($statsRow->repair_jobs ?? 0),
            ],
            'categories' => IctServiceCategory::active()->get(['id', 'name']),
            'priorities' => JobRequest::PRIORITIES,
            'statuses' => $serviceStatuses,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'priority' => $priorityFilter,
                'category_id' => filled($categoryId) ? (string) $categoryId : 'all',
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'scope' => $scope,
            ],
            'can' => [
                'switchScope' => $isAdmin,
            ],
        ]);
    }

    /**
     * Display the dedicated Technical Service Workspace for an assigned Job Request.
     */
    public function show(
        Request $request,
        JobRequest $jobRequest,
        WorkingHoursSlaService $slaService,
    ): Response {
        Gate::authorize('workOnService', $jobRequest);

        /** @var User $user */
        $user = $request->user();

        $jobRequest->loadMissing([
            'requester.role',
            'requester.facultyProfile.department',
            'requester.studentProfile.program',
            'campus:id,name',
            'department:id,name',
            'assignedStaff:id,name,expertise',
            'replacementItem:id,property_no,item_name,condition',
            'services.serviceType.category:id,name',
            'items.inventoryItem:id,property_no,item_name,brand,model,serial_no,condition,status',
            'defectiveRecords' => fn ($q) => $q->latest('id'),
            'attachments.uploadedBy:id,name',
            'logs.actor:id,name',
            'logs.inventoryItem:id,property_no,item_name',
            'logs.attachments',
            'technicalReports.submittedBy:id,name',
            'technicalReports.approver:id,name',
        ]);

        $defectsByItem = $jobRequest->defectiveRecords->groupBy('item_id');

        $linkedItems = [];
        foreach ($jobRequest->items as $itemRow) {
            $inv = $itemRow->inventoryItem;
            $itemDefects = $inv !== null ? ($defectsByItem->get($inv->id) ?? collect()) : collect();
            $currentCondition = $inv !== null ? (string) $inv->condition : 'working';

            $linkedItems[] = [
                'id' => $itemRow->id,
                'inventory_item_id' => $itemRow->inventory_item_id,
                'reported_issue' => $itemRow->reported_issue,
                'allowed_transitions' => JobRequestWorkflowService::allowedEquipmentTransitions($currentCondition),
                'inventory_item' => $inv ? [
                    'id' => $inv->id,
                    'property_no' => $inv->property_no,
                    'item_name' => $inv->item_name,
                    'brand' => $inv->brand,
                    'model' => $inv->model,
                    'serial_no' => $inv->serial_no,
                    'condition' => $inv->condition,
                    'status' => $inv->status,
                ] : null,
                'defective_records' => (static function ($records): array {
                    $rows = [];
                    foreach ($records as $rec) {
                        $rows[] = [
                            'id' => $rec->id,
                            'damage_description' => $rec->damage_description,
                            'repair_status' => $rec->repair_status,
                            'date_reported' => $rec->date_reported?->toIso8601String(),
                        ];
                    }

                    return $rows;
                })($itemDefects),
            ];
        }

        $linkedIds = $jobRequest->items->pluck('inventory_item_id')->all();

        $availableInventory = InventoryItem::query()
            ->toBase()
            ->select(['id', 'property_no', 'item_name', 'brand', 'model', 'serial_no', 'condition', 'status', 'campus_id'])
            ->where('status', 'active')
            ->when($jobRequest->campus_id !== null, fn ($query) => $query->where('campus_id', $jobRequest->campus_id))
            ->orderBy('item_name')
            ->orderBy('property_no')
            ->get()
            ->all();

        $replacementCandidates = array_values(array_filter(
            $availableInventory,
            fn (object $item): bool => ($item->condition ?? '') === 'working' && ! in_array($item->id, $linkedIds, true)
        ));

        $serviceLogs = [];
        foreach ($jobRequest->logs as $log) {
            /** @var JobRequestLog $log */
            $serviceLogs[] = [
                'id' => $log->id,
                'log_type' => $log->log_type,
                'from_status' => $log->from_status,
                'to_status' => $log->to_status,
                'remarks' => $log->remarks,
                'remote_tool_used' => $log->remote_tool_used,
                'service_performed_at' => ($log->service_performed_at ?? $log->created_at)?->toIso8601String(),
                'diagnosis' => $log->diagnosis,
                'troubleshooting_steps' => $log->troubleshooting_steps,
                'actions_taken' => $log->actions_taken,
                'parts_used' => $log->parts_used,
                'condition_before' => $log->condition_before,
                'condition_after' => $log->condition_after,
                'service_outcome' => $log->service_outcome,
                'recommendations' => $log->recommendations,
                'actor_name' => $log->actor->name ?? 'System',
                'inventory_item' => $log->inventoryItem ? [
                    'id' => $log->inventoryItem->id,
                    'property_no' => $log->inventoryItem->property_no,
                    'item_name' => $log->inventoryItem->item_name,
                ] : null,
                'attachments' => $log->attachments->map(fn (JobRequestAttachment $att): array => [
                    'id' => $att->id,
                    'original_name' => $att->original_name,
                    'mime_type' => $att->mime_type,
                    'file_size' => $att->file_size,
                    'download_url' => route('ict-support.requests.attachments.download', [$jobRequest->id, $att->id], false),
                ])->values()->all(),
                'created_at' => $log->created_at?->toIso8601String(),
            ];
        }

        $hasActiveOrApprovedReport = $jobRequest->technicalReports
            ->contains(fn (TechnicalReport $r): bool => in_array($r->approval_status, [
                TechnicalReport::APPROVAL_PENDING,
                TechnicalReport::APPROVAL_APPROVED,
            ], true));

        $canWork = in_array($jobRequest->status, [
            JobRequest::STATUS_ASSIGNED,
            JobRequest::STATUS_IN_PROGRESS,
            JobRequest::STATUS_REOPENED,
        ], true);

        $canSubmitReportStage = in_array($jobRequest->status, [
            JobRequest::STATUS_COMPLETED,
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REPORT_PENDING,
        ], true);

        return Inertia::render('ict-support/technical-services/show', [
            'jobRequest' => [
                'id' => $jobRequest->id,
                'form_number' => $jobRequest->form_number,
                'doc_code' => $jobRequest->doc_code,
                'revision_no' => $jobRequest->revision_no,
                'status' => $jobRequest->status,
                'priority_level' => $jobRequest->priority_level,
                'priority_basis' => $jobRequest->priority_basis,
                'is_urgent' => $jobRequest->is_urgent,
                'affects_entire_department' => $jobRequest->affects_entire_department,
                'is_repair_request' => $jobRequest->is_repair_request,
                'location' => $jobRequest->location,
                'problem_description' => $jobRequest->problem_description,
                'requested_at' => $jobRequest->requested_at?->toIso8601String(),
                'assigned_at' => $jobRequest->assigned_at?->toIso8601String(),
                'resolution_due_at' => $jobRequest->resolution_due_at?->toIso8601String(),
                'out_of_commission_since' => $jobRequest->out_of_commission_since?->format('Y-m-d'),
                'needs_temp_replacement' => $jobRequest->needs_temp_replacement,
                'remote_support_requested' => $jobRequest->remote_support_requested,
                'remote_support_permitted' => $jobRequest->remote_support_permitted,
                'staff_findings' => $jobRequest->staff_findings,
                'recommendation' => $jobRequest->recommendation,
                'completed_at' => $jobRequest->completed_at?->toIso8601String(),
                'is_resolution_overdue' => $slaService->isResolutionOverdue($jobRequest),
                'qualifies_for_temp_replacement' => $slaService->qualifiesForTemporaryReplacement($jobRequest),
                'requester' => $jobRequest->requester ? [
                    'id' => $jobRequest->requester->id,
                    'name' => $jobRequest->requester->name,
                    'email' => $jobRequest->requester->email,
                    'contact' => $jobRequest->requester_contact,
                    'department' => $jobRequest->department->name
                        ?? $jobRequest->requester->facultyProfile?->department->name
                        ?? $jobRequest->requester->studentProfile?->program?->name,
                ] : null,
                'campus' => $jobRequest->campus ? ['name' => $jobRequest->campus->name] : null,
                'assigned_staff' => $jobRequest->assignedStaff ? [
                    'id' => $jobRequest->assignedStaff->id,
                    'name' => $jobRequest->assignedStaff->name,
                    'expertise' => $jobRequest->assignedStaff->expertise,
                ] : null,
                'replacement_item' => $jobRequest->replacementItem ? [
                    'id' => $jobRequest->replacementItem->id,
                    'property_no' => $jobRequest->replacementItem->property_no,
                    'item_name' => $jobRequest->replacementItem->item_name,
                ] : null,
                'services' => $jobRequest->services->map(fn ($line): array => [
                    'id' => $line->id,
                    'category_name' => $line->serviceType?->category?->name,
                    'service_type_name' => $line->serviceType?->name,
                    'action_requested' => $line->action_requested,
                    'quantity' => $line->quantity,
                    'requires_repair_report' => (bool) $line->serviceType?->requires_repair_report,
                ])->values()->all(),
                'items' => $linkedItems,
                'attachments' => $jobRequest->attachments->map(fn (JobRequestAttachment $att): array => [
                    'id' => $att->id,
                    'original_name' => $att->original_name,
                    'mime_type' => $att->mime_type,
                    'file_size' => $att->file_size,
                    'uploaded_by_name' => $att->uploadedBy->name ?? 'System',
                    'created_at' => $att->created_at?->toIso8601String(),
                    'download_url' => route('ict-support.requests.attachments.download', [$jobRequest->id, $att->id], false),
                ])->values()->all(),
                'logs' => $serviceLogs,
                'technical_reports' => $jobRequest->technicalReports->map(fn (TechnicalReport $r): array => [
                    'id' => $r->id,
                    'report_number' => $r->report_number,
                    'repair_outcome' => $r->repair_outcome,
                    'approval_status' => $r->approval_status,
                    'revision_no' => $r->revision_no,
                    'diagnostic_summary' => $r->diagnostic_summary,
                    'recommendation' => $r->recommendation,
                    'approver_remarks' => $r->approver_remarks,
                    'submitted_by_name' => $r->submittedBy->name ?? 'System',
                    'approver_name' => $r->approver?->name,
                    'submitted_at' => $r->submitted_at?->toIso8601String(),
                    'reviewed_at' => $r->reviewed_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'availableInventory' => $availableInventory,
            'replacementCandidates' => $replacementCandidates,
            'serviceOutcomes' => JobRequestLog::SERVICE_OUTCOMES,
            'repairOutcomes' => TechnicalReport::OUTCOMES,
            'slaReference' => SystemSetting::slaReference(),
            'can' => [
                'startService' => in_array($jobRequest->status, [
                    JobRequest::STATUS_ASSIGNED,
                    JobRequest::STATUS_REOPENED,
                ], true),
                'logService' => $canWork,
                'updateEquipment' => $canWork,
                'issueReplacement' => $canWork && $jobRequest->replacement_inventory_item_id === null,
                'completeTask' => $canWork,
                'submitTechnicalReport' => $user->can('create', [TechnicalReport::class, $jobRequest])
                    && $canSubmitReportStage
                    && ! $hasActiveOrApprovedReport,
                'close' => $user->can('close', $jobRequest),
            ],
        ]);
    }

    /**
     * Record technician acceptance / start of active servicing (assigned / reopened -> in_progress).
     */
    public function accept(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('workOnService', $jobRequest);

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $workflow->startService(
            $jobRequest,
            $request->user(),
            $validated['notes'] ?? null,
        );

        return redirect()
            ->route('ict-support.technical-services.show', $updated)
            ->with('status', "Accepted and started service for {$updated->form_number}.");
    }

    /**
     * Append a structured technical service record and optionally complete the task for verification handoff.
     */
    public function logService(
        LogTechnicalServiceRequest $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        $validated = $request->validated();
        $storedAttachments = [];
        $storedPaths = [];

        try {
            foreach ($request->file('attachments', []) as $file) {
                $path = $file->store('job-request-attachments/service/'.now()->format('Y/m'), 'local');
                if ($path !== false) {
                    $storedPaths[] = $path;
                    $storedAttachments[] = [
                        'original_name' => $file->getClientOriginalName(),
                        'file_path' => $path,
                        'mime_type' => $file->getClientMimeType(),
                        'file_size' => (int) $file->getSize(),
                    ];
                }
            }

            $outSince = filled($validated['out_of_commission_since'] ?? null)
                ? CarbonImmutable::parse((string) $validated['out_of_commission_since'])
                : null;

            $updated = $workflow->logTechnicalService(
                $jobRequest,
                $request->user(),
                $validated['staff_findings'],
                $validated['recommendation'] ?? null,
                $validated['remote_tool_used'] ?? null,
                $outSince,
                isset($validated['estimated_downtime_days']) ? (int) $validated['estimated_downtime_days'] : null,
                [
                    'service_performed_at' => $validated['service_performed_at'] ?? null,
                    'diagnosis' => $validated['diagnosis'] ?? null,
                    'troubleshooting_steps' => $validated['troubleshooting_steps'] ?? null,
                    'actions_taken' => $validated['actions_taken'] ?? null,
                    'parts_used' => $validated['parts_used'] ?? null,
                    'inventory_item_id' => isset($validated['inventory_item_id']) ? (int) $validated['inventory_item_id'] : null,
                    'condition_before' => $validated['condition_before'] ?? null,
                    'condition_after' => $validated['condition_after'] ?? null,
                    'service_outcome' => $validated['service_outcome'] ?? null,
                    'attachments' => $storedAttachments,
                ],
            );

            if ($request->boolean('mark_completed')) {
                $updated = $workflow->completeTask(
                    $updated,
                    $request->user(),
                    $validated['staff_findings'],
                    $validated['recommendation'] ?? null,
                );
            }
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $exception;
        }

        return redirect()
            ->route('ict-support.technical-services.show', $updated)
            ->with(
                'status',
                $request->boolean('mark_completed')
                    ? "Service entry recorded and {$updated->form_number} marked completed for requester verification."
                    : "Technical service entry recorded for {$updated->form_number}."
            );
    }

    /**
     * Link an existing active inventory equipment unit to this job request.
     */
    public function linkEquipment(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('workOnService', $jobRequest);

        $validated = $request->validate([
            'inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'reported_issue' => ['nullable', 'string', 'max:500'],
        ]);

        $item = InventoryItem::findOrFail((int) $validated['inventory_item_id']);
        $workflow->linkEquipment(
            $jobRequest,
            $request->user(),
            $item,
            $validated['reported_issue'] ?? null,
        );

        return redirect()
            ->route('ict-support.technical-services.show', $jobRequest)
            ->with('status', "Linked equipment {$item->property_no} to {$jobRequest->form_number}.");
    }

    /**
     * Transition a linked inventory item's condition among working, defective, and under_repair.
     */
    public function updateEquipmentCondition(
        UpdateEquipmentConditionRequest $request,
        JobRequest $jobRequest,
        InventoryItem $inventoryItem,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        $validated = $request->validated();

        $updatedItem = $workflow->updateEquipmentCondition(
            $jobRequest,
            $request->user(),
            $inventoryItem,
            $validated['condition'],
            $validated['reason'],
        );

        return redirect()
            ->route('ict-support.technical-services.show', $jobRequest)
            ->with(
                'status',
                "Updated {$updatedItem->property_no} condition to ".str_replace('_', ' ', (string) $updatedItem->condition).'.'
            );
    }

    /**
     * Issue an active working temporary replacement unit from inventory (DPM Note 2.1.e).
     */
    public function issueReplacement(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('workOnService', $jobRequest);

        $validated = $request->validate([
            'replacement_inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $replacement = InventoryItem::findOrFail((int) $validated['replacement_inventory_item_id']);
        $workflow->issueTemporaryReplacement(
            $jobRequest,
            $request->user(),
            $replacement,
            $validated['remarks'] ?? null,
        );

        return redirect()
            ->route('ict-support.technical-services.show', $jobRequest)
            ->with('status', "Temporary replacement {$replacement->property_no} issued.");
    }

    /**
     * Mark technical work completed and hand off for requester verification & feedback (DPM Note 3 / Note 4).
     */
    public function complete(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('workOnService', $jobRequest);

        $validated = $request->validate([
            'staff_findings' => ['required', 'string', 'min:3', 'max:4000'],
            'recommendation' => ['nullable', 'string', 'max:2000'],
        ]);

        $updated = $workflow->completeTask(
            $jobRequest,
            $request->user(),
            $validated['staff_findings'],
            $validated['recommendation'] ?? null,
        );

        return redirect()
            ->route('ict-support.technical-services.show', $updated)
            ->with('status', "Marked {$updated->form_number} completed. Awaiting requester verification and feedback.");
    }
}
