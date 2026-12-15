<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\ReviewTechnicalReportRequest;
use App\Models\JobRequestAttachment;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RepairApprovalController extends Controller
{
    /**
     * Display the Repair Approvals management queue for authorized ICT Directors and Coordinators (DPM Note 4.3).
     */
    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless(
            $user->isIctDirector(),
            403,
            'Only authorized ICT Directors or ICT Coordinators may access Repair Approvals.',
        );
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $statusFilter = (string) $request->query('approval_status', TechnicalReport::APPROVAL_PENDING);

        $query = TechnicalReport::query()
            ->when(
                $userCampusId !== null,
                fn (Builder $q) => $q->whereHas('jobRequest', fn (Builder $jr) => $jr->where('campus_id', $userCampusId))
            )
            ->with([
                'jobRequest.requester:id,name',
                'jobRequest.department:id,name',
                'jobRequest.assignedStaff:id,name,expertise',
                'jobRequest.defectiveRecords:id,item_id,job_request_id,damage_description,repair_status,date_reported',
                'submittedBy:id,name,expertise',
                'inventoryItem:id,property_no,item_name,brand,model,serial_no,condition,status',
                'approver:id,name',
                'previousReport:id,report_number,revision_no,approval_status',
                'attachments:id,job_request_id,technical_report_id,original_name,mime_type,file_size',
            ])
            ->when(
                $statusFilter !== 'all' && in_array($statusFilter, TechnicalReport::APPROVAL_STATUSES, true),
                fn (Builder $q) => $q->where('approval_status', $statusFilter)
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('report_number', 'like', "%{$search}%")
                        ->orWhere('diagnostic_summary', 'like', "%{$search}%")
                        ->orWhere('recommendation', 'like', "%{$search}%")
                        ->orWhereHas('jobRequest', fn (Builder $jr) => $jr->where('form_number', 'like', "%{$search}%"));
                });
            })
            ->latest('submitted_at')
            ->latest('id');

        $reports = $query->paginate(12)->withQueryString()->through(
            fn (TechnicalReport $report): array => [
                'id' => $report->id,
                'report_number' => $report->report_number,
                'revision_no' => $report->revision_no,
                'service_dates' => $report->service_dates,
                'diagnostic_summary' => $report->diagnostic_summary,
                'work_performed' => $report->work_performed,
                'parts_used' => $report->parts_used,
                'equipment_condition' => $report->equipment_condition,
                'recommendation' => $report->recommendation,
                'repair_outcome' => $report->repair_outcome,
                'approval_status' => $report->approval_status,
                'approver_remarks' => $report->approver_remarks,
                'is_finalized' => $report->isFinalized(),
                'submitted_at' => $report->submitted_at?->toIso8601String(),
                'reviewed_at' => $report->reviewed_at?->toIso8601String(),
                'submitted_by' => $report->submittedBy ? [
                    'id' => $report->submittedBy->id,
                    'name' => $report->submittedBy->name,
                    'expertise' => $report->submittedBy->expertise,
                ] : null,
                'approver' => $report->approver ? ['name' => $report->approver->name] : null,
                'previous_report' => $report->previousReport ? [
                    'id' => $report->previousReport->id,
                    'report_number' => $report->previousReport->report_number,
                    'revision_no' => $report->previousReport->revision_no,
                    'approval_status' => $report->previousReport->approval_status,
                ] : null,
                'inventory_item' => $report->inventoryItem ? [
                    'id' => $report->inventoryItem->id,
                    'property_no' => $report->inventoryItem->property_no,
                    'item_name' => $report->inventoryItem->item_name,
                    'brand' => $report->inventoryItem->brand,
                    'model' => $report->inventoryItem->model,
                    'serial_no' => $report->inventoryItem->serial_no,
                    'condition' => $report->inventoryItem->condition,
                ] : null,
                'job_request' => $report->jobRequest ? [
                    'id' => $report->jobRequest->id,
                    'form_number' => $report->jobRequest->form_number,
                    'status' => $report->jobRequest->status,
                    'requester_name' => $report->jobRequest->requester?->name,
                    'department_name' => $report->jobRequest->department?->name,
                    'defective_records' => $report->jobRequest->defectiveRecords->map(fn ($rec): array => [
                        'id' => $rec->id,
                        'damage_description' => $rec->damage_description,
                        'repair_status' => $rec->repair_status,
                    ])->values()->all(),
                ] : null,
                'attachments' => $report->attachments->map(fn (JobRequestAttachment $att): array => [
                    'id' => $att->id,
                    'original_name' => $att->original_name,
                    'file_size' => $att->file_size,
                    'download_url' => route('ict-support.requests.attachments.download', [$report->job_request_id, $att->id], false),
                ])->values()->all(),
                'can' => [
                    'approve' => ! $report->isFinalized() && $user->can('approve', $report),
                ],
            ]
        );

        $statsRow = TechnicalReport::query()
            ->when(
                $userCampusId !== null,
                fn (Builder $q) => $q->whereHas('jobRequest', fn (Builder $jr) => $jr->where('campus_id', $userCampusId))
            )
            ->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN approval_status = 'pending' THEN 1 ELSE 0 END), 0) as pending")
            ->selectRaw("COALESCE(SUM(CASE WHEN approval_status = 'revision_requested' THEN 1 ELSE 0 END), 0) as revision_requested")
            ->selectRaw("COALESCE(SUM(CASE WHEN approval_status = 'approved' THEN 1 ELSE 0 END), 0) as approved")
            ->selectRaw("COALESCE(SUM(CASE WHEN approval_status = 'rejected' THEN 1 ELSE 0 END), 0) as rejected")
            ->first();

        return Inertia::render('ict-support/repair-approvals', [
            'reports' => $reports,
            'stats' => [
                'pending' => (int) ($statsRow->pending ?? 0),
                'revision_requested' => (int) ($statsRow->revision_requested ?? 0),
                'approved' => (int) ($statsRow->approved ?? 0),
                'rejected' => (int) ($statsRow->rejected ?? 0),
            ],
            'approvalStatuses' => TechnicalReport::APPROVAL_STATUSES,
            'filters' => [
                'search' => $search,
                'approval_status' => $statusFilter,
            ],
        ]);
    }

    /**
     * Approve, request revision on, or reject a repair Technical Report via Phase 2 workflow service.
     */
    public function review(
        ReviewTechnicalReportRequest $request,
        TechnicalReport $technicalReport,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        $validated = $request->validated();

        $updated = $workflow->reviewTechnicalReport(
            $technicalReport,
            $request->user(),
            $validated['approval_status'],
            $validated['approver_remarks'] ?? null,
        );

        return redirect()
            ->back()
            ->with('status', "Technical Report {$updated->report_number} marked as ".str_replace('_', ' ', (string) $updated->approval_status).'.');
    }
}
