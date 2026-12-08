<?php

use App\Models\Campus;
use App\Models\Department;
use App\Models\Facility;
use App\Models\InventoryItem;
use App\Models\Program;
use App\Models\Role;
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
    $this->actingAs($user)->post(route('admin.settings.campuses.store'), ['code' => 'NEW', 'name' => 'New Campus'])->assertForbidden();
    $this->actingAs($user)->put(route('admin.settings.campuses.update', $campus), ['code' => $campus->code, 'name' => $campus->name])->assertForbidden();
    $this->actingAs($user)->delete(route('admin.settings.campuses.destroy', $campus))->assertForbidden();
})->with(['faculty', 'student']);

test('seeded campuses exist and default campus is assigned automatically', function () {
    expect(Campus::count())->toBe(8)
        ->and(Campus::where('is_default', true)->value('name'))->toBe('Balubal');

    $defaultCampusId = Campus::defaultId();
    $user = settingsUser('faculty');
    $facility = Facility::create([
        'facility_name' => 'Lab Test',
        'facility_type' => 'computer_lab',
        'capacity' => 30,
        'location' => 'Building 1',
        'availability_status' => 'available',
    ]);
    $item = InventoryItem::factory()->create();

    expect($user->campus_id)->toBe($defaultCampusId)
        ->and($facility->campus_id)->toBe($defaultCampusId)
        ->and($item->campus_id)->toBe($defaultCampusId);
});

test('admin can manage campuses, programs, and departments with reference guards', function () {
    $admin = settingsUser('ict_admin');

    $this->actingAs($admin)
        ->get(route('admin.settings.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/settings/index')
            ->has('campuses', 8));

    $this->actingAs($admin)
        ->post(route('admin.settings.campuses.store'), [
            'code' => 'MANTICAO',
            'name' => 'Manticao',
            'is_active' => true,
            'is_default' => false,
        ])
        ->assertSessionHasNoErrors();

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
