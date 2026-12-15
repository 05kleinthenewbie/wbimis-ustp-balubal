<?php

use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\IctServiceCategory;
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
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function multiCampusUser(string $roleName, array $attributes = []): User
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

test('strict per-campus isolation blocks cross-campus viewing evaluation dispatch inventory and notifications', function () {
    $campusA = Campus::query()->where('is_default', true)->firstOrFail();
    $campusB = Campus::query()->whereKeyNot($campusA->id)->where('is_active', true)->firstOrFail();

    $adminA = multiCampusUser('ict_admin', [
        'campus_id' => $campusA->id,
        'ict_authority_level' => 'coordinator',
    ]);
    $adminB = multiCampusUser('ict_admin', [
        'campus_id' => $campusB->id,
        'ict_authority_level' => 'coordinator',
    ]);

    $techA = multiCampusUser('faculty', [
        'campus_id' => $campusA->id,
        'employment_type' => 'non_teaching',
        'is_designated_technician' => true,
        'expertise' => 'Hardware Support',
    ]);
    $techB = multiCampusUser('faculty', [
        'campus_id' => $campusB->id,
        'employment_type' => 'non_teaching',
        'is_designated_technician' => true,
        'expertise' => 'Network Support',
    ]);

    $requesterA = multiCampusUser('faculty', ['campus_id' => $campusA->id]);
    $requesterB = multiCampusUser('faculty', ['campus_id' => $campusB->id]);

    $itemA = InventoryItem::factory()->create([
        'campus_id' => $campusA->id,
        'campus' => $campusA->name,
        'condition' => 'working',
        'status' => 'active',
    ]);
    $itemB = InventoryItem::factory()->create([
        'campus_id' => $campusB->id,
        'campus' => $campusB->name,
        'condition' => 'working',
        'status' => 'active',
    ]);

    $hardwareType = IctServiceType::query()->where('name', 'Computer/Laptop')->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    // Requester on Campus A cannot submit to Campus B or link Campus B inventory.
    expect(fn () => $workflow->submit($requesterA, [
        'campus_id' => $campusB->id,
        'problem_description' => 'Cross campus submission should be blocked.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]))->toThrow(ValidationException::class);

    expect(fn () => $workflow->submit($requesterA, [
        'campus_id' => $campusA->id,
        'problem_description' => 'Cross campus item linking should be blocked.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $itemB->id]],
    ]))->toThrow(ValidationException::class);

    // Valid submissions on respective campuses.
    $reqA = $workflow->submit($requesterA, [
        'problem_description' => 'Campus A terminal is not turning on.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $itemA->id]],
    ]);

    Notification::query()->delete();

    $reqB = $workflow->submit($requesterB, [
        'problem_description' => 'Campus B lab router is unreachable.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $itemB->id]],
    ]);

    // Notification for Campus B submission reaches Campus B admin only, not Campus A admin.
    expect(Notification::query()->where('user_id', $adminB->id)->count())->toBe(1)
        ->and(Notification::query()->where('user_id', $adminA->id)->count())->toBe(0);

    // Campus A coordinator cannot view or act on Campus B request.
    $this->actingAs($adminA)->get(route('ict-support.requests.show', $reqB))->assertForbidden();
    $this->actingAs($adminA)->post(route('ict-support.incoming.acknowledge', $reqB))->assertForbidden();
    $this->actingAs($adminA)->post(route('ict-support.priority-evaluation.evaluate', $reqB), [
        'priority' => JobRequest::PRIORITY_HIGH,
        'remarks' => 'Attempted cross-campus evaluation',
    ])->assertForbidden();
    $this->actingAs($adminA)->post(route('ict-support.staff-assignment.assign', $reqB), [
        'assigned_staff_id' => $techB->id,
    ])->assertForbidden();
    $this->actingAs($adminA)->post(route('ict-support.requests.close', $reqB))->assertForbidden();

    // Campus A views & badges only include Campus A request and Campus A technicians.
    $this->actingAs($adminA)
        ->get(route('ict-support.incoming.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('ictSupportBadges.incoming', 1)
            ->has('requests.data', 1)
            ->where('requests.data.0.id', $reqA->id)
        );

    $this->actingAs($adminA)
        ->get(route('ict-support.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('campusName', $campusA->name)
            ->where('kpis.total_requests', 1)
            ->has('charts.technicianWorkload', 2)
            ->where('charts.technicianWorkload', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all()
                === collect([$adminA->id, $techA->id])->sort()->values()->all())
        );

    $this->actingAs($adminA)
        ->get(route('ict-support.staff-assignment.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('technicalStaff', 2)
            ->where('technicalStaff', fn ($rows) => collect($rows)->pluck('id')->sort()->values()->all()
                === collect([$adminA->id, $techA->id])->sort()->values()->all())
        );

    // Campus B coordinator evaluates reqB, cannot dispatch Campus A tech, succeeds with Campus B tech.
    $reqB = $priorityService->evaluate($reqB, $adminB, JobRequest::PRIORITY_HIGH, 'Campus B lab outage.');

    expect(fn () => $workflow->assignStaff($reqB, $adminB, $techA))
        ->toThrow(ValidationException::class);

    $reqB = $workflow->assignStaff($reqB, $adminB, $techB);

    // Campus A technician cannot access Campus B request workspace.
    $this->actingAs($techA)->get(route('ict-support.technical-services.show', $reqB))->assertForbidden();

    // Campus B technician starts and completes service, cannot attach Campus A inventory to Technical Report.
    $reqB = $workflow->startService($reqB, $techB);
    $reqB = $workflow->completeTask($reqB, $techB, 'Replaced damaged patch panel.');

    expect(fn () => $workflow->submitTechnicalReport($reqB, $techB, [
        'inventory_item_id' => $itemA->id,
        'diagnostic_summary' => 'Attempt cross-campus item.',
        'recommendation' => 'Keep item isolated.',
        'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
    ]))->toThrow(ValidationException::class);

    $reportB = $workflow->submitTechnicalReport($reqB, $techB, [
        'inventory_item_id' => $itemB->id,
        'diagnostic_summary' => 'Campus B router port repair complete.',
        'recommendation' => 'Task completed on Campus B.',
        'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
    ]);

    // Campus A coordinator cannot access or approve Campus B technical report.
    $this->actingAs($adminA)
        ->post(route('ict-support.repair-approvals.review', $reportB), [
            'decision' => 'approved',
            'remarks' => 'Should be forbidden',
        ])
        ->assertForbidden();
});

test('working hours sla honors global holidays and per-campus sla overrides independently', function () {
    $campusA = Campus::query()->where('is_default', true)->firstOrFail();
    $campusB = Campus::query()->whereKeyNot($campusA->id)->where('is_active', true)->firstOrFail();

    // Global config: Mon-Fri, 08:00-17:00, 16h response, holiday on 2026-12-09 (Wednesday).
    SystemSetting::setValue('sla.response_hours', 16);
    SystemSetting::setValue('sla.work_start_hour', 8);
    SystemSetting::setValue('sla.work_end_hour', 17);
    SystemSetting::setValue('sla.working_days', [1, 2, 3, 4, 5]);
    SystemSetting::setValue('sla.holidays', ['2026-12-09']);

    // Campus B override: 09:00-17:00, 8h response, no Wednesday holiday (only Dec 10 off).
    SystemSetting::setValue("campus.{$campusB->id}.sla.response_hours", 8);
    SystemSetting::setValue("campus.{$campusB->id}.sla.work_start_hour", 9);
    SystemSetting::setValue("campus.{$campusB->id}.sla.work_end_hour", 17);
    SystemSetting::setValue("campus.{$campusB->id}.sla.working_days", [1, 2, 3, 4, 5]);
    SystemSetting::setValue("campus.{$campusB->id}.sla.holidays", ['2026-12-10']);

    $sla = app(WorkingHoursSlaService::class);
    $submittedAt = CarbonImmutable::parse('2026-12-08 08:00:00'); // Tuesday morning

    // Campus A (9h/day, 16h required): Tue 08-17 = 9h; Wed Dec 9 skipped (holiday); Thu 08-15 = 7h -> Thu 15:00.
    $dueA = $sla->calculateResponseDueAt($submittedAt, $campusA->id);
    expect($dueA->format('Y-m-d H:i'))->toBe('2026-12-10 15:00');

    // Campus B (9-17, 8h required): Tue 09:00 -> Tue 17:00 = 8h -> Tue 17:00.
    $dueB = $sla->calculateResponseDueAt($submittedAt, $campusB->id);
    expect($dueB->format('Y-m-d H:i'))->toBe('2026-12-08 17:00');
});

test('admin can update dpm metadata working hours sla priority keywords and per-campus overrides via settings', function () {
    $campusA = Campus::query()->where('is_default', true)->firstOrFail();
    $admin = multiCampusUser('ict_admin', [
        'campus_id' => $campusA->id,
        'ict_authority_level' => 'director',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.settings.ict-support.update'), [
            'doc_code' => 'DPM-USTP-ICT-002',
            'revision_no' => '01',
            'effective_date' => '2027-01-01',
            'form_number_prefix' => 'JRO',
            'response_hours' => 16,
            'work_start_hour' => 8,
            'work_end_hour' => 17,
            'working_days' => [1, 2, 3, 4, 5],
            'holidays' => ['2027-01-01', '2027-04-09'],
            'resolution_hours_urgent' => 12,
            'resolution_hours_high' => 24,
            'resolution_hours_medium' => 48,
            'resolution_hours_low' => 72,
            'replacement_threshold_days' => 3,
            'high_virus_keywords' => 'ransomware, zero-day-alert',
            'high_non_operational_keywords' => 'black screen, no power',
            'medium_intermittent_keywords' => 'slow wifi',
            'low_routine_keywords' => 'printer toner',
            'campus_override_enabled' => true,
            'campus_response_hours' => 12,
            'campus_work_start_hour' => 7,
            'campus_work_end_hour' => 16,
            'campus_working_days' => [1, 2, 3, 4, 5, 6],
            'campus_holidays' => ['2027-08-28'],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $dpm = SystemSetting::dpmFormMetadata();
    expect($dpm['doc_code'])->toBe('DPM-USTP-ICT-002')
        ->and($dpm['revision_no'])->toBe('01')
        ->and($dpm['form_number_prefix'])->toBe('JRO');

    $campusSla = SystemSetting::slaReference($campusA->id);
    expect($campusSla['response_hours'])->toBe(12)
        ->and($campusSla['work_start_hour'])->toBe(7)
        ->and($campusSla['work_end_hour'])->toBe(16)
        ->and($campusSla['working_days'])->toBe([1, 2, 3, 4, 5, 6])
        ->and($campusSla['holidays'])->toContain('2027-01-01', '2027-04-09', '2027-08-28');

    // Newly submitted requests get the updated prefix and priority keywords apply dynamically.
    $requester = multiCampusUser('faculty', ['campus_id' => $campusA->id]);
    $service = IctServiceType::query()->where('is_active', true)->firstOrFail();

    $jobRequest = app(JobRequestWorkflowService::class)->submit($requester, [
        'problem_description' => 'Observed zero-day-alert behavior on laboratory terminal.',
        'services' => [['service_type_id' => $service->id, 'quantity' => 1]],
    ]);

    expect($jobRequest->form_number)->toMatch('/^JRO-\d{4}-\d{5}$/');

    $classification = app(PriorityEvaluationService::class)->analyze($jobRequest->problem_description);
    expect($classification['priority'])->toBe(JobRequest::PRIORITY_HIGH)
        ->and($classification['basis'])->toContain('DPM Note 2.1.c');
});

test('admin can manage ict service categories and service types dynamically without deleting historical items', function () {
    $campusA = Campus::query()->where('is_default', true)->firstOrFail();
    $admin = multiCampusUser('ict_admin', ['campus_id' => $campusA->id]);
    $student = multiCampusUser('student', ['campus_id' => $campusA->id]);

    // Create category + service type.
    $this->actingAs($admin)
        ->post(route('admin.settings.service-categories.store'), [
            'name' => 'Campus Cloud Services',
            'sort_order' => 10,
            'is_active' => true,
        ])
        ->assertSessionHasNoErrors();

    $category = IctServiceCategory::query()->where('name', 'Campus Cloud Services')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.settings.service-types.store'), [
            'category_id' => $category->id,
            'name' => 'Cloud VPN Access',
            'description' => 'Campus VPN account provisioning',
            'student_eligible' => true,
            'requires_repair_report' => false,
            'is_active' => true,
            'sort_order' => 1,
        ])
        ->assertSessionHasNoErrors();

    $serviceType = IctServiceType::query()->where('name', 'Cloud VPN Access')->firstOrFail();

    // Student sees newly added student-eligible service type on Create page.
    $this->actingAs($student)
        ->get(route('ict-support.requests.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canSelectCampus', false)
            ->where('categories', function ($categories) use ($serviceType) {
                return collect($categories)->pluck('service_types')->flatten(1)->pluck('id')->contains($serviceType->id);
            })
        );

    // Once used in a job request, deleting the service type or category is blocked.
    app(JobRequestWorkflowService::class)->submit($student, [
        'problem_description' => 'Need Cloud VPN Access for thesis work.',
        'services' => [['service_type_id' => $serviceType->id, 'quantity' => 1]],
    ]);

    $this->actingAs($admin)
        ->delete(route('admin.settings.service-types.destroy', $serviceType))
        ->assertSessionHasErrors('service_catalog');

    $this->actingAs($admin)
        ->delete(route('admin.settings.service-categories.destroy', $category))
        ->assertSessionHasErrors('service_catalog');

    // Admin can deactivate it instead while preserving historical requests.
    $this->actingAs($admin)
        ->put(route('admin.settings.service-types.update', $serviceType), [
            'category_id' => $category->id,
            'name' => 'Cloud VPN Access',
            'student_eligible' => true,
            'requires_repair_report' => false,
            'is_active' => false,
            'sort_order' => 1,
        ])
        ->assertSessionHasNoErrors();

    expect($serviceType->fresh()->is_active)->toBeFalse();
    expect(AuditLog::query()->where('module_name', 'ict_service_types')->exists())->toBeTrue();
});

test('admin can provision campus staff and designate non-teaching technicians in user management', function () {
    $campusA = Campus::query()->where('is_default', true)->firstOrFail();
    $campusB = Campus::query()->whereKeyNot($campusA->id)->where('is_active', true)->firstOrFail();
    $admin = multiCampusUser('ict_admin', ['campus_id' => $campusA->id]);

    // Provision Campus B ICT Coordinator.
    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Elena Reyes',
            'email' => 'elena.reyes.campusb@ustp.edu.ph',
            'password' => 'StrongPass!123',
            'account_type' => 'ict_admin',
            'campus_id' => $campusB->id,
            'ict_authority_level' => 'coordinator',
        ])
        ->assertSessionHasNoErrors();

    $campusBAdmin = User::query()->where('email', 'elena.reyes.campusb@ustp.edu.ph')->firstOrFail();
    expect((int) $campusBAdmin->campus_id)->toBe($campusB->id)
        ->and($campusBAdmin->ict_authority_level)->toBe('coordinator')
        ->and($campusBAdmin->approval_status)->toBe('approved');

    // Provision Campus B non-teaching designated technician.
    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Marco Santos',
            'email' => 'marco.santos.campusb@ustp.edu.ph',
            'password' => 'StrongPass!123',
            'account_type' => 'non_teaching',
            'campus_id' => $campusB->id,
            'is_designated_technician' => true,
            'expertise' => 'Fiber & Wireless Networking',
        ])
        ->assertSessionHasNoErrors();

    $campusBTech = User::query()->where('email', 'marco.santos.campusb@ustp.edu.ph')->firstOrFail();
    expect($campusBTech->employment_type)->toBe('non_teaching')
        ->and($campusBTech->is_designated_technician)->toBeTrue()
        ->and((int) $campusBTech->campus_id)->toBe($campusB->id);

    // Update non-teaching expertise and campus via UserController::update.
    $this->actingAs($admin)
        ->put(route('users.update', $campusBTech), [
            'campus_id' => $campusB->id,
            'is_designated_technician' => true,
            'expertise' => 'Campus B Fiber & Security',
        ])
        ->assertSessionHasNoErrors();

    expect($campusBTech->fresh()->expertise)->toBe('Campus B Fiber & Security');

    // Teaching faculty cannot be designated as ICT technician.
    $teachingUser = multiCampusUser('faculty', [
        'campus_id' => $campusB->id,
        'employment_type' => 'teaching',
    ]);

    $this->actingAs($admin)
        ->put(route('users.update', $teachingUser), [
            'campus_id' => $campusB->id,
            'is_designated_technician' => true,
        ])
        ->assertSessionHasErrors('is_designated_technician');

    // Assignable technical staff query scopes strictly to each campus.
    expect(User::assignableTechnicalStaff($campusB->id)->pluck('id'))->toContain($campusBTech->id);
    expect(User::assignableTechnicalStaff($campusA->id)->pluck('id'))->not->toContain($campusBTech->id);
});
