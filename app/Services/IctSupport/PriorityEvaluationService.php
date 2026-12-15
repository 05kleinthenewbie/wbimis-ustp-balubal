<?php

namespace App\Services\IctSupport;

use App\Models\AuditLog;
use App\Models\JobRequest;
use App\Models\JobRequestLog;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PriorityEvaluationService
{
    public function __construct(
        private readonly WorkingHoursSlaService $slaService,
        private readonly IctSupportNotificationService $notifications,
    ) {}

    /**
     * Suggest priority classification from DPM-USTP-ICT-001 Note 2.1 rules.
     *
     * @return array{priority: string, basis: string}
     */
    public function analyze(
        string $problemDescription,
        bool $affectsEntireDepartment = false,
        bool $isUrgent = false,
    ): array {
        $text = strtolower(trim($problemDescription));
        $matchesDepartmentPhrase = $affectsEntireDepartment || $this->containsAny($text, [
            'entire department',
            'whole department',
            'all computers in',
            'department printer',
            'department network',
            'office-wide',
            'campus-wide',
        ]);

        $matchesVirus = $this->containsAny($text, SystemSetting::getKeywords('priority.high_virus_keywords'));
        $matchesNonOperational = $this->containsAny($text, SystemSetting::getKeywords('priority.high_non_operational_keywords'));
        $matchesIntermittent = $this->containsAny($text, SystemSetting::getKeywords('priority.medium_intermittent_keywords'));
        $matchesRoutine = $this->containsAny($text, SystemSetting::getKeywords('priority.low_routine_keywords'));

        if ($isUrgent || ($matchesDepartmentPhrase && ($matchesVirus || $matchesNonOperational))) {
            return [
                'priority' => JobRequest::PRIORITY_URGENT,
                'basis' => $matchesDepartmentPhrase
                    ? 'Department-wide critical impact requiring immediate intervention (DPM Note 2.1.a).'
                    : 'Flagged as urgent technical support request (DPM Note 2.1).',
            ];
        }

        if ($matchesDepartmentPhrase) {
            return [
                'priority' => JobRequest::PRIORITY_HIGH,
                'basis' => 'Problem affects an entire department, taking priority over individual issues (DPM Note 2.1.a).',
            ];
        }

        if ($matchesVirus) {
            return [
                'priority' => JobRequest::PRIORITY_HIGH,
                'basis' => 'Computer virus or security infection with destructive/spreading potential (DPM Note 2.1.c).',
            ];
        }

        if ($matchesNonOperational) {
            return [
                'priority' => JobRequest::PRIORITY_HIGH,
                'basis' => 'Non-operational computer or critical hardware failure (DPM Note 2.1.b).',
            ];
        }

        if ($matchesIntermittent) {
            return [
                'priority' => JobRequest::PRIORITY_MEDIUM,
                'basis' => 'Non-critical or intermittent performance problem (DPM Note 2.1.b).',
            ];
        }

        if ($matchesRoutine) {
            return [
                'priority' => JobRequest::PRIORITY_LOW,
                'basis' => 'Routine individual request, account setup, or minor inquiry (DPM Note 2.1).',
            ];
        }

        return [
            'priority' => JobRequest::PRIORITY_MEDIUM,
            'basis' => 'Standard individual technical support request (DPM Note 2.1).',
        ];
    }

    /**
     * Order a JobRequest query by priority rank descending, department-wide impact, then first-come-first-served (DPM Note 2.1.d).
     *
     * @param  Builder<JobRequest>  $query
     * @return Builder<JobRequest>
     */
    public function applyQueueOrdering(Builder $query): Builder
    {
        return $query
            ->orderByRaw("CASE COALESCE(priority_level, suggested_priority, 'low')
                WHEN 'urgent' THEN 4
                WHEN 'high' THEN 3
                WHEN 'medium' THEN 2
                ELSE 1
            END DESC")
            ->orderByDesc('affects_entire_department')
            ->orderBy('requested_at')
            ->orderBy('id');
    }

    /**
     * Record official priority evaluation by an authorized ICT Coordinator / Head, TSU (DPM Note 2).
     *
     * @throws AuthorizationException|ValidationException
     */
    public function evaluate(
        JobRequest $jobRequest,
        User $coordinator,
        string $priorityLevel,
        string $justification,
        bool $isUrgent = false,
        ?bool $affectsEntireDepartment = null,
        ?CarbonInterface $outOfCommissionSince = null,
        ?int $estimatedDowntimeDays = null,
    ): JobRequest {
        if (! $coordinator->isIctCoordinator()) {
            throw new AuthorizationException('Only an authorized ICT Coordinator / Head, TSU can evaluate request priority.');
        }

        if (! in_array($priorityLevel, JobRequest::PRIORITIES, true)) {
            throw ValidationException::withMessages([
                'priority_level' => 'Invalid priority level selected.',
            ]);
        }

        $trimmedJustification = trim($justification);
        if ($trimmedJustification === '') {
            throw ValidationException::withMessages([
                'priority_basis' => 'Priority justification is required under DPM-USTP-ICT-001.',
            ]);
        }

        /** @var JobRequest $updated */
        $updated = DB::transaction(function () use (
            $jobRequest,
            $coordinator,
            $priorityLevel,
            $trimmedJustification,
            $isUrgent,
            $affectsEntireDepartment,
            $outOfCommissionSince,
            $estimatedDowntimeDays,
        ): JobRequest {
            $locked = JobRequest::query()->lockForUpdate()->findOrFail($jobRequest->id);

            if (! $coordinator->belongsToCampus($locked->campus_id)) {
                throw new AuthorizationException('You cannot evaluate requests from another campus.');
            }

            if (! in_array($locked->status, [
                JobRequest::STATUS_INCOMING,
                JobRequest::STATUS_EVALUATED,
                JobRequest::STATUS_ASSIGNED,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => "Priority cannot be evaluated when request is in '{$locked->status}' status.",
                ]);
            }

            $oldValues = $locked->only([
                'status',
                'priority_level',
                'priority_basis',
                'is_urgent',
                'affects_entire_department',
                'needs_temp_replacement',
            ]);

            $now = now();
            $effectivePriority = $isUrgent ? JobRequest::PRIORITY_URGENT : $priorityLevel;
            $nextStatus = $locked->status === JobRequest::STATUS_INCOMING
                ? JobRequest::STATUS_EVALUATED
                : $locked->status;

            $locked->fill([
                'priority_level' => $effectivePriority,
                'priority_basis' => $trimmedJustification,
                'is_urgent' => $isUrgent || $effectivePriority === JobRequest::PRIORITY_URGENT,
                'affects_entire_department' => $affectsEntireDepartment ?? $locked->affects_entire_department,
                'evaluated_by_id' => $coordinator->id,
                'evaluated_at' => $now,
                'responded_at' => $locked->responded_at ?? $now,
                'received_by_id' => $locked->received_by_id ?? $coordinator->id,
                'resolution_due_at' => $this->slaService->calculateResolutionDueAt($effectivePriority, $now, $locked->campus_id),
                'status' => $nextStatus,
            ]);

            if ($outOfCommissionSince !== null) {
                $locked->out_of_commission_since = $outOfCommissionSince;
            }

            if ($this->slaService->qualifiesForTemporaryReplacement($locked, $now, $estimatedDowntimeDays)) {
                $locked->needs_temp_replacement = true;
            }

            $locked->save();

            JobRequestLog::create([
                'job_request_id' => $locked->id,
                'actor_id' => $coordinator->id,
                'log_type' => JobRequestLog::TYPE_EVALUATION,
                'from_status' => $oldValues['status'],
                'to_status' => $locked->status,
                'remarks' => "Priority set to {$locked->priority_level}: {$trimmedJustification}",
            ]);

            AuditLog::record(
                "Evaluated priority ({$locked->priority_level}) for {$locked->form_number}",
                'job_requests',
                $locked->id,
                $trimmedJustification,
                $oldValues,
                $locked->only([
                    'status',
                    'priority_level',
                    'priority_basis',
                    'is_urgent',
                    'affects_entire_department',
                    'needs_temp_replacement',
                ]),
                $coordinator->id,
            );

            return $locked->fresh() ?? $locked;
        });

        $this->notifications->notifyRequester(
            $updated,
            "Your job request {$updated->form_number} has been evaluated (Priority: ".ucfirst((string) $updated->priority_level).').',
        );

        return $updated;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function containsAny(string $haystack, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if ($keyword !== '' && str_contains($haystack, strtolower($keyword))) {
                return true;
            }
        }

        return false;
    }
}
