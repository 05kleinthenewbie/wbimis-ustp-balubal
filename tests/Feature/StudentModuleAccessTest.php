<?php

use App\Models\Facility;
use App\Models\IncidentReport;
use App\Models\Role;
use App\Models\User;

function accessUser(string $roleName): User
{
    $role = Role::firstOrCreate(['role_name' => $roleName]);

    return User::factory()->create([
        'role_id' => $role->id,
        'status' => 'active',
        'password' => bcrypt('secret'),
    ]);
}

test('students are blocked from the facility booking pages', function () {
    $student = accessUser('student');

    $this->actingAs($student)->get(route('bookings.index'))->assertForbidden();
    $this->actingAs($student)->get(route('bookings.create'))->assertForbidden();
    $this->actingAs($student)->post(route('bookings.store'), [])->assertForbidden();
    $this->actingAs($student)->get(route('bookings.show', 999))->assertForbidden();
    $this->actingAs($student)->put(route('bookings.update', 999), [
        'booking_status' => 'cancelled',
    ])->assertForbidden();
});

test('students are blocked from laboratory incident pages and liabilities route is removed', function () {
    $student = accessUser('student');
    $admin = accessUser('ict_admin');
    $incident = IncidentReport::create([
        'reported_by' => $admin->id,
        'incident_type' => 'Theft or loss',
        'incident_description' => 'Admin recorded incident',
        'status' => 'open',
    ]);
    $liability = $incident->userLiabilities()->create([
        'user_id' => $student->id,
        'liability_description' => 'Keyboard damage',
        'liability_status' => 'pending',
        'date_assigned' => now(),
    ]);

    $this->actingAs($student)->get(route('incidents.index'))->assertForbidden();
    $this->actingAs($student)->get(route('incidents.create'))->assertForbidden();
    $this->actingAs($student)->post(route('incidents.store'), [
        'incident_date' => '2026-09-15',
        'incident_type' => 'Equipment damage',
        'incident_description' => 'Broken keyboard in the laboratory',
    ])->assertForbidden();
    $this->actingAs($student)->get(route('incidents.show', $incident))->assertForbidden();
    $this->actingAs($student)->put(route('incidents.update', $incident), ['status' => 'closed'])->assertForbidden();
    $this->actingAs($student)->post(route('incidents.liabilities.resolve', [$incident, $liability]), ['liability_status' => 'waived'])->assertForbidden();

    $this->actingAs($student)->get('/liabilities')->assertNotFound();
});

test('students are blocked from booking api endpoints', function () {
    $token = auth('api')->login(accessUser('student'));

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/bookings')
        ->assertForbidden();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/bookings', [])
        ->assertForbidden();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/facilities')
        ->assertForbidden();
});

test('students and faculty are blocked from incident api endpoints', function (string $roleName) {
    $user = accessUser($roleName);
    $admin = accessUser('ict_admin');
    $incident = IncidentReport::create([
        'reported_by' => $admin->id,
        'incident_type' => 'Equipment damage',
        'incident_description' => 'Admin report',
        'status' => 'open',
    ]);
    $token = auth('api')->login($user);

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/incidents')
        ->assertForbidden();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/incidents', [
            'incident_type' => 'Safety concern',
            'incident_description' => 'Exposed cable in the lab',
        ])
        ->assertForbidden();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->getJson('/api/v1/incidents/'.$incident->id)
        ->assertForbidden();
    $this->withHeader('Authorization', 'Bearer '.$token)
        ->putJson('/api/v1/incidents/'.$incident->id, ['status' => 'resolved'])
        ->assertForbidden();
})->with(['student', 'faculty']);

test('faculty still access booking pages but not incidents or removed liabilities route', function () {
    $faculty = accessUser('faculty');

    $this->actingAs($faculty)->get(route('bookings.create'))->assertOk();
    $this->actingAs($faculty)->get('/liabilities')->assertNotFound();
    $this->actingAs($faculty)->get(route('incidents.create'))->assertForbidden();
    $this->actingAs($faculty)->get(route('incidents.index'))->assertForbidden();
});

test('admins still access booking and incident indexes', function () {
    $admin = accessUser('ict_admin');
    $faculty = accessUser('faculty');

    IncidentReport::create([
        'reported_by' => $faculty->id,
        'incident_type' => 'Equipment damage',
        'incident_description' => 'Monitor cracked during relocation.',
        'incident_date' => '2026-09-01',
        'status' => 'open',
    ]);

    $this->actingAs($admin)->get(route('bookings.index'))->assertOk();
    $this->actingAs($admin)->get(route('incidents.index'))->assertOk();
});

test('admins can view the facility booking create form', function () {
    $admin = accessUser('ict_admin');

    $this->actingAs($admin)->get(route('bookings.create'))->assertOk();
});

test('admins can submit facility bookings', function () {
    $admin = accessUser('ict_admin');
    $facility = Facility::create([
        'facility_name' => 'Computer Laboratory A',
        'facility_type' => 'computer_lab',
        'capacity' => 40,
        'location' => 'Balubal Campus',
        'availability_status' => 'available',
    ]);

    $response = $this->actingAs($admin)->post(route('bookings.store'), [
        'facility_id' => $facility->id,
        'booking_date' => now()->next('Monday')->toDateString(),
        'start_time' => '09:00',
        'end_time' => '11:00',
        'purpose' => 'ICT staff training',
    ]);

    $response->assertRedirect(route('bookings.index'));
    $response->assertSessionHas('status');

    $this->assertDatabaseHas('bookings', [
        'user_id' => $admin->id,
        'facility_id' => $facility->id,
        'booking_status' => 'pending',
    ]);
});
