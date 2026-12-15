<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\StoreTechnicalReportRequest;
use App\Models\JobRequest;
use App\Models\JobRequestAttachment;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class TechnicalReportController extends Controller
{
    /**
     * Display repair Technical Reports scoped to the authorized ICT technician or administrator.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', TechnicalReport::class);

        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdministrator();
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('approval_status', 'all');

        $query = TechnicalReport::query()
            ->with([
                'jobRequest:id,form_number,campus_id,requester_id,assigned_staff_id,status',
                'jobRequest.requester:id,name',
                'submittedBy:id,name',
                'inventoryItem:id,property_no,item_name,condition',
                'approver:id,name',
            ])
            ->when(
                $userCampusId !== null,
                fn (Builder $q) => $q->whereHas('jobRequest', fn (Builder $jr) => $jr->where('campus_id', $userCampusId))
            )
            ->when(! $isAdmin, function (Builder $q) use ($user): void {
                $q->where(function (Builder $inner) use ($user): void {
                    $inner->where('submitted_by_id', $user->id)
                        ->orWhereHas('jobRequest', fn (Builder $jr) => $jr->where('assigned_staff_id', $user->id));
                });
            })
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('report_number', 'like', "%{$search}%")
                        ->orWhere('diagnostic_summary', 'like', "%{$search}%")
                        ->orWhereHas('jobRequest', fn (Builder $jr) => $jr->where('form_number', 'like', "%{$search}%"));
                });
            })
            ->when(
                $statusFilter !== 'all' && in_array($statusFilter, TechnicalReport::APPROVAL_STATUSES, true),
                fn (Builder $q) => $q->where('approval_status', $statusFilter)
            )
            ->latest('submitted_at')
            ->latest('id');

        $reports = $query->paginate(15)->withQueryString()->through(
            fn (TechnicalReport $report): array => [
                'id' => $report->id,
                'report_number' => $report->report_number,
                'revision_no' => $report->revision_no,
                'repair_outcome' => $report->repair_outcome,
                'approval_status' => $report->approval_status,
                'diagnostic_summary' => $report->diagnostic_summary,
                'recommendation' => $report->recommendation,
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                'job_request' => $report->jobRequest ? [
                    'id' => $report->jobRequest->id,
                    'form_number' => $report->jobRequest->form_number,
                    'status' => $report->jobRequest->status,
                    'requester_name' => $report->jobRequest->requester?->name,
                ] : null,
                'submitted_by' => $report->submittedBy ? ['id' => $report->submittedBy->id, 'name' => $report->submittedBy->name] : null,
                'inventory_item' => $report->inventoryItem ? [
                    'id' => $report->inventoryItem->id,
                    'property_no' => $report->inventoryItem->property_no,
                    'item_name' => $report->inventoryItem->item_name,
                    'condition' => $report->inventoryItem->condition,
                ] : null,
                'approver' => $report->approver ? ['name' => $report->approver->name] : null,
            ]
        );

        $eligibleRequests = JobRequest::query()
            ->where('is_repair_request', true)
            ->when($userCampusId !== null, fn (Builder $q) => $q->where('campus_id', $userCampusId))
            ->whereIn('status', [
                JobRequest::STATUS_COMPLETED,
                JobRequest::STATUS_PENDING_VERIFICATION,
                JobRequest::STATUS_VERIFIED,
                JobRequest::STATUS_REPORT_PENDING,
            ])
            ->when(! $isAdmin, fn (Builder $q) => $q->where('assigned_staff_id', $user->id))
            ->whereDoesntHave('technicalReports', function (Builder $rq): void {
                $rq->whereIn('approval_status', [
                    TechnicalReport::APPROVAL_PENDING,
                    TechnicalReport::APPROVAL_APPROVED,
                ]);
            })
            ->with([
                'requester:id,name',
                'items.inventoryItem:id,property_no,item_name,condition',
            ])
            ->latest('completed_at')
            ->limit(25)
            ->get()
            ->map(fn (JobRequest $jr): array => [
                'id' => $jr->id,
                'form_number' => $jr->form_number,
                'status' => $jr->status,
                'requester_name' => $jr->requester->name ?? 'N/A',
                'problem_description' => $jr->problem_description,
                'items' => $jr->items->map(fn ($row): array => [
                    'inventory_item_id' => $row->inventory_item_id,
                    'property_no' => $row->inventoryItem?->property_no,
                    'item_name' => $row->inventoryItem?->item_name,
                    'condition' => $row->inventoryItem?->condition,
                ])->values()->all(),
            ])->values()->all();

        return Inertia::render('ict-support/technical-reports/index', [
            'reports' => $reports,
            'eligibleRequests' => $eligibleRequests,
            'approvalStatuses' => TechnicalReport::APPROVAL_STATUSES,
            'repairOutcomes' => TechnicalReport::OUTCOMES,
            'filters' => [
                'search' => $search,
                'approval_status' => $statusFilter,
            ],
        ]);
    }

    /**
     * Store a new repair Technical Report (or linked revision after revision_requested) via Phase 2 workflow service.
     */
    public function store(
        StoreTechnicalReportRequest $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        $validated = $request->validated();
        $storedAttachments = [];
        $storedPaths = [];

        try {
            foreach ($request->file('attachments', []) as $file) {
                $path = $file->store('job-request-attachments/reports/'.now()->format('Y/m'), 'local');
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

            $report = $workflow->submitTechnicalReport($jobRequest, $request->user(), [
                'inventory_item_id' => isset($validated['inventory_item_id']) ? (int) $validated['inventory_item_id'] : null,
                'service_dates' => $validated['service_dates'] ?? null,
                'diagnostic_summary' => $validated['diagnostic_summary'],
                'work_performed' => $validated['work_performed'] ?? null,
                'parts_used' => $validated['parts_used'] ?? null,
                'equipment_condition' => $validated['equipment_condition'] ?? null,
                'recommendation' => $validated['recommendation'],
                'repair_outcome' => $validated['repair_outcome'],
                'previous_report_id' => isset($validated['previous_report_id']) ? (int) $validated['previous_report_id'] : null,
                'attachments' => $storedAttachments,
            ]);
        } catch (Throwable $exception) {
            if ($storedPaths !== []) {
                Storage::disk('local')->delete($storedPaths);
            }

            throw $exception;
        }

        return redirect()
            ->route('ict-support.technical-reports.show', $report)
            ->with('status', "Technical Report {$report->report_number} submitted for repair approval.");
    }

    /**
     * Display a specific Technical Report and its immutable revision & audit history.
     */
    public function show(Request $request, TechnicalReport $technicalReport): Response
    {
        Gate::authorize('view', $technicalReport);

        /** @var User $user */
        $user = $request->user();

        $technicalReport->loadMissing([
            'jobRequest.requester:id,name,email',
            'jobRequest.department:id,name',
            'jobRequest.assignedStaff:id,name,expertise',
            'jobRequest.items.inventoryItem:id,property_no,item_name,condition',
            'submittedBy:id,name,expertise',
            'inventoryItem:id,property_no,item_name,brand,model,serial_no,condition',
            'approver:id,name',
            'previousReport:id,report_number,revision_no,approval_status',
            'revisions.submittedBy:id,name',
            'attachments.uploadedBy:id,name',
            'auditLogs.adminUser:id,name',
        ]);

        $jobRequest = $technicalReport->jobRequest;
        if ($jobRequest === null) {
            abort(404);
        }
        $hasNewerPendingOrApproved = $jobRequest->technicalReports()
            ->where('id', '>', $technicalReport->id)
            ->whereIn('approval_status', [TechnicalReport::APPROVAL_PENDING, TechnicalReport::APPROVAL_APPROVED])
            ->exists();

        $canCreateRevision = ! $technicalReport->isFinalized()
            && $technicalReport->approval_status === TechnicalReport::APPROVAL_REVISION_REQUESTED
            && ! $hasNewerPendingOrApproved
            && $user->can('create', [TechnicalReport::class, $jobRequest]);

        return Inertia::render('ict-support/technical-reports/show', [
            'report' => [
                'id' => $technicalReport->id,
                'report_number' => $technicalReport->report_number,
                'revision_no' => $technicalReport->revision_no,
                'service_dates' => $technicalReport->service_dates,
                'diagnostic_summary' => $technicalReport->diagnostic_summary,
                'work_performed' => $technicalReport->work_performed,
                'parts_used' => $technicalReport->parts_used,
                'equipment_condition' => $technicalReport->equipment_condition,
                'recommendation' => $technicalReport->recommendation,
                'repair_outcome' => $technicalReport->repair_outcome,
                'approval_status' => $technicalReport->approval_status,
                'approver_remarks' => $technicalReport->approver_remarks,
                'submitted_at' => $technicalReport->submitted_at?->toIso8601String(),
                'reviewed_at' => $technicalReport->reviewed_at?->toIso8601String(),
                'is_finalized' => $technicalReport->isFinalized(),
                'submitted_by' => $technicalReport->submittedBy ? [
                    'id' => $technicalReport->submittedBy->id,
                    'name' => $technicalReport->submittedBy->name,
                    'expertise' => $technicalReport->submittedBy->expertise,
                ] : null,
                'approver' => $technicalReport->approver ? ['name' => $technicalReport->approver->name] : null,
                'inventory_item' => $technicalReport->inventoryItem ? [
                    'id' => $technicalReport->inventoryItem->id,
                    'property_no' => $technicalReport->inventoryItem->property_no,
                    'item_name' => $technicalReport->inventoryItem->item_name,
                    'brand' => $technicalReport->inventoryItem->brand,
                    'model' => $technicalReport->inventoryItem->model,
                    'serial_no' => $technicalReport->inventoryItem->serial_no,
                    'condition' => $technicalReport->inventoryItem->condition,
                ] : null,
                'previous_report' => $technicalReport->previousReport ? [
                    'id' => $technicalReport->previousReport->id,
                    'report_number' => $technicalReport->previousReport->report_number,
                    'revision_no' => $technicalReport->previousReport->revision_no,
                    'approval_status' => $technicalReport->previousReport->approval_status,
                ] : null,
                'revisions' => $technicalReport->revisions->map(fn (TechnicalReport $rev): array => [
                    'id' => $rev->id,
                    'report_number' => $rev->report_number,
                    'revision_no' => $rev->revision_no,
                    'approval_status' => $rev->approval_status,
                    'submitted_by_name' => $rev->submittedBy->name ?? 'System',
                    'submitted_at' => $rev->submitted_at?->toIso8601String(),
                ])->values()->all(),
                'attachments' => $technicalReport->attachments->map(fn (JobRequestAttachment $att): array => [
                    'id' => $att->id,
                    'original_name' => $att->original_name,
                    'mime_type' => $att->mime_type,
                    'file_size' => $att->file_size,
                    'uploaded_by_name' => $att->uploadedBy->name ?? 'System',
                    'created_at' => $att->created_at?->toIso8601String(),
                    'download_url' => route('ict-support.requests.attachments.download', [$jobRequest->id, $att->id], false),
                ])->values()->all(),
                'audit_logs' => $technicalReport->auditLogs->map(fn ($log): array => [
                    'id' => $log->id,
                    'action_taken' => $log->action_taken,
                    'details' => $log->details,
                    'actor_name' => $log->adminUser->name ?? 'System',
                    'action_date' => $log->action_date->toIso8601String(),
                ])->values()->all(),
            ],
            'jobRequest' => [
                'id' => $jobRequest->id,
                'form_number' => $jobRequest->form_number,
                'status' => $jobRequest->status,
                'problem_description' => $jobRequest->problem_description,
                'requester_name' => $jobRequest->requester->name ?? 'N/A',
                'department_name' => $jobRequest->department?->name,
                'items' => $jobRequest->items->map(fn ($row): array => [
                    'inventory_item_id' => $row->inventory_item_id,
                    'property_no' => $row->inventoryItem?->property_no,
                    'item_name' => $row->inventoryItem?->item_name,
                    'condition' => $row->inventoryItem?->condition,
                ])->values()->all(),
            ],
            'repairOutcomes' => TechnicalReport::OUTCOMES,
            'can' => [
                'createRevision' => $canCreateRevision,
                'update' => false,
                'approve' => $user->can('approve', $technicalReport),
            ],
        ]);
    }
}
