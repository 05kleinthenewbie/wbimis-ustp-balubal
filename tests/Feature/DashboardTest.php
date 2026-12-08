<?php

use App\Models\Booking;
use App\Models\Facility;
use App\Models\IncidentReport;
use App\Models\InventoryItem;
use App\Models\Role;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guests are redirected to the login page', function () {
    User::factory()->create();

    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $role = Role::firstOrCreate(['role_name' => 'faculty']);
    $user = User::factory()->create(['role_id' => $role->id]);

    $response = $this
        ->actingAs($user)
        ->get(route('dashboard'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('dashboard')
        ->where('isAdmin', false)
        ->where('period', 'month')
        ->where('overview.bookings.total', 0)
        ->where('overview.pendingActions.total', 0)
        ->missing('overview.inventory')
        ->has('activitySeries.labels', 6)
        ->where('inventoryAlerts', null));
});

test('admin dashboard surfaces booking, incident, and inventory expiry stats', function () {
    $adminRole = Role::firstOrCreate(['role_name' => 'ict_admin']);
    $admin = User::factory()->create(['role_id' => $adminRole->id]);

    $requesterRole = Role::firstOrCreate(['role_name' => 'faculty']);
    $requester = User::factory()->create(['role_id' => $requesterRole->id]);

    $facility = Facility::create([
        'facility_name' => 'Computer Laboratory A',
        'facility_type' => 'computer_lab',
        'capacity' => 30,
        'location' => 'Balubal Campus',
        'availability_status' => 'available',
    ]);

    Booking::create([
        'user_id' => $requester->id,
        'facility_id' => $facility->id,
        'booking_date' => now()->addDays(2)->toDateString(),
        'start_time' => '09:00',
        'end_time' => '11:00',
        'purpose' => 'Dashboard check booking',
        'booking_status' => 'pending',
    ]);

    IncidentReport::create([
        'reported_by' => $requester->id,
        'incident_type' => 'Equipment damage',
        'incident_description' => 'Dashboard incident check.',
        'incident_date' => now()->toDateString(),
        'status' => 'open',
    ]);

    InventoryItem::factory()->create(['expiration_date' => now()->addDays(10)]);
    InventoryItem::factory()->create(['expiration_date' => now()->subDays(5)]);
    InventoryItem::factory()->create(['expiration_date' => null]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('isAdmin', true)
            ->where('stats.inventoryTotal', 3)
            ->where('stats.inventoryExpiryAlerts', 2)
            ->where('stats.pendingBookings', 1)
            ->where('stats.openIncidents', 1)
            ->where('pendingBookingsCount', 1)
            ->where('pendingApprovalsCount', 0));
});

