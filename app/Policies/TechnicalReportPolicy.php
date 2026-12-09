<?php

namespace App\Policies;

use App\Models\JobRequest;
use App\Models\TechnicalReport;
use App\Models\User;

class TechnicalReportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdministrator() || $user->isDesignatedTechnician();
    }

    public function view(User $user, TechnicalReport $report): bool
    {
        if ($user->isAdministrator()) {
            return true;
        }

        return $user->isDesignatedTechnician() && (
            $report->submitted_by_id === $user->id
            || $report->jobRequest?->assigned_staff_id === $user->id
        );
    }

    public function create(User $user, JobRequest $jobRequest): bool
    {
        if (! $jobRequest->requiresRepairReport()) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        return $user->isDesignatedTechnician() && $jobRequest->assigned_staff_id === $user->id;
    }

    public function approve(User $user, TechnicalReport $report): bool
    {
        return $user->isIctDirector();
    }

    /**
     * Protect submitted and finalized technical reports from silent mutation; submit a new linked revision instead.
     */
    public function update(User $user, TechnicalReport $report): bool
    {
        return false;
    }

    /**
     * Protect historical technical reports from deletion.
     */
    public function delete(User $user, TechnicalReport $report): bool
    {
        return false;
    }

    public function forceDelete(User $user, TechnicalReport $report): bool
    {
        return false;
    }
}
