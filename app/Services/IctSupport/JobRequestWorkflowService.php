<?php

namespace App\Services\IctSupport;

use App\Models\AuditLog;
use App\Models\DefectiveEquipment;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestLog;
use App\Models\TechnicalReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class JobRequestWorkflowService
{
    /**
     * Canonical state transition table based on DPM-USTP-ICT-001 Notes 1 to 4.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        JobRequest::STATUS_INCOMING => [
            JobRequest::STATUS_NEEDS_INFO,
            JobRequest::STATUS_EVALUATED,
            JobRequest::STATUS_REJECTED,
        ],
        JobRequest::STATUS_NEEDS_INFO => [
            JobRequest::STATUS_INCOMING,
            JobRequest::STATUS_REJECTED,
        ],
        JobRequest::STATUS_EVALUATED => [
            JobRequest::STATUS_ASSIGNED,
            JobRequest::STATUS_REJECTED,
        ],
        JobRequest::STATUS_ASSIGNED => [
            JobRequest::STATUS_IN_PROGRESS,
            JobRequest::STATUS_ASSIGNED,
            JobRequest::STATUS_EVALUATED,
            JobRequest::STATUS_REJECTED,
        ],
        JobRequest::STATUS_IN_PROGRESS => [
            JobRequest::STATUS_COMPLETED,
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_ASSIGNED,
        ],
        JobRequest::STATUS_COMPLETED => [
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REOPENED,
            JobRequest::STATUS_REPORT_PENDING,
        ],
        JobRequest::STATUS_PENDING_VERIFICATION => [
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REOPENED,
            JobRequest::STATUS_REPORT_PENDING,
        ],
        JobRequest::STATUS_REOPENED => [
            JobRequest::STATUS_IN_PROGRESS,
            JobRequest::STATUS_COMPLETED,
        ],
        JobRequest::STATUS_VERIFIED => [
            JobRequest::STATUS_REPORT_PENDING,
            JobRequest::STATUS_CLOSED,
        ],
        JobRequest::STATUS_REPORT_PENDING => [
            JobRequest::STATUS_REPAIR_APPROVED,
            JobRequest::STATUS_IN_PROGRESS,
        ],
        JobRequest::STATUS_REPAIR_APPROVED => [
            JobRequest::STATUS_CLOSED,
        ],
        JobRequest::STATUS_CLOSED => [],
        JobRequest::STATUS_REJECTED => [],
    ];

    /**
     * Allowed equipment condition transitions during technical servicing.
     *
     * @var array<string, list<string>>
     */
    public const EQUIPMENT_CONDITION_TRANSITIONS = [
        'working' => ['defective', 'under_repair'],
        'defective' => ['under_repair'],
        'under_repair' => ['working', 'defective'],
    ];

    /**
     * Return valid target equipment conditions for a given current condition.
     *
     * @return list<string>
     */
    public static function allowedEquipmentTransitions(?string $condition): array
    {
        return match ($condition) {
            'working' => self::EQUIPMENT_CONDITION_TRANSITIONS['working'],
            'defective' => self::EQUIPMENT_CONDITION_TRANSITIONS['defective'],
            'under_repair' => self::EQUIPMENT_CONDITION_TRANSITIONS['under_repair'],
            default => [],
        };
    }

    public function __construct(
        private readonly PriorityEvaluationService $priorityService,
        private readonly WorkingHoursSlaService $slaService,
        private readonly IctSupportNotificationService $notifications,
    ) {}

    /**
     * Check whether transitioning from one workflow status to another is valid.
     */
    public function canTransition(string $fromStatus, string $toStatus): bool
    {
        return in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true);
    }

    /**
     * Submit a new digitized FM-USTP-ICT-001 Job Request (DPM Note 1 intake).
     *
     * @param  array{
     *   campus_id?: int|null,
     *   department_id?: int|null,
     *   requester_contact?: string|null,
     *   request_channel?: string,
     *   location?: string|null,
     *   problem_description: string,
     *   affects_entire_department?: bool,
     *   is_urgent?: bool,
     *   remote_support_requested?: bool,
     *   remote_support_permitted?: bool,
     *   services: list<array{service_type_id: int, action_requested?: string|null, quantity?: int, other_specification?: string|null}>,
     *   items?: list<array{inventory_item_id: int, reported_issue?: string|null}>,
     *   attachments?: list<array{original_name: string, file_path: string, mime_type?: string|null, file_size?: int}>
     * }  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function submit(User $requester, array $data): JobRequest
    {
        $isApprovedRequester = $requester->isAdministrator()
            || ($requester->isStudent()
                ? $requester->approval_status === 'approved'
                : ($requester->is_approved || $requester->approval_status === 'approved'));

        if ($requester->status !== 'active' || ! $isApprovedRequester || $requester->isTechnician()) {
            throw new AuthorizationException('Only approved active users may submit job requests.');
        }

        $serviceLines = $data['services'];
        if ($serviceLines === []) {
            throw ValidationException::withMessages([
                'services' => 'Please select at least one ICT service type.',
            ]);
        }

        $typeIds = array_values(array_unique(array_column($serviceLines, 'service_type_id')));
        $serviceTypes = IctServiceType::query()
            ->where('is_active', true)
            ->whereIn('id', $typeIds)
            ->get()
            ->keyBy('id');

        if ($serviceTypes->count() !== count($typeIds)) {
            throw ValidationException::withMessages([
                'services' => 'One or more selected service types are invalid or inactive.',
            ]);
        }

        $requestedCampusId = $data['campus_id'] ?? null;
        if (
            $requester->campus_id !== null
            && $requestedCampusId !== null
            && (int) $requestedCampusId !== (int) $requester->campus_id
        ) {
            throw ValidationException::withMessages([
                'campus_id' => 'Job requests must be submitted under your assigned campus.',
            ]);
        }

        $resolvedCampusId = $requestedCampusId !== null
            ? (int) $requestedCampusId
            : $requester->resolvedCampusId();

        $items = $data['items'] ?? [];
        if ($items !== [] && $resolvedCampusId !== null) {
            $itemIds = array_values(array_unique(array_column($items, 'inventory_item_id')));
            $mismatchedItem = InventoryItem::query()
                ->whereIn('id', $itemIds)
                ->whereNotNull('campus_id')
                ->where('campus_id', '!=', $resolvedCampusId)
                ->exists();

            if ($mismatchedItem) {
                throw ValidationException::withMessages([
                    'items' => 'Linked inventory equipment must belong to the same campus as the job request.',
                ]);
            }
        }

        if ($requester->isStudent()) {
            if (($data['items'] ?? []) !== []) {
                throw ValidationException::withMessages([
                    'items' => 'Students may only submit E-mail and Microsoft 365 service requests without inventory equipment.',
                ]);
            }

            foreach ($serviceTypes as $type) {
                if (! $type->student_eligible) {
                    throw ValidationException::withMessages([
                        'services' => 'Students may only submit requests for E-mail and Microsoft 365 under Information System Services.',
                    ]);
                }
            }
        }

        $affectsDepartment = (bool) ($data['affects_entire_department'] ?? false);
        $isUrgent = (bool) ($data['is_urgent'] ?? false);
        $analysis = $this->priorityService->analyze(
            $data['problem_description'],
            $affectsDepartment,
            $isUrgent,
        );

        $isRepairRequest = $serviceTypes->contains(fn (IctServiceType $type): bool => $type->requires_repair_report);

        /** @var JobRequest $created */
        $created = DB::transaction(function () use (
            $requester,
            $data,
            $serviceLines,
            $serviceTypes,
            $affectsDepartment,
            $isUrgent,
            $analysis,
            $isRepairRequest,
            $resolvedCampusId,
        ): JobRequest {
            $requestedAt = now();
            $departmentId = $data['department_id'] ?? $requester->facultyProfile?->department_id;
            $remotePermitted = (bool) ($data['remote_support_permitted'] ?? false);

            $jobRequest = JobRequest::create([
                'requester_id' => $requester->id,
                'campus_id' => $resolvedCampusId,
                'department_id' => $departmentId,
                'requester_contact' => $data['requester_contact'] ?? $requester->contact_no,
                'request_channel' => $data['request_channel'] ?? JobRequest::CHANNEL_PORTAL,
                'location' => $data['location'] ?? null,
                'problem_description' => trim($data['problem_description']),
                'affects_entire_department' => $affectsDepartment,
                'is_repair_request' => $isRepairRequest,
                'suggested_priority' => $analysis['priority'],
                'priority_basis' => $analysis['basis'],
                'is_urgent' => $isUrgent,
                'status' => JobRequest::STATUS_INCOMING,
                'requested_at' => $requestedAt,
                'response_due_at' => $this->slaService->calculateResponseDueAt($requestedAt, $resolvedCampusId),
                'remote_support_requested' => (bool) ($data['remote_support_requested'] ?? false),
                'remote_support_permitted' => $remotePermitted,
                'remote_support_permitted_at' => $remotePermitted ? $requestedAt : null,
            ]);

            foreach ($serviceLines as $line) {
                $type = $serviceTypes->get($line['service_type_id']);
                $jobRequest->services()->create([
                    'service_type_id' => $line['service_type_id'],
                    'action_requested' => $line['action_requested'] ?? $type?->default_action,
                    'quantity' => max(1, (int) ($line['quantity'] ?? 1)),
                    'other_specification' => $line['other_specification'] ?? null,
                ]);
            }

            foreach ($data['items'] ?? [] as $item) {
                $jobRequest->items()->create([
                    'inventory_item_id' => $item['inventory_item_id'],
                    'reported_issue' => $item['reported_issue'] ?? null,
                ]);
            }

            foreach ($data['attachments'] ?? [] as $attachment) {
                $jobRequest->attachments()->create([
                    'uploaded_by_id' => $requester->id,
                    'original_name' => $attachment['original_name'],
                    'file_path' => $attachment['file_path'],
                    'mime_type' => $attachment['mime_type'] ?? null,
                    'file_size' => (int) ($attachment['file_size'] ?? 0),
                ]);
            }

            JobRequestLog::create([
                'job_request_id' => $jobRequest->id,
                'actor_id' => $requester->id,
                'log_type' => JobRequestLog::TYPE_INTAKE,
                'from_status' => null,
                'to_status' => JobRequest::STATUS_INCOMING,
                'remarks' => 'Job Request submitted via '.$jobRequest->request_channel.'. Suggested priority: '.$analysis['priority'].'.',
            ]);

            AuditLog::record(
                "Submitted job request {$jobRequest->form_number}",
                'job_requests',
                $jobRequest->id,
                $analysis['basis'],
                null,
                $jobRequest->only(['form_number', 'status', 'suggested_priority', 'campus_id', 'is_repair_request']),
                $requester->id,
            );

            return $jobRequest->load(['services.serviceType.category', 'inventoryItems', 'attachments']);
        });

        $this->notifications->notifyCoordinators(
            "New Job Request {$created->form_number} submitted by {$requester->name} (Suggested priority: ".ucfirst((string) $created->suggested_priority).').',
            "/ict-support/requests/{$created->id}",
            $created,
        );

        return $created;
    }

    /**
     * Acknowledge receipt of an incoming request within the 24h working-hours SLA (DPM Note 1).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function acknowledgeIncoming(JobRequest $jobRequest, User $ictPersonnel, ?string $remarks = null): JobRequest
    {
        if (! $ictPersonnel->isAdministrator() && ! $ictPersonnel->isDesignatedTechnician()) {
            throw new AuthorizationException('Only ICT personnel can acknowledge incoming job requests.');
        }

        if (! $ictPersonnel->belongsToCampus($jobRequest->campus_id)) {
            throw new AuthorizationException('You are not authorized to acknowledge job requests outside your assigned campus.');
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $ictPersonnel, $remarks): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if (! in_array($locked->status, [JobRequest::STATUS_INCOMING, JobRequest::STATUS_NEEDS_INFO], true)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot acknowledge request in '{$locked->status}' status.",
                ]);
            }

            $oldValues = $locked->only(['received_by_id', 'responded_at']);
            $locked->fill([
                'received_by_id' => $locked->received_by_id ?? $ictPersonnel->id,
                'responded_at' => $locked->responded_at ?? now(),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $ictPersonnel->id,
                'log_type' => JobRequestLog::TYPE_INTAKE,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'remarks' => filled($remarks) ? trim((string) $remarks) : 'Request received and acknowledged by ICT Personnel.',
            ]);

            AuditLog::record(
                "Acknowledged incoming request {$locked->form_number}",
                'job_requests',
                $locked->id,
                $remarks,
                $oldValues,
                $locked->only(['received_by_id', 'responded_at']),
                $ictPersonnel->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Your job request {$updated->form_number} has been received by the ICT Help Desk.",
        );

        return $updated;
    }

    /**
     * Request missing information from the requester (moves incoming -> needs_info).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function requestMoreInfo(JobRequest $jobRequest, User $ictPersonnel, string $note): JobRequest
    {
        if (! $ictPersonnel->isAdministrator() && ! $ictPersonnel->isDesignatedTechnician()) {
            throw new AuthorizationException('Only ICT personnel can request additional details.');
        }

        if (! $ictPersonnel->belongsToCampus($jobRequest->campus_id)) {
            throw new AuthorizationException('You are not authorized to update job requests outside your assigned campus.');
        }

        $trimmedNote = trim($note);
        if ($trimmedNote === '') {
            throw ValidationException::withMessages([
                'info_requested_note' => 'Please specify the missing details needed from the requester.',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $ictPersonnel, $trimmedNote): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $this->assertTransition($locked->status, JobRequest::STATUS_NEEDS_INFO);

            $oldValues = $locked->only(['status', 'info_requested_note']);
            $locked->fill([
                'status' => JobRequest::STATUS_NEEDS_INFO,
                'info_requested_note' => $trimmedNote,
                'received_by_id' => $locked->received_by_id ?? $ictPersonnel->id,
                'responded_at' => $locked->responded_at ?? now(),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $ictPersonnel->id,
                'log_type' => JobRequestLog::TYPE_INTAKE,
                'from_status' => $oldValues['status'],
                'to_status' => JobRequest::STATUS_NEEDS_INFO,
                'remarks' => "Requested additional information: {$trimmedNote}",
            ]);

            AuditLog::record(
                "Requested more information for {$locked->form_number}",
                'job_requests',
                $locked->id,
                $trimmedNote,
                $oldValues,
                $locked->only(['status', 'info_requested_note']),
                $ictPersonnel->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Additional details are needed for your job request {$updated->form_number}: {$trimmedNote}",
        );

        return $updated;
    }

    /**
     * Allow the original requester to update and resubmit a needs_info job request.
     *
     * @param  array{problem_description: string, location?: string|null, requester_contact?: string|null}  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function resubmit(JobRequest $jobRequest, User $requester, array $data): JobRequest
    {
        if ($jobRequest->requester_id !== $requester->id) {
            throw new AuthorizationException('Only the original requester can resubmit this job request.');
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $requester, $data): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $this->assertTransition($locked->status, JobRequest::STATUS_INCOMING);

            $oldValues = $locked->only(['status', 'problem_description', 'location', 'info_requested_note']);
            $analysis = $this->priorityService->analyze(
                $data['problem_description'],
                $locked->affects_entire_department,
                $locked->is_urgent,
            );

            $locked->fill([
                'problem_description' => trim($data['problem_description']),
                'location' => array_key_exists('location', $data) ? $data['location'] : $locked->location,
                'requester_contact' => array_key_exists('requester_contact', $data) ? $data['requester_contact'] : $locked->requester_contact,
                'suggested_priority' => $analysis['priority'],
                'priority_basis' => $analysis['basis'],
                'info_requested_note' => null,
                'status' => JobRequest::STATUS_INCOMING,
                'response_due_at' => $this->slaService->calculateResponseDueAt(now()),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $requester->id,
                'log_type' => JobRequestLog::TYPE_INTAKE,
                'from_status' => $oldValues['status'],
                'to_status' => JobRequest::STATUS_INCOMING,
                'remarks' => 'Requester updated details and resubmitted the job request.',
            ]);

            AuditLog::record(
                "Resubmitted job request {$locked->form_number}",
                'job_requests',
                $locked->id,
                null,
                $oldValues,
                $locked->only(['status', 'problem_description', 'location']),
                $requester->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyCoordinators(
            "Job Request {$updated->form_number} has been updated and resubmitted by {$requester->name}.",
            "/ict-support/requests/{$updated->id}",
            $updated,
        );

        return $updated;
    }

    /**
     * Dispatch an evaluated job request to qualified technical staff (DPM Note 2.2 / Note 3).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function assignStaff(
        JobRequest $jobRequest,
        User $coordinator,
        User $staff,
        ?string $remarks = null,
    ): JobRequest {
        if (! $coordinator->isIctCoordinator()) {
            throw new AuthorizationException('Only an authorized ICT Coordinator / Head, TSU can assign technical staff.');
        }

        if (! $coordinator->belongsToCampus($jobRequest->campus_id)) {
            throw new AuthorizationException('You are not authorized to assign staff to requests outside your assigned campus.');
        }

        if (! User::assignableTechnicalStaff()->whereKey($staff->id)->exists()) {
            throw ValidationException::withMessages([
                'assigned_staff_id' => 'Selected user must be active ICT personnel or designated non-teaching technical staff.',
            ]);
        }

        if (! $staff->belongsToCampus($jobRequest->campus_id)) {
            throw ValidationException::withMessages([
                'assigned_staff_id' => 'Selected technical staff member does not belong to the same campus as this job request.',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $coordinator, $staff, $remarks): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if ($locked->status === JobRequest::STATUS_INCOMING) {
                throw ValidationException::withMessages([
                    'status' => 'Priority evaluation must be completed before dispatching technical staff (DPM Note 2).',
                ]);
            }

            $this->assertTransition($locked->status, JobRequest::STATUS_ASSIGNED);

            $oldValues = $locked->only(['status', 'assigned_staff_id', 'assigned_at']);
            $now = now();

            $locked->fill([
                'assigned_staff_id' => $staff->id,
                'assigned_at' => $now,
                'responded_at' => $locked->responded_at ?? $now,
                'status' => JobRequest::STATUS_ASSIGNED,
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $coordinator->id,
                'log_type' => JobRequestLog::TYPE_ASSIGNMENT,
                'from_status' => $oldValues['status'],
                'to_status' => JobRequest::STATUS_ASSIGNED,
                'remarks' => "Dispatched to {$staff->name}"
                    .(filled($staff->expertise) ? " ({$staff->expertise})" : '')
                    .(filled($remarks) ? ': '.trim((string) $remarks) : '.'),
            ]);

            AuditLog::record(
                "Assigned {$locked->form_number} to {$staff->name}",
                'job_requests',
                $locked->id,
                $remarks,
                $oldValues,
                $locked->only(['status', 'assigned_staff_id', 'assigned_at']),
                $coordinator->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyUser(
            $staff,
            "You have been dispatched to handle Job Request {$updated->form_number} (Priority: ".ucfirst((string) $updated->priority_level).').',
            'job_request',
            "/ict-support/technical-services?request={$updated->id}",
            $updated,
        );

        $this->notifications->notifyRequester(
            $updated,
            "Technical staff ({$staff->name}) has been dispatched for your job request {$updated->form_number}.",
        );

        return $updated;
    }

    /**
     * Transition an assigned or reopened request into active technical servicing (DPM Note 3).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function startService(JobRequest $jobRequest, User $staff, ?string $notes = null): JobRequest
    {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $staff, $notes): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $this->assertTransition($locked->status, JobRequest::STATUS_IN_PROGRESS);

            $oldStatus = $locked->status;
            $locked->fill([
                'status' => JobRequest::STATUS_IN_PROGRESS,
                'responded_at' => $locked->responded_at ?? now(),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $staff->id,
                'log_type' => JobRequestLog::TYPE_FINDING,
                'from_status' => $oldStatus,
                'to_status' => JobRequest::STATUS_IN_PROGRESS,
                'remarks' => filled($notes) ? trim((string) $notes) : 'Technical staff began servicing the request.',
            ]);

            AuditLog::record(
                "Started technical service for {$locked->form_number}",
                'job_requests',
                $locked->id,
                $notes,
                ['status' => $oldStatus],
                ['status' => JobRequest::STATUS_IN_PROGRESS],
                $staff->id,
            );

            return $locked->fresh() ?? $locked;
        });

        return $updated;
    }

    /**
     * Record technical staff findings, ongoing actions, or remote support actions (DPM Note 3.1, 3.3, 3.5).
     *
     * @param  array{
     *   service_performed_at?: string|null,
     *   diagnosis?: string|null,
     *   troubleshooting_steps?: string|null,
     *   actions_taken?: string|null,
     *   parts_used?: string|null,
     *   inventory_item_id?: int|null,
     *   condition_before?: string|null,
     *   condition_after?: string|null,
     *   service_outcome?: string|null,
     *   attachments?: list<array{original_name: string, file_path: string, mime_type?: string|null, file_size?: int}>
     * }  $serviceRecord
     *
     * @throws AuthorizationException|ValidationException
     */
    public function logTechnicalService(
        JobRequest $jobRequest,
        User $staff,
        string $findings,
        ?string $recommendation = null,
        ?string $remoteToolUsed = null,
        ?CarbonInterface $outOfCommissionSince = null,
        ?int $estimatedDowntimeDays = null,
        array $serviceRecord = [],
    ): JobRequest {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        $trimmedFindings = trim($findings);
        if ($trimmedFindings === '') {
            throw ValidationException::withMessages([
                'staff_findings' => 'Findings or service notes are required.',
            ]);
        }

        if (filled($remoteToolUsed) && ! $jobRequest->remote_support_permitted) {
            throw new AuthorizationException('Explicit requester consent is required before using remote control support tools (DPM Note 3.5).');
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use (
            $jobRequest,
            $staff,
            $trimmedFindings,
            $recommendation,
            $remoteToolUsed,
            $outOfCommissionSince,
            $estimatedDowntimeDays,
            $serviceRecord,
        ): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if (! in_array($locked->status, [
                JobRequest::STATUS_ASSIGNED,
                JobRequest::STATUS_IN_PROGRESS,
                JobRequest::STATUS_REOPENED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => "Cannot log service findings when request is in '{$locked->status}' status.",
                ]);
            }

            if (filled($remoteToolUsed) && ! $locked->remote_support_permitted) {
                throw new AuthorizationException('Explicit requester consent is required before using remote control support tools (DPM Note 3.5).');
            }

            $oldValues = $locked->only(['status', 'staff_findings', 'recommendation', 'needs_temp_replacement']);

            if (in_array($locked->status, [JobRequest::STATUS_ASSIGNED, JobRequest::STATUS_REOPENED], true)) {
                $locked->status = JobRequest::STATUS_IN_PROGRESS;
            }

            $locked->responded_at = $locked->responded_at ?? now();
            $locked->staff_findings = $trimmedFindings;
            if (filled($recommendation)) {
                $locked->recommendation = trim((string) $recommendation);
            }
            if ($outOfCommissionSince !== null) {
                $locked->out_of_commission_since = $outOfCommissionSince;
            }
            if ($this->slaService->qualifiesForTemporaryReplacement($locked, now(), $estimatedDowntimeDays)) {
                $locked->needs_temp_replacement = true;
            }
            $locked->save();

            $performedAt = filled($serviceRecord['service_performed_at'] ?? null)
                ? CarbonImmutable::parse((string) $serviceRecord['service_performed_at'])
                : now();

            $log = JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $staff->id,
                'inventory_item_id' => $serviceRecord['inventory_item_id'] ?? null,
                'log_type' => filled($remoteToolUsed) ? JobRequestLog::TYPE_REMOTE_SUPPORT : JobRequestLog::TYPE_FINDING,
                'from_status' => $oldValues['status'],
                'to_status' => $locked->status,
                'remarks' => $trimmedFindings,
                'remote_tool_used' => filled($remoteToolUsed) ? trim((string) $remoteToolUsed) : null,
                'service_performed_at' => $performedAt,
                'diagnosis' => filled($serviceRecord['diagnosis'] ?? null) ? trim((string) $serviceRecord['diagnosis']) : null,
                'troubleshooting_steps' => filled($serviceRecord['troubleshooting_steps'] ?? null) ? trim((string) $serviceRecord['troubleshooting_steps']) : null,
                'actions_taken' => filled($serviceRecord['actions_taken'] ?? null) ? trim((string) $serviceRecord['actions_taken']) : null,
                'parts_used' => filled($serviceRecord['parts_used'] ?? null) ? trim((string) $serviceRecord['parts_used']) : null,
                'condition_before' => $serviceRecord['condition_before'] ?? null,
                'condition_after' => $serviceRecord['condition_after'] ?? null,
                'service_outcome' => $serviceRecord['service_outcome'] ?? null,
                'recommendations' => filled($recommendation) ? trim((string) $recommendation) : null,
            ]);

            foreach ($serviceRecord['attachments'] ?? [] as $attachment) {
                $locked->attachments()->create([
                    'job_request_log_id' => $log->id,
                    'uploaded_by_id' => $staff->id,
                    'original_name' => $attachment['original_name'],
                    'file_path' => $attachment['file_path'],
                    'mime_type' => $attachment['mime_type'] ?? null,
                    'file_size' => (int) ($attachment['file_size'] ?? 0),
                ]);
            }

            AuditLog::record(
                filled($remoteToolUsed)
                    ? "Logged remote support session for {$locked->form_number}"
                    : "Logged technical findings for {$locked->form_number}",
                'job_requests',
                $locked->id,
                $trimmedFindings,
                $oldValues,
                $locked->only(['status', 'staff_findings', 'recommendation', 'needs_temp_replacement']),
                $staff->id,
            );

            return $locked->fresh() ?? $locked;
        });

        return $updated;
    }

    /**
     * Grant or revoke explicit remote control access permission by the requester (DPM Note 3.5).
     *
     * @throws AuthorizationException
     */
    public function setRemoteSupportPermission(JobRequest $jobRequest, User $requester, bool $permitted): JobRequest
    {
        if ($jobRequest->requester_id !== $requester->id) {
            throw new AuthorizationException('Only the requester may grant or revoke remote support permission.');
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $requester, $permitted): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $oldPermitted = $locked->remote_support_permitted;

            $locked->fill([
                'remote_support_requested' => true,
                'remote_support_permitted' => $permitted,
                'remote_support_permitted_at' => $permitted ? now() : null,
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $requester->id,
                'log_type' => JobRequestLog::TYPE_REMOTE_SUPPORT,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'remarks' => $permitted
                    ? 'Requester granted explicit permission for remote control support (DPM Note 3.5).'
                    : 'Requester revoked remote control support permission.',
            ]);

            AuditLog::record(
                ($permitted ? 'Granted' : 'Revoked')." remote support permission for {$locked->form_number}",
                'job_requests',
                $locked->id,
                null,
                ['remote_support_permitted' => $oldPermitted],
                ['remote_support_permitted' => $permitted],
                $requester->id,
            );

            return $locked->fresh() ?? $locked;
        });

        return $updated;
    }

    /**
     * Issue a temporary replacement equipment unit from Inventory (DPM Note 2.1.e).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function issueTemporaryReplacement(
        JobRequest $jobRequest,
        User $actor,
        InventoryItem $replacementItem,
        ?string $remarks = null,
    ): JobRequest {
        $this->assertTechnicalStaffAccess($jobRequest, $actor);

        if ($replacementItem->condition !== 'working' || $replacementItem->status !== 'active') {
            throw ValidationException::withMessages([
                'replacement_inventory_item_id' => 'Temporary replacement equipment must be active and in working condition.',
            ]);
        }

        if ($jobRequest->campus_id !== null && $replacementItem->campus_id !== null && (int) $replacementItem->campus_id !== (int) $jobRequest->campus_id) {
            throw ValidationException::withMessages([
                'replacement_inventory_item_id' => 'Temporary replacement equipment must belong to the same campus as this job request.',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $actor, $replacementItem, $remarks): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $oldValues = $locked->only(['replacement_inventory_item_id', 'needs_temp_replacement']);

            $locked->fill([
                'needs_temp_replacement' => true,
                'replacement_inventory_item_id' => $replacementItem->id,
                'replacement_issued_at' => now(),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $actor->id,
                'log_type' => JobRequestLog::TYPE_FINDING,
                'from_status' => $locked->status,
                'to_status' => $locked->status,
                'remarks' => "Issued temporary replacement {$replacementItem->property_no} ({$replacementItem->item_name})"
                    .(filled($remarks) ? ': '.trim((string) $remarks) : '.'),
            ]);

            AuditLog::record(
                "Issued temporary replacement {$replacementItem->property_no} for {$locked->form_number}",
                'job_requests',
                $locked->id,
                $remarks,
                $oldValues,
                $locked->only(['replacement_inventory_item_id', 'needs_temp_replacement']),
                $actor->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Temporary replacement unit {$replacementItem->property_no} ({$replacementItem->item_name}) has been issued for {$updated->form_number}.",
        );

        return $updated;
    }

    /**
     * Flag an inventory item as defective during servicing, syncing DefectiveEquipment & InventoryItem.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function flagDefectiveEquipment(
        JobRequest $jobRequest,
        User $staff,
        InventoryItem $item,
        string $damageDescription,
    ): DefectiveEquipment {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        $trimmedDamage = trim($damageDescription);
        if ($trimmedDamage === '') {
            throw ValidationException::withMessages([
                'damage_description' => 'Damage description is required when flagging defective equipment.',
            ]);
        }

        return DB::transaction(function () use ($jobRequest, $staff, $item, $trimmedDamage): DefectiveEquipment {
            $lockedRequest = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $lockedItem = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);

            $lockedRequest->items()->firstOrCreate(
                ['inventory_item_id' => $lockedItem->id],
                ['reported_issue' => $trimmedDamage],
            );

            $existingOpen = DefectiveEquipment::query()
                ->where('item_id', $lockedItem->id)
                ->where('job_request_id', $lockedRequest->id)
                ->whereIn('repair_status', ['pending', 'in_progress'])
                ->first();

            if ($existingOpen !== null) {
                $defect = $existingOpen;
            } else {
                $defect = DefectiveEquipment::create([
                    'item_id' => $lockedItem->id,
                    'job_request_id' => $lockedRequest->id,
                    'damage_description' => $trimmedDamage,
                    'repair_status' => 'pending',
                    'date_reported' => now(),
                ]);
            }

            $previousCondition = $lockedItem->condition;
            $lockedItem->update(['condition' => 'defective']);

            if (! $lockedRequest->is_repair_request || $lockedRequest->out_of_commission_since === null) {
                $lockedRequest->fill([
                    'is_repair_request' => true,
                    'out_of_commission_since' => $lockedRequest->out_of_commission_since ?? now(),
                ])->save();
            }

            JobRequestLog::create([
                'job_request_id' => $lockedRequest->id,
                'actor_id' => $staff->id,
                'inventory_item_id' => $lockedItem->id,
                'log_type' => JobRequestLog::TYPE_EQUIPMENT_CONDITION,
                'from_status' => $lockedRequest->status,
                'to_status' => $lockedRequest->status,
                'condition_before' => $previousCondition,
                'condition_after' => 'defective',
                'remarks' => "Flagged asset {$lockedItem->property_no} as defective: {$trimmedDamage}",
            ]);

            AuditLog::record(
                "Flagged item {$lockedItem->property_no} as defective from {$lockedRequest->form_number}",
                'inventory_items',
                $lockedItem->id,
                $trimmedDamage,
                ['condition' => $previousCondition],
                ['condition' => 'defective', 'job_request_id' => $lockedRequest->id],
                $staff->id,
            );

            return $defect;
        });
    }

    /**
     * Link an existing active inventory item to a job request during technical servicing.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function linkEquipment(
        JobRequest $jobRequest,
        User $staff,
        InventoryItem $item,
        ?string $reportedIssue = null,
    ): JobRequest {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $staff, $item, $reportedIssue): JobRequest {
            $lockedRequest = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $lockedItem = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($lockedItem->status !== 'active') {
                throw ValidationException::withMessages([
                    'inventory_item_id' => "Inventory item {$lockedItem->property_no} is not active and cannot be linked.",
                ]);
            }

            if ($lockedRequest->campus_id !== null && $lockedItem->campus_id !== null && (int) $lockedItem->campus_id !== (int) $lockedRequest->campus_id) {
                throw ValidationException::withMessages([
                    'inventory_item_id' => "Inventory item {$lockedItem->property_no} belongs to another campus and cannot be linked.",
                ]);
            }

            if ($lockedRequest->items()->where('inventory_item_id', $lockedItem->id)->exists()) {
                throw ValidationException::withMessages([
                    'inventory_item_id' => "Inventory item {$lockedItem->property_no} is already linked to this job request.",
                ]);
            }

            $lockedRequest->items()->create([
                'inventory_item_id' => $lockedItem->id,
                'reported_issue' => filled($reportedIssue) ? trim((string) $reportedIssue) : null,
            ]);

            JobRequestLog::create([
                'job_request_id' => $lockedRequest->id,
                'actor_id' => $staff->id,
                'inventory_item_id' => $lockedItem->id,
                'log_type' => JobRequestLog::TYPE_FINDING,
                'from_status' => $lockedRequest->status,
                'to_status' => $lockedRequest->status,
                'remarks' => "Linked equipment {$lockedItem->property_no} ({$lockedItem->item_name})"
                    .(filled($reportedIssue) ? ': '.trim((string) $reportedIssue) : '.'),
            ]);

            AuditLog::record(
                "Linked equipment {$lockedItem->property_no} to {$lockedRequest->form_number}",
                'job_requests',
                $lockedRequest->id,
                $reportedIssue,
                null,
                ['inventory_item_id' => $lockedItem->id],
                $staff->id,
            );

            return $lockedRequest->fresh() ?? $lockedRequest;
        });

        return $updated;
    }

    /**
     * Transition a linked equipment item's condition among working, defective, and under_repair with full audit trail.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function updateEquipmentCondition(
        JobRequest $jobRequest,
        User $staff,
        InventoryItem $item,
        string $targetCondition,
        string $reason,
    ): InventoryItem {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'reason' => 'A reason is required when updating equipment condition.',
            ]);
        }

        return DB::transaction(function () use ($jobRequest, $staff, $item, $targetCondition, $trimmedReason): InventoryItem {
            $lockedRequest = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $lockedItem = InventoryItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($lockedItem->status !== 'active') {
                throw ValidationException::withMessages([
                    'condition' => "Equipment {$lockedItem->property_no} cannot change condition while inventory status is '{$lockedItem->status}'.",
                ]);
            }

            if ($lockedRequest->campus_id !== null && $lockedItem->campus_id !== null && (int) $lockedItem->campus_id !== (int) $lockedRequest->campus_id) {
                throw ValidationException::withMessages([
                    'inventory_item_id' => "Equipment {$lockedItem->property_no} belongs to another campus and cannot be updated from this request.",
                ]);
            }

            $currentCondition = (string) $lockedItem->condition;
            if ($currentCondition === $targetCondition) {
                throw ValidationException::withMessages([
                    'condition' => "Equipment {$lockedItem->property_no} is already in '{$currentCondition}' condition.",
                ]);
            }

            $allowed = self::allowedEquipmentTransitions($currentCondition);
            if (! in_array($targetCondition, $allowed, true)) {
                throw ValidationException::withMessages([
                    'condition' => "Transition from '{$currentCondition}' to '{$targetCondition}' is not allowed for equipment condition.",
                ]);
            }

            $lockedRequest->items()->firstOrCreate(
                ['inventory_item_id' => $lockedItem->id],
                ['reported_issue' => $trimmedReason],
            );

            $lockedItem->update(['condition' => $targetCondition]);

            if ($targetCondition === 'defective') {
                $openDefect = DefectiveEquipment::query()
                    ->where('item_id', $lockedItem->id)
                    ->where('job_request_id', $lockedRequest->id)
                    ->whereIn('repair_status', ['pending', 'in_progress'])
                    ->first();

                if ($openDefect !== null) {
                    $openDefect->update(['repair_status' => 'pending']);
                } else {
                    DefectiveEquipment::create([
                        'item_id' => $lockedItem->id,
                        'job_request_id' => $lockedRequest->id,
                        'damage_description' => $trimmedReason,
                        'repair_status' => 'pending',
                        'date_reported' => now(),
                    ]);
                }

                if (! $lockedRequest->is_repair_request || $lockedRequest->out_of_commission_since === null) {
                    $lockedRequest->fill([
                        'is_repair_request' => true,
                        'out_of_commission_since' => $lockedRequest->out_of_commission_since ?? now(),
                    ])->save();
                }
            } elseif ($targetCondition === 'under_repair') {
                $openDefect = DefectiveEquipment::query()
                    ->where('item_id', $lockedItem->id)
                    ->where(function ($query) use ($lockedRequest): void {
                        $query->where('job_request_id', $lockedRequest->id)
                            ->orWhereNull('job_request_id');
                    })
                    ->whereIn('repair_status', ['pending', 'in_progress'])
                    ->latest('id')
                    ->first();

                if ($openDefect !== null) {
                    $openDefect->update([
                        'job_request_id' => $openDefect->job_request_id ?? $lockedRequest->id,
                        'repair_status' => 'in_progress',
                    ]);
                } else {
                    DefectiveEquipment::create([
                        'item_id' => $lockedItem->id,
                        'job_request_id' => $lockedRequest->id,
                        'damage_description' => $trimmedReason,
                        'repair_status' => 'in_progress',
                        'date_reported' => now(),
                    ]);
                }

                if (! $lockedRequest->is_repair_request || $lockedRequest->out_of_commission_since === null) {
                    $lockedRequest->fill([
                        'is_repair_request' => true,
                        'out_of_commission_since' => $lockedRequest->out_of_commission_since ?? now(),
                    ])->save();
                }
            } elseif ($targetCondition === 'working') {
                DefectiveEquipment::query()
                    ->where('item_id', $lockedItem->id)
                    ->where('job_request_id', $lockedRequest->id)
                    ->whereIn('repair_status', ['pending', 'in_progress'])
                    ->update(['repair_status' => 'completed']);
            }

            JobRequestLog::create([
                'job_request_id' => $lockedRequest->id,
                'actor_id' => $staff->id,
                'inventory_item_id' => $lockedItem->id,
                'log_type' => JobRequestLog::TYPE_EQUIPMENT_CONDITION,
                'from_status' => $lockedRequest->status,
                'to_status' => $lockedRequest->status,
                'condition_before' => $currentCondition,
                'condition_after' => $targetCondition,
                'remarks' => "Updated {$lockedItem->property_no} condition ({$currentCondition} -> {$targetCondition}): {$trimmedReason}",
            ]);

            AuditLog::record(
                "Updated equipment {$lockedItem->property_no} condition ({$currentCondition} -> {$targetCondition})",
                'inventory_items',
                $lockedItem->id,
                $trimmedReason,
                ['condition' => $currentCondition],
                ['condition' => $targetCondition, 'job_request_id' => $lockedRequest->id],
                $staff->id,
            );

            return $lockedItem->fresh() ?? $lockedItem;
        });
    }

    /**
     * Mark technical work completed by staff and notify requester for testing/verification (DPM Note 3 & 4).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function completeTask(
        JobRequest $jobRequest,
        User $staff,
        string $findings,
        ?string $recommendation = null,
    ): JobRequest {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        $trimmedFindings = trim($findings);
        if ($trimmedFindings === '') {
            throw ValidationException::withMessages([
                'staff_findings' => 'Staff findings must be filled out in the Job Request Form before marking the task completed (DPM Note 3.1).',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $staff, $trimmedFindings, $recommendation): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if ($locked->status === JobRequest::STATUS_ASSIGNED) {
                $locked->status = JobRequest::STATUS_IN_PROGRESS;
            }

            $this->assertTransition($locked->status, JobRequest::STATUS_COMPLETED);

            $oldValues = $locked->only(['status', 'staff_findings', 'recommendation', 'completed_at']);
            $now = now();

            $locked->fill([
                'status' => JobRequest::STATUS_COMPLETED,
                'staff_findings' => $trimmedFindings,
                'recommendation' => filled($recommendation) ? trim((string) $recommendation) : $locked->recommendation,
                'completed_at' => $now,
                'responded_at' => $locked->responded_at ?? $now,
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $staff->id,
                'log_type' => JobRequestLog::TYPE_FINDING,
                'from_status' => $oldValues['status'],
                'to_status' => JobRequest::STATUS_COMPLETED,
                'remarks' => "Task marked completed and awaiting requester verification: {$trimmedFindings}",
            ]);

            AuditLog::record(
                "Completed technical task for {$locked->form_number}",
                'job_requests',
                $locked->id,
                $trimmedFindings,
                $oldValues,
                $locked->only(['status', 'staff_findings', 'recommendation', 'completed_at']),
                $staff->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Your job request {$updated->form_number} has been marked completed. Please test, verify, and rate the service.",
            "Action Required: Verify Completed Job Request {$updated->form_number}",
            "/ict-support/verification-feedback?request={$updated->id}",
        );

        return $updated;
    }

    /**
     * Requestor tests, verifies, and rates completed work, or reopens if the problem persists (DPM Note 3.2-3.4 & 4.1).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function verifyAndFeedback(
        JobRequest $jobRequest,
        User $requester,
        bool $isResolved,
        ?int $rating = null,
        ?string $feedbackComment = null,
        ?string $verificationRemarks = null,
    ): JobRequest {
        if ($jobRequest->requester_id !== $requester->id) {
            throw new AuthorizationException('Only the original requester may verify and rate this job request.');
        }

        if ($isResolved && ($rating === null || $rating < 1 || $rating > 5)) {
            throw ValidationException::withMessages([
                'rating' => 'Please provide a service rating from 1 to 5 when confirming completion (DPM Note 3.4).',
            ]);
        }

        if (! $isResolved && blank($verificationRemarks)) {
            throw ValidationException::withMessages([
                'verification_remarks' => 'Please describe why the problem persists or what additional assistance is needed (DPM Note 4.1).',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use (
            $jobRequest,
            $requester,
            $isResolved,
            $rating,
            $feedbackComment,
            $verificationRemarks,
        ): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $targetStatus = $isResolved ? JobRequest::STATUS_VERIFIED : JobRequest::STATUS_REOPENED;
            $this->assertTransition($locked->status, $targetStatus);

            $oldValues = $locked->only(['status', 'requester_verified', 'rating', 'feedback_comment']);

            $locked->fill([
                'status' => $targetStatus,
                'requester_verified' => $isResolved,
                'verification_remarks' => filled($verificationRemarks) ? trim((string) $verificationRemarks) : null,
                'verified_at' => $isResolved ? now() : null,
                'rating' => $isResolved ? $rating : null,
                'feedback_comment' => $isResolved && filled($feedbackComment) ? trim((string) $feedbackComment) : null,
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $requester->id,
                'log_type' => $isResolved ? JobRequestLog::TYPE_VERIFICATION : JobRequestLog::TYPE_REOPEN,
                'from_status' => $oldValues['status'],
                'to_status' => $targetStatus,
                'remarks' => $isResolved
                    ? "Requester verified task resolved (Rating: {$rating}/5)."
                        .(filled($feedbackComment) ? ' Feedback: '.trim((string) $feedbackComment) : '')
                    : 'Requester reported issue persists / needs follow-up: '.trim((string) $verificationRemarks),
            ]);

            AuditLog::record(
                $isResolved
                    ? "Verified & rated {$locked->form_number} ({$rating}/5)"
                    : "Reopened {$locked->form_number} because issue persists",
                'job_requests',
                $locked->id,
                $verificationRemarks ?? $feedbackComment,
                $oldValues,
                $locked->only(['status', 'requester_verified', 'rating', 'feedback_comment']),
                $requester->id,
            );

            return $locked->fresh() ?? $locked;
        });

        if (! $isResolved && $updated->assignedStaff !== null) {
            $this->notifications->notifyUser(
                $updated->assignedStaff,
                "Job Request {$updated->form_number} was reopened by {$requester->name}: {$verificationRemarks}",
                'job_request',
                "/ict-support/technical-services?request={$updated->id}",
                $updated,
            );
        } else {
            $this->notifications->notifyCoordinators(
                "Job Request {$updated->form_number} verified by {$requester->name} ({$rating}/5).",
                "/ict-support/requests/{$updated->id}",
                $updated,
            );
        }

        return $updated;
    }

    /**
     * Submit a Technical Report with recommendation for repair approval (DPM Note 4.3, repairs only).
     *
     * @param  array{
     *   inventory_item_id?: int|null,
     *   service_dates?: string|null,
     *   diagnostic_summary: string,
     *   work_performed?: string|null,
     *   parts_used?: string|null,
     *   equipment_condition?: string|null,
     *   recommendation: string,
     *   repair_outcome: string,
     *   previous_report_id?: int|null,
     *   attachments?: list<array{original_name: string, file_path: string, mime_type?: string|null, file_size?: int}>
     * }  $data
     *
     * @throws AuthorizationException|ValidationException
     */
    public function submitTechnicalReport(JobRequest $jobRequest, User $staff, array $data): TechnicalReport
    {
        $this->assertTechnicalStaffAccess($jobRequest, $staff);

        if (! $jobRequest->requiresRepairReport()) {
            throw ValidationException::withMessages([
                'job_request_id' => 'Technical Reports under DPM Note 4.3 are required for equipment repair requests only.',
            ]);
        }

        if (! in_array($data['repair_outcome'], TechnicalReport::OUTCOMES, true)) {
            throw ValidationException::withMessages([
                'repair_outcome' => 'Invalid repair outcome selected.',
            ]);
        }

        /** @var TechnicalReport $report */
        $report = DB::transaction(function () use ($jobRequest, $staff, $data): TechnicalReport {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if (! in_array($locked->status, [
                JobRequest::STATUS_COMPLETED,
                JobRequest::STATUS_PENDING_VERIFICATION,
                JobRequest::STATUS_VERIFIED,
                JobRequest::STATUS_REPORT_PENDING,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => "Technical Report cannot be submitted when request is in '{$locked->status}' status.",
                ]);
            }

            $hasActiveOrApproved = $locked->technicalReports()
                ->whereIn('approval_status', [TechnicalReport::APPROVAL_PENDING, TechnicalReport::APPROVAL_APPROVED])
                ->exists();

            if ($hasActiveOrApproved) {
                throw ValidationException::withMessages([
                    'technical_report' => 'A technical report for this request is already pending approval or approved.',
                ]);
            }

            $inventoryItemId = isset($data['inventory_item_id']) ? (int) $data['inventory_item_id'] : null;
            if ($inventoryItemId !== null && $locked->campus_id !== null) {
                $itemCampusId = InventoryItem::query()
                    ->whereKey($inventoryItemId)
                    ->value('campus_id');
                if ($itemCampusId !== null && (int) $itemCampusId !== (int) $locked->campus_id) {
                    throw ValidationException::withMessages([
                        'inventory_item_id' => 'Selected equipment belongs to another campus and cannot be attached to this Technical Report.',
                    ]);
                }
            }

            $previousId = $data['previous_report_id'] ?? null;
            $previousReport = $previousId !== null
                ? $locked->technicalReports()->whereKey($previousId)->first()
                : $locked->technicalReports()->latest('id')->first();

            $revisionNo = $previousReport !== null ? ((int) $previousReport->revision_no + 1) : 1;
            $oldStatus = $locked->status;

            $report = TechnicalReport::create([
                'job_request_id' => $locked->id,
                'submitted_by_id' => $staff->id,
                'inventory_item_id' => $data['inventory_item_id'] ?? null,
                'service_dates' => filled($data['service_dates'] ?? null) ? trim((string) $data['service_dates']) : null,
                'diagnostic_summary' => trim($data['diagnostic_summary']),
                'work_performed' => filled($data['work_performed'] ?? null) ? trim((string) $data['work_performed']) : null,
                'parts_used' => filled($data['parts_used'] ?? null) ? trim((string) $data['parts_used']) : null,
                'equipment_condition' => $data['equipment_condition'] ?? null,
                'recommendation' => trim($data['recommendation']),
                'repair_outcome' => $data['repair_outcome'],
                'approval_status' => TechnicalReport::APPROVAL_PENDING,
                'revision_no' => $revisionNo,
                'previous_report_id' => $previousReport?->id,
                'submitted_at' => now(),
            ]);

            foreach ($data['attachments'] ?? [] as $attachment) {
                $locked->attachments()->create([
                    'technical_report_id' => $report->id,
                    'uploaded_by_id' => $staff->id,
                    'original_name' => $attachment['original_name'],
                    'file_path' => $attachment['file_path'],
                    'mime_type' => $attachment['mime_type'] ?? null,
                    'file_size' => (int) ($attachment['file_size'] ?? 0),
                ]);
            }

            if ($this->canTransition($locked->status, JobRequest::STATUS_REPORT_PENDING)) {
                $locked->forceFill(['status' => JobRequest::STATUS_REPORT_PENDING])->save();
            }

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $staff->id,
                'inventory_item_id' => $report->inventory_item_id,
                'log_type' => JobRequestLog::TYPE_REPAIR_REPORT,
                'from_status' => $oldStatus,
                'to_status' => $locked->status,
                'remarks' => "Submitted Technical Report {$report->report_number} (Rev. {$report->revision_no}, {$report->repair_outcome}) for ICT Director / Coordinator approval.",
            ]);

            AuditLog::record(
                "Submitted technical report {$report->report_number} for {$locked->form_number}",
                'technical_reports',
                $report->id,
                $report->recommendation,
                null,
                $report->only(['report_number', 'job_request_id', 'repair_outcome', 'approval_status', 'revision_no']),
                $staff->id,
            );

            return $report->fresh() ?? $report;
        });

        $this->notifications->notifyDirectors(
            "Technical Report {$report->report_number} for {$jobRequest->form_number} awaits repair approval.",
            '/ict-support/repair-approvals',
            $jobRequest,
        );

        return $report;
    }

    /**
     * Review (approve / request revision / reject) a repair Technical Report (DPM Note 4.3).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function reviewTechnicalReport(
        TechnicalReport $report,
        User $approver,
        string $decision,
        ?string $remarks = null,
    ): TechnicalReport {
        if (! $approver->isIctDirector()) {
            throw new AuthorizationException('Only an authorized ICT Director or ICT Coordinator can approve repair technical reports (DPM Note 4.3).');
        }

        if (! in_array($decision, [
            TechnicalReport::APPROVAL_APPROVED,
            TechnicalReport::APPROVAL_REVISION_REQUESTED,
            TechnicalReport::APPROVAL_REJECTED,
        ], true)) {
            throw ValidationException::withMessages([
                'approval_status' => 'Invalid technical report review decision.',
            ]);
        }

        if ($decision !== TechnicalReport::APPROVAL_APPROVED && blank($remarks)) {
            throw ValidationException::withMessages([
                'approver_remarks' => 'Remarks are required when requesting revisions or rejecting a technical report.',
            ]);
        }

        /** @var TechnicalReport $updated */
        $updated = DB::transaction(function () use ($report, $approver, $decision, $remarks): TechnicalReport {
            $lockedReport = TechnicalReport::query()->lockForUpdate()->findOrFail($report->id);
            if ($lockedReport->isFinalized()) {
                throw ValidationException::withMessages([
                    'approval_status' => "Technical Report {$lockedReport->report_number} has already been finalized ({$lockedReport->approval_status}) and cannot be overwritten.",
                ]);
            }

            $lockedRequest = JobRequest::query()->lockForUpdate()->findOrFail($lockedReport->job_request_id);

            if (! $approver->belongsToCampus($lockedRequest->campus_id)) {
                throw new AuthorizationException('You are not authorized to review repair reports outside your assigned campus.');
            }

            $oldReportValues = $lockedReport->only(['approval_status', 'approver_id', 'approver_remarks']);
            $oldRequestStatus = $lockedRequest->status;

            $lockedReport->fill([
                'approval_status' => $decision,
                'approver_id' => $approver->id,
                'approver_remarks' => filled($remarks) ? trim((string) $remarks) : null,
                'reviewed_at' => now(),
            ])->save();

            if ($decision === TechnicalReport::APPROVAL_APPROVED) {
                if ($this->canTransition($lockedRequest->status, JobRequest::STATUS_REPAIR_APPROVED)) {
                    $lockedRequest->forceFill(['status' => JobRequest::STATUS_REPAIR_APPROVED])->save();
                }

                $this->syncInventoryAfterRepairApproval($lockedRequest, $lockedReport, $approver->id);
            }

            JobRequestLog::create([
                'job_request_id' => $lockedRequest->id,
                'actor_id' => $approver->id,
                'log_type' => JobRequestLog::TYPE_REPAIR_REPORT,
                'from_status' => $oldRequestStatus,
                'to_status' => $lockedRequest->status,
                'remarks' => "Technical Report {$lockedReport->report_number} marked {$decision}"
                    .(filled($remarks) ? ': '.trim((string) $remarks) : '.'),
            ]);

            AuditLog::record(
                "Reviewed technical report {$lockedReport->report_number} ({$decision})",
                'technical_reports',
                $lockedReport->id,
                $remarks,
                $oldReportValues,
                $lockedReport->only(['approval_status', 'approver_id', 'approver_remarks']),
                $approver->id,
            );

            return $lockedReport->fresh() ?? $lockedReport;
        });

        $submitter = $updated->submittedBy ?? User::find($updated->submitted_by_id);
        if ($submitter !== null) {
            $this->notifications->notifyUser(
                $submitter,
                "Technical Report {$updated->report_number} has been {$decision}.".(filled($remarks) ? " Remarks: {$remarks}" : ''),
                'technical_report',
                '/ict-support/technical-reports/'.$updated->id,
                $updated->jobRequest,
            );
        }

        if ($updated->jobRequest !== null && $updated->jobRequest->requester_id !== $submitter?->id) {
            $this->notifications->notifyRequester(
                $updated->jobRequest,
                "Repair Technical Report {$updated->report_number} for your job request {$updated->jobRequest->form_number} has been ".str_replace('_', ' ', $decision).'.',
            );
        }

        return $updated;
    }

    /**
     * Formally close a verified (or repair-approved) Job Request (DPM Note 4.4).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function close(JobRequest $jobRequest, User $actor, ?string $remarks = null): JobRequest
    {
        if (! $actor->isIctCoordinator() && ! $actor->isIctDirector()) {
            throw new AuthorizationException('Only an authorized ICT Coordinator or ICT Director may close a job request.');
        }

        if (! $actor->belongsToCampus($jobRequest->campus_id)) {
            throw new AuthorizationException('You are not authorized to close job requests outside your assigned campus.');
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $actor, $remarks): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if ($locked->requiresRepairReport()) {
                $hasApprovedReport = $locked->technicalReports()
                    ->where('approval_status', TechnicalReport::APPROVAL_APPROVED)
                    ->exists();

                if (! $hasApprovedReport) {
                    throw ValidationException::withMessages([
                        'technical_report' => 'An approved Technical Report is required before closing a repair job request (DPM Note 4.3).',
                    ]);
                }

                if ($locked->status === JobRequest::STATUS_VERIFIED || $locked->status === JobRequest::STATUS_REPORT_PENDING) {
                    $locked->status = JobRequest::STATUS_REPAIR_APPROVED;
                }
            }

            if ($locked->requester_verified !== true) {
                throw ValidationException::withMessages([
                    'requester_verified' => 'Requester verification must be completed before closing the job request (DPM Note 3.2 & Note 4).',
                ]);
            }

            $this->assertTransition($locked->status, JobRequest::STATUS_CLOSED);

            $oldStatus = $locked->status;
            $locked->fill([
                'status' => JobRequest::STATUS_CLOSED,
                'closed_by_id' => $actor->id,
                'closed_at' => now(),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $actor->id,
                'log_type' => JobRequestLog::TYPE_CLOSURE,
                'from_status' => $oldStatus,
                'to_status' => JobRequest::STATUS_CLOSED,
                'remarks' => filled($remarks) ? trim((string) $remarks) : 'Job request formally closed (DPM Note 4.4).',
            ]);

            AuditLog::record(
                "Closed job request {$locked->form_number}",
                'job_requests',
                $locked->id,
                $remarks,
                ['status' => $oldStatus],
                ['status' => JobRequest::STATUS_CLOSED, 'closed_by_id' => $actor->id],
                $actor->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Your job request {$updated->form_number} is now closed.",
            "Job Request {$updated->form_number} Closed",
        );

        return $updated;
    }

    /**
     * Reject an invalid or unfulfilled request prior to completion.
     *
     * @throws AuthorizationException|ValidationException
     */
    public function reject(JobRequest $jobRequest, User $actor, string $reason): JobRequest
    {
        if (! $actor->isIctCoordinator()) {
            throw new AuthorizationException('Only an authorized ICT Coordinator may reject a job request.');
        }

        if (! $actor->belongsToCampus($jobRequest->campus_id)) {
            throw new AuthorizationException('You are not authorized to reject job requests outside your assigned campus.');
        }

        $trimmedReason = trim($reason);
        if ($trimmedReason === '') {
            throw ValidationException::withMessages([
                'rejection_reason' => 'Rejection reason is required.',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use ($jobRequest, $actor, $trimmedReason): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);
            $this->assertTransition($locked->status, JobRequest::STATUS_REJECTED);

            $oldStatus = $locked->status;
            $locked->fill([
                'status' => JobRequest::STATUS_REJECTED,
                'rejection_reason' => $trimmedReason,
                'responded_at' => $locked->responded_at ?? now(),
                'closed_by_id' => $actor->id,
                'closed_at' => now(),
            ])->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $actor->id,
                'log_type' => JobRequestLog::TYPE_CLOSURE,
                'from_status' => $oldStatus,
                'to_status' => JobRequest::STATUS_REJECTED,
                'remarks' => "Request rejected: {$trimmedReason}",
            ]);

            AuditLog::record(
                "Rejected job request {$locked->form_number}",
                'job_requests',
                $locked->id,
                $trimmedReason,
                ['status' => $oldStatus],
                ['status' => JobRequest::STATUS_REJECTED, 'rejection_reason' => $trimmedReason],
                $actor->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Your job request {$updated->form_number} was rejected: {$trimmedReason}",
        );

        return $updated;
    }

    /**
     * Ensure state transition is permitted under DPM-USTP-ICT-001.
     *
     * @throws ValidationException
     */
    private function assertTransition(string $fromStatus, string $toStatus): void
    {
        if (! $this->canTransition($fromStatus, $toStatus)) {
            throw ValidationException::withMessages([
                'status' => "Transition from '{$fromStatus}' to '{$toStatus}' is not allowed.",
            ]);
        }
    }

    /**
     * Ensure the actor is either an ICT Admin or the assigned technical staff member.
     *
     * @throws AuthorizationException
     */
    private function assertTechnicalStaffAccess(JobRequest $jobRequest, User $actor): void
    {
        if (! $actor->belongsToCampus($jobRequest->campus_id)) {
            throw new AuthorizationException('You are not authorized to service a job request outside your assigned campus.');
        }

        if ($actor->isAdministrator()) {
            return;
        }

        if ($actor->isDesignatedTechnician() && $jobRequest->assigned_staff_id === $actor->id) {
            return;
        }

        throw new AuthorizationException('You are not authorized to service this job request.');
    }

    /**
     * Update linked InventoryItem and DefectiveEquipment states upon repair approval.
     */
    private function syncInventoryAfterRepairApproval(JobRequest $jobRequest, TechnicalReport $report, int $actorId): void
    {
        if ($report->inventory_item_id === null) {
            return;
        }

        $item = InventoryItem::query()->lockForUpdate()->find($report->inventory_item_id);
        if ($item === null) {
            return;
        }

        $previousCondition = $item->condition;
        $previousStatus = $item->status;

        if ($report->repair_outcome === TechnicalReport::OUTCOME_REPAIRED) {
            $item->update(['condition' => 'working']);
            $jobRequest->defectiveRecords()
                ->where('item_id', $item->id)
                ->update(['repair_status' => 'completed']);
        } elseif ($report->repair_outcome === TechnicalReport::OUTCOME_FOR_DISPOSAL) {
            $item->update(['condition' => 'defective', 'status' => 'for_disposal']);
        }

        if ($previousCondition !== $item->condition || $previousStatus !== $item->status) {
            AuditLog::record(
                "Updated inventory {$item->property_no} after repair report {$report->report_number}",
                'inventory_items',
                $item->id,
                null,
                ['condition' => $previousCondition, 'status' => $previousStatus],
                ['condition' => $item->condition, 'status' => $item->status],
                $actorId,
            );
        }
    }
}
