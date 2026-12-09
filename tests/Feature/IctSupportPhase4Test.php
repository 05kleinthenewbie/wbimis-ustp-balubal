<?php

use App\Models\AuditLog;
use App\Models\DefectiveEquipment;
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
use Database\Seeders\DpmSettingsSeeder;
use Database\Seeders\IctServiceCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function phase4User(string $roleName, array $attributes = []): User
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

test('technical services enforces strict assigned technician authorization and filtering', function () {
    $coordinator = phase4User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $techA = phase4User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true, 'expertise' => 'Hardware']);
    $techB = phase4User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true, 'expertise' => 'Networking']);
    $faculty = phase4User('faculty');
    $student = phase4User('student');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);
    $priorityService = app(PriorityEvaluationService::class);

    $reqA = $workflow->submit($faculty, [
        'problem_description' => 'Workstation in Room 201 failed POST.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $reqA = $priorityService->evaluate($reqA, $coordinator, JobRequest::PRIORITY_HIGH, 'Non-operational unit');
    $reqA = $workflow->assignStaff($reqA, $coordinator, $techA);

    $reqB = $workflow->submit($faculty, [
        'problem_description' => 'Printer spooler issue in Faculty Room.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $reqB = $priorityService->evaluate($reqB, $coordinator, JobRequest::PRIORITY_MEDIUM, 'Routine office printer');
    $reqB = $workflow->assignStaff($reqB, $coordinator, $techB);

    foreach ([$faculty, $student] as $unauthorized) {
        $this->actingAs($unauthorized)->get(route('ict-support.technical-services.index'))->assertForbidden();
        $this->actingAs($unauthorized)->get(route('ict-support.technical-services.show', $reqA))->assertForbidden();
        $this->actingAs($unauthorized)->get(route('ict-support.technical-reports.index'))->assertForbidden();
    }

    // Tech A sees only Req A and cannot access Req B workspace or actions.
    $this->actingAs($techA)
        ->get(route('ict-support.technical-services.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/technical-services/index')
            ->has('requests.data', 1)
            ->where('requests.data.0.id', $reqA->id)
        );

    $this->actingAs($techA)
        ->get(route('ict-support.technical-services.show', $reqA))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/technical-services/show')
            ->where('can.startService', true)
            ->where('can.close', false)
        );

    $this->actingAs($techA)
        ->get(route('ict-support.technical-services.show', $reqB))
        ->assertForbidden();

    $this->actingAs($techA)
        ->post(route('ict-support.technical-services.accept', $reqB))
        ->assertForbidden();
});

test('coordinator can dispatch and technician can accept and append multiple preserved service entries with attachments', function () {
    $coordinator = phase4User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $staffAdmin = phase4User('ict_admin', ['ict_authority_level' => 'staff']);
    $tech = phase4User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $requester = phase4User('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $item = InventoryItem::factory()->create(['condition' => 'working', 'status' => 'active']);

    $workflow = app(JobRequestWorkflowService::class);
    $jobRequest = $workflow->submit($requester, [
        'problem_description' => 'Laptop overheating and shutting down unexpectedly.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'Thermal shutdown']],
    ]);
    $jobRequest = app(PriorityEvaluationService::class)->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_HIGH, 'Non-operational laptop');

    // Non-coordinator admin cannot access staff assignment dispatch.
    $this->actingAs($staffAdmin)->get(route('ict-support.staff-assignment.index'))->assertForbidden();

    // Coordinator dispatches request.
    $this->actingAs($coordinator)
        ->post(route('ict-support.staff-assignment.assign', $jobRequest), [
            'assigned_staff_id' => $tech->id,
            'remarks' => 'Check cooling fan and thermal paste.',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_ASSIGNED);

    // Technician accepts request.
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.accept', $jobRequest))
        ->assertRedirect(route('ict-support.technical-services.show', $jobRequest));

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_IN_PROGRESS);

    // Invalid remote support log without consent is rejected (403).
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.logs.store', $jobRequest), [
            'staff_findings' => 'Tried remote session without permission.',
            'remote_tool_used' => 'AnyDesk',
        ])
        ->assertForbidden();

    // Technician logs first entry with attachment.
    $photo1 = UploadedFile::fake()->create('fan-dust.jpg', 120, 'image/jpeg');
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.logs.store', $jobRequest), [
            'service_performed_at' => '2026-12-09 09:30:00',
            'inventory_item_id' => $item->id,
            'diagnosis' => 'Dried thermal compound and clogged exhaust fan.',
            'staff_findings' => 'CPU hits 95C under light load.',
            'troubleshooting_steps' => 'Monitored BIOS temperatures and inspected heatsink.',
            'actions_taken' => 'Cleaned exhaust fins.',
            'parts_used' => 'Compressed air duster',
            'condition_before' => 'defective',
            'condition_after' => 'under_repair',
            'service_outcome' => JobRequestLog::OUTCOME_ONGOING,
            'recommendation' => 'Apply fresh thermal paste and run stress test.',
            'attachments' => [$photo1],
        ])
        ->assertRedirect(route('ict-support.technical-services.show', $jobRequest));

    // Technician appends second entry; first entry must remain preserved chronologically.
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.logs.store', $jobRequest), [
            'service_performed_at' => '2026-12-09 11:00:00',
            'inventory_item_id' => $item->id,
            'diagnosis' => 'Cooling restored.',
            'staff_findings' => 'Re-applied thermal compound; peak temp dropped to 64C.',
            'actions_taken' => 'Applied thermal paste and verified fan curve.',
            'parts_used' => 'Arctic MX-4 thermal paste (1 application)',
            'condition_before' => 'under_repair',
            'condition_after' => 'working',
            'service_outcome' => JobRequestLog::OUTCOME_RESOLVED,
            'recommendation' => 'Unit ready for user testing.',
        ])
        ->assertRedirect(route('ict-support.technical-services.show', $jobRequest));

    $findingLogs = $jobRequest->logs()->where('log_type', JobRequestLog::TYPE_FINDING)->reorder('id')->get();
    expect($findingLogs)->toHaveCount(3) // accept + entry 1 + entry 2
        ->and($findingLogs[1]->diagnosis)->toBe('Dried thermal compound and clogged exhaust fan.')
        ->and($findingLogs[2]->parts_used)->toBe('Arctic MX-4 thermal paste (1 application)')
        ->and($findingLogs[1]->attachments()->count())->toBe(1);

    $attachment = $findingLogs[1]->attachments()->firstOrFail();
    Storage::disk('local')->assertExists($attachment->file_path);

    // Assigned tech can download attachment; unrelated user cannot.
    $this->actingAs($tech)->get(route('ict-support.requests.attachments.download', [$jobRequest, $attachment]))->assertOk();
    $this->actingAs(phase4User('faculty'))->get(route('ict-support.requests.attachments.download', [$jobRequest, $attachment]))->assertForbidden();
});

