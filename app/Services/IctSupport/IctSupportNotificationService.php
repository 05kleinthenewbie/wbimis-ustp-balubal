<?php

namespace App\Services\IctSupport;

use App\Mail\IctSupport\JobRequestStatusMail;
use App\Models\JobRequest;
use App\Models\Notification;
use App\Models\User;
use App\Services\BrevoMailService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class IctSupportNotificationService
{
    public function notifyUser(
        User $recipient,
        string $message,
        string $notificationType = 'job_request',
        ?string $link = null,
        ?JobRequest $jobRequest = null,
        ?string $emailSubject = null,
    ): void {
        $resolvedLink = $link ?? '/notifications';

        Notification::create([
            'user_id' => $recipient->id,
            'message' => $message,
            'notification_type' => $notificationType,
            'link' => $resolvedLink,
            'notification_status' => 'unread',
        ]);

        if (! filled($recipient->email) || $recipient->isTechnician()) {
            return;
        }

        $formNumber = $jobRequest !== null ? $jobRequest->form_number : 'FM-USTP-ICT-001';
        $subject = $emailSubject ?? "USTP ICT Support Update ({$formNumber})";
        $actionUrl = url($resolvedLink);

        Mail::to($recipient->email)->queue((new JobRequestStatusMail(
            recipientName: $recipient->name,
            formNumber: $formNumber,
            subjectLine: $subject,
            headline: $subject,
            bodyMessage: $message,
            actionUrl: $actionUrl,
        ))->afterCommit());

        if (filled(config('services.brevo.key'))) {
            DB::afterCommit(function () use ($recipient, $subject, $message, $actionUrl): void {
                try {
                    $safeMessage = e($message);
                    $safeName = e($recipient->name);
                    $safeUrl = e($actionUrl);
                    app(BrevoMailService::class)->send(
                        [['email' => $recipient->email, 'name' => $recipient->name]],
                        $subject,
                        "<p>Hi {$safeName},</p><p>{$safeMessage}</p><p><a href=\"{$safeUrl}\">Open ICT Portal</a></p>",
                        "Hi {$recipient->name}, {$message} Open: {$actionUrl}",
                    );
                } catch (Throwable $exception) {
                    report($exception);
                }
            });
        }
    }

    public function notifyRequester(
        JobRequest $jobRequest,
        string $message,
        ?string $emailSubject = null,
        ?string $link = null,
    ): void {
        $requester = $jobRequest->requester ?? User::find($jobRequest->requester_id);

        if ($requester === null) {
            return;
        }

        $this->notifyUser(
            $requester,
            $message,
            'job_request',
            $link ?? "/ict-support/requests/{$jobRequest->id}",
            $jobRequest,
            $emailSubject,
        );
    }

    public function notifyCoordinators(
        string $message,
        ?string $link = null,
        ?JobRequest $jobRequest = null,
        ?string $emailSubject = null,
    ): void {
        /** @var Collection<int, User> $admins */
        $admins = User::query()
            ->where('status', 'active')
            ->where('is_technician', false)
            ->whereHas('role', fn ($role) => $role->where('role_name', 'ict_admin'))
            ->get();

        foreach ($admins as $admin) {
            if (! $admin->isIctCoordinator()) {
                continue;
            }

            if ($jobRequest !== null && ! $admin->belongsToCampus($jobRequest->campus_id)) {
                continue;
            }

            $this->notifyUser(
                $admin,
                $message,
                'job_request',
                $link ?? ($jobRequest ? "/ict-support/requests/{$jobRequest->id}" : '/notifications'),
                $jobRequest,
                $emailSubject,
            );
        }
    }

    public function notifyDirectors(
        string $message,
        ?string $link = null,
        ?JobRequest $jobRequest = null,
        ?string $emailSubject = null,
    ): void {
        /** @var Collection<int, User> $admins */
        $admins = User::query()
            ->where('status', 'active')
            ->where('is_technician', false)
            ->whereHas('role', fn ($role) => $role->where('role_name', 'ict_admin'))
            ->get();

        foreach ($admins as $admin) {
            if (! $admin->isIctDirector()) {
                continue;
            }

            if ($jobRequest !== null && ! $admin->belongsToCampus($jobRequest->campus_id)) {
                continue;
            }

            $this->notifyUser(
                $admin,
                $message,
                'technical_report',
                $link ?? '/ict-support/repair-approvals',
                $jobRequest,
                $emailSubject,
            );
        }
    }
}
