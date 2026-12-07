<?php

use App\Mail\TechnicianAssigned;
use App\Models\JobOrder;
use App\Models\Role;
use App\Models\ServiceRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

function assignTechRole(string $roleName): Role
{
    return Role::firstOrCreate(['role_name' => $roleName]);
}

function assignTechUser(string $roleName): User
{
    return User::factory()->create([
        'role_id' => assignTechRole($roleName)->id,
        'status' => 'active',
    ]);
}

function makeAssignableJobOrder(): JobOrder
{
    $requester = assignTechUser('faculty');

    $serviceRequest = ServiceRequest::create([
        'user_id' => $requester->id,
        'problem_description' => 'Projector will not turn on',
        'request_status' => 'approved',
    ]);

    return JobOrder::create([
        'request_id' => $serviceRequest->id,
        'status' => 'open',
    ]);
}

test('only requesters assigned technicians and admins can view a job order', function () {
    $requester = assignTechUser('faculty');
    $other = assignTechUser('faculty');
    $technician = assignTechUser('ict_admin');
    $admin = assignTechUser('ict_admin');

    $serviceRequest = ServiceRequest::create([
        'user_id' => $requester->id,
        'problem_description' => 'Network cable is damaged.',
        'request_status' => 'approved',
    ]);

    $jobOrder = JobOrder::create([
        'request_id' => $serviceRequest->id,
        'status' => 'open',
        'assigned_to' => $technician->id,
    ]);

    $this->actingAs($requester)
        ->get(route('job-orders.show', $jobOrder))
        ->assertOk();

    $this->actingAs($technician)
        ->get(route('job-orders.show', $jobOrder))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('job-orders.show', $jobOrder))
        ->assertOk();

    $this->actingAs($other)
        ->get(route('job-orders.show', $jobOrder))
        ->assertForbidden();
});

test('assigning a technician through job order update sets an SLA deadline', function () {
    Mail::fake();

    $admin = assignTechUser('ict_admin');
    $technician = assignTechUser('ict_admin');
    $jobOrder = makeAssignableJobOrder();

    $this->actingAs($admin)
        ->put(route('job-orders.update', $jobOrder), [
            'assigned_to' => $technician->id,
            'status' => 'in_progress',
        ])
        ->assertSessionHasNoErrors();

    $jobOrder->refresh();

    expect($jobOrder->date_assigned)->not->toBeNull()
        ->and($jobOrder->sla_deadline)->not->toBeNull()
        ->and($jobOrder->sla_deadline->greaterThan($jobOrder->date_assigned))->toBeTrue();
});

test('admins can add a technician to a job order from the assignments board', function () {
    Mail::fake();

    $admin = assignTechUser('ict_admin');
    $technician = assignTechUser('ict_admin');
    $jobOrder = makeAssignableJobOrder();

    $this->actingAs($admin)
        ->put(route('job-orders.assign', $jobOrder), ['assigned_to' => $technician->id])
        ->assertRedirect();

    $jobOrder->refresh();

    expect($jobOrder->assigned_to)->toBe($technician->id)
        ->and($jobOrder->date_assigned)->not->toBeNull()
        ->and($jobOrder->sla_deadline)->not->toBeNull()
        ->and($jobOrder->sla_status)->toBe('on_track');

    Mail::assertQueued(TechnicianAssigned::class, fn (TechnicianAssigned $mail) => $mail->hasTo($technician->email));

    $this->assertDatabaseHas('notifications', [
        'user_id' => $technician->id,
        'notification_type' => 'job_order',
        'notification_status' => 'unread',
    ]);
});

test('admins can change the assigned technician', function () {
    Mail::fake();

    $admin = assignTechUser('ict_admin');
    $first = assignTechUser('ict_admin');
    $second = assignTechUser('ict_admin');
    $jobOrder = makeAssignableJobOrder();
    $jobOrder->update(['assigned_to' => $first->id, 'date_assigned' => now()]);

    $this->actingAs($admin)
        ->put(route('job-orders.assign', $jobOrder), ['assigned_to' => $second->id])
        ->assertRedirect();

    expect($jobOrder->refresh()->assigned_to)->toBe($second->id);

    Mail::assertQueued(TechnicianAssigned::class, fn (TechnicianAssigned $mail) => $mail->hasTo($second->email));
});

test('admins can remove the technician from a job order', function () {
    Mail::fake();

    $admin = assignTechUser('ict_admin');
    $technician = assignTechUser('ict_admin');
    $jobOrder = makeAssignableJobOrder();
    $jobOrder->update(['assigned_to' => $technician->id, 'date_assigned' => now()]);

    $this->actingAs($admin)
        ->put(route('job-orders.assign', $jobOrder), ['assigned_to' => null])
        ->assertRedirect();

    expect($jobOrder->refresh()->assigned_to)->toBeNull();
});