test('equipment integration enforces valid condition transitions, transaction consistency, and prevents duplicates', function () {
    $coordinator = phase4User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $tech = phase4User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $requester = phase4User('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $item = InventoryItem::factory()->create(['condition' => 'working', 'status' => 'active']);
    $disposedItem = InventoryItem::factory()->create(['condition' => 'defective', 'status' => 'disposed']);

    $workflow = app(JobRequestWorkflowService::class);
    $jobRequest = $workflow->submit($requester, [
        'problem_description' => 'Desktop failing to boot.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $jobRequest = app(PriorityEvaluationService::class)->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_HIGH, 'Dead workstation');
    $jobRequest = $workflow->assignStaff($jobRequest, $coordinator, $staff = $tech);
    $jobRequest = $workflow->startService($jobRequest, $staff);

    // Link active equipment; reject linking disposed item or linking duplicate.
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.equipment.link', $jobRequest), [
            'inventory_item_id' => $item->id,
            'reported_issue' => 'Power supply fault',
        ])
        ->assertRedirect();

    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.equipment.link', $jobRequest), [
            'inventory_item_id' => $item->id,
        ])
        ->assertSessionHasErrors('inventory_item_id');

    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.equipment.link', $jobRequest), [
            'inventory_item_id' => $disposedItem->id,
        ])
        ->assertSessionHasErrors('inventory_item_id');

    // No-op transition working -> working is blocked.
    $this->actingAs($tech)
        ->patch(route('ict-support.technical-services.equipment.condition', [$jobRequest, $item]), [
            'condition' => 'working',
            'reason' => 'Should fail no-op check',
        ])
        ->assertSessionHasErrors('condition');

    // Valid: working -> defective creates linked DefectiveEquipment record & AuditLog.
    $this->actingAs($tech)
        ->patch(route('ict-support.technical-services.equipment.condition', [$jobRequest, $item]), [
            'condition' => 'defective',
            'reason' => 'Confirmed PSU short circuit.',
        ])
        ->assertRedirect();

    expect($item->fresh()->condition)->toBe('defective')
        ->and(DefectiveEquipment::where('item_id', $item->id)->where('job_request_id', $jobRequest->id)->value('repair_status'))->toBe('pending');

    // Invalid bypass: defective -> working directly is blocked.
    $this->actingAs($tech)
        ->patch(route('ict-support.technical-services.equipment.condition', [$jobRequest, $item]), [
            'condition' => 'working',
            'reason' => 'Skipping repair step',
        ])
        ->assertSessionHasErrors('condition');

    // Valid: defective -> under_repair updates existing DefectiveEquipment to in_progress (no duplicate row).
    $this->actingAs($tech)
        ->patch(route('ict-support.technical-services.equipment.condition', [$jobRequest, $item]), [
            'condition' => 'under_repair',
            'reason' => 'Replacing power supply module in ICT workshop.',
        ])
        ->assertRedirect();

    expect($item->fresh()->condition)->toBe('under_repair')
        ->and(DefectiveEquipment::where('item_id', $item->id)->where('job_request_id', $jobRequest->id)->count())->toBe(1)
        ->and(DefectiveEquipment::where('item_id', $item->id)->where('job_request_id', $jobRequest->id)->value('repair_status'))->toBe('in_progress');

    // Valid: under_repair -> working completes defect repair record & logs condition change.
    $this->actingAs($tech)
        ->patch(route('ict-support.technical-services.equipment.condition', [$jobRequest, $item]), [
            'condition' => 'working',
            'reason' => 'PSU replaced and 4-hour burn-in passed.',
        ])
        ->assertRedirect();

    expect($item->fresh()->condition)->toBe('working')
        ->and(DefectiveEquipment::where('item_id', $item->id)->where('job_request_id', $jobRequest->id)->value('repair_status'))->toBe('completed')
        ->and(AuditLog::where('module_name', 'inventory_items')->where('record_id', $item->id)->count())->toBe(3);
});

