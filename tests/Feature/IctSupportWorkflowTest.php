<?php

use App\Jobs\SendPushNotification;
use App\Mail\IctSupport\JobRequestStatusMail;
use App\Models\AuditLog;
use App\Models\DefectiveEquipment;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\Notification;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonImmutable;
use Database\Seeders\DpmSettingsSeeder;
use Database\Seeders\IctServiceCatalogSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

function ictUser(string $roleName, array $attributes = []): User
{
    $role = Role::firstOrCreate(['role_name' => $roleName]);

    return User::factory()->create(array_merge([
        'role_id' => $role->id,
        'status' => 'active',
        'approval_status' => 'approved',
        'email_verified_at' => now(),
    ], $attributes));
}

beforeEach(function () {
    $this->seed([
        DpmSettingsSeeder::class,
        IctServiceCatalogSeeder::class,
    ]);
    Mail::fake();
});

test('workflow supports full non-repair lifecycle through completed, verified, and closed without technical report', function () {
    $coordinator = ictUser('ict_admin', ['ict_authority_level' => 'coordinator']);
    $staff = ictUser('faculty', [
        'employment_type' => 'non_teaching',
        'department' => 'ICT Office',
        'is_designated_technician' => true,
    ]);
    $faculty = ictUser('faculty', ['department' => 'IT Department']);
    $softwareType = IctServiceType::where('name', 'Office Suites')->firstOrFail();

    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $jobRequest = $workflow->submit($faculty, [
        'problem_description' => 'Need Microsoft Office license installed on faculty laptop.',
        'location' => 'Faculty Room',
        'services' => [
            ['service_type_id' => $softwareType->id, 'quantity' => 1],
        ],
    ]);

    expect($jobRequest->status)->toBe(JobRequest::STATUS_INCOMING)
        ->and($jobRequest->requiresRepairReport())->toBeFalse()
        ->and($jobRequest->response_due_at)->not->toBeNull();

    // Coordinator requests missing details, requester updates & resubmits.
    $jobRequest = $workflow->requestMoreInfo($jobRequest, $coordinator, 'Provide asset tag or serial number.');
    expect($jobRequest->status)->toBe(JobRequest::STATUS_NEEDS_INFO);

    $jobRequest = $workflow->resubmit($jobRequest, $faculty, [
        'problem_description' => 'Need Office Suites installed on laptop SN-2026-01.',
    ]);
    expect($jobRequest->status)->toBe(JobRequest::STATUS_INCOMING)
        ->and($jobRequest->info_requested_note)->toBeNull();

    // Priority evaluation + dispatch + start + complete + verify & close.
    $jobRequest = $priorityService->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_LOW, 'Routine single-user software install');
    expect($jobRequest->status)->toBe(JobRequest::STATUS_EVALUATED)
        ->and($jobRequest->evaluated_by_id)->toBe($coordinator->id);

    $jobRequest = $workflow->assignStaff($jobRequest, $coordinator, $staff);
    expect($jobRequest->status)->toBe(JobRequest::STATUS_ASSIGNED);

    $jobRequest = $workflow->startService($jobRequest, $staff);
    expect($jobRequest->status)->toBe(JobRequest::STATUS_IN_PROGRESS);

    $jobRequest = $workflow->completeTask($jobRequest, $staff, 'Installed and activated Office Suites.');
    expect($jobRequest->status)->toBe(JobRequest::STATUS_COMPLETED)
        ->and($jobRequest->completed_at)->not->toBeNull();

    // Non-repair request rejects Technical Report submission (DPM Note 4.3 repairs only).
    expect(fn () => $workflow->submitTechnicalReport($jobRequest, $staff, [
        'diagnostic_summary' => 'N/A',
        'recommendation' => 'N/A',
        'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
    ]))->toThrow(ValidationException::class);

    $jobRequest = $workflow->verifyAndFeedback($jobRequest, $faculty, true, 5, 'Quick installation.');
    expect($jobRequest->status)->toBe(JobRequest::STATUS_VERIFIED)
        ->and($jobRequest->rating)->toBe(5);

    $jobRequest = $workflow->close($jobRequest, $coordinator);
    expect($jobRequest->status)->toBe(JobRequest::STATUS_CLOSED)
        ->and($jobRequest->closed_at)->not->toBeNull();

    // Invalid backward transition after closure is blocked.
    expect(fn () => $workflow->assignStaff($jobRequest, $coordinator, $staff))
        ->toThrow(ValidationException::class);
});