test('technicians must hold the ict admin role', function () {
    $admin = assignTechUser('ict_admin');
    $student = assignTechUser('student');
    $jobOrder = makeAssignableJobOrder();

    $this->actingAs($admin)
        ->put(route('job-orders.assign', $jobOrder), ['assigned_to' => $student->id])
        ->assertSessionHasErrors('assigned_to');

    expect($jobOrder->refresh()->assigned_to)->toBeNull();
});

test('faculty and students cannot assign technicians', function () {
    $faculty = assignTechUser('faculty');
    $student = assignTechUser('student');
    $jobOrder = makeAssignableJobOrder();

    $this->actingAs($faculty)
        ->put(route('job-orders.assign', $jobOrder), ['assigned_to' => null])
        ->assertForbidden();

    $this->actingAs($student)
        ->put(route('job-orders.assign', $jobOrder), ['assigned_to' => null])
        ->assertForbidden();
});

test('the assignments board shares the selectable technicians', function () {
    $admin = assignTechUser('ict_admin');
    assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->get('/job-orders/assignments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('job-orders/assignments')
            ->has('technicians', 2));
});

test('admins can add a new technician without login credentials', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), [
            'name' => 'Juan Technician',
            'department' => 'ICT Office',
            'contact_no' => '0917 123 4567',
        ])
        ->assertRedirect();

    $technician = User::where('name', 'Juan Technician')->firstOrFail();

    expect($technician->status)->toBe('active')
        ->and($technician->is_technician)->toBeTrue()
        ->and($technician->role->role_name)->toBe('ict_admin')
        ->and($technician->email)->not->toBeEmpty()
        ->and($technician->contact_no)->toBe('0917 123 4567')
        ->and(str_starts_with($technician->password, '$2'))->toBeTrue();
});

test('technicians cannot sign in even with a matching password', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), [
            'name' => 'No Login Tech',
            'email' => 'no-login-tech@example.com',
        ])
        ->assertRedirect();

    $technician = User::where('name', 'No Login Tech')->firstOrFail();
    $technician->update(['password' => 'Password123!', 'email_verified_at' => now()]);

    $this->post(route('logout'));

    $this->post(route('login.store'), [
        'email' => $technician->email,
        'password' => 'Password123!',
        'portal' => 'admin',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

test('technician records are not listed as user accounts', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), ['name' => 'Hidden Technician'])
        ->assertRedirect();

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('activeUsers', 0)
            ->has('deactivatedUsers', 0));
});

test('technician records cannot be activated or deactivated', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), ['name' => 'Locked Technician'])
        ->assertRedirect();

    $technician = User::where('name', 'Locked Technician')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('users.update', $technician->id), ['status' => 'inactive'])
        ->assertSessionHasErrors('status');

    expect($technician->fresh()->status)->toBe('active');
});

test('invalid phone numbers are rejected for a new technician', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), [
            'name' => 'Juan Technician',
            'contact_no' => 'call-me',
        ])
        ->assertSessionHasErrors('contact_no');
});

test('admins can provide the email for a new technician', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), [
            'name' => 'Maria Technician',
            'email' => 'maria.ict@example.com',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('users', [
        'name' => 'Maria Technician',
        'email' => 'maria.ict@example.com',
    ]);
});

test('duplicate technician emails are rejected', function () {
    $admin = assignTechUser('ict_admin');
    $existing = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), [
            'name' => 'Another Technician',
            'email' => $existing->email,
        ])
        ->assertSessionHasErrors('email');
});

test('technician name is required', function () {
    $admin = assignTechUser('ict_admin');

    $this->actingAs($admin)
        ->post(route('technicians.store'), ['department' => 'ICT Office'])
        ->assertSessionHasErrors('name');
});

test('faculty and students cannot add technicians', function () {
    $faculty = assignTechUser('faculty');
    $student = assignTechUser('student');

    $this->actingAs($faculty)
        ->post(route('technicians.store'), ['name' => 'Blocked Tech'])
        ->assertForbidden();

    $this->actingAs($student)
        ->post(route('technicians.store'), ['name' => 'Blocked Tech'])
        ->assertForbidden();
});

