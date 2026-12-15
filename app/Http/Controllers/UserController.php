<?php

namespace App\Http\Controllers;

use App\Events\UserApproved;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Notification;
use App\Models\Role;
use App\Models\User;
use App\Services\BrevoMailService;
use App\Services\StudentApprovalService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    /**
     * Ensure only ICT Admins can manage users.
     */
    private function ensureAdmin(): void
    {
        if (Auth::user()->role->role_name !== 'ict_admin') {
            abort(403, 'Only the ICT Administrator can manage user accounts.');
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): Response
    {
        $this->ensureAdmin();

        return Inertia::render('users/index', [
            'status' => session('status'),
            'error' => session('error'),
            'pendingCount' => User::query()
                ->where('is_technician', false)
                ->where('approval_status', 'pending')
                ->whereNotNull('email_verified_at')
                ->whereNotIn('status', ['inactive', 'rejected'])
                ->where('id', '!=', Auth::id())
                ->count(),
            'activeUsers' => User::with(['role', 'campus:id,code,name'])
                ->where('is_technician', false)
                ->where('status', 'active')
                ->where('id', '!=', Auth::id())
                ->latest()
                ->get(),
            'deactivatedUsers' => User::with(['role', 'campus:id,code,name'])
                ->where('is_technician', false)
                ->where('status', 'inactive')
                ->where('id', '!=', Auth::id())
                ->latest()
                ->get(),
            'campuses' => Campus::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(['id', 'code', 'name', 'is_default']),
        ]);
    }

    /**
     * Provision a new ICT Admin or non-teaching ICT personnel account for a campus.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'account_type' => ['required', Rule::in(['ict_admin', 'non_teaching'])],
            'campus_id' => ['required', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)],
            'department' => ['nullable', 'string', 'max:100'],
            'position' => ['nullable', 'string', 'max:100'],
            'expertise' => ['nullable', 'string', 'max:150'],
            'is_designated_technician' => ['sometimes', 'boolean'],
            'ict_authority_level' => ['nullable', Rule::in(['coordinator', 'director', 'staff'])],
        ]);

        $isAdmin = $validated['account_type'] === 'ict_admin';
        $role = Role::firstOrCreate(['role_name' => $isAdmin ? 'ict_admin' : 'faculty']);

        $created = User::create([
            'name' => trim($validated['name']),
            'email' => strtolower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role_id' => $role->id,
            'campus_id' => (int) $validated['campus_id'],
            'department' => filled($validated['department'] ?? null) ? trim((string) $validated['department']) : ($isAdmin ? 'ICT Office' : null),
            'employment_type' => $isAdmin ? null : 'non_teaching',
            'position' => filled($validated['position'] ?? null) ? trim((string) $validated['position']) : null,
            'expertise' => filled($validated['expertise'] ?? null) ? trim((string) $validated['expertise']) : null,
            'status' => 'active',
            'approval_status' => 'approved',
            'email_verified_at' => now(),
            'is_approved' => true,
            'is_technician' => false,
            'is_designated_technician' => ! $isAdmin && (bool) ($validated['is_designated_technician'] ?? false),
            'ict_authority_level' => $isAdmin ? ($validated['ict_authority_level'] ?? 'coordinator') : null,
        ]);

        AuditLog::record(
            "Provisioned {$validated['account_type']} account for {$created->name}",
            'users',
            $created->id,
            null,
            null,
            $created->only(['email', 'campus_id', 'is_designated_technician', 'ict_authority_level']),
        );

        return redirect()->back()->with('status', "Account created for {$created->name}.");
    }

    /**
     * Activate, deactivate, or update campus and ICT designation on a user account.
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        $this->ensureAdmin();

        $validated = $request->validate([
            'status' => ['sometimes', 'in:active,inactive'],
            'campus_id' => ['sometimes', 'integer', Rule::exists('campuses', 'id')->where('is_active', true)],
            'is_designated_technician' => ['sometimes', 'boolean'],
            'expertise' => ['sometimes', 'nullable', 'string', 'max:150'],
            'ict_authority_level' => ['sometimes', 'nullable', Rule::in(['coordinator', 'director', 'staff'])],
        ]);

        $user = User::with('role')->findOrFail($id);

        if (array_key_exists('status', $validated)) {
            $this->changeStatus($user, $validated['status']);
        }

        $oldProfileValues = $user->only(['campus_id', 'is_designated_technician', 'expertise', 'ict_authority_level']);
        $updates = [];

        if (array_key_exists('campus_id', $validated)) {
            $updates['campus_id'] = (int) $validated['campus_id'];
        }

        if (array_key_exists('is_designated_technician', $validated)) {
            $wantsDesignated = (bool) $validated['is_designated_technician'];

            if ($wantsDesignated && ($user->role?->role_name !== 'faculty' || $user->employment_type !== 'non_teaching' || $user->isTechnician())) {
                throw ValidationException::withMessages([
                    'is_designated_technician' => 'Only active non-teaching personnel can be designated as ICT technical staff.',
                ]);
            }

            $updates['is_designated_technician'] = $wantsDesignated;
        }

        if (array_key_exists('expertise', $validated)) {
            $updates['expertise'] = filled($validated['expertise']) ? trim((string) $validated['expertise']) : null;
        }

        if (array_key_exists('ict_authority_level', $validated) && $user->isAdministrator()) {
            $updates['ict_authority_level'] = $validated['ict_authority_level'];
        }

        if ($updates !== []) {
            $user->update($updates);

            AuditLog::record(
                "Updated campus or ICT designation for {$user->name}",
                'users',
                $user->id,
                null,
                $oldProfileValues,
                $user->only(['campus_id', 'is_designated_technician', 'expertise', 'ict_authority_level']),
            );
        }

        return redirect()->back()->with('status', 'User account updated successfully.');
    }

    /**
     * Show the pending account approvals panel: registered accounts whose
     * email has been verified but which still await an administrator's
     * decision. Student applications are listed alongside faculty
     * so the COR can be reviewed from the same queue.
     */
    public function approvals(): Response
    {
        $this->ensureAdmin();

        $pendingUsers = User::query()
            ->with(['role', 'studentVerification'])
            ->where('is_technician', false)
            ->where('approval_status', 'pending')
            ->whereNotNull('email_verified_at')
            ->whereNotIn('status', ['inactive', 'rejected'])
            ->where('id', '!=', Auth::id())
            ->latest()
            ->get()
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'department' => $user->department,
                'role' => $user->role?->only(['role_name']),
                'employment_type' => $user->employment_type,
                'created_at' => $user->created_at?->toIso8601String(),
                'is_student' => $user->isStudent(),
                'has_cor' => filled($user->studentVerification?->cor_file_path),
                'has_student_id' => filled($user->studentVerification?->student_id_file_path),
                'review_notes' => $user->studentVerification?->review_notes,
            ]);

        return Inertia::render('users/approvals', [
            'status' => session('status'),
            'error' => session('error'),
            'pendingUsers' => $pendingUsers,
        ]);
    }

    /**
     * Approve a pending account so it can access the application. Student
     * applications are decided through the shared student review service.
     */
    public function approve(Request $request, string $id): RedirectResponse
    {
        $this->ensureAdmin();

        $user = User::with('role')->findOrFail($id);

        if ($user->isStudent()) {
            app(StudentApprovalService::class)->decide($user, $request->user(), 'approved');

            return redirect()->route('users.approvals')->with(
                'status',
                $user->name.'\'s student application has been approved.',
            );
        }

        $this->approveAccount($user);

        return redirect()->route('users.approvals')->with(
            'status',
            $user->name.'\'s account has been approved.',
        );
    }

    /**
     * Reject a single pending account. Student rejections require a reason
     * that is stored on the application and emailed to the applicant.
     */
    public function reject(Request $request, string $id): RedirectResponse
    {
        $this->ensureAdmin();

        $user = User::with('role')->findOrFail($id);

        if ($user->isStudent()) {
            $data = $request->validate([
                'reason' => ['required', 'string', 'max:2000'],
            ]);

            app(StudentApprovalService::class)->decide($user, $request->user(), 'rejected', $data['reason']);

            return redirect()->route('users.approvals')->with(
                'status',
                $user->name.'\'s student application has been rejected.',
            );
        }

        $this->rejectAccount($user);

        return redirect()->route('users.approvals')->with(
            'status',
            $user->name.'\'s account has been rejected.',
        );
    }

    /**
     * Approve or reject several pending accounts at once. Student
     * applications share the same reason field for rejection.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $this->ensureAdmin();

        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'distinct'],
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        $accounts = User::query()->with('role')
            ->where('is_technician', false)
            ->whereDoesntHave('role', fn ($query) => $query->where('role_name', 'ict_admin'))
            ->whereIn('users.id', $data['ids'])
            ->when($data['decision'] === 'approved', fn ($query) => $query->where('approval_status', 'pending'))
            ->when($data['decision'] === 'rejected', fn ($query) => $query->where('status', 'active'))
            ->get();

        $reason = $data['reason'] ?? null;

        foreach ($accounts as $user) {
            if ($user->isStudent()) {
                if ($data['decision'] === 'rejected' && blank($reason)) {
                    throw ValidationException::withMessages([
                        'reason' => 'A reason is required to reject a student application.',
                    ]);
                }

                app(StudentApprovalService::class)->decide($user, $request->user(), $data['decision'], $reason);

                continue;
            }

            if ($data['decision'] === 'approved') {
                $this->approveAccount($user);
            } else {
                $this->rejectAccount($user);
            }
        }

        return redirect()->route('users.approvals')->with(
            'status',
            count($accounts).' account(s) '.$data['decision'].'.',
        );
    }

    /**
     * Reject a pending faculty/staff registration. The account cannot log
     * in and the email address becomes available for a new registration.
     */
    private function rejectAccount(User $user): void
    {
        if ($user->isAdministrator()) {
            throw ValidationException::withMessages([
                'reject' => 'Administrator accounts cannot be rejected.',
            ]);
        }

        if ($user->isStudent()) {
            throw ValidationException::withMessages(['reject' => 'Use Student Approvals to decide a student application with a reason.']);
        }

        if ($user->isTechnician()) {
            throw ValidationException::withMessages([
                'reject' => 'Technician records are not login accounts and do not need approval.',
            ]);
        }

        if ($user->status === 'rejected') {
            return;
        }

        $user->update(['status' => 'rejected', 'approval_status' => 'rejected']);

        Notification::create([
            'user_id' => $user->id,
            'message' => 'Your account registration was rejected. Please contact the ICT office for more information.',
            'notification_type' => 'account_rejection',
            'link' => '/dashboard',
            'notification_status' => 'unread',
        ]);

        AuditLog::record(
            'Rejected the account registration',
            'users',
            $user->id,
            null,
            ['status' => 'active'],
            ['status' => 'rejected'],
        );
    }

    /**
     * Revoke an account approval. The change takes effect immediately,
     * including for any currently logged-in session.
     */
    public function revokeApproval(Request $request, string $id): RedirectResponse
    {
        $this->ensureAdmin();

        $user = User::with('role')->findOrFail($id);

        if ($user->isStudent()) {
            throw ValidationException::withMessages(['revoke' => 'Use Student Approvals to revoke a student approval with a reason.']);
        }

        if ($user->isTechnician()) {
            throw ValidationException::withMessages([
                'revoke' => 'Technician records are not login accounts and do not need approval.',
            ]);
        }

        if ($user->isAdministrator()) {
            throw ValidationException::withMessages([
                'revoke' => 'Administrator accounts cannot have their approval revoked.',
            ]);
        }

        if (! $user->is_approved) {
            return redirect()->route('users.approvals');
        }

        $user->update(['is_approved' => false]);

        Notification::create([
            'user_id' => $user->id,
            'message' => 'Your account approval has been revoked. Please contact the ICT office for more information.',
            'notification_type' => 'account_rejection',
            'link' => '/dashboard',
            'notification_status' => 'unread',
        ]);

        AuditLog::record(
            'Revoked account approval',
            'users',
            $user->id,
            null,
            ['is_approved' => true],
            ['is_approved' => false],
        );

        return redirect()->route('users.approvals')->with(
            'status',
            'Account approval revoked. The user must be approved again to access the system.',
        );
    }

    /**
     * Mark an account as approved, notify the user and email students the
     * registration decision, mirroring the account reactivation flow.
     */
    private function approveAccount(User $user): void
    {
        if ($user->isStudent()) {
            throw ValidationException::withMessages(['approve' => 'Use Student Approvals to review the student documents.']);
        }
        if ($user->isTechnician()) {
            throw ValidationException::withMessages([
                'approve' => 'Technician records are not login accounts and do not need approval.',
            ]);
        }

        if ($user->email_verified_at === null) {
            throw ValidationException::withMessages([
                'approve' => 'The user must verify their email address before the account can be approved.',
            ]);
        }

        if ($user->is_approved) {
            return;
        }

        $user->update(['is_approved' => true, 'status' => 'active']);

        Notification::create([
            'user_id' => $user->id,
            'message' => 'Your account has been approved. You can now log in.',
            'notification_type' => 'account_approval',
            'link' => '/dashboard',
            'notification_status' => 'unread',
        ]);

        if ($user->role?->role_name === 'student') {
            try {
                app(BrevoMailService::class)->sendStudentRegistrationDecisionEmail(
                    $user->email,
                    $user->name,
                    'approved',
                    null,
                );
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        if ($user->wasChanged('approval_status')) {
            DB::afterCommit(fn () => UserApproved::dispatch($user));
        }

        AuditLog::record(
            'Approved the account registration',
            'users',
            $user->id,
            null,
            ['is_approved' => false],
            ['is_approved' => true],
        );
    }

    private function changeStatus(User $user, string $status): void
    {
        if ($user->isTechnician()) {
            throw ValidationException::withMessages([
                'status' => 'Technician records are not login accounts and cannot be activated or deactivated.',
            ]);
        }

        $previousStatus = $user->status;

        if ($previousStatus === $status) {
            return;
        }

        $user->update(['status' => $status]);

        if ($status === 'active') {
            Notification::create([
                'user_id' => $user->id,
                'message' => 'Your account has been reactivated. You can now log in.',
                'notification_type' => 'account_approval',
                'link' => '/dashboard',
                'notification_status' => 'unread',
            ]);

            if ($user->role?->role_name === 'student') {
                try {
                    app(BrevoMailService::class)->sendStudentRegistrationDecisionEmail(
                        $user->email,
                        $user->name,
                        'approved',
                        null,
                    );
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }

            if ($user->wasChanged('status')) {
                DB::afterCommit(fn () => UserApproved::dispatch($user));
            }
        } else {
            Notification::create([
                'user_id' => $user->id,
                'message' => 'Your account has been deactivated. Please contact the ICT office for more information.',
                'notification_type' => 'account_rejection',
                'link' => '/dashboard',
                'notification_status' => 'unread',
            ]);
        }

        AuditLog::record(
            "Set user status to {$status}",
            'users',
            $user->id,
            null,
            ['status' => $previousStatus],
            ['status' => $user->status],
        );
    }
}
