<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\StoreJobRequestRequest;
use App\Models\Campus;
use App\Models\Department;
use App\Models\IctServiceCategory;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestAttachment;
use App\Models\SystemSetting;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class JobRequestController extends Controller
{
    /**
     * Display the role-scoped job requests listing (My Job Requests / Staff Queue).
     */
    public function index(Request $request, WorkingHoursSlaService $slaService): Response
    {
        Gate::authorize('viewAny', JobRequest::class);

        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdministrator();
        $isDesignatedTech = $user->isDesignatedTechnician();

        $scope = (string) $request->query('scope', ($isAdmin || $isDesignatedTech) ? 'all' : 'mine');
        if (! in_array($scope, ['mine', 'all'], true)) {
            $scope = 'mine';
        }
        if (! $isAdmin && ! $isDesignatedTech) {
            $scope = 'mine';
        }

        $userCampusId = $user->resolvedCampusId();

        $baseQuery = JobRequest::query()
            ->when(
                $scope === 'mine',
                fn (Builder $q) => $q->where('requester_id', $user->id),
                function (Builder $q) use ($user, $isAdmin, $userCampusId): void {
                    if ($userCampusId !== null) {
                        $q->where('campus_id', $userCampusId);
                    }

                    if (! $isAdmin) {
                        $q->where(function (Builder $inner) use ($user): void {
                            $inner->where('requester_id', $user->id)
                                ->orWhere('assigned_staff_id', $user->id);
                        });
                    }
                }
            );

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('status', 'all');
        $categoryId = $request->query('category_id');
        $dateFrom = (string) $request->query('date_from', '');
        $dateTo = (string) $request->query('date_to', '');

        $filteredQuery = (clone $baseQuery)
            ->with([
                'requester:id,name,email',
                'department:id,name',
                'campus:id,code,name',
                'assignedStaff:id,name,expertise',
                'services.serviceType.category:id,name',
            ])
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('form_number', 'like', "%{$search}%")
                        ->orWhere('problem_description', 'like', "%{$search}%")
                        ->orWhere('location', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(
                $statusFilter !== 'all' && in_array($statusFilter, JobRequest::STATUSES, true),
                fn (Builder $q) => $q->where('status', $statusFilter)
            )
            ->when(
                filled($categoryId) && is_numeric($categoryId),
                fn (Builder $q) => $q->whereHas(
                    'services.serviceType',
                    fn (Builder $tq) => $tq->where('category_id', (int) $categoryId)
                )
            )
            ->when($dateFrom !== '', fn (Builder $q) => $q->whereDate('requested_at', '>=', $dateFrom))
            ->when($dateTo !== '', fn (Builder $q) => $q->whereDate('requested_at', '<=', $dateTo))
            ->latest('requested_at')
            ->latest('id');

        $requests = $filteredQuery->paginate(15)->withQueryString()->through(
            function (JobRequest $jr) use ($user, $slaService): array {
                $canViewAssignment = $user->isAdministrator()
                    || $jr->requester_id === $user->id
                    || $jr->assigned_staff_id === $user->id;
                $canSeePriority = $user->isAdministrator()
                    || $jr->assigned_staff_id === $user->id
                    || $jr->evaluated_at !== null;

                return [
                    'id' => $jr->id,
                    'form_number' => $jr->form_number,
                    'status' => $jr->status,
                    'priority_level' => $canSeePriority ? $jr->priority_level : null,
                    'suggested_priority' => $user->isAdministrator() ? $jr->suggested_priority : null,
                    'is_urgent' => $jr->is_urgent,
                    'affects_entire_department' => $jr->affects_entire_department,
                    'is_repair_request' => $jr->is_repair_request,
                    'problem_description' => $jr->problem_description,
                    'location' => $jr->location,
                    'request_channel' => $jr->request_channel,
                    'requested_at' => $jr->requested_at?->toIso8601String(),
                    'response_due_at' => $jr->response_due_at?->toIso8601String(),
                    'responded_at' => $jr->responded_at?->toIso8601String(),
                    'is_response_overdue' => $slaService->isResponseOverdue($jr),
                    'is_resolution_overdue' => $slaService->isResolutionOverdue($jr),
                    'requester' => $jr->requester ? [
                        'id' => $jr->requester->id,
                        'name' => $jr->requester->name,
                    ] : null,
                    'department' => $jr->department ? [
                        'id' => $jr->department->id,
                        'name' => $jr->department->name,
                    ] : null,
                    'campus' => $jr->campus ? [
                        'id' => $jr->campus->id,
                        'name' => $jr->campus->name,
                    ] : null,
                    'assigned_staff' => $canViewAssignment && $jr->assignedStaff ? [
                        'id' => $jr->assignedStaff->id,
                        'name' => $jr->assignedStaff->name,
                        'expertise' => $jr->assignedStaff->expertise,
                    ] : null,
                    'services' => $jr->services->map(fn ($line) => [
                        'id' => $line->id,
                        'service_type_name' => $line->serviceType?->name,
                        'category_id' => $line->serviceType?->category?->id,
                        'category_name' => $line->serviceType?->category?->name,
                        'action_requested' => $line->action_requested,
                        'quantity' => $line->quantity,
                    ])->values()->all(),
                    'can' => [
                        'view' => $user->can('view', $jr),
                        'resubmit' => $user->can('resubmit', $jr),
                        'cancel' => false,
                    ],
                ];
            }
        );

        $statsRow = (clone $baseQuery)->toBase()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('incoming', 'evaluated') THEN 1 ELSE 0 END), 0) as open_queue")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'needs_info' THEN 1 ELSE 0 END), 0) as needs_info")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('assigned', 'in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as active_service")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification', 'verified', 'report_pending', 'repair_approved', 'closed') THEN 1 ELSE 0 END), 0) as resolved")
            ->first();

        $categories = IctServiceCategory::active()
            ->when($user->isStudent(), function (Builder $q): void {
                $q->whereHas('serviceTypes', function (Builder $sq): void {
                    $sq->where('is_active', true)->where('student_eligible', true);
                });
            })
            ->get(['id', 'name', 'slug']);

        return Inertia::render('ict-support/requests/index', [
            'requests' => $requests,
            'stats' => [
                'total' => (int) ($statsRow->total ?? 0),
                'open_queue' => (int) ($statsRow->open_queue ?? 0),
                'needs_info' => (int) ($statsRow->needs_info ?? 0),
                'active_service' => (int) ($statsRow->active_service ?? 0),
                'resolved' => (int) ($statsRow->resolved ?? 0),
            ],
            'categories' => $categories,
            'statuses' => JobRequest::STATUSES,
            'filters' => [
                'search' => $search,
                'status' => $statusFilter,
                'category_id' => filled($categoryId) ? (string) $categoryId : 'all',
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'scope' => $scope,
            ],
            'can' => [
                'create' => $user->can('create', JobRequest::class),
                'switchScope' => $isAdmin || $isDesignatedTech,
            ],
        ]);
    }

    /**
     * Show the digitized FM-USTP-ICT-001 Job Request Form.
     */
    public function create(Request $request): Response
    {
        Gate::authorize('create', JobRequest::class);

        /** @var User $user */
        $user = $request->user()->load('role', 'campus', 'facultyProfile.department', 'studentProfile.program');
        $isStudent = $user->isStudent();

        $categoryModels = IctServiceCategory::active()
            ->with(['serviceTypes' => function ($query) use ($isStudent): void {
                $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
                if ($isStudent) {
                    $query->where('student_eligible', true);
                }
            }])
            ->get();

        $categories = [];
        foreach ($categoryModels as $category) {
            if ($category->serviceTypes->isEmpty()) {
                continue;
            }

            $serviceTypes = [];
            foreach ($category->serviceTypes as $type) {
                /** @var IctServiceType $type */
                $serviceTypes[] = [
                    'id' => $type->id,
                    'category_id' => $type->category_id,
                    'name' => $type->name,
                    'default_action' => $type->default_action,
                    'requires_repair_report' => $type->requires_repair_report,
                    'student_eligible' => $type->student_eligible,
                ];
            }

            $categories[] = [
                'id' => $category->id,
                'name' => $category->name,
                'slug' => $category->slug,
                'description' => $category->description,
                'service_types' => $serviceTypes,
            ];
        }

        $activeCampusId = $user->resolvedCampusId();

        $inventoryItems = $isStudent
            ? []
            : InventoryItem::query()
                ->toBase()
                ->select(['id', 'property_no', 'item_name', 'brand', 'model', 'serial_no', 'condition', 'status', 'campus_id'])
                ->where('status', 'active')
                ->when($activeCampusId !== null, fn ($query) => $query->where('campus_id', $activeCampusId))
                ->orderBy('item_name')
                ->orderBy('property_no')
                ->get()
                ->all();

        $defaultDepartmentName = $isStudent
            ? $user->studentProfile?->program?->name
            : $user->facultyProfile?->department?->name;

        return Inertia::render('ict-support/requests/create', [
            'categories' => $categories,
            'campuses' => Campus::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('name')->get(['id', 'code', 'name', 'is_default']),
            'departments' => Department::query()->orderBy('name')->get(['id', 'name']),
            'inventoryItems' => $inventoryItems,
            'dpmMetadata' => SystemSetting::dpmFormMetadata(),
            'slaReference' => SystemSetting::slaReference($activeCampusId),
            'isStudent' => $isStudent,
            'canSelectCampus' => $user->campus_id === null,
            'canSelectChannel' => $user->isAdministrator() || $user->isDesignatedTechnician(),
            'channels' => JobRequest::CHANNELS,
            'defaults' => [
                'requester_name' => $user->name,
                'requester_email' => $user->email,
                'requester_contact' => $user->contact_no ?? '',
                'campus_id' => $activeCampusId,
                'department_id' => $user->facultyProfile?->department_id,
                'department_label' => $defaultDepartmentName ?? '',
                'id_number' => $isStudent
                    ? ($user->studentProfile->id_number ?? '')
                    : ($user->facultyProfile->id_number ?? $user->employee_id_number ?? ''),
                'role_label' => $this->resolveRequesterRoleLabel($user),
            ],
        ]);
    }

    /**
     * Store a newly submitted FM-USTP-ICT-001 Job Request via Phase 2 workflow service.
     */
    public function store(StoreJobRequestRequest $request, JobRequestWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validated();
        $storedAttachments = [];
        $storedPaths = [];

        try {
            foreach ($request->file('attachments', []) as $file) {
                $path = $file->store('job-request-attachments/'.now()->format('Y/m'), 'local');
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

            $jobRequest = $workflow->submit($request->user(), [
                'campus_id' => $validated['campus_id'] ?? null,
                'department_id' => $validated['department_id'] ?? null,
                'requester_contact' => $validated['requester_contact'] ?? null,
                'request_channel' => $validated['request_channel'] ?? JobRequest::CHANNEL_PORTAL,
                'location' => $validated['location'] ?? null,
                'problem_description' => $validated['problem_description'],
                'affects_entire_department' => (bool) ($validated['affects_entire_department'] ?? false),
                'is_urgent' => (bool) ($validated['is_urgent'] ?? false),
                'remote_support_requested' => (bool) ($validated['remote_support_requested'] ?? false),
                'remote_support_permitted' => (bool) ($validated['remote_support_permitted'] ?? false),
                'services' => $validated['services'],
                'items' => $validated['items'] ?? [],
                'attachments' => $storedAttachments,
            ]);
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $exception;
        }

        return redirect()
            ->route('ict-support.requests.show', $jobRequest)
            ->with('status', "Job Request {$jobRequest->form_number} submitted successfully.");
    }

    /**
     * Display the authorized details and workflow history for a single Job Request.
     */
    public function show(Request $request, JobRequest $jobRequest, WorkingHoursSlaService $slaService): Response
    {
        Gate::authorize('view', $jobRequest);

        /** @var User $user */
        $user = $request->user();

        $jobRequest->loadMissing([
            'requester.role',
            'requester.facultyProfile.department',
            'requester.studentProfile.program',
            'campus:id,code,name',
            'department:id,name',
            'receivedBy:id,name',
            'evaluatedBy:id,name',
            'assignedStaff:id,name,email,expertise',
            'closedBy:id,name',
            'replacementItem:id,property_no,item_name,brand,model,serial_no',
            'services.serviceType.category:id,name',
            'items.inventoryItem:id,property_no,item_name,brand,model,serial_no,condition',
            'attachments.uploadedBy:id,name',
            'logs.actor:id,name',
            'technicalReports.submittedBy:id,name',
            'technicalReports.approver:id,name',
        ]);

        $isAdmin = $user->isAdministrator();
        $isAssignedStaff = $jobRequest->assigned_staff_id === $user->id;
        $isRequester = $jobRequest->requester_id === $user->id;
        $canSeeInternalEvaluation = $isAdmin || $isAssignedStaff;
        $canSeeOfficialPriority = $canSeeInternalEvaluation || $jobRequest->evaluated_at !== null;
        $canSeeAssignment = $isAdmin || $isAssignedStaff || $isRequester;

        return Inertia::render('ict-support/requests/show', [
            'jobRequest' => [
                'id' => $jobRequest->id,
                'form_number' => $jobRequest->form_number,
                'doc_code' => $jobRequest->doc_code,
                'revision_no' => $jobRequest->revision_no,
                'effective_date' => $jobRequest->effective_date,
                'status' => $jobRequest->status,
                'request_channel' => $jobRequest->request_channel,
                'location' => $jobRequest->location,
                'problem_description' => $jobRequest->problem_description,
                'affects_entire_department' => $jobRequest->affects_entire_department,
                'is_repair_request' => $jobRequest->is_repair_request,
                'is_urgent' => $jobRequest->is_urgent,
                'suggested_priority' => $canSeeInternalEvaluation ? $jobRequest->suggested_priority : null,
                'priority_level' => $canSeeOfficialPriority ? $jobRequest->priority_level : null,
                'priority_basis' => $canSeeOfficialPriority ? $jobRequest->priority_basis : null,
                'info_requested_note' => $jobRequest->info_requested_note,
                'rejection_reason' => $jobRequest->rejection_reason,
                'requested_at' => $jobRequest->requested_at?->toIso8601String(),
                'response_due_at' => $jobRequest->response_due_at?->toIso8601String(),
                'responded_at' => $jobRequest->responded_at?->toIso8601String(),
                'evaluated_at' => $jobRequest->evaluated_at?->toIso8601String(),
                'assigned_at' => $canSeeAssignment ? $jobRequest->assigned_at?->toIso8601String() : null,
                'resolution_due_at' => $canSeeOfficialPriority ? $jobRequest->resolution_due_at?->toIso8601String() : null,
                'out_of_commission_since' => $jobRequest->out_of_commission_since?->toIso8601String(),
                'needs_temp_replacement' => $jobRequest->needs_temp_replacement,
                'replacement_issued_at' => $jobRequest->replacement_issued_at?->toIso8601String(),
                'remote_support_requested' => $jobRequest->remote_support_requested,
                'remote_support_permitted' => $jobRequest->remote_support_permitted,
                'remote_support_permitted_at' => $jobRequest->remote_support_permitted_at?->toIso8601String(),
                'staff_findings' => $jobRequest->staff_findings,
                'recommendation' => $jobRequest->recommendation,
                'completed_at' => $jobRequest->completed_at?->toIso8601String(),
                'requester_verified' => $jobRequest->requester_verified,
                'verification_remarks' => $jobRequest->verification_remarks,
                'verified_at' => $jobRequest->verified_at?->toIso8601String(),
                'rating' => $jobRequest->rating,
                'feedback_comment' => $jobRequest->feedback_comment,
                'closed_at' => $jobRequest->closed_at?->toIso8601String(),
                'is_response_overdue' => $slaService->isResponseOverdue($jobRequest),
                'is_resolution_overdue' => $slaService->isResolutionOverdue($jobRequest),
                'qualifies_for_temp_replacement' => $slaService->qualifiesForTemporaryReplacement($jobRequest),
                'requester' => $jobRequest->requester ? [
                    'id' => $jobRequest->requester->id,
                    'name' => $jobRequest->requester->name,
                    'email' => $isAdmin || $isRequester ? $jobRequest->requester->email : null,
                    'contact' => $jobRequest->requester_contact,
                    'role_label' => $this->resolveRequesterRoleLabel($jobRequest->requester),
                    'program_or_department' => $jobRequest->requester->isStudent()
                        ? $jobRequest->requester->studentProfile?->program?->name
                        : ($jobRequest->department->name ?? $jobRequest->requester->facultyProfile?->department?->name),
                ] : null,
                'campus' => $jobRequest->campus ? [
                    'id' => $jobRequest->campus->id,
                    'name' => $jobRequest->campus->name,
                ] : null,
                'department' => $jobRequest->department ? [
                    'id' => $jobRequest->department->id,
                    'name' => $jobRequest->department->name,
                ] : null,
                'received_by' => $isAdmin && $jobRequest->receivedBy ? ['name' => $jobRequest->receivedBy->name] : null,
                'evaluated_by' => $canSeeOfficialPriority && $jobRequest->evaluatedBy ? ['name' => $jobRequest->evaluatedBy->name] : null,
                'assigned_staff' => $canSeeAssignment && $jobRequest->assignedStaff ? [
                    'id' => $jobRequest->assignedStaff->id,
                    'name' => $jobRequest->assignedStaff->name,
                    'expertise' => $jobRequest->assignedStaff->expertise,
                ] : null,
                'closed_by' => $jobRequest->closedBy ? ['name' => $jobRequest->closedBy->name] : null,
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
                    'other_specification' => $line->other_specification,
                    'requires_repair_report' => (bool) $line->serviceType?->requires_repair_report,
                ])->values()->all(),
                'items' => $jobRequest->items->map(fn ($itemRow): array => [
                    'id' => $itemRow->id,
                    'inventory_item_id' => $itemRow->inventory_item_id,
                    'reported_issue' => $itemRow->reported_issue,
                    'inventory_item' => $itemRow->inventoryItem ? [
                        'id' => $itemRow->inventoryItem->id,
                        'property_no' => $itemRow->inventoryItem->property_no,
                        'item_name' => $itemRow->inventoryItem->item_name,
                        'brand' => $itemRow->inventoryItem->brand,
                        'model' => $itemRow->inventoryItem->model,
                        'serial_no' => $itemRow->inventoryItem->serial_no,
                        'condition' => $itemRow->inventoryItem->condition,
                    ] : null,
                ])->values()->all(),
                'attachments' => $jobRequest->attachments->map(fn (JobRequestAttachment $att): array => [
                    'id' => $att->id,
                    'original_name' => $att->original_name,
                    'mime_type' => $att->mime_type,
                    'file_size' => $att->file_size,
                    'uploaded_by_name' => $att->uploadedBy?->name,
                    'created_at' => $att->created_at?->toIso8601String(),
                    'download_url' => route('ict-support.requests.attachments.download', [$jobRequest->id, $att->id], false),
                ])->values()->all(),
                'logs' => $jobRequest->logs->map(fn ($log): array => [
                    'id' => $log->id,
                    'log_type' => $log->log_type,
                    'from_status' => $log->from_status,
                    'to_status' => $log->to_status,
                    'remarks' => $log->remarks,
                    'remote_tool_used' => $log->remote_tool_used,
                    'actor_name' => $log->actor->name ?? 'System',
                    'created_at' => $log->created_at?->toIso8601String(),
                ])->values()->all(),
                'technical_reports' => $jobRequest->technicalReports->map(fn ($report): array => [
                    'id' => $report->id,
                    'report_number' => $report->report_number,
                    'repair_outcome' => $report->repair_outcome,
                    'approval_status' => $report->approval_status,
                    'diagnostic_summary' => $report->diagnostic_summary,
                    'recommendation' => $report->recommendation,
                    'approver_remarks' => $report->approver_remarks,
                    'submitted_by_name' => $report->submittedBy?->name,
                    'approver_name' => $report->approver?->name,
                    'submitted_at' => $report->submitted_at?->toIso8601String(),
                    'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                ])->values()->all(),
            ],
            'can' => [
                'acknowledge' => $user->can('acknowledge', $jobRequest),
                'requestInfo' => $user->can('requestInfo', $jobRequest),
                'resubmit' => $user->can('resubmit', $jobRequest),
                'evaluatePriority' => $user->can('evaluatePriority', $jobRequest),
                'assignStaff' => $user->can('assignStaff', $jobRequest),
                'grantRemoteSupport' => $user->can('grantRemoteSupport', $jobRequest),
                'reject' => $user->can('reject', $jobRequest),
                'cancel' => false,
            ],
            'visibility' => [
                'internalEvaluation' => $canSeeInternalEvaluation,
                'officialPriority' => $canSeeOfficialPriority,
                'assignment' => $canSeeAssignment,
            ],
        ]);
    }

    /**
     * Display a faithful printable copy of the official FM-USTP-ICT-001 Job Request Form.
     */
    public function print(Request $request, JobRequest $jobRequest): Response
    {
        Gate::authorize('view', $jobRequest);

        $jobRequest->loadMissing([
            'requester.role',
            'requester.facultyProfile.department',
            'requester.studentProfile.program',
            'campus:id,code,name',
            'department:id,name',
            'evaluatedBy:id,name,role_id,ict_authority_level',
            'assignedStaff:id,name',
            'closedBy:id,name,role_id,ict_authority_level',
            'services.serviceType.category:id,name',
            'attachments:id,job_request_id',
            'technicalReports:id,job_request_id,repair_outcome,approval_status',
        ]);

        $requester = $jobRequest->requester;
        $requesterDesignation = $requester !== null
            ? ($requester->isStudent()
                ? ($requester->studentProfile?->program->name ?? 'Student')
                : ($jobRequest->department->name
                    ?? $requester->facultyProfile?->department->name
                    ?? $this->resolveRequesterRoleLabel($requester)))
            : '';

        $assignedStaff = $jobRequest->assignedStaff;

        /** @var User|null $viewer */
        $viewer = $request->user();
        $supervisor = ($jobRequest->closedBy?->isAdministrator() ? $jobRequest->closedBy : null)
            ?? ($jobRequest->evaluatedBy?->isAdministrator() ? $jobRequest->evaluatedBy : null)
            ?? ($viewer?->isAdministrator() ? $viewer : null)
            ?? User::query()
                ->where('status', 'active')
                ->when($jobRequest->campus_id !== null, fn (Builder $q) => $q->where('campus_id', $jobRequest->campus_id))
                ->whereHas('role', fn (Builder $q) => $q->where('role_name', 'ict_admin'))
                ->orderBy('id')
                ->first();

        $finalRemark = null;
        if ($jobRequest->technicalReports->contains('repair_outcome', TechnicalReport::OUTCOME_BEYOND_REPAIR)) {
            $finalRemark = 'disposal';
        } elseif ($jobRequest->technicalReports->contains('repair_outcome', TechnicalReport::OUTCOME_FOR_PARTS)) {
            $finalRemark = 'outsource_repair';
        } elseif ($jobRequest->needs_temp_replacement || $jobRequest->replacement_inventory_item_id !== null) {
            $finalRemark = 'replacement';
        } elseif (in_array($jobRequest->status, [
            JobRequest::STATUS_COMPLETED,
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REPAIR_APPROVED,
            JobRequest::STATUS_CLOSED,
        ], true)) {
            $finalRemark = 'task_completed';
        }

        $officeDivisionParts = array_values(array_filter([
            $jobRequest->campus?->name,
            $jobRequest->department?->name,
            $jobRequest->location,
        ]));

        return Inertia::render('ict-support/requests/print', [
            'jobRequest' => [
                'id' => $jobRequest->id,
                'form_number' => $jobRequest->form_number,
                'doc_code' => $jobRequest->doc_code,
                'revision_no' => $jobRequest->revision_no,
                'effective_date' => $jobRequest->effective_date,
                'requested_at' => $jobRequest->requested_at?->toIso8601String(),
                'responded_at' => ($jobRequest->responded_at ?? $jobRequest->assigned_at)?->toIso8601String(),
                'resolved_at' => ($jobRequest->completed_at ?? $jobRequest->closed_at)?->toIso8601String(),
                'office_division' => implode(' - ', $officeDivisionParts),
                'problem_description' => $jobRequest->problem_description,
                'staff_findings' => $jobRequest->staff_findings,
                'recommendation' => $jobRequest->recommendation,
                'remote_support_requested' => $jobRequest->remote_support_requested,
                'remote_support_permitted' => $jobRequest->remote_support_permitted,
                'requester' => $requester ? [
                    'name' => $requester->name,
                    'designation' => $requesterDesignation,
                    'contact' => $jobRequest->requester_contact ?: ($requester->contact_no ?? $requester->email),
                ] : null,
                'assigned_staff' => $assignedStaff ? [
                    'name' => $assignedStaff->name,
                    'designation' => '',
                ] : null,
                'services' => $jobRequest->services->map(fn ($line): array => [
                    'id' => $line->id,
                    'category_name' => $line->serviceType?->category?->name,
                    'service_name' => $line->serviceType?->name,
                    'action_requested' => $line->action_requested,
                    'quantity' => $line->quantity,
                    'other_specification' => $line->other_specification,
                ])->values()->all(),
            ],
            'hasAttachment' => $jobRequest->attachments->isNotEmpty(),
            'supervisor' => $supervisor ? [
                'name' => $supervisor->name,
                'designation' => '',
            ] : null,
            'checkedAt' => ($jobRequest->closed_at ?? $jobRequest->evaluated_at)?->toIso8601String(),
            'finalRemark' => $finalRemark,
            'campuses' => Campus::activeNames(),
            'dpmMetadata' => SystemSetting::dpmFormMetadata(),
        ]);
    }

    /**
     * Resubmit a job request that was returned for missing information (needs_info -> incoming).
     */
    public function resubmit(Request $request, JobRequest $jobRequest, JobRequestWorkflowService $workflow): RedirectResponse
    {
        Gate::authorize('resubmit', $jobRequest);

        $validated = $request->validate([
            'problem_description' => ['required', 'string', 'min:5', 'max:4000'],
            'location' => ['nullable', 'string', 'max:255'],
            'requester_contact' => ['nullable', 'string', 'max:50'],
        ]);

        $updated = $workflow->resubmit($jobRequest, $request->user(), $validated);

        return redirect()
            ->route('ict-support.requests.show', $updated)
            ->with('status', "Job Request {$updated->form_number} updated and resubmitted.");
    }

    /**
     * Allow the original requester to explicitly grant or revoke remote control support consent (DPM Note 3.5).
     */
    public function remotePermission(Request $request, JobRequest $jobRequest, JobRequestWorkflowService $workflow): RedirectResponse
    {
        Gate::authorize('grantRemoteSupport', $jobRequest);

        $validated = $request->validate([
            'remote_support_permitted' => ['required', 'boolean'],
        ]);

        $permitted = (bool) $validated['remote_support_permitted'];
        $updated = $workflow->setRemoteSupportPermission($jobRequest, $request->user(), $permitted);

        return redirect()
            ->route('ict-support.requests.show', $updated)
            ->with(
                'status',
                $permitted
                    ? 'Remote support access permission granted for this job request.'
                    : 'Remote support access permission revoked.'
            );
    }

    private function resolveRequesterRoleLabel(User $user): string
    {
        if ($user->isAdministrator()) {
            return 'ICT Admin';
        }

        if ($user->isStudent()) {
            return 'Student';
        }

        return $user->employment_type === 'non_teaching'
            ? 'Non-Teaching'
            : 'Faculty';
    }

    /**
     * Securely download an attachment belonging to a visible job request.
     */
    public function downloadAttachment(JobRequest $jobRequest, JobRequestAttachment $attachment): StreamedResponse
    {
        Gate::authorize('view', $jobRequest);
        abort_unless($attachment->job_request_id === $jobRequest->id, 404);
        abort_unless(Storage::disk('local')->exists($attachment->file_path), 404);

        $safeFilename = basename(str_replace(['\\', '/', "\0"], '_', $attachment->original_name));
        if ($safeFilename === '' || $safeFilename === '.' || $safeFilename === '..') {
            $safeFilename = 'attachment-'.$attachment->id;
        }

        return Storage::disk('local')->download($attachment->file_path, $safeFilename, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
