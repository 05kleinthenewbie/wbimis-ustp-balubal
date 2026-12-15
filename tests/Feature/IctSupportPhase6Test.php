<?php

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestAttachment;
use App\Models\Role;
use App\Models\TechnicalReport;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use Database\Seeders\DpmSettingsSeeder;
use Database\Seeders\IctServiceCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function phase6User(string $roleName, array $attributes = []): User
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

test('complete 9-stage dpm workflow executes cleanly and rejects invalid stage skips', function () {
    $director = phase6User('ict_admin', ['ict_authority_level' => 'director']);
    $coordinator = phase6User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $tech = phase6User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true, 'expertise' => 'Hardware']);
    $faculty = phase6User('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $item = InventoryItem::factory()->create(['condition' => 'working', 'status' => 'active']);
    $workflow = app(JobRequestWorkflowService::class);

    // Stage 1: Submission
    $this->actingAs($faculty)
        ->post(route('ict-support.requests.store'), [
            'problem_description' => 'Workstation refuses to power on after surge.',
            'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
            'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'No power']],
        ])
        ->assertRedirect();

    $jobRequest = JobRequest::latest('id')->firstOrFail();
    expect($jobRequest->status)->toBe(JobRequest::STATUS_INCOMING);

    // Invalid skips: cannot assign or close directly from incoming
    expect(fn () => $workflow->assignStaff($jobRequest, $coordinator, $tech))
        ->toThrow(ValidationException::class);
    expect(fn () => $workflow->close($jobRequest, $coordinator))
        ->toThrow(ValidationException::class);

    // Stage 2: Request validation (needs_info -> resubmit)
    $this->actingAs($coordinator)
        ->post(route('ict-support.incoming.request-info', $jobRequest), [
            'info_requested_note' => 'Please confirm room number.',
        ])
        ->assertRedirect();

    $this->actingAs($faculty)
        ->post(route('ict-support.requests.resubmit', $jobRequest), [
            'problem_description' => 'Workstation in Faculty Room 102 refuses to power on after surge.',
            'location' => 'Faculty Room 102',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_INCOMING);

    // Stage 3: Priority Evaluation
    $this->actingAs($coordinator)
        ->post(route('ict-support.priority-evaluation.evaluate', $jobRequest), [
            'priority_level' => JobRequest::PRIORITY_HIGH,
            'priority_basis' => 'Non-operational faculty workstation.',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_EVALUATED);

    // Stage 4: Staff Assignment
    $this->actingAs($coordinator)
        ->post(route('ict-support.staff-assignment.assign', $jobRequest), [
            'assigned_staff_id' => $tech->id,
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_ASSIGNED);

    // Stage 5: Technical Servicing & Completion
    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.accept', $jobRequest))
        ->assertRedirect();

    $this->actingAs($tech)
        ->post(route('ict-support.technical-services.complete', $jobRequest), [
            'staff_findings' => 'Diagnosed burnt power supply capacitor.',
            'recommendation' => 'Replace 500W power supply unit.',
        ])
        ->assertRedirect();

    $jobRequest->refresh();
    expect($jobRequest->status)->toBe(JobRequest::STATUS_COMPLETED)
        ->and($jobRequest->closed_at)->toBeNull();

    // Cannot skip verification/approval on a repair request
    expect(fn () => $workflow->close($jobRequest, $coordinator))
        ->toThrow(ValidationException::class);

    // Stage 6: Verification by Requestor
    $this->actingAs($faculty)
        ->post(route('ict-support.verification-feedback.verify', $jobRequest), [
            'requester_verified' => true,
            'rating' => 5,
            'feedback_comment' => 'Fast inspection.',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_VERIFIED);

    // Cannot close repair request before Technical Report is approved
    expect(fn () => $workflow->close($jobRequest->fresh(), $coordinator))
        ->toThrow(ValidationException::class);

    // Stage 7: Technical Report Submission
    $this->actingAs($tech)
        ->post(route('ict-support.technical-reports.store', $jobRequest), [
            'inventory_item_id' => $item->id,
            'diagnostic_summary' => 'Measured 0V standby on PSU.',
            'work_performed' => 'Full PSU continuity inspection.',
            'recommendation' => 'Approve replacement PSU.',
            'repair_outcome' => TechnicalReport::OUTCOME_FOR_PARTS,
        ])
        ->assertRedirect();

    $report = TechnicalReport::latest('id')->firstOrFail();
    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_REPORT_PENDING);

    // Stage 8: Repair Approval
    $this->actingAs($director)
        ->post(route('ict-support.repair-approvals.review', $report), [
            'approval_status' => TechnicalReport::APPROVAL_APPROVED,
            'approver_remarks' => 'Authorized for repair.',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_REPAIR_APPROVED);

    // Stage 9: Formal Closure
    $this->actingAs($coordinator)
        ->post(route('ict-support.requests.close', $jobRequest), [
            'remarks' => 'Completed and verified per DPM.',
        ])
        ->assertRedirect();

    $jobRequest->refresh();
    expect($jobRequest->status)->toBe(JobRequest::STATUS_CLOSED)
        ->and($jobRequest->closed_at)->not->toBeNull()
        ->and($jobRequest->closed_by_id)->toBe($coordinator->id);
});

test('historical job requests and technical reports are protected against deletion and archival breakage', function () {
    $coordinator = phase6User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $tech = phase6User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $faculty = phase6User('faculty');

    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $item = InventoryItem::factory()->create(['condition' => 'under_repair', 'status' => 'active']);
    $workflow = app(JobRequestWorkflowService::class);

    $jr1 = $workflow->submit($faculty, [
        'problem_description' => 'History check unit 1',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'Damaged fan']],
    ]);
    $jr2 = $workflow->submit($faculty, [
        'problem_description' => 'History check unit 2',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);

    expect($jr1->form_number)->not->toBe($jr2->form_number);

    $jr1 = app(PriorityEvaluationService::class)->evaluate($jr1, $coordinator, JobRequest::PRIORITY_HIGH, 'Fault');
    $jr1 = $workflow->assignStaff($jr1, $coordinator, $tech);
    $jr1 = $workflow->startService($jr1, $tech);
    $jr1 = $workflow->completeTask($jr1, $tech, 'Inspected hardware.');
    $report = $workflow->submitTechnicalReport($jr1, $tech, [
        'inventory_item_id' => $item->id,
        'diagnostic_summary' => 'Fan bearing seized.',
        'recommendation' => 'Replace chassis fan.',
        'repair_outcome' => TechnicalReport::OUTCOME_FOR_PARTS,
    ]);

    // Policies strictly forbid deleting historical records
    expect($coordinator->can('delete', $jr1))->toBeFalse()
        ->and($coordinator->can('forceDelete', $jr1))->toBeFalse()
        ->and($coordinator->can('delete', $report))->toBeFalse()
        ->and($coordinator->can('forceDelete', $report))->toBeFalse()
        ->and($coordinator->can('update', $report))->toBeFalse();

    // Database foreign keys restrict deleting referenced requesters or inventory items
    expect(fn () => $faculty->delete())->toThrow(QueryException::class);
    expect(fn () => $item->delete())->toThrow(QueryException::class);

    // Archiving user (inactive) & disposing inventory item preserves historical records safely
    $faculty->forceFill(['status' => 'inactive'])->save();
    $item->forceFill(['status' => 'disposed'])->save();

    $this->actingAs($coordinator)
        ->get(route('ict-support.requests.show', $jr1))
        ->assertOk();
    $this->actingAs($coordinator)
        ->get(route('ict-support.technical-reports.show', $report))
        ->assertOk();
});

test('cross-role url probing, attachment sniffing, malformed report dates, and csv formula injection are blocked', function () {
    $coordinator = phase6User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $staffAdmin = phase6User('ict_admin', ['ict_authority_level' => 'staff']);
    $techA = phase6User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $techB = phase6User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $facultyA = phase6User('faculty');
    $facultyB = phase6User('faculty');
    $student = phase6User('student');

    $evilDept = Department::create(['name' => '=CMD|calc!A0', 'code' => 'EVIL']);
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $studentType = IctServiceType::where('student_eligible', true)->firstOrFail();

    // Unauthenticated users are redirected to login
    $this->get(route('ict-support.dashboard'))->assertRedirect();

    $this->actingAs($facultyA)
        ->post(route('ict-support.requests.store'), [
            'department_id' => $evilDept->id,
            'problem_description' => 'Testing secure attachment handling.',
            'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
            'attachments' => [UploadedFile::fake()->create('../../evil.txt', 10, 'text/plain')],
        ])
        ->assertRedirect();

    $reqA = JobRequest::latest('id')->firstOrFail();
    $attA = JobRequestAttachment::where('job_request_id', $reqA->id)->firstOrFail();

    $workflow = app(JobRequestWorkflowService::class);
    $reqB = $workflow->submit($student, [
        'problem_description' => 'Student M365 issue.',
        'services' => [['service_type_id' => $studentType->id, 'quantity' => 1]],
    ]);

    // Direct URL probing enforcement for faculty/student/other tech/staff
    $this->actingAs($facultyB)->get(route('ict-support.requests.show', $reqA))->assertForbidden();
    $this->actingAs($facultyB)->get(route('ict-support.requests.attachments.download', [$reqA, $attA]))->assertForbidden();
    $this->actingAs($techB)->get(route('ict-support.requests.attachments.download', [$reqA, $attA]))->assertForbidden();

    // Cross-request attachment ID tampering returns 404 even for coordinator
    $this->actingAs($coordinator)->get(route('ict-support.requests.attachments.download', [$reqB, $attA]))->assertNotFound();

    // Authorized attachment download includes nosniff + traversal-safe filename
    $download = $this->actingAs($facultyA)->get(route('ict-support.requests.attachments.download', [$reqA, $attA]));
    $download->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $disposition = (string) $download->headers->get('content-disposition');
    expect($disposition)->not->toContain('..');

    // Non-coordinator admin cannot evaluate, assign, or approve repairs
    $this->actingAs($staffAdmin)->get(route('ict-support.priority-evaluation.index'))->assertForbidden();
    $this->actingAs($staffAdmin)->get(route('ict-support.staff-assignment.index'))->assertForbidden();
    $this->actingAs($staffAdmin)->get(route('ict-support.repair-approvals.index'))->assertForbidden();

    // Malformed report dates do not trigger 500 errors and fallback safely; formulas are neutralized
    $csv = $this->actingAs($coordinator)->get(route('ict-support.reports.export', [
        'format' => 'csv',
        'date_from' => 'not-a-valid-date',
        'date_to' => "'; DROP TABLE job_requests;--",
    ]));
    $csv->assertOk();
    expect($csv->streamedContent())->toContain("'=CMD|calc!A0")
        ->and($csv->streamedContent())->not->toContain('"=CMD|calc!A0"');

    $excel = $this->actingAs($coordinator)->get(route('ict-support.reports.export', ['format' => 'excel']));
    $excel->assertOk();
    expect($excel->streamedContent())->toContain("'=CMD|calc!A0");

    // Verify no query errors or leftover unexpected audit mutations from malformed dates
    expect(AuditLog::query()->where('module_name', 'ict_support_reports')->count())->toBe(2);
    expect($techA)->not->toBeNull();
});

test('ict dashboard and reports scale in O(1) queries without n+1 loops under multiple open requests', function () {
    $coordinator = phase6User('ict_admin', ['ict_authority_level' => 'coordinator']);
    $faculty = phase6User('faculty');
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $workflow = app(JobRequestWorkflowService::class);

    $workflow->submit($faculty, [
        'problem_description' => 'Baseline request for query count check',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($coordinator)->get(route('ict-support.dashboard'))->assertOk();
    $baselineDashboardQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($coordinator)->get(route('ict-support.reports.index'))->assertOk();
    $baselineReportQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    for ($i = 1; $i <= 15; $i++) {
        $workflow->submit($faculty, [
            'problem_description' => "Bulk load performance check item {$i}",
            'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($coordinator)->get(route('ict-support.dashboard'))->assertOk();
    $loadedDashboardQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->actingAs($coordinator)->get(route('ict-support.reports.index'))->assertOk();
    $loadedReportQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($loadedDashboardQueries)->toBeLessThanOrEqual($baselineDashboardQueries)
        ->and($loadedReportQueries)->toBeLessThanOrEqual($baselineReportQueries)
        ->and($loadedDashboardQueries)->toBeLessThanOrEqual(40)
        ->and($loadedReportQueries)->toBeLessThanOrEqual(40);
});

test('non-teaching, faculty, and admin can request full services while students are scoped strictly to email and microsoft 365', function () {
    $facultyRole = Role::firstOrCreate(['role_name' => 'faculty']);
    $adminRole = Role::firstOrCreate(['role_name' => 'ict_admin']);
    $studentRole = Role::firstOrCreate(['role_name' => 'student']);

    $nonTeaching = User::factory()->create([
        'role_id' => $facultyRole->id,
        'employment_type' => 'non_teaching',
        'status' => 'active',
        'is_approved' => true,
    ]);

    $faculty = User::factory()->create([
        'role_id' => $facultyRole->id,
        'employment_type' => 'teaching',
        'status' => 'active',
        'is_approved' => true,
    ]);

    $admin = User::factory()->create([
        'role_id' => $adminRole->id,
        'status' => 'active',
        'is_approved' => false,
        'approval_status' => null,
    ]);

    $student = User::factory()->create([
        'role_id' => $studentRole->id,
        'status' => 'active',
        'is_approved' => false,
        'approval_status' => 'approved',
        'email_verified_at' => now(),
    ]);

    $item = InventoryItem::factory()->create(['status' => 'active', 'condition' => 'working']);
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();
    $m365Type = IctServiceType::where('name', 'Microsoft 365')->firstOrFail();

    foreach ([
        ['user' => $nonTeaching, 'label' => 'Non-Teaching'],
        ['user' => $faculty, 'label' => 'Faculty'],
        ['user' => $admin, 'label' => 'ICT Admin'],
    ] as $entry) {
        $this->actingAs($entry['user'])
            ->get(route('ict-support.requests.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('isStudent', false)
                ->where('defaults.role_label', $entry['label'])
                ->has('categories', 4)
                ->has('inventoryItems', 1)
            );

        $this->actingAs($entry['user'])
            ->post(route('ict-support.requests.store'), [
                'problem_description' => "{$entry['label']} hardware request verification.",
                'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
                'items' => [['inventory_item_id' => $item->id, 'reported_issue' => 'Monitor flicker']],
            ])
            ->assertRedirect();
    }

    // Student sees only E-mail and Microsoft 365 under Information System Services
    $this->actingAs($student)
        ->get(route('ict-support.requests.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('isStudent', true)
            ->where('defaults.role_label', 'Student')
            ->has('categories', 1)
            ->has('categories.0.service_types', 2)
            ->has('inventoryItems', 0)
        );

    // Student can request E-mail and Microsoft 365
    $this->actingAs($student)
        ->post(route('ict-support.requests.store'), [
            'problem_description' => 'Need USTP student E-mail and Microsoft 365 activation.',
            'services' => [
                ['service_type_id' => $emailType->id, 'quantity' => 1],
                ['service_type_id' => $m365Type->id, 'quantity' => 1],
            ],
        ])
        ->assertRedirect();

    // Student cannot request hardware/non-student services or attach inventory items
    $this->actingAs($student)
        ->post(route('ict-support.requests.store'), [
            'problem_description' => 'Student trying to request lab PC repair.',
            'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
        ])
        ->assertSessionHasErrors('services');

    $this->actingAs($student)
        ->post(route('ict-support.requests.store'), [
            'problem_description' => 'Student attempting to pass inventory item.',
            'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
            'items' => [['inventory_item_id' => $item->id]],
        ])
        ->assertSessionHasErrors('items');
});

test('all ict support pages render cleanly per authorized role and module migrations roll back cleanly', function () {
    $director = phase6User('ict_admin', ['ict_authority_level' => 'director']);
    $tech = phase6User('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $faculty = phase6User('faculty');
    $student = phase6User('student');

    foreach ([
        'ict-support.dashboard',
        'ict-support.requests.index',
        'ict-support.requests.create',
        'ict-support.incoming.index',
        'ict-support.priority-evaluation.index',
        'ict-support.staff-assignment.index',
        'ict-support.technical-services.index',
        'ict-support.technical-reports.index',
        'ict-support.repair-approvals.index',
        'ict-support.verification-feedback.index',
        'ict-support.closed.index',
        'ict-support.reports.index',
        'ict-support.reports.print',
    ] as $routeName) {
        $this->actingAs($director)->get(route($routeName))->assertOk();
    }

    foreach ([
        'ict-support.dashboard',
        'ict-support.requests.index',
        'ict-support.requests.create',
        'ict-support.technical-services.index',
        'ict-support.technical-reports.index',
        'ict-support.verification-feedback.index',
        'ict-support.closed.index',
        'ict-support.reports.index',
    ] as $techRoute) {
        $this->actingAs($tech)->get(route($techRoute))->assertOk();
    }

    foreach ([$faculty, $student] as $requester) {
        foreach ([
            'ict-support.dashboard',
            'ict-support.requests.index',
            'ict-support.requests.create',
            'ict-support.verification-feedback.index',
            'ict-support.closed.index',
        ] as $requesterRoute) {
            $this->actingAs($requester)->get(route($requesterRoute))->assertOk();
        }
    }

    // Verify clean rollback and re-migration of all 4 ICT Support migrations on isolated test connection
    $ictMigrationPaths = array_map(
        fn (string $path): string => 'database/migrations/'.basename($path),
        glob(database_path('migrations/2026_12_09_*.php')) ?: [],
    );
    $rollbackSteps = DB::table('migrations')
        ->where('migration', '>=', '2026_12_09_000001_add_ict_support_capabilities_to_users_table')
        ->count();

    Artisan::call('migrate:rollback', [
        '--step' => $rollbackSteps,
        '--path' => $ictMigrationPaths,
        '--force' => true,
    ]);
    expect(Schema::hasTable('job_requests'))->toBeFalse()
        ->and(Schema::hasTable('technical_reports'))->toBeFalse()
        ->and(Schema::hasTable('ict_service_categories'))->toBeFalse();

    Artisan::call('migrate', ['--force' => true]);
    expect(Schema::hasTable('job_requests'))->toBeTrue()
        ->and(Schema::hasTable('technical_reports'))->toBeTrue()
        ->and(Schema::hasTable('ict_service_categories'))->toBeTrue()
        ->and(Schema::hasColumn('users', 'ict_authority_level'))->toBeTrue();
});
