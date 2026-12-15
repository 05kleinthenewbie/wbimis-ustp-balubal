<?php

use App\Models\Campus;
use App\Models\DefectiveEquipment;
use App\Models\Department;
use App\Models\IctServiceCategory;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestLog;
use App\Models\Role;
use App\Models\SystemSetting;
use App\Models\TechnicalReport;
use App\Models\User;
use Database\Seeders\DpmSettingsSeeder;
use Database\Seeders\IctServiceCatalogSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

test('ict support schema tables and columns exist without conflicts', function () {
    expect(Schema::hasColumns('users', ['is_designated_technician', 'ict_authority_level']))->toBeTrue()
        ->and(Schema::hasColumn('defective_equipment', 'job_request_id'))->toBeTrue();

    foreach ([
        'ict_service_categories',
        'ict_service_types',
        'job_requests',
        'job_request_services',
        'job_request_items',
        'job_request_attachments',
        'job_request_logs',
        'technical_reports',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});

test('ict service catalog and dpm settings seeders are idempotent and preserve custom settings', function () {
    SystemSetting::setValue('dpm.revision_no', '02');

    $this->seed([
        DpmSettingsSeeder::class,
        IctServiceCatalogSeeder::class,
        IctServiceCatalogSeeder::class,
    ]);

    expect(IctServiceCategory::count())->toBe(4)
        ->and(IctServiceType::count())->toBe(17)
        ->and(IctServiceType::studentEligible()->pluck('name')->sort()->values()->all())
        ->toBe(['E-mail', 'Microsoft 365'])
        ->and(SystemSetting::getString('dpm.revision_no'))->toBe('02')
        ->and(SystemSetting::getString('dpm.doc_code'))->toBe('FM-USTP-ICT-001');
});

test('job request, technical report, user, and inventory relationships integrate cleanly and protect history', function () {
    $this->seed([
        DpmSettingsSeeder::class,
        IctServiceCatalogSeeder::class,
    ]);

    $adminRole = Role::firstOrCreate(['role_name' => 'ict_admin']);
    $facultyRole = Role::firstOrCreate(['role_name' => 'faculty']);
    $studentRole = Role::firstOrCreate(['role_name' => 'student']);

    $coordinator = User::factory()->create([
        'role_id' => $adminRole->id,
        'ict_authority_level' => 'coordinator',
    ]);
    $director = User::factory()->create([
        'role_id' => $adminRole->id,
        'ict_authority_level' => 'director',
    ]);
    $nonTeachingStaff = User::factory()->create([
        'role_id' => $facultyRole->id,
        'employment_type' => 'non_teaching',
        'department' => 'ICT Office',
        'is_designated_technician' => true,
        'expertise' => 'Hardware & Network Repair',
    ]);
    $student = User::factory()->create(['role_id' => $studentRole->id]);

    $department = Department::firstOrCreate(['name' => 'ICT Office']);
    $inventoryItem = InventoryItem::factory()->create(['condition' => 'working']);
    $replacementItem = InventoryItem::factory()->create(['condition' => 'working']);
    $hardwareRepairType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();

    $jobRequest = JobRequest::create([
        'requester_id' => $nonTeachingStaff->id,
        'department_id' => $department->id,
        'received_by_id' => $coordinator->id,
        'evaluated_by_id' => $coordinator->id,
        'assigned_staff_id' => $nonTeachingStaff->id,
        'replacement_inventory_item_id' => $replacementItem->id,
        'location' => 'Lab 1',
        'problem_description' => 'Desktop computer will not boot.',
        'is_repair_request' => true,
        'priority_level' => JobRequest::PRIORITY_HIGH,
        'status' => JobRequest::STATUS_IN_PROGRESS,
    ]);

    $jobRequest->services()->create([
        'service_type_id' => $hardwareRepairType->id,
        'action_requested' => 'Repair',
        'quantity' => 1,
    ]);

    $jobRequest->inventoryItems()->attach($inventoryItem->id, [
        'reported_issue' => 'No power on POST',
    ]);

    $jobRequest->logs()->create([
        'actor_id' => $nonTeachingStaff->id,
        'log_type' => JobRequestLog::TYPE_FINDING,
        'from_status' => JobRequest::STATUS_ASSIGNED,
        'to_status' => JobRequest::STATUS_IN_PROGRESS,
        'remarks' => 'Inspected power supply unit.',
    ]);

    $defect = DefectiveEquipment::create([
        'item_id' => $inventoryItem->id,
        'job_request_id' => $jobRequest->id,
        'damage_description' => 'Faulty PSU',
        'repair_status' => 'pending',
    ]);

    $report = TechnicalReport::create([
        'job_request_id' => $jobRequest->id,
        'submitted_by_id' => $nonTeachingStaff->id,
        'inventory_item_id' => $inventoryItem->id,
        'diagnostic_summary' => 'Power supply failed load test.',
        'recommendation' => 'Replace 500W PSU.',
        'repair_outcome' => TechnicalReport::OUTCOME_REPAIRED,
        'approval_status' => TechnicalReport::APPROVAL_APPROVED,
        'approver_id' => $director->id,
        'reviewed_at' => now(),
    ]);

    expect($jobRequest->form_number)->toMatch('/^JRF-\d{4}-\d{5}$/')
        ->and($report->report_number)->toMatch('/^TR-\d{4}-\d{5}$/')
        ->and($jobRequest->campus_id)->toBe(Campus::defaultId())
        ->and($jobRequest->requiresRepairReport())->toBeTrue()
        ->and($coordinator->isIctCoordinator())->toBeTrue()
        ->and($director->isIctDirector())->toBeTrue()
        ->and($nonTeachingStaff->isDesignatedTechnician())->toBeTrue()
        ->and($student->isStudent())->toBeTrue()
        ->and(User::assignableTechnicalStaff()->pluck('id'))->toContain($nonTeachingStaff->id)
        ->and($inventoryItem->fresh()->jobRequests)->toHaveCount(1)
        ->and($inventoryItem->fresh()->technicalReports)->toHaveCount(1)
        ->and($replacementItem->fresh()->replacementJobRequests)->toHaveCount(1)
        ->and($defect->fresh()->jobRequest?->id)->toBe($jobRequest->id)
        ->and($department->fresh()->jobRequests)->toHaveCount(1);

    // Historical protection: soft-delete preserves records and FK restrict prevents hard delete when children exist.
    $jobRequest->delete();
    $report->delete();

    expect(JobRequest::withTrashed()->find($jobRequest->id))->not->toBeNull()
        ->and(TechnicalReport::withTrashed()->find($report->id))->not->toBeNull();

    expect(fn () => $jobRequest->forceDelete())->toThrow(QueryException::class);
});

test('phase 1 migrations can roll back cleanly in reverse dependency order', function () {
    $ictMigrationPaths = array_map(
        fn (string $path): string => 'database/migrations/'.basename($path),
        glob(database_path('migrations/2026_12_09_*.php')) ?: [],
    );
    $rollbackSteps = DB::table('migrations')
        ->where('migration', '>=', '2026_12_09_000001_add_ict_support_capabilities_to_users_table')
        ->count();

    $this->artisan('migrate:rollback', [
        '--step' => $rollbackSteps,
        '--path' => $ictMigrationPaths,
    ])->assertSuccessful();

    expect(Schema::hasColumns('users', ['is_designated_technician', 'ict_authority_level']))->toBeFalse()
        ->and(Schema::hasColumn('defective_equipment', 'job_request_id'))->toBeFalse()
        ->and(Schema::hasTable('job_requests'))->toBeFalse()
        ->and(Schema::hasTable('ict_service_categories'))->toBeFalse();

    $this->artisan('migrate')->assertSuccessful();

    foreach ([
        'ict_service_categories',
        'ict_service_types',
        'job_requests',
        'technical_reports',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue();
    }
});