test('repair requests require approved technical report before closure and sync inventory upon approval', function () {
    $coordinator = ictUser('ict_admin', ['ict_authority_level' => 'coordinator']);
    $director = ictUser('ict_admin', ['ict_authority_level' => 'director']);
    $staff = ictUser('faculty', [
        'employment_type' => 'non_teaching',
        'is_designated_technician' => true,
    ]);
    $faculty = ictUser('faculty');
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $item = InventoryItem::factory()->create(['condition' => 'working']);

    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $jobRequest = $workflow->submit($faculty, [
        'problem_description' => 'Desktop computer will not turn on in ComLab 1.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'No power']],
    ]);

    $jobRequest = $priorityService->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_HIGH, 'Non-operational computer per DPM Note 2.1.b');
    $jobRequest = $workflow->assignStaff($jobRequest, $coordinator, $staff);
    $workflow->flagDefectiveEquipment($jobRequest, $staff, $item, 'PSU burned out');

    expect($item->fresh()->condition)->toBe('defective')
        ->and(DefectiveEquipment::where('job_request_id', $jobRequest->id)->count())->toBe(1);

    $jobRequest = $workflow->completeTask($jobRequest, $staff, 'Replaced PSU and tested boot.');

    // Requestor reports problem persists -> reopened, then re-completed and verified.
    $jobRequest = $workflow->verifyAndFeedback($jobRequest, $faculty, false, null, null, 'Display flickers after 5 minutes.');
    expect($jobRequest->status)->toBe(JobRequest::STATUS_REOPENED);

    $jobRequest = $workflow->completeTask($jobRequest, $staff, 'Reseated GPU and verified stability.');
    $jobRequest = $workflow->verifyAndFeedback($jobRequest, $faculty, true, 5, 'Stable now.');

    // Cannot close repair request without approved technical report.
    expect(fn () => $workflow->close($jobRequest, $director))
        ->toThrow(ValidationException::class);

    $report = $workflow->submitTechnicalReport($jobRequest, $staff, [
        'inventory_item_id' => $item->id,
        'diagnostic_summary' => 'PSU capacitor failure and loose GPU seating.',
        'recommendation' => 'Replaced PSU and tested under 2-hour load.',
        'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
    ]);

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_REPORT_PENDING);

    // Coordinator-only user (non-director) cannot approve if restricted; ICT Director approves cleanly.
    $workflow->reviewTechnicalReport($report, $director, TechnicalReport::APPROVAL_APPROVED, 'Verified repair parts log.');

    expect($report->fresh()->approval_status)->toBe(TechnicalReport::APPROVAL_APPROVED)
        ->and($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_REPAIR_APPROVED)
        ->and($item->fresh()->condition)->toBe('working')
        ->and(DefectiveEquipment::where('job_request_id', $jobRequest->id)->value('repair_status'))->toBe('completed');

    $closed = $workflow->close($jobRequest->fresh(), $director);
    expect($closed->status)->toBe(JobRequest::STATUS_CLOSED);
});

