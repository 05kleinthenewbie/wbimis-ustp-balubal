<?php

namespace App\Policies;

use App\Models\JobRequest;
use App\Models\User;

class JobRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->isEligiblePortalUser($user);
    }

    public function view(User $user, JobRequest $jobRequest): bool
    {
        if ($user->isAdministrator()) {
            return $user->belongsToCampus($jobRequest->campus_id);
        }

        if ($jobRequest->requester_id === $user->id) {
            return true;
        }

        return $user->isDesignatedTechnician()
            && $jobRequest->assigned_staff_id === $user->id
            && $user->belongsToCampus($jobRequest->campus_id);
    }

    public function create(User $user): bool
    {
        return $this->isEligiblePortalUser($user);
    }

    private function isEligiblePortalUser(User $user): bool
    {
        if ($user->status !== 'active' || $user->isTechnician()) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        if ($user->isStudent()) {
            return $user->approval_status === 'approved';
        }

        return $user->is_approved || $user->approval_status === 'approved';
    }

    public function acknowledge(User $user, JobRequest $jobRequest): bool
    {
        return ($user->isAdministrator() || $user->isDesignatedTechnician())
            && $user->belongsToCampus($jobRequest->campus_id);
    }

    public function requestInfo(User $user, JobRequest $jobRequest): bool
    {
        return ($user->isAdministrator() || $user->isDesignatedTechnician())
            && $user->belongsToCampus($jobRequest->campus_id)
            && $jobRequest->status === JobRequest::STATUS_INCOMING;
    }

    public function resubmit(User $user, JobRequest $jobRequest): bool
    {
        return $jobRequest->requester_id === $user->id
            && $jobRequest->status === JobRequest::STATUS_NEEDS_INFO;
    }

    public function evaluatePriority(User $user, JobRequest $jobRequest): bool
    {
        return $user->isIctCoordinator()
            && $user->belongsToCampus($jobRequest->campus_id)
            && in_array($jobRequest->status, [
                JobRequest::STATUS_INCOMING,
                JobRequest::STATUS_EVALUATED,
                JobRequest::STATUS_ASSIGNED,
            ], true);
    }

    public function assignStaff(User $user, JobRequest $jobRequest): bool
    {
        return $user->isIctCoordinator()
            && $user->belongsToCampus($jobRequest->campus_id)
            && in_array($jobRequest->status, [
                JobRequest::STATUS_EVALUATED,
                JobRequest::STATUS_ASSIGNED,
                JobRequest::STATUS_IN_PROGRESS,
            ], true);
    }

    public function workOnService(User $user, JobRequest $jobRequest): bool
    {
        if (! $user->belongsToCampus($jobRequest->campus_id)) {
            return false;
        }

        if ($user->isAdministrator()) {
            return true;
        }

        return $user->isDesignatedTechnician() && $jobRequest->assigned_staff_id === $user->id;
    }

    public function grantRemoteSupport(User $user, JobRequest $jobRequest): bool
    {
        return $jobRequest->requester_id === $user->id;
    }

    public function verifyAndRate(User $user, JobRequest $jobRequest): bool
    {
        return $jobRequest->requester_id === $user->id
            && in_array($jobRequest->status, [
                JobRequest::STATUS_COMPLETED,
                JobRequest::STATUS_PENDING_VERIFICATION,
            ], true);
    }

    public function close(User $user, JobRequest $jobRequest): bool
    {
        return ($user->isIctCoordinator() || $user->isIctDirector())
            && $user->belongsToCampus($jobRequest->campus_id);
    }

    public function reject(User $user, JobRequest $jobRequest): bool
    {
        return $user->isIctCoordinator()
            && $user->belongsToCampus($jobRequest->campus_id)
            && in_array($jobRequest->status, [
                JobRequest::STATUS_INCOMING,
                JobRequest::STATUS_NEEDS_INFO,
                JobRequest::STATUS_EVALUATED,
                JobRequest::STATUS_ASSIGNED,
            ], true);
    }

    /**
     * Protect historical job requests from deletion.
     */
    public function delete(User $user, JobRequest $jobRequest): bool
    {
        return false;
    }

    public function forceDelete(User $user, JobRequest $jobRequest): bool
    {
        return false;
    }
}
