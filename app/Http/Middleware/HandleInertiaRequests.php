<?php

namespace App\Http\Middleware;

use App\Models\Booking;
use App\Models\JobRequest;
use App\Models\TechnicalReport;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app-prod';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user()?->loadMissing('role');

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'flash' => [
                'status' => fn () => $request->session()->get('status'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'unreadNotifications' => fn () => $user
                ? $user->systemNotifications()->where('notification_status', 'unread')->latest()->limit(10)->get()
                : [],
            'unreadNotificationsCount' => fn () => $user
                ? $user->systemNotifications()->where('notification_status', 'unread')->count()
                : 0,
            'pendingApprovalsCount' => fn () => $user?->isAdministrator()
                ? User::query()
                    ->where('is_technician', false)
                    ->where('approval_status', 'pending')
                    ->whereNotNull('email_verified_at')
                    ->whereNotIn('status', ['inactive', 'rejected'])
                    ->where('id', '!=', $user->id)
                    ->count()
                : 0,
            'pendingBookingsCount' => fn () => $user?->isAdministrator()
                ? Booking::query()->where('booking_status', 'pending')->count()
                : 0,
            'ictSupportAccess' => fn () => $user ? [
                'canViewRequests' => $user->can('viewAny', JobRequest::class),
                'canCreateRequest' => $user->can('create', JobRequest::class),
                'isIctPersonnel' => $user->isAdministrator(),
                'isIctCoordinator' => $user->isIctCoordinator(),
                'isIctDirector' => $user->isIctDirector(),
                'isDesignatedTechnician' => $user->isDesignatedTechnician(),
                'canViewReports' => $user->isAdministrator() || $user->isDesignatedTechnician(),
            ] : [
                'canViewRequests' => false,
                'canCreateRequest' => false,
                'isIctPersonnel' => false,
                'isIctCoordinator' => false,
                'isIctDirector' => false,
                'isDesignatedTechnician' => false,
                'canViewReports' => false,
            ],
            'ictSupportBadges' => function () use ($user): array {
                if (! $user) {
                    return [
                        'incoming' => 0,
                        'pendingEvaluation' => 0,
                        'pendingAssignment' => 0,
                        'technicalServices' => 0,
                        'awaitingVerification' => 0,
                        'repairApprovals' => 0,
                    ];
                }

                $isAdmin = $user->isAdministrator();
                $isDesignated = $user->isDesignatedTechnician();

                if (! $isAdmin && ! $isDesignated) {
                    return [
                        'incoming' => 0,
                        'pendingEvaluation' => 0,
                        'pendingAssignment' => 0,
                        'technicalServices' => 0,
                        'awaitingVerification' => 0,
                        'repairApprovals' => 0,
                    ];
                }

                $userCampusId = $user->resolvedCampusId();

                if ($isAdmin) {
                    $counts = JobRequest::query()
                        ->when($userCampusId !== null, fn ($q) => $q->where('campus_id', $userCampusId))
                        ->whereIn('status', [
                            JobRequest::STATUS_INCOMING,
                            JobRequest::STATUS_NEEDS_INFO,
                            JobRequest::STATUS_EVALUATED,
                            JobRequest::STATUS_ASSIGNED,
                            JobRequest::STATUS_IN_PROGRESS,
                            JobRequest::STATUS_COMPLETED,
                            JobRequest::STATUS_PENDING_VERIFICATION,
                            JobRequest::STATUS_REOPENED,
                        ])
                        ->toBase()
                        ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('incoming', 'needs_info') THEN 1 ELSE 0 END), 0) as incoming")
                        ->selectRaw("COALESCE(SUM(CASE WHEN status = 'incoming' THEN 1 ELSE 0 END), 0) as pending_evaluation")
                        ->selectRaw("COALESCE(SUM(CASE WHEN status = 'evaluated' THEN 1 ELSE 0 END), 0) as pending_assignment")
                        ->selectRaw("COALESCE(SUM(CASE WHEN assigned_staff_id IS NOT NULL AND status IN ('assigned', 'in_progress', 'reopened') THEN 1 ELSE 0 END), 0) as technical_services")
                        ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('completed', 'pending_verification') THEN 1 ELSE 0 END), 0) as awaiting_verification")
                        ->first();

                    $repairApprovals = $user->isIctDirector()
                        ? TechnicalReport::query()
                            ->where('approval_status', TechnicalReport::APPROVAL_PENDING)
                            ->when(
                                $userCampusId !== null,
                                fn ($q) => $q->whereHas('jobRequest', fn ($jr) => $jr->where('campus_id', $userCampusId))
                            )
                            ->count()
                        : 0;

                    return [
                        'incoming' => (int) ($counts->incoming ?? 0),
                        'pendingEvaluation' => $user->isIctCoordinator() ? (int) ($counts->pending_evaluation ?? 0) : 0,
                        'pendingAssignment' => $user->isIctCoordinator() ? (int) ($counts->pending_assignment ?? 0) : 0,
                        'technicalServices' => (int) ($counts->technical_services ?? 0),
                        'awaitingVerification' => (int) ($counts->awaiting_verification ?? 0),
                        'repairApprovals' => $repairApprovals,
                    ];
                }

                $assignedCount = JobRequest::query()
                    ->where('assigned_staff_id', $user->id)
                    ->when($userCampusId !== null, fn ($q) => $q->where('campus_id', $userCampusId))
                    ->whereIn('status', [
                        JobRequest::STATUS_ASSIGNED,
                        JobRequest::STATUS_IN_PROGRESS,
                        JobRequest::STATUS_REOPENED,
                    ])
                    ->count();

                return [
                    'incoming' => 0,
                    'pendingEvaluation' => 0,
                    'pendingAssignment' => 0,
                    'technicalServices' => $assignedCount,
                    'awaitingVerification' => 0,
                    'repairApprovals' => 0,
                ];
            },
            'notifications' => fn () => $user
                ? $user->systemNotifications()->latest()->limit(20)->get()
                : [],
        ];
    }
}