test('students are restricted to email and microsoft 365 requests', function () {
    $student = ictUser('student');
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();

    $workflow = app(JobRequestWorkflowService::class);

    expect(fn () => $workflow->submit($student, [
        'problem_description' => 'Fix lab computer.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]))->toThrow(ValidationException::class);

    $allowed = $workflow->submit($student, [
        'problem_description' => 'Need USTP institutional email account reset.',
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
    ]);

    expect($allowed->status)->toBe(JobRequest::STATUS_INCOMING);
});

test('priority evaluation and fifo ordering follow dpm note 2 criteria', function () {
    $priorityService = app(PriorityEvaluationService::class);

    $deptAnalysis = $priorityService->analyze('Printer unavailable', true);
    $virusAnalysis = $priorityService->analyze('Workstation infected with malware virus.');
    $deadPcAnalysis = $priorityService->analyze('Computer is dead and will not turn on.');
    $slowAnalysis = $priorityService->analyze('Laptop is slow and intermittent.');
    $routineAnalysis = $priorityService->analyze('Requesting email setup assistance.');

    expect($deptAnalysis['priority'])->toBe(JobRequest::PRIORITY_HIGH)
        ->and($virusAnalysis['priority'])->toBe(JobRequest::PRIORITY_HIGH)
        ->and($deadPcAnalysis['priority'])->toBe(JobRequest::PRIORITY_HIGH)
        ->and($slowAnalysis['priority'])->toBe(JobRequest::PRIORITY_MEDIUM)
        ->and($routineAnalysis['priority'])->toBe(JobRequest::PRIORITY_LOW);

    $requester = ictUser('faculty');

    $newerMedium = JobRequest::create([
        'requester_id' => $requester->id,
        'problem_description' => 'Newer medium',
        'priority_level' => JobRequest::PRIORITY_MEDIUM,
        'requested_at' => now()->subHours(1),
        'status' => JobRequest::STATUS_EVALUATED,
    ]);
    $olderMediumIndividual = JobRequest::create([
        'requester_id' => $requester->id,
        'problem_description' => 'Older medium individual',
        'priority_level' => JobRequest::PRIORITY_MEDIUM,
        'affects_entire_department' => false,
        'requested_at' => now()->subHours(4),
        'status' => JobRequest::STATUS_EVALUATED,
    ]);
    $deptMedium = JobRequest::create([
        'requester_id' => $requester->id,
        'problem_description' => 'Department wide medium',
        'priority_level' => JobRequest::PRIORITY_MEDIUM,
        'affects_entire_department' => true,
        'requested_at' => now()->subHours(2),
        'status' => JobRequest::STATUS_EVALUATED,
    ]);
    $urgent = JobRequest::create([
        'requester_id' => $requester->id,
        'problem_description' => 'Urgent outage',
        'priority_level' => JobRequest::PRIORITY_URGENT,
        'requested_at' => now(),
        'status' => JobRequest::STATUS_EVALUATED,
    ]);

    $orderedIds = $priorityService->applyQueueOrdering(JobRequest::query())->pluck('id')->all();

    expect($orderedIds)->toBe([
        $urgent->id,
        $deptMedium->id,
        $olderMediumIndividual->id,
        $newerMedium->id,
    ]);
});

test('working hours sla excludes weekends and off-hours and tracks overdue and 5-day replacement rules', function () {
    $slaService = app(WorkingHoursSlaService::class);

    // Submitted Friday 16:00 -> 1h Fri (16-17), Sat/Sun skipped, 9h Mon, 9h Tue, 5h Wed (08-13) = Wed 13:00
    $fridayAfternoon = CarbonImmutable::parse('2026-12-04 16:00:00');
    $dueAt = $slaService->calculateResponseDueAt($fridayAfternoon);

    expect($dueAt->format('Y-m-d H:i'))->toBe('2026-12-09 13:00')
        ->and($slaService->workingHoursElapsed($fridayAfternoon, $dueAt))->toBe(24.0);

    // Customizing working hours changes calculation without code edits.
    SystemSetting::setValue('sla.response_hours', 9);
    $sameDayStart = CarbonImmutable::parse('2026-12-07 08:00:00');
    expect($slaService->calculateResponseDueAt($sameDayStart)->format('Y-m-d H:i'))->toBe('2026-12-07 17:00');

    // Overdue & >5-day out-of-commission alerts
    $coordinator = ictUser('ict_admin', ['ict_authority_level' => 'coordinator']);
    $faculty = ictUser('faculty');

    $referenceNow = CarbonImmutable::parse('2026-12-08 10:00:00');

    $overFiveDays = JobRequest::create([
        'requester_id' => $faculty->id,
        'problem_description' => 'Motherboard repair delayed awaiting parts.',
        'status' => JobRequest::STATUS_IN_PROGRESS,
        'requested_at' => $referenceNow->subDays(7),
        'response_due_at' => $referenceNow->subDays(5),
        'resolution_due_at' => $referenceNow->subDays(2),
        'out_of_commission_since' => $referenceNow->subDays(5)->subMinute(),
    ]);

    $withinFiveDays = JobRequest::create([
        'requester_id' => $faculty->id,
        'problem_description' => 'Recent diagnostic check.',
        'status' => JobRequest::STATUS_IN_PROGRESS,
        'requested_at' => $referenceNow->subDays(5),
        'responded_at' => $referenceNow->subDays(5),
        'response_due_at' => $referenceNow->addDay(),
        'resolution_due_at' => $referenceNow->addDays(2),
        'out_of_commission_since' => $referenceNow->subDays(5),
    ]);

    expect($slaService->isResponseOverdue($overFiveDays, $referenceNow))->toBeTrue()
        ->and($slaService->isResolutionOverdue($overFiveDays, $referenceNow))->toBeTrue()
        ->and($slaService->qualifiesForTemporaryReplacement($overFiveDays, $referenceNow))->toBeTrue()
        ->and($slaService->qualifiesForTemporaryReplacement($withinFiveDays, $referenceNow))->toBeFalse();

    $summary = $slaService->scanSlaAndReplacementAlerts($referenceNow);

    expect($summary['response_overdue'])->toBe(1)
        ->and($summary['resolution_overdue'])->toBe(1)
        ->and($summary['temp_replacement_flagged'])->toBe(1)
        ->and($overFiveDays->fresh()->needs_temp_replacement)->toBeTrue()
        ->and(Notification::where('user_id', $coordinator->id)->count())->toBe(1);
});

test('remote support requires explicit requester consent under dpm note 3.5', function () {
    $coordinator = ictUser('ict_admin', ['ict_authority_level' => 'coordinator']);
    $staff = ictUser('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $faculty = ictUser('faculty');
    $softwareType = IctServiceType::where('name', 'Device Drivers')->firstOrFail();

    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $jobRequest = $workflow->submit($faculty, [
        'problem_description' => 'Need printer driver configured remotely.',
        'services' => [['service_type_id' => $softwareType->id, 'quantity' => 1]],
    ]);
    $jobRequest = $priorityService->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_LOW, 'Routine driver setup');
    $jobRequest = $workflow->assignStaff($jobRequest, $coordinator, $staff);

    // Blocked before requester consent
    expect(fn () => $workflow->logTechnicalService($jobRequest, $staff, 'Attempt remote access', null, 'AnyDesk'))
        ->toThrow(AuthorizationException::class);

    // Unrelated user cannot grant remote consent
    $stranger = ictUser('faculty');
    expect(fn () => $workflow->setRemoteSupportPermission($jobRequest, $stranger, true))
        ->toThrow(AuthorizationException::class);

    // Requester grants explicit consent -> remote support logging succeeds
    $jobRequest = $workflow->setRemoteSupportPermission($jobRequest, $faculty, true);
    $jobRequest = $workflow->logTechnicalService($jobRequest, $staff, 'Installed printer driver via remote session.', null, 'AnyDesk');

    expect($jobRequest->remote_support_permitted)->toBeTrue()
        ->and($jobRequest->logs()->where('log_type', 'remote_support')->count())->toBe(2);
});

test('policies enforce strict role-based access and protect historical records from deletion', function () {
    $coordinator = ictUser('ict_admin', ['ict_authority_level' => 'coordinator']);
    $director = ictUser('ict_admin', ['ict_authority_level' => 'director']);
    $assignedStaff = ictUser('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $otherStaff = ictUser('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $requester = ictUser('faculty');
    $otherUser = ictUser('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);

    $jobRequest = $workflow->submit($requester, [
        'problem_description' => 'Monitor port dead.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $jobRequest = app(PriorityEvaluationService::class)->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_HIGH, 'Non-operational display');
    $jobRequest = $workflow->assignStaff($jobRequest, $coordinator, $assignedStaff);

    $report = TechnicalReport::create([
        'job_request_id' => $jobRequest->id,
        'submitted_by_id' => $assignedStaff->id,
        'diagnostic_summary' => 'HDMI port damaged.',
        'recommendation' => 'Replace system board.',
        'repair_outcome' => TechnicalReport::OUTCOME_FOR_PARTS,
    ]);

    expect($requester->can('view', $jobRequest))->toBeTrue()
        ->and($otherUser->can('view', $jobRequest))->toBeFalse()
        ->and($assignedStaff->can('view', $jobRequest))->toBeTrue()
        ->and($assignedStaff->can('workOnService', $jobRequest))->toBeTrue()
        ->and($otherStaff->can('view', $jobRequest))->toBeFalse()
        ->and($otherStaff->can('workOnService', $jobRequest))->toBeFalse()
        ->and($assignedStaff->can('evaluatePriority', $jobRequest))->toBeFalse()
        ->and($coordinator->can('evaluatePriority', $jobRequest))->toBeTrue()
        ->and($coordinator->can('assignStaff', $jobRequest))->toBeTrue()
        ->and($assignedStaff->can('approve', $report))->toBeFalse()
        ->and($director->can('approve', $report))->toBeTrue()
        ->and($director->can('delete', $jobRequest))->toBeFalse()
        ->and($director->can('forceDelete', $jobRequest))->toBeFalse()
        ->and($director->can('delete', $report))->toBeFalse()
        ->and($director->can('forceDelete', $report))->toBeFalse();
});

test('workflow writes audit logs, in-app notifications, push jobs, queued mail, and brevo alerts', function () {
    Bus::fake([SendPushNotification::class]);
    config()->set('services.webpush', [
        'public_key' => 'test-public',
        'private_key' => 'test-private',
        'subject' => 'https://example.com',
    ]);
    config()->set('services.brevo', [
        'key' => 'brevo-test-key',
        'sender_email' => 'noreply@ustp.edu.ph',
        'sender_name' => 'USTP ICT',
    ]);
    Http::fake(['https://api.brevo.com/*' => Http::response(['messageId' => 'msg-1'], 201)]);

    $coordinator = ictUser('ict_admin', ['ict_authority_level' => 'coordinator']);
    $faculty = ictUser('faculty');
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();

    $jobRequest = app(JobRequestWorkflowService::class)->submit($faculty, [
        'problem_description' => 'Create email alias for department.',
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
    ]);

    expect(AuditLog::where('module_name', 'job_requests')->where('record_id', $jobRequest->id)->count())->toBe(1)
        ->and(Notification::where('user_id', $coordinator->id)->where('notification_type', 'job_request')->count())->toBe(1);

    Bus::assertDispatched(SendPushNotification::class);
    Mail::assertQueued(JobRequestStatusMail::class, fn (JobRequestStatusMail $mail) => $mail->hasTo($coordinator->email));
    Http::assertSentCount(1);
});
