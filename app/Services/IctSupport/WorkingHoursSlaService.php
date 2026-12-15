<?php

namespace App\Services\IctSupport;

use App\Models\AuditLog;
use App\Models\JobRequest;
use App\Models\SystemSetting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class WorkingHoursSlaService
{
    public function __construct(
        private readonly IctSupportNotificationService $notifications,
    ) {}

    /**
     * Calculate the official 24-working-hour initial response deadline (DPM Note 1.1 & 1.2).
     */
    public function calculateResponseDueAt(?CarbonInterface $requestedAt = null, ?int $campusId = null): CarbonImmutable
    {
        $sla = SystemSetting::slaReference($campusId);
        $start = CarbonImmutable::instance($requestedAt ?? now());

        return $this->addWorkingHours($start, $sla['response_hours'], $sla);
    }

    /**
     * Calculate the working-hour target resolution deadline for an evaluated priority level.
     */
    public function calculateResolutionDueAt(string $priorityLevel, ?CarbonInterface $evaluatedAt = null, ?int $campusId = null): CarbonImmutable
    {
        $sla = SystemSetting::slaReference($campusId);
        $hours = $sla['resolution_hours'][$priorityLevel] ?? $sla['resolution_hours']['medium'];
        $start = CarbonImmutable::instance($evaluatedAt ?? now());

        return $this->addWorkingHours($start, $hours, $sla);
    }

    /**
     * Add official working hours across configured working days, workday hours, and holidays.
     *
     * @param  array{
     *   work_start_hour?: int,
     *   work_end_hour?: int,
     *   working_days?: list<int>,
     *   holidays?: list<string>
     * }|null  $slaConfig
     */
    public function addWorkingHours(CarbonInterface $startAt, int $workingHours, ?array $slaConfig = null): CarbonImmutable
    {
        $sla = $slaConfig ?? SystemSetting::slaReference();
        $workStart = max(0, min(22, (int) ($sla['work_start_hour'] ?? 8)));
        $workEnd = max($workStart + 1, min(24, (int) ($sla['work_end_hour'] ?? 17)));
        $workingDays = $sla['working_days'] ?? [1, 2, 3, 4, 5];
        $holidays = $sla['holidays'] ?? [];

        if ($workingDays === []) {
            $workingDays = [1, 2, 3, 4, 5];
        }

        $cursor = CarbonImmutable::instance($startAt);
        $remainingMinutes = max(0, $workingHours) * 60;

        if ($remainingMinutes === 0) {
            return $cursor;
        }

        $iterations = 0;
        while ($remainingMinutes > 0 && $iterations < 3650) {
            $iterations++;

            if (
                ! in_array($cursor->dayOfWeekIso, $workingDays, true)
                || in_array($cursor->format('Y-m-d'), $holidays, true)
            ) {
                $cursor = $cursor->addDay()->setTime($workStart, 0, 0);

                continue;
            }

            $dayStart = $cursor->setTime($workStart, 0, 0);
            $dayEnd = $workEnd === 24
                ? $cursor->addDay()->startOfDay()
                : $cursor->setTime($workEnd, 0, 0);

            if ($cursor->lt($dayStart)) {
                $cursor = $dayStart;
            }

            if ($cursor->gte($dayEnd)) {
                $cursor = $cursor->addDay()->setTime($workStart, 0, 0);

                continue;
            }

            $availableMinutes = (int) $cursor->diffInMinutes($dayEnd, false);

            if ($remainingMinutes <= $availableMinutes) {
                return $cursor->addMinutes($remainingMinutes);
            }

            $remainingMinutes -= $availableMinutes;
            $cursor = $cursor->addDay()->setTime($workStart, 0, 0);
        }

        return $cursor;
    }

    /**
     * Calculate exact elapsed official working hours between two timestamps.
     *
     * @param  array{
     *   work_start_hour?: int,
     *   work_end_hour?: int,
     *   working_days?: list<int>,
     *   holidays?: list<string>
     * }|null  $slaConfig
     */
    public function workingHoursElapsed(CarbonInterface $startAt, ?CarbonInterface $endAt = null, ?array $slaConfig = null): float
    {
        $sla = $slaConfig ?? SystemSetting::slaReference();
        $workStart = max(0, min(22, (int) ($sla['work_start_hour'] ?? 8)));
        $workEnd = max($workStart + 1, min(24, (int) ($sla['work_end_hour'] ?? 17)));
        $configuredDays = $sla['working_days'] ?? [1, 2, 3, 4, 5];
        $workingDays = $configuredDays !== [] ? $configuredDays : [1, 2, 3, 4, 5];
        $holidays = $sla['holidays'] ?? [];

        $cursor = CarbonImmutable::instance($startAt);
        $end = CarbonImmutable::instance($endAt ?? now());

        if ($end->lte($cursor)) {
            return 0.0;
        }

        $totalMinutes = 0;
        $iterations = 0;

        while ($cursor->lt($end) && $iterations < 3650) {
            $iterations++;

            if (
                ! in_array($cursor->dayOfWeekIso, $workingDays, true)
                || in_array($cursor->format('Y-m-d'), $holidays, true)
            ) {
                $cursor = $cursor->addDay()->setTime($workStart, 0, 0);

                continue;
            }

            $dayStart = $cursor->setTime($workStart, 0, 0);
            $dayEnd = $workEnd === 24
                ? $cursor->addDay()->startOfDay()
                : $cursor->setTime($workEnd, 0, 0);

            if ($cursor->lt($dayStart)) {
                $cursor = $dayStart;
            }

            if ($cursor->gte($dayEnd)) {
                $cursor = $cursor->addDay()->setTime($workStart, 0, 0);

                continue;
            }

            $windowEnd = $end->lt($dayEnd) ? $end : $dayEnd;
            $totalMinutes += max(0, (int) $cursor->diffInMinutes($windowEnd, false));
            $cursor = $cursor->addDay()->setTime($workStart, 0, 0);
        }

        return round($totalMinutes / 60, 2);
    }

    /**
     * Determine whether the 24-working-hour initial response SLA is overdue.
     */
    public function isResponseOverdue(JobRequest $jobRequest, ?CarbonInterface $asOf = null): bool
    {
        if ($jobRequest->responded_at !== null || $jobRequest->response_due_at === null) {
            return false;
        }

        if (in_array($jobRequest->status, [JobRequest::STATUS_CLOSED, JobRequest::STATUS_REJECTED], true)) {
            return false;
        }

        return CarbonImmutable::instance($asOf ?? now())->gt($jobRequest->response_due_at);
    }

    /**
     * Determine whether the resolution SLA deadline has passed while the task remains open.
     */
    public function isResolutionOverdue(JobRequest $jobRequest, ?CarbonInterface $asOf = null): bool
    {
        if ($jobRequest->resolution_due_at === null) {
            return false;
        }

        if (in_array($jobRequest->status, [
            JobRequest::STATUS_COMPLETED,
            JobRequest::STATUS_PENDING_VERIFICATION,
            JobRequest::STATUS_VERIFIED,
            JobRequest::STATUS_REPORT_PENDING,
            JobRequest::STATUS_REPAIR_APPROVED,
            JobRequest::STATUS_CLOSED,
            JobRequest::STATUS_REJECTED,
        ], true)) {
            return false;
        }

        return CarbonImmutable::instance($asOf ?? now())->gt($jobRequest->resolution_due_at);
    }

    /**
     * Determine whether the equipment has been out of commission longer than the configured threshold (DPM Note 2.1.e: >5 days).
     */
    public function qualifiesForTemporaryReplacement(
        JobRequest $jobRequest,
        ?CarbonInterface $asOf = null,
        ?int $estimatedDowntimeDays = null,
    ): bool {
        $thresholdDays = (int) SystemSetting::slaReference($jobRequest->campus_id)['replacement_threshold_days'];

        if ($estimatedDowntimeDays !== null && $estimatedDowntimeDays > $thresholdDays) {
            return true;
        }

        if ($jobRequest->out_of_commission_since === null) {
            return false;
        }

        $cutoff = CarbonImmutable::instance($jobRequest->out_of_commission_since)->addDays($thresholdDays);

        return CarbonImmutable::instance($asOf ?? now())->gt($cutoff);
    }

    /**
     * Compute real working-hours SLA status, elapsed hours, and remaining hours from official configuration.
     *
     * @param  array{
     *   response_hours?: int,
     *   work_start_hour?: int,
     *   work_end_hour?: int,
     *   working_days?: list<int>,
     *   holidays?: list<string>
     * }|null  $slaConfig
     * @return array{
     *   status: string,
     *   sla_target_hours: int,
     *   elapsed_working_hours: float,
     *   remaining_working_hours: float,
     *   is_overdue: bool,
     *   is_approaching: bool,
     *   due_at: string|null
     * }
     */
    public function responseSlaSnapshot(JobRequest $jobRequest, ?CarbonInterface $asOf = null, ?array $slaConfig = null): array
    {
        $sla = $slaConfig ?? SystemSetting::slaReference($jobRequest->campus_id);
        $targetHours = max(1, (int) ($sla['response_hours'] ?? 24));
        $now = CarbonImmutable::instance($asOf ?? now());

        $startAt = $jobRequest->requested_at ?? $jobRequest->created_at ?? $now;
        $isClosedOrRejected = in_array($jobRequest->status, [
            JobRequest::STATUS_CLOSED,
            JobRequest::STATUS_REJECTED,
        ], true);

        if ($jobRequest->responded_at !== null) {
            $elapsed = $this->workingHoursElapsed($startAt, $jobRequest->responded_at, $sla);
            $remaining = max(0.0, round($targetHours - $elapsed, 2));

            return [
                'status' => 'responded',
                'sla_target_hours' => $targetHours,
                'elapsed_working_hours' => $elapsed,
                'remaining_working_hours' => $remaining,
                'is_overdue' => $jobRequest->response_due_at !== null && CarbonImmutable::instance($jobRequest->responded_at)->gt($jobRequest->response_due_at),
                'is_approaching' => false,
                'due_at' => $jobRequest->response_due_at?->toIso8601String(),
            ];
        }

        if ($isClosedOrRejected) {
            $endAt = $jobRequest->closed_at ?? $now;
            $elapsed = $this->workingHoursElapsed($startAt, $endAt, $sla);

            return [
                'status' => 'closed',
                'sla_target_hours' => $targetHours,
                'elapsed_working_hours' => $elapsed,
                'remaining_working_hours' => 0.0,
                'is_overdue' => false,
                'is_approaching' => false,
                'due_at' => $jobRequest->response_due_at?->toIso8601String(),
            ];
        }

        $elapsed = $this->workingHoursElapsed($startAt, $now, $sla);
        $remaining = max(0.0, round($targetHours - $elapsed, 2));
        $isOverdue = $this->isResponseOverdue($jobRequest, $now);
        $approachingWindow = max(2.0, round($targetHours * 0.25, 2));
        $isApproaching = ! $isOverdue && $remaining <= $approachingWindow;

        return [
            'status' => $isOverdue ? 'overdue' : ($isApproaching ? 'approaching' : 'on_track'),
            'sla_target_hours' => $targetHours,
            'elapsed_working_hours' => $elapsed,
            'remaining_working_hours' => $remaining,
            'is_overdue' => $isOverdue,
            'is_approaching' => $isApproaching,
            'due_at' => $jobRequest->response_due_at?->toIso8601String(),
        ];
    }

    /**
     * Scan open requests for SLA breaches and 5-day temporary replacement eligibility (DPM Note 1.1 & Note 2.1.e).
     *
     * @return array{response_overdue: int, resolution_overdue: int, temp_replacement_flagged: int}
     */
    public function scanSlaAndReplacementAlerts(?CarbonInterface $asOf = null): array
    {
        $now = CarbonImmutable::instance($asOf ?? now());
        $responseOverdueCount = 0;
        $resolutionOverdueCount = 0;
        $replacementFlaggedCount = 0;

        $activeRequests = JobRequest::query()
            ->whereNotIn('status', [JobRequest::STATUS_CLOSED, JobRequest::STATUS_REJECTED])
            ->get();

        foreach ($activeRequests as $jobRequest) {
            if ($this->isResponseOverdue($jobRequest, $now)) {
                $responseOverdueCount++;
            }

            if ($this->isResolutionOverdue($jobRequest, $now)) {
                $resolutionOverdueCount++;
            }

            if (
                ! $jobRequest->needs_temp_replacement
                && $jobRequest->replacement_inventory_item_id === null
                && $this->qualifiesForTemporaryReplacement($jobRequest, $now)
            ) {
                $jobRequest->forceFill(['needs_temp_replacement' => true])->save();
                $replacementFlaggedCount++;

                $auditActorId = $jobRequest->assigned_staff_id
                    ?? $jobRequest->evaluated_by_id
                    ?? $jobRequest->received_by_id
                    ?? $jobRequest->requester_id;

                AuditLog::record(
                    "Flagged {$jobRequest->form_number} for temporary replacement evaluation (>5 days out of commission)",
                    'job_requests',
                    $jobRequest->id,
                    null,
                    null,
                    ['needs_temp_replacement' => true],
                    $auditActorId,
                );

                $this->notifications->notifyCoordinators(
                    "Job Request {$jobRequest->form_number} has equipment out of commission beyond the temporary replacement threshold.",
                    route('notifications.index', [], false),
                    $jobRequest,
                );
            }
        }

        return [
            'response_overdue' => $responseOverdueCount,
            'resolution_overdue' => $resolutionOverdueCount,
            'temp_replacement_flagged' => $replacementFlaggedCount,
        ];
    }
}