test('job order list exposes workflow stats and filters by status', function () {
    $admin = assignTechUser('ict_admin');

    $open = makeAssignableJobOrder();
    makeAssignableJobOrder()->update([
        'status' => 'in_progress',
        'assigned_to' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->get(route('job-orders.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('job-orders/index')
            ->where('stats.total', 2)
            ->where('stats.open', 1)
            ->where('stats.in_progress', 1)
            ->where('stats.unassigned', 1)
            ->has('jobOrders.data', 2),
        );

    $this->actingAs($admin)
        ->get(route('job-orders.index', ['status' => 'in_progress']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('jobOrders.data', 1)
            ->where('jobOrders.data.0.status', 'in_progress')
            ->where('stats.total', 2),
        );
});

test('only admins can print the official job order form', function () {
    $jobOrder = makeAssignableJobOrder();
    $requester = $jobOrder->serviceRequest->user;
    $admin = assignTechUser('ict_admin');

    $this->actingAs($requester)
        ->get(route('job-orders.print', $jobOrder))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('job-orders.print', $jobOrder))
        ->assertOk();
});

test('the assignments board shares eligible registered non-teaching personnel', function () {
    $admin = assignTechUser('ict_admin');
    $nonTeaching = User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'non_teaching',
        'department' => 'ICT Office',
        'position' => 'ICT Support Staff',
    ]);
    User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'teaching',
    ]);
    User::factory()->create([
        'role_id' => assignTechRole('student')->id,
        'status' => 'active',
    ]);
    User::factory()->pendingApproval()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'non_teaching',
    ]);
    User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'non_teaching',
        'is_designated_technician' => true,
    ]);

    $this->actingAs($admin)
        ->get('/job-orders/assignments')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('job-orders/assignments')
            ->has('nonTeachingPersonnel', 1)
            ->where('nonTeachingPersonnel.0.id', $nonTeaching->id)
            ->where('nonTeachingPersonnel.0.name', $nonTeaching->name)
            ->has('technicians', 2));
});

test('the administrator can add registered non-teaching personnel as a technician and assign job orders to them', function () {
    Mail::fake();

    $admin = assignTechUser('ict_admin');
    $nonTeaching = User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'non_teaching',
        'department' => 'ICT Office',
    ]);

    $this->actingAs($admin)
        ->post(route('technicians.store'), [
            'user_id' => $nonTeaching->id,
            'expertise' => 'Network cabling',
        ])
        ->assertRedirect();

    $nonTeaching->refresh();

    expect($nonTeaching->is_designated_technician)->toBeTrue()
        ->and($nonTeaching->is_technician)->toBeFalse()
        ->and($nonTeaching->expertise)->toBe('Network cabling')
        ->and($nonTeaching->role->role_name)->toBe('faculty');

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('activeUsers', 1)
            ->where('activeUsers.0.id', $nonTeaching->id));

    $jobOrder = makeAssignableJobOrder();

    $this->actingAs($admin)
        ->put(route('job-orders.assign', $jobOrder), [
            'assigned_to' => $nonTeaching->id,
        ])
        ->assertRedirect();

    expect($jobOrder->refresh()->assigned_to)->toBe($nonTeaching->id);

    $this->actingAs($nonTeaching)
        ->get(route('job-orders.show', $jobOrder))
        ->assertOk();
});

test('only eligible non-teaching personnel can be added as technicians via user_id', function () {
    $admin = assignTechUser('ict_admin');
    $teaching = User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'teaching',
    ]);
    $student = assignTechUser('student');

    $this->actingAs($admin)
        ->post(route('technicians.store'), ['user_id' => $teaching->id])
        ->assertSessionHasErrors('user_id');

    $this->actingAs($admin)
        ->post(route('technicians.store'), ['user_id' => $student->id])
        ->assertSessionHasErrors('user_id');
});

test('designated non-teaching technician can update status and add responses on assigned job orders', function () {
    Mail::fake();

    $admin = assignTechUser('ict_admin');
    $technician = User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'non_teaching',
        'is_designated_technician' => true,
    ]);
    $otherTechnician = User::factory()->create([
        'role_id' => assignTechRole('faculty')->id,
        'status' => 'active',
        'employment_type' => 'non_teaching',
        'is_designated_technician' => true,
    ]);

    $jobOrder = makeAssignableJobOrder();
    $jobOrder->update(['assigned_to' => $technician->id, 'date_assigned' => now()]);

    $this->actingAs($technician)
        ->get(route('job-orders.show', $jobOrder))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canUpdateJobOrder', true));

    $this->actingAs($technician)
        ->post(route('job-orders.responses.store', $jobOrder), [
            'response_report' => 'Replaced power cable and tested display.',
            'response_type' => 'resolution',
        ])
        ->assertRedirect();

    $this->actingAs($technician)
        ->put(route('job-orders.update', $jobOrder), [
            'status' => 'completed',
            'final_remarks' => 'task_completed',
        ])
        ->assertRedirect();

    expect($jobOrder->refresh()->status)->toBe('completed');

    $this->actingAs($otherTechnician)
        ->put(route('job-orders.update', $jobOrder), [
            'status' => 'in_progress',
        ])
        ->assertForbidden();
});
