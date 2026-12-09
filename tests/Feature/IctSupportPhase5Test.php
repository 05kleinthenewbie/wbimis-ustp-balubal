<?php

use App\Models\AuditLog;
use App\Models\DefectiveEquipment;
use App\Models\Department;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestLog;
use App\Models\Notification;
use App\Models\Role;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use App\Services\IctSupport\WorkingHoursSlaService;
use Carbon\CarbonImmutable;
use Database\Seeders\DpmSettingsSeeder;
use Database\Seeders\IctServiceCatalogSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function phase5User(string $roleName, array $attributes = []): User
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
    Storage::fake('local');
});

test('ict dashboard returns accurate role-scoped statistics and restricts private data per role', function () {
    $deptIt = Department::create(['name' => 'BSIT Department', 'code' => 'BSIT']);
    $coordinator = phase5User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $tech = phase5User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true, 'expertise' => 'Hardware']);
    $facultyA = phase5User('faculty');
    $facultyB = phase5User('faculty');
    $student = phase5User('student');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $studentType = IctServiceType::where('student_eligible', true)->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $item = InventoryItem::create([
        'property_no' => 'USTP-P5-001',
        'item_name' => 'Lab PC Unit 12',
        'category' => 'Hardware',
        'condition' => 'under_repair',
        'status' => 'unavailable',
        'quantity' => 1,
    ]);

    $reqA = $workflow->submit($facultyA, [
        'department_id' => $deptIt->id,
        'problem_description' => 'BSIT Lab PC 12 motherboard failure.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'Motherboard power failure']],
    ]);
    $reqA = $priorityService->evaluate($reqA, $coordinator, JobRequest::PRIORITY_HIGH, 'Non-operational lab machine');
    $reqA = $workflow->assignStaff($reqA, $coordinator, $tech);

    DefectiveEquipment::create([
        'item_id' => $item->id,
        'job_request_id' => $reqA->id,
        'damage_description' => 'Failed power regulator',
        'repair_status' => 'repairing',
        'reported_by' => $tech->id,
        'date_reported' => now(),
    ]);

    $reqB = $workflow->submit($facultyB, [
        'problem_description' => 'Projector adapter needed.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);

    $studentReq = $workflow->submit($student, [
        'problem_description' => 'Student portal password locked.',
        'services' => [['service_type_id' => $studentType->id, 'quantity' => 1]],
    ]);

    $this->actingAs($coordinator)
        ->get(route('ict-support.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/dashboard')
            ->where('roleScope', 'admin')
            ->where('kpis.total_requests', 3)
            ->where('kpis.awaiting_evaluation', 2)
            ->where('kpis.in_progress', 1)
            ->where('kpis.equipment_under_repair', 1)
            ->where('kpis.defective_linked_equipment', 1)
            ->where('can.approveRepairs', true)
        );

    $this->actingAs($tech)
        ->get(route('ict-support.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/dashboard')
            ->where('roleScope', 'technician')
            ->where('kpis.total_requests', 1)
            ->where('kpis.in_progress', 1)
            ->where('can.approveRepairs', false)
        );

    $this->actingAs($student)
        ->get(route('ict-support.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/dashboard')
            ->where('roleScope', 'requester')
            ->where('kpis.total_requests', 1)
            ->where('charts.technicianWorkload', [])
            ->where('can.viewReports', false)
        );
});