test('admin dashboard overview, pending actions, and alerts are exposed', function () {
    $adminRole = Role::firstOrCreate(['role_name' => 'ict_admin']);
    $admin = User::factory()->create(['role_id' => $adminRole->id]);

    $requesterRole = Role::firstOrCreate(['role_name' => 'faculty']);
    $requester = User::factory()->create(['role_id' => $requesterRole->id]);

    $facility = Facility::create([
        'facility_name' => 'Computer Laboratory A',
        'facility_type' => 'computer_lab',
        'capacity' => 30,
        'location' => 'Balubal Campus',
        'availability_status' => 'available',
    ]);

    Booking::create([
        'user_id' => $requester->id,
        'facility_id' => $facility->id,
        'booking_date' => now()->addDay()->toDateString(),
        'start_time' => '10:00',
        'end_time' => '12:00',
        'purpose' => 'Overview check booking',
        'booking_status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('period', 'month')
            ->has('activitySeries.labels', 6)
            ->has('activitySeries.bookings', 6)
            ->has('activitySeries.incidents', 6)
            ->where('overview.bookings.pending', 1)
            ->where('overview.inventory.defective', 0)
            ->where('overview.pendingActions.total', 1)
            ->where('pendingActions.bookingApprovals', 1)
            ->where('pendingActions.incidentsUnresolved', 0)
            ->where('inventoryAlerts.defective', 0)
            ->where('inventoryAlerts.expired', 0));
});

test('admin dashboard period filter scopes totals and activity buckets', function () {
    $adminRole = Role::firstOrCreate(['role_name' => 'ict_admin']);
    $admin = User::factory()->create(['role_id' => $adminRole->id]);

    $requesterRole = Role::firstOrCreate(['role_name' => 'faculty']);
    $requester = User::factory()->create(['role_id' => $requesterRole->id]);

    $oldIncident = IncidentReport::create([
        'reported_by' => $requester->id,
        'incident_type' => 'Equipment damage',
        'incident_description' => 'Older incident outside 30-day window',
        'status' => 'open',
    ]);
    $oldIncident->created_at = now()->subDays(45);
    $oldIncident->save();

    IncidentReport::create([
        'reported_by' => $requester->id,
        'incident_type' => 'Equipment damage',
        'incident_description' => 'Fresh incident',
        'status' => 'open',
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard', ['period' => 'year']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period', 'year')
            ->where('overview.incidents.total', 2)
            ->has('activitySeries.labels', 12));

    $this->actingAs($admin)
        ->get(route('dashboard', ['period' => 'month']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period', 'month')
            ->where('overview.incidents.total', 1)
            ->has('activitySeries.labels', 6));

    $this->actingAs($admin)
        ->get(route('dashboard', ['period' => 'week']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('period', 'month')
            ->where('overview.incidents.total', 1)
            ->has('activitySeries.labels', 6));

    $this->actingAs($admin)
        ->get(route('dashboard', ['period' => 'bogus']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('period', 'month'));
});

test('faculty dashboard scopes overview, pending actions, and activity to their own data', function () {
    $adminRole = Role::firstOrCreate(['role_name' => 'ict_admin']);
    $facultyRole = Role::firstOrCreate(['role_name' => 'faculty']);

    $faculty = User::factory()->create(['role_id' => $facultyRole->id]);
    $otherFaculty = User::factory()->create(['role_id' => $facultyRole->id]);
    User::factory()->create(['role_id' => $adminRole->id]);

    $facility = Facility::create([
        'facility_name' => 'Computer Laboratory B',
        'facility_type' => 'computer_lab',
        'capacity' => 35,
        'location' => 'Balubal Campus',
        'availability_status' => 'available',
    ]);

    foreach ([$faculty, $otherFaculty] as $owner) {
        Booking::create([
            'user_id' => $owner->id,
            'facility_id' => $facility->id,
            'booking_date' => now()->addDays(3)->toDateString(),
            'start_time' => '09:00',
            'end_time' => '11:00',
            'purpose' => 'Dashboard scope check',
            'booking_status' => 'pending',
        ]);

        IncidentReport::create([
            'reported_by' => $owner->id,
            'incident_type' => 'Equipment damage',
            'incident_description' => 'Dashboard scope check incident.',
            'incident_date' => now()->toDateString(),
            'status' => 'open',
        ]);
    }

    $this->actingAs($faculty)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('isAdmin', false)
            ->where('period', 'month')
            ->where('overview.bookings.total', 1)
            ->where('overview.bookings.pending', 1)
            ->missing('overview.incidents')
            ->missing('overview.inventory')
            ->where('overview.pendingActions.total', 1)
            ->where('pendingActions.bookingApprovals', 1)
            ->missing('pendingActions.incidentsUnresolved')
            ->where('inventoryAlerts', null)
            ->has('activitySeries.labels', 6)
            ->has('activitySeries.bookings', 6)
            ->missing('activitySeries.incidents'));
});

test('student dashboard hides booking and incident modules', function () {
    $studentRole = Role::firstOrCreate(['role_name' => 'student']);
    $student = User::factory()->create(['role_id' => $studentRole->id]);

    IncidentReport::create([
        'reported_by' => $student->id,
        'incident_type' => 'Equipment damage',
        'incident_description' => 'My laboratory report',
        'status' => 'open',
    ]);
    IncidentReport::create([
        'reported_by' => User::factory()->create()->id,
        'incident_type' => 'Safety concern',
        'incident_description' => 'Someone else report',
        'status' => 'open',
    ]);

    $this->actingAs($student)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('period', 'month')
            ->missing('overview.bookings')
            ->missing('overview.incidents')
            ->has('recentIncidents', 0)
            ->missing('overview.inventory')
            ->where('overview.pendingActions.total', 0)
            ->missing('pendingActions.bookingApprovals')
            ->missing('pendingActions.incidentsUnresolved')
            ->where('inventoryAlerts', null)
            ->where('activitySeries', null));
});
