<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Http\Requests\IctSupport\VerifyFeedbackRequest;
use App\Models\JobRequest;
use App\Models\JobRequestLog;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class VerificationFeedbackController extends Controller
{
    /**
     * Display requests awaiting requester verification/feedback, returned work, or coordinator closure.
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', JobRequest::class);

        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdministrator();
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $stageFilter = (string) $request->query('stage', 'pending');

        $relevantStatuses = [
            JobRequest::STATUS_COMPLETED,
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_REOPENED,
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REPORT_PENDING,
            JobRequest::STATUS_REPAIR_APPROVED,
            JobRequest::STATUS_CLOSED,
        ];

        $baseQuery = JobRequest::query()
            ->when(
                ! $isAdmin,
                fn (Builder $q) => $q->where('requester_id', $user->id),
                fn (Builder $q) => $q->when($userCampusId !== null, fn (Builder $cq) => $cq->where('campus_id', $userCampusId))
            )
            ->whereIn('status', $relevantStatuses);

        $query = (clone $baseQuery)
            ->with([
                'requester:id,name',
                'department:id,name',
                'assignedStaff:id,name,expertise',
                'closedBy:id,name',
                'services.serviceType:id,name,requires_repair_report',
                'technicalReports:id,job_request_id,report_number,approval_status',
                'logs' => fn ($q) => $q->with('actor:id,name')->whereIn('log_type', [
                    JobRequestLog::TYPE_FINDING,
                    JobRequestLog::TYPE_VERIFICATION,
                    JobRequestLog::TYPE_REOPEN,
                    JobRequestLog::TYPE_CLOSURE,
                ]),
            ])
            ->when(
                $stageFilter === 'pending',
                fn (Builder $q) => $q->whereIn('status', [JobRequest::STATUS_COMPLETED, JobRequest::STATUS_PENDING_VERIFICATION]),
                fn (Builder $q) => $stageFilter === 'ready_to_close'
                    ? $q->whereIn('status', [JobRequest::STATUS_VERIFIED, JobRequest::STATUS_REPAIR_APPROVED])
                    : ($stageFilter === 'reopened'
                        ? $q->where('status', JobRequest::STATUS_REOPENED)
                        : ($stageFilter === 'verified_history'
                            ? $q->whereIn('status', [JobRequest::STATUS_VERIFIED, JobRequest::STATUS_REPORT_PENDING, JobRequest::STATUS_REPAIR_APPROVED, JobRequest::STATUS_CLOSED])
                            : $q))
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('form_number', 'like', "%{$search}%")
                        ->orWhere('problem_description', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('completed_at')
            ->latest('id');

        $requests = $query->paginate(12)->withQueryString()->through(
            function (JobRequest $jr) use ($user): array {
                $requiresRepairReport = $jr->requiresRepairReport();
                $hasApprovedReport = $jr->technicalReports->contains('approval_status', TechnicalReport::APPROVAL_APPROVED);
                $canCloseNow = $user->can('close', $jr)
                    && $jr->requester_verified === true
                    && in_array($jr->status, [JobRequest::STATUS_VERIFIED, JobRequest::STATUS_REPAIR_APPROVED], true)
                    && (! $requiresRepairReport || $hasApprovedReport);

                return [
                    'id' => $jr->id,
                    'form_number' => $jr->form_number,
                    'status' => $jr->status,
                    'is_repair_request' => $requiresRepairReport,
                    'has_approved_report' => $hasApprovedReport,
                    'problem_description' => $jr->problem_description,
                    'staff_findings' => $jr->staff_findings,
                    'recommendation' => $jr->recommendation,
                    'completed_at' => $jr->completed_at?->toIso8601String(),
                    'requester_verified' => $jr->requester_verified,
                    'verified_at' => $jr->verified_at?->toIso8601String(),
                    'verification_remarks' => $jr->verification_remarks,
                    'rating' => $jr->rating,
                    'feedback_comment' => $jr->feedback_comment,
                    'closed_at' => $jr->closed_at?->toIso8601String(),
                    'requester' => $jr->requester ? ['id' => $jr->requester->id, 'name' => $jr->requester->name] : null,
                    'department' => $jr->department ? ['name' => $jr->department->name] : null,
                    'assigned_staff' => $jr->assignedStaff ? [
                        'id' => $jr->assignedStaff->id,
                        'name' => $jr->assignedStaff->name,
                        'expertise' => $jr->assignedStaff->expertise,
                    ] : null,
                    'closed_by' => $jr->closedBy ? ['name' => $jr->closedBy->name] : null,
                    'verification_history' => $jr->logs->map(fn (JobRequestLog $log): array => [
                        'id' => $log->id,
                        'log_type' => $log->log_type,
                        'from_status' => $log->from_status,
                        'to_status' => $log->to_status,
                        'remarks' => $log->remarks,
                        'actor_name' => $log->actor->name ?? 'System',
                        'created_at' => $log->created_at?->toIso8601String(),
                    ])->values()->all(),
                    'can' => [
                        'verifyAndRate' => $user->can('verifyAndRate', $jr),
                        'close' => $canCloseNow,
                    ],
                ];
            }
        );

        $statsRow = (clone $baseQuery)->toBase()
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification') THEN 1 ELSE 0 END), 0) as awaiting_verification")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'reopened' THEN 1 ELSE 0 END), 0) as reopened")
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('verified', 'repair_approved') THEN 1 ELSE 0 END), 0) as verified_ready")
            ->selectRaw("COALESCE(SUM(CASE WHEN status = 'closed' THEN 1 ELSE 0 END), 0) as closed")
            ->first();

        return Inertia::render('ict-support/verification-feedback', [
            'requests' => $requests,
            'stats' => [
                'awaiting_verification' => (int) ($statsRow->awaiting_verification ?? 0),
                'reopened' => (int) ($statsRow->reopened ?? 0),
                'verified_ready' => (int) ($statsRow->verified_ready ?? 0),
                'closed' => (int) ($statsRow->closed ?? 0),
            ],
            'filters' => [
                'search' => $search,
                'stage' => $stageFilter,
            ],
            'isAdmin' => $isAdmin,
        ]);
    }

    /**
     * Record requester verification + star rating or reopen when issue persists (DPM Note 3.2-3.4 & 4.1).
     */
    public function verify(
        VerifyFeedbackRequest $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        $validated = $request->validated();
        $isResolved = (bool) $validated['requester_verified'];

        $updated = $workflow->verifyAndFeedback(
            $jobRequest,
            $request->user(),
            $isResolved,
            isset($validated['rating']) ? (int) $validated['rating'] : null,
            $validated['feedback_comment'] ?? null,
            $validated['verification_remarks'] ?? null,
        );

        return redirect()
            ->back()
            ->with(
                'status',
                $isResolved
                    ? "Thank you! {$updated->form_number} has been verified and rated."
                    : "{$updated->form_number} has been reopened and returned to ICT technical staff."
            );
    }

    /**
     * Formally close a verified (and repair-approved, where applicable) job request (DPM Note 4.4).
     */
    public function close(
        Request $request,
        JobRequest $jobRequest,
        JobRequestWorkflowService $workflow,
    ): RedirectResponse {
        Gate::authorize('close', $jobRequest);

        $validated = $request->validate([
            'remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $closed = $workflow->close(
            $jobRequest,
            $request->user(),
            $validated['remarks'] ?? null,
        );

        return redirect()
            ->back()
            ->with('status', "Job Request {$closed->form_number} formally closed.");
    }
}
