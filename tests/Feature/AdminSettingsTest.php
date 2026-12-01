<?php

use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Department;
use App\Models\Facility;
use App\Models\InventoryItem;
use App\Models\JobOrder;
use App\Models\Program;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\ServiceType;
use App\Models\SystemSetting;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function settingsUser(string $roleName): User
{
    $role = Role::firstOrCreate(['role_name' => $roleName]);

    return User::factory()->create(['role_id' => $role->id, 'status' => 'active']);
}

test('only ict administrators can view or mutate admin settings', function (string $roleName) {
    $user = settingsUser($roleName);
    $campus = Campus::first();

    $this->actingAs($user)->get(route('admin.settings.index'))->assertForbidden();
    $this->actingAs($user)->put(route('admin.settings.dpm.update'), [])->assertForbidden();
    $this->actingAs($user)->post(route('admin.settings.campuses.store'), ['code' => 'NEW', 'name' => 'New Campus'])->assertForbidden();
    $this->actingAs($user)->put(route('admin.settings.campuses.update', $campus), ['code' => $campus->code, 'name' => $campus->name])->assertForbidden();
    $this->actingAs($user)->delete(route('admin.settings.campuses.destroy', $campus))->assertForbidden();
})->with(['faculty', 'student']);

test('seeded campuses and dpm defaults exist and default campus is assigned automatically', function () {
    expect(Campus::count())->toBe(8)
        ->and(Campus::where('is_default', true)->value('name'))->toBe('Balubal')
        ->and(SystemSetting::dpmFormMetadata())->toBe([
            'doc_code' => 'FM-USTP-ICT-001',
            'revision_no' => '00',
            'effective_date' => '03.17.25',
        ]);

    $defaultCampusId = Campus::defaultId();
    $user = settingsUser('faculty');
    $facility = Facility::create([
        'facility_name' => 'Lab Test',
        'facility_type' => 'computer_lab',
        'capacity' => 30,
        'location' => 'Building 1',
        'availability_status' => 'available',
    ]);
    $serviceRequest = ServiceRequest::create([
        'user_id' => $user->id,
        'problem_description' => 'Routine inquiry',
        'request_status' => 'pending',
    ]);
    $item = InventoryItem::factory()->create();

    expect($user->campus_id)->toBe($defaultCampusId)
        ->and($facility->campus_id)->toBe($defaultCampusId)
        ->and($serviceRequest->campus_id)->toBe($defaultCampusId)
        ->and($item->campus_id)->toBe($defaultCampusId);
});

test('admin can update dpm settings and print view reflects updated metadata and campuses', function () {
    $admin = settingsUser('ict_admin');
    $requester = settingsUser('faculty');

    $serviceRequest = ServiceRequest::create([
        'user_id' => $requester->id,
        'problem_description' => 'Test print metadata',
        'request_status' => 'approved',
    ]);
    $jobOrder = JobOrder::create([
        'request_id' => $serviceRequest->id,
        'status' => 'open',
    ]);

    $this->actingAs($admin)
        ->put(route('admin.settings.dpm.update'), [
            'doc_code' => 'FM-USTP-ICT-002',
            'revision_no' => '01',
            'effective_date' => '01.15.27',
            'response_hours' => 16,
            'work_start_hour' => 8,
            'work_end_hour' => 17,
            'working_days' => [1, 2, 3, 4, 5],
            'resolution_hours_urgent' => 12,
            'resolution_hours_high' => 24,
            'resolution_hours_medium' => 48,
            'resolution_hours_low' => 96,
            'replacement_threshold_days' => 7,
            'high_virus_keywords' => 'virus, malware',
            'high_non_operational_keywords' => 'dead, not working',
            'medium_intermittent_keywords' => 'slow, intermittent',
            'low_routine_keywords' => 'password reset, inquiry, training request',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $this->actingAs($admin)
        ->post(route('admin.settings.campuses.store'), [
            'code' => 'MANTICAO',
            'name' => 'Manticao',
            'is_active' => true,
            'is_default' => false,
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->get(route('job-orders.print', $jobOrder))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('job-orders/print')
            ->where('dpmMetadata.doc_code', 'FM-USTP-ICT-002')
            ->where('dpmMetadata.revision_no', '01')
            ->where('dpmMetadata.effective_date', '01.15.27')
            ->where('campuses', fn ($campuses) => collect($campuses)->contains('Manticao')));

    $this->actingAs($admin)
        ->get(route('job-orders.show', $jobOrder))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('job-orders/show')
            ->where('replacementThresholdDays', 7));

    $manticao = Campus::where('code', 'MANTICAO')->firstOrFail();
    $this->actingAs($admin)
        ->put(route('admin.settings.campuses.update', $manticao), [
            'code' => $manticao->code,
            'name' => $manticao->name,
            'is_active' => true,
            'is_default' => true,
        ])
        ->assertSessionHasNoErrors();

    expect(Campus::defaultId())->toBe($manticao->id);

    $this->actingAs($admin)
        ->delete(route('admin.settings.campuses.destroy', $manticao))
        ->assertSessionHasErrors('campus');

    expect(AuditLog::where('module_name', 'system_settings')->exists())->toBeTrue();
});

test('admin can manage service catalog, programs, and departments with reference guards', function () {
    $admin = settingsUser('ict_admin');

    $this->actingAs($admin)->post(route('admin.settings.service-categories.store'), [
        'category_name' => 'Cloud Services',
        'description' => 'Cloud infrastructure requests.',
    ])->assertSessionHasNoErrors();

    $category = ServiceCategory::where('category_name', 'Cloud Services')->firstOrFail();

    $this->actingAs($admin)->post(route('admin.settings.service-types.store'), [
        'category_id' => $category->id,
        'service_name' => 'VM Provisioning',
        'default_action' => 'Create New',
    ])->assertSessionHasNoErrors();

    $serviceType = ServiceType::where('service_name', 'VM Provisioning')->firstOrFail();

    $this->actingAs($admin)->delete(route('admin.settings.service-categories.destroy', $category))
        ->assertSessionHasErrors('service_category');

    $this->actingAs($admin)->delete(route('admin.settings.service-types.destroy', $serviceType))
        ->assertSessionHasNoErrors();
    $this->actingAs($admin)->delete(route('admin.settings.service-categories.destroy', $category))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('admin.settings.programs.store'), [
        'code' => 'BSCE',
        'name' => 'Bachelor of Science in Civil Engineering',
    ])->assertSessionHasNoErrors();

    expect(Program::activeCodes())->toContain('BSCE');

    $program = Program::where('code', 'BSCE')->firstOrFail();
    $this->actingAs($admin)->delete(route('admin.settings.programs.destroy', $program))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)->post(route('admin.settings.departments.store'), [
        'name' => 'Research Office',
    ])->assertSessionHasNoErrors();

    $department = Department::where('name', 'Research Office')->firstOrFail();
    $this->actingAs($admin)->delete(route('admin.settings.departments.destroy', $department))
        ->assertSessionHasNoErrors();
});