test('repair approvals enforce director/coordinator authority, preserve history, and prevent overwriting finalized decisions', function () {
    $director = phase5User('ict_admin', ['ict_authority_level' => 'director']);
    $regularIctStaff = phase5User('ict_admin', ['ict_authority_level' => 'staff']);
    $tech = phase5User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $faculty = phase5User('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $studentType = IctServiceType::where('student_eligible', true)->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $req = $workflow->submit($faculty, [
        'problem_description' => 'System unit capacitor burst.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $req = $priorityService->evaluate($req, $director, JobRequest::PRIORITY_HIGH, 'Critical desktop repair');
    $req = $workflow->assignStaff($req, $director, $tech);
    $req = $workflow->startService($req, $tech);
    $req = $workflow->completeTask($req, $tech, 'Motherboard PSU fault isolated.');
    $req = $workflow->verifyAndFeedback($req, $faculty, true, 5, 'Temporary check fine');

    $rev1 = $workflow->submitTechnicalReport($req, $tech, [
        'diagnostic_summary' => 'PSU output below threshold.',
        'work_performed' => 'Bench voltage check.',
        'recommendation' => 'Replace 500W PSU module.',
        'repair_outcome' => TechnicalReport::OUTCOME_FOR_PARTS,
    ]);

    $this->actingAs($regularIctStaff)->get(route('ict-support.repair-approvals.index'))->assertForbidden();
    $this->actingAs($tech)->get(route('ict-support.repair-approvals.index'))->assertForbidden();
    $this->actingAs($faculty)->get(route('ict-support.repair-approvals.index'))->assertForbidden();

    $this->actingAs($regularIctStaff)
        ->post(route('ict-support.repair-approvals.review', $rev1), [
            'approval_status' => 'approved',
        ])
        ->assertForbidden();

    $this->actingAs($director)
        ->get(route('ict-support.repair-approvals.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/repair-approvals')
            ->where('stats.pending', 1)
        );

    $this->actingAs($director)
        ->post(route('ict-support.repair-approvals.review', $rev1), [
            'approval_status' => 'revision_requested',
            'approver_remarks' => 'Include exact ATX wattage pin compatibility.',
        ])
        ->assertRedirect();

    $rev1->refresh();
    expect($rev1->approval_status)->toBe(TechnicalReport::APPROVAL_REVISION_REQUESTED)
        ->and($rev1->isFinalized())->toBeFalse();

    $rev2 = $workflow->submitTechnicalReport($req->fresh(), $tech, [
        'diagnostic_summary' => 'PSU 24-pin +12V rail drops to 9.1V under load.',
        'work_performed' => 'Full multimeter rail diagnostic.',
        'recommendation' => 'Approve standard 500W 24-pin ATX PSU replacement.',
        'repair_outcome' => TechnicalReport::OUTCOME_FOR_PARTS,
    ]);

    expect($rev2->previous_report_id)->toBe($rev1->id)
        ->and($rev2->revision_no)->toBe(2);

    $this->actingAs($director)
        ->post(route('ict-support.repair-approvals.review', $rev2), [
            'approval_status' => 'approved',
            'approver_remarks' => 'Approved for parts procurement and installation.',
        ])
        ->assertRedirect();

    $rev2->refresh();
    $req->refresh();

    expect($rev2->approval_status)->toBe(TechnicalReport::APPROVAL_APPROVED)
        ->and($rev2->isFinalized())->toBeTrue()
        ->and($req->status)->toBe(JobRequest::STATUS_REPAIR_APPROVED);

    expect(AuditLog::query()->where('module_name', 'technical_reports')->where('record_id', $rev2->id)->where('action_taken', 'like', 'Reviewed technical report%')->exists())->toBeTrue()
        ->and(Notification::query()->where('user_id', $tech->id)->where('notification_type', 'technical_report')->exists())->toBeTrue()
        ->and(Notification::query()->where('user_id', $faculty->id)->where('message', 'like', "%{$rev2->report_number}%")->exists())->toBeTrue();

    expect(fn () => $workflow->reviewTechnicalReport($rev2, $director, TechnicalReport::APPROVAL_REJECTED, 'Overwrite attempt'))
        ->toThrow(ValidationException::class);
});

test('verification, issue reopening, and formal closure keep completed separate from closed', function () {
    $coordinator = phase5User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $tech = phase5User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $faculty = phase5User('faculty');
    $otherFaculty = phase5User('faculty');

    $networkType = IctServiceType::where('name', 'Network Connection')->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $req = $workflow->submit($faculty, [
        'problem_description' => 'Department AP drops Wi-Fi sessions every 10 minutes.',
        'services' => [['service_type_id' => $networkType->id, 'quantity' => 1]],
    ]);
    $req = $priorityService->evaluate($req, $coordinator, JobRequest::PRIORITY_MEDIUM, 'Office connectivity');
    $req = $workflow->assignStaff($req, $coordinator, $tech);
    $req = $workflow->startService($req, $tech);
    $req = $workflow->completeTask($req, $tech, 'Updated AP firmware channel assignment.');

    expect($req->status)->toBe(JobRequest::STATUS_COMPLETED)
        ->and($req->closed_at)->toBeNull();

    $this->actingAs($otherFaculty)
        ->post(route('ict-support.verification-feedback.verify', $req), [
            'requester_verified' => true,
            'rating' => 5,
        ])
        ->assertForbidden();

    $this->actingAs($tech)
        ->post(route('ict-support.requests.close', $req), ['remarks' => 'Self close attempt'])
        ->assertForbidden();

    // Requester reports unresolved issue -> returns request to technician as Reopened
    $this->actingAs($faculty)
        ->post(route('ict-support.verification-feedback.verify', $req), [
            'requester_verified' => false,
            'verification_remarks' => 'Wi-Fi still drops after 15 minutes.',
        ])
        ->assertRedirect();

    $req->refresh();
    expect($req->status)->toBe(JobRequest::STATUS_REOPENED)
        ->and(JobRequestLog::query()->where('job_request_id', $req->id)->where('log_type', JobRequestLog::TYPE_REOPEN)->exists())->toBeTrue();

    // Technician fixes and completes again, then requester verifies + rates
    $req = $workflow->completeTask($req, $tech, 'Replaced faulty PoE injector.');

    $this->actingAs($faculty)
        ->post(route('ict-support.verification-feedback.verify', $req), [
            'requester_verified' => true,
            'rating' => 5,
            'feedback_comment' => 'Stable connection confirmed for 24 hours.',
        ])
        ->assertRedirect();

    $req->refresh();
    expect($req->status)->toBe(JobRequest::STATUS_VERIFIED)
        ->and($req->rating)->toBe(5)
        ->and($req->closed_at)->toBeNull();

    // Coordinator formally closes verified request
    $this->actingAs($coordinator)
        ->post(route('ict-support.requests.close', $req), [
            'remarks' => 'Verified and archived per DPM-USTP-ICT-001.',
        ])
        ->assertRedirect();

    $req->refresh();
    expect($req->status)->toBe(JobRequest::STATUS_CLOSED)
        ->and($req->closed_by_id)->toBe($coordinator->id)
        ->and($req->closed_at)->not->toBeNull();

    $this->actingAs($faculty)
        ->get(route('ict-support.closed.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/closed')
            ->has('requests.data', 1)
            ->where('requests.data.0.form_number', $req->form_number)
        );
});

test('reports enforce authorization, apply filters cleanly, strip personal pii in exports, and log exports', function () {
    $coordinator = phase5User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $tech = phase5User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $faculty = phase5User('faculty', ['email' => 'secret.faculty.pii@ustp.edu.ph']);
    $student = phase5User('student');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $studentType = IctServiceType::where('student_eligible', true)->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $req = $workflow->submit($faculty, [
        'problem_description' => 'Printer toner & roller jam.',
        'contact_number' => '09998887777',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $req = $priorityService->evaluate($req, $coordinator, JobRequest::PRIORITY_HIGH, 'Office print stoppage');
    $req = $workflow->assignStaff($req, $coordinator, $tech);

    $this->actingAs($faculty)->get(route('ict-support.reports.index'))->assertForbidden();
    $this->actingAs($student)->get(route('ict-support.reports.export'))->assertForbidden();
    $this->actingAs($student)->get(route('ict-support.reports.print'))->assertForbidden();

    $this->actingAs($coordinator)
        ->get(route('ict-support.reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/reports/index')
            ->where('summary.total_requests', 1)
            ->where('isAdmin', true)
        );

    $this->actingAs($tech)
        ->get(route('ict-support.reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/reports/index')
            ->where('summary.total_requests', 1)
            ->where('isAdmin', false)
        );

    $csvResponse = $this->actingAs($coordinator)
        ->get(route('ict-support.reports.export', ['format' => 'csv']));

    $csvResponse->assertOk();
    $csvContent = $csvResponse->streamedContent();
    expect($csvContent)->toContain('USTP Balubal ICT Portal - ICT Technical Support Report')
        ->and($csvContent)->not->toContain('secret.faculty.pii@ustp.edu.ph')
        ->and($csvContent)->not->toContain('09998887777');

    $excelResponse = $this->actingAs($coordinator)
        ->get(route('ict-support.reports.export', ['format' => 'excel']));

    $excelResponse->assertOk();
    $excelContent = $excelResponse->streamedContent();
    expect($excelContent)->toContain('<?xml version="1.0" encoding="UTF-8"?>')
        ->and($excelContent)->toContain('Workbook')
        ->and($excelContent)->not->toContain('09998887777');

    $this->actingAs($coordinator)
        ->get(route('ict-support.reports.print'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/reports/print')
            ->where('summary.total_requests', 1)
        );

    expect(AuditLog::query()->where('module_name', 'ict_support_reports')->count())->toBe(3);
});

test('working hours sla service computes accurate response snapshots across thresholds', function () {
    $slaService = app(WorkingHoursSlaService::class);
    $coordinator = phase5User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $faculty = phase5User('faculty');

    $mondayMorning = CarbonImmutable::parse('2026-12-07 08:00:00');
    $jr = JobRequest::create([
        'form_number' => 'ICT-JR-2026-0999',
        'requester_id' => $faculty->id,
        'requester_name_snapshot' => $faculty->name,
        'problem_description' => 'SLA snapshot verification test',
        'status' => JobRequest::STATUS_INCOMING,
        'requested_at' => $mondayMorning,
        'response_due_at' => $slaService->calculateResponseDueAt($mondayMorning),
    ]);

    // Default SLA is 24 working hours across Mon-Fri 08:00-17:00 (9h/day -> 24h due Wed 14:00)
    $after20WorkingHours = CarbonImmutable::parse('2026-12-09 10:00:00'); // Mon 9h + Tue 9h + Wed 2h = 20h
    $approaching = $slaService->responseSlaSnapshot($jr, $after20WorkingHours);
    expect($approaching['status'])->toBe('approaching')
        ->and($approaching['is_approaching'])->toBeTrue()
        ->and($approaching['is_overdue'])->toBeFalse();

    $after30WorkingHours = CarbonImmutable::parse('2026-12-10 11:00:00'); // Mon 9 + Tue 9 + Wed 9 + Thu 3 = 30h
    $overdue = $slaService->responseSlaSnapshot($jr, $after30WorkingHours);
    expect($overdue['status'])->toBe('overdue')
        ->and($overdue['is_overdue'])->toBeTrue()
        ->and($overdue['remaining_working_hours'])->toBe(0.0);

    $jr->update([
        'responded_at' => CarbonImmutable::parse('2026-12-07 11:00:00'),
        'evaluated_at' => CarbonImmutable::parse('2026-12-07 11:00:00'),
        'evaluated_by_id' => $coordinator->id,
    ]);
    $responded = $slaService->responseSlaSnapshot($jr->fresh(), $after30WorkingHours);
    expect($responded['status'])->toBe('responded')
        ->and($responded['is_overdue'])->toBeFalse();
});