test('completion hands off to requester verification and repair technical reports preserve immutable revisions', function () {
    $coordinator = phase4User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $director = phase4User('ict_admin', ['ict_authority_level' => 'director']);
    $tech = phase4User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $requester = phase4User('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();
    $item = InventoryItem::factory()->create(['condition' => 'under_repair', 'status' => 'active']);

    $workflow = app(JobRequestWorkflowService::class);
    $repairReq = $workflow->submit($requester, [
        'problem_description' => 'Lab monitor power board failure.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'No display']],
    ]);
    $repairReq = app(PriorityEvaluationService::class)->evaluate($repairReq, $coordinator, JobRequest::PRIORITY_HIGH, 'Repair request');
    $repairReq = $workflow->assignStaff($repairReq, $coordinator, $tech);
    $repairReq = $workflow->startService($repairReq, $tech);

    $nonRepairReq = $workflow->submit($requester, [
        'problem_description' => 'Email alias request.',
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
    ]);
    $nonRepairReq = app(PriorityEvaluationService::class)->evaluate($nonRepairReq, $coordinator, JobRequest::PRIORITY_LOW, 'Account request');
    $nonRepairReq = $workflow->assignStaff($nonRepairReq, $coordinator, $tech);

    // Technician marks work completed (stays distinct from closed) & notifies requester.
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.complete', $repairReq), [
            'staff_findings' => 'Replaced failed capacitor on monitor power board.',
            'recommendation' => 'Submit Technical Report after verification.',
        ])
        ->assertRedirect(route('ict-support.technical-services.show', $repairReq));

    expect($repairReq->fresh()->status)->toBe(JobRequest::STATUS_COMPLETED)
        ->and($tech->can('close', $repairReq))->toBeFalse()
        ->and(Notification::where('user_id', $requester->id)->count())->toBeGreaterThanOrEqual(2);

    // Non-repair request forbids technical report creation.
    $workflow->completeTask($nonRepairReq, $tech, 'Created alias.');
    $this->actingAs($tech)
        ->post(route('ict-support.technical-reports.store', $nonRepairReq), [
            'diagnostic_summary' => 'Not applicable',
            'recommendation' => 'Not applicable',
            'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
        ])
        ->assertForbidden();

    // Invalid attachment rejected on technical report submission.
    $badFile = UploadedFile::fake()->create('malware.exe', 50, 'application/x-msdownload');
    $this->actingAs($tech)
        ->post(route('ict-support.technical-reports.store', $repairReq), [
            'inventory_item_id' => $item->id,
            'diagnostic_summary' => 'Capacitor blown.',
            'recommendation' => 'Recommend repair sign-off.',
            'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
            'attachments' => [$badFile],
        ])
        ->assertSessionHasErrors('attachments.0');

    // Valid repair Technical Report submission + attachment + Director notification.
    $proof = UploadedFile::fake()->create('repair-report.pdf', 180, 'application/pdf');
    $this->actingAs($tech)
        ->post(route('ict-support.technical-reports.store', $repairReq), [
            'inventory_item_id' => $item->id,
            'service_dates' => 'Dec 9, 2026',
            'diagnostic_summary' => 'Main power board capacitor shorted.',
            'work_performed' => 'Desoldered damaged capacitor and installed 470uF 25V replacement.',
            'parts_used' => '470uF 25V electrolytic capacitor',
            'equipment_condition' => 'working',
            'recommendation' => 'Approve repair completion and restore inventory condition.',
            'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
            'attachments' => [$proof],
        ])
        ->assertRedirect();

    $rev1 = TechnicalReport::latest('id')->firstOrFail();
    expect($rev1->submitted_by_id)->toBe($tech->id)
        ->and($rev1->revision_no)->toBe(1)
        ->and($rev1->parts_used)->toBe('470uF 25V electrolytic capacitor')
        ->and($rev1->attachments()->count())->toBe(1)
        ->and($tech->can('update', $rev1))->toBeFalse();

    // Duplicate pending report submission on the same job request is prevented.
    $this->actingAs($tech)
        ->post(route('ict-support.technical-reports.store', $repairReq), [
            'inventory_item_id' => $item->id,
            'diagnostic_summary' => 'Duplicate attempt',
            'recommendation' => 'Duplicate attempt',
            'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
        ])
        ->assertSessionHasErrors('technical_report');

    // Director requests revision; technician submits Revision 2 without mutating Revision 1.
    $workflow->reviewTechnicalReport($rev1, $director, TechnicalReport::APPROVAL_REVISION_REQUESTED, 'Include burn-in duration.');

    $this->actingAs($tech)
        ->post(route('ict-support.technical-reports.store', $repairReq), [
            'inventory_item_id' => $item->id,
            'service_dates' => 'Dec 9, 2026',
            'diagnostic_summary' => 'Main power board capacitor shorted; tested 4 hours post-repair.',
            'work_performed' => 'Replaced capacitor and verified 4-hour stability.',
            'parts_used' => '470uF 25V capacitor',
            'equipment_condition' => 'working',
            'recommendation' => 'Approve completed monitor repair.',
            'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
            'previous_report_id' => $rev1->id,
        ])
        ->assertRedirect();

    $rev2 = TechnicalReport::latest('id')->firstOrFail();
    expect($rev2->id)->not->toBe($rev1->id)
        ->and($rev2->revision_no)->toBe(2)
        ->and($rev2->previous_report_id)->toBe($rev1->id)
        ->and($rev1->fresh()->approval_status)->toBe(TechnicalReport::APPROVAL_REVISION_REQUESTED);

    $this->actingAs($tech)
        ->get(route('ict-support.technical-reports.show', $rev2))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/technical-reports/show')
            ->where('report.revision_no', 2)
            ->where('report.previous_report.id', $rev1->id)
        );
});
