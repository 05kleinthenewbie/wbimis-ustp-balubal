<?php

namespace App\Http\Controllers\IctSupport;

use App\Http\Controllers\Controller;
use App\Models\JobRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ClosedRequestController extends Controller
{
    /**
     * Display formally closed and rejected historical job requests scoped to user role (DPM Note 4.4).
     */
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', JobRequest::class);

        /** @var User $user */
        $user = $request->user();
        $isAdmin = $user->isAdministrator();
        $isDesignatedTech = $user->isDesignatedTechnician();
        $userCampusId = $user->resolvedCampusId();

        $search = trim((string) $request->query('search', ''));
        $outcomeFilter = (string) $request->query('outcome', 'all');

        $query = JobRequest::query()
            ->with([
                'requester:id,name',
                'department:id,name',
                'assignedStaff:id,name',
                'closedBy:id,name',
                'services.serviceType.category:id,name',
            ])
            ->when(
                ! $isAdmin,
                function (Builder $q) use ($user, $isDesignatedTech, $userCampusId): void {
                    if ($isDesignatedTech) {
                        if ($userCampusId !== null) {
                            $q->where('campus_id', $userCampusId);
                        }

                        $q->where(function (Builder $inner) use ($user): void {
                            $inner->where('requester_id', $user->id)
                                ->orWhere('assigned_staff_id', $user->id);
                        });
                    } else {
                        $q->where('requester_id', $user->id);
                    }
                },
                fn (Builder $q) => $q->when($userCampusId !== null, fn (Builder $cq) => $cq->where('campus_id', $userCampusId))
            )
            ->when(
                $outcomeFilter === 'closed',
                fn (Builder $q) => $q->where('status', JobRequest::STATUS_CLOSED),
                fn (Builder $q) => $outcomeFilter === 'rejected'
                    ? $q->where('status', JobRequest::STATUS_REJECTED)
                    : $q->whereIn('status', [JobRequest::STATUS_CLOSED, JobRequest::STATUS_REJECTED])
            )
            ->when($search !== '', function (Builder $q) use ($search): void {
                $q->where(function (Builder $sub) use ($search): void {
                    $sub->where('form_number', 'like', "%{$search}%")
                        ->orWhere('problem_description', 'like', "%{$search}%")
                        ->orWhereHas('requester', fn (Builder $rq) => $rq->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('closed_at')
            ->latest('id');

        $requests = $query->paginate(15)->withQueryString()->through(
            fn (JobRequest $jr): array => [
                'id' => $jr->id,
                'form_number' => $jr->form_number,
                'status' => $jr->status,
                'priority_level' => $jr->priority_level,
                'problem_description' => $jr->problem_description,
                'rating' => $jr->rating,
                'feedback_comment' => $jr->feedback_comment,
                'requested_at' => $jr->requested_at?->toIso8601String(),
                'closed_at' => $jr->closed_at?->toIso8601String(),
                'requester' => $jr->requester ? ['name' => $jr->requester->name] : null,
                'department' => $jr->department ? ['name' => $jr->department->name] : null,
                'assigned_staff' => $jr->assignedStaff ? ['name' => $jr->assignedStaff->name] : null,
                'closed_by' => $jr->closedBy ? ['name' => $jr->closedBy->name] : null,
                'services' => $jr->services->map(fn ($line): array => [
                    'id' => $line->id,
                    'service_type_name' => $line->serviceType?->name,
                ])->values()->all(),
            ]
        );

        return Inertia::render('ict-support/closed', [
            'requests' => $requests,
            'filters' => [
                'search' => $search,
                'outcome' => $outcomeFilter,
            ],
        ]);
    }
}
