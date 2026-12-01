<?php

use App\Mail\ServiceRequestApproved;
use App\Mail\ServiceRequestNeedsInfo;
use App\Mail\ServiceRequestRejected;
use App\Models\Attachment;
use App\Models\Role;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\ServiceType;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function srAdmin(): User
{
    $role = Role::firstOrCreate(['role_name' => 'ict_admin']);

    return User::factory()->create(['role_id' => $role->id]);
}

function srFaculty(): User
{
    $role = Role::firstOrCreate(['role_name' => 'faculty']);

    return User::factory()->create(['role_id' => $role->id]);
}

function srServiceType(): ServiceType
{
    $category = ServiceCategory::firstOrCreate(
        ['category_name' => 'Hardware'],
    );

    return ServiceType::firstOrCreate(
        ['category_id' => $category->id, 'service_name' => 'PC Repair'],
    );
}

function srPayload(User $user, ServiceType $type): array
{
    return [
        'problem_description' => 'Lab PC not booting.',
        'location' => 'Lab 1',
        'contact_details' => '09171234567',
        'services' => [
            [
                'service_type_id' => $type->id,
                'specification' => 'Check PSU',
                'quantity' => 1,
            ],
        ],
    ];
}

function srStudent(): User
{
    $role = Role::firstOrCreate(['role_name' => 'student']);

    return User::factory()->create(['role_id' => $role->id]);
}

function srInformationServices(): ServiceCategory
{
    $category = ServiceCategory::firstOrCreate(
        ['category_name' => 'Information System Services'],
    );

    foreach ([['E-mail', 'Create New'], ['Microsoft 365', 'Create New'], ['Others', null]] as [$name, $action]) {
        ServiceType::firstOrCreate(
            ['category_id' => $category->id, 'service_name' => $name],
            ['default_action' => $action],
        );
    }

    return $category;
}

test('guests are redirected to the login page from the create form', function () {
    $this->get(route('requests.create'))->assertRedirect(route('login'));
});

test('admin can view the service request create form', function () {
    $admin = srAdmin();
    srServiceType();

    $response = $this->actingAs($admin)->get(route('requests.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('requests/create')
        ->has('categories', 1),
    );
});

test('admin can submit a service request', function () {
    $admin = srAdmin();
    $type = srServiceType();

    $response = $this->actingAs($admin)->post(
        route('requests.store'),
        srPayload($admin, $type),
    );

    $response->assertRedirect(route('requests.index'));
    $response->assertSessionHas('status');

    $this->assertDatabaseHas('service_requests', [
        'user_id' => $admin->id,
        'problem_description' => 'Lab PC not booting.',
        'location' => 'Lab 1',
        'request_status' => 'pending',
    ]);

    $request = ServiceRequest::query()->latest('id')->firstOrFail();
    $this->assertDatabaseHas('request_services', [
        'request_id' => $request->id,
        'service_type_id' => $type->id,
        'quantity' => 1,
    ]);
});

test('faculty can still submit a service request', function () {
    $faculty = srFaculty();
    $type = srServiceType();

    $response = $this->actingAs($faculty)->post(
        route('requests.store'),
        srPayload($faculty, $type),
    );

    $response->assertRedirect(route('requests.index'));

    $this->assertDatabaseHas('service_requests', [
        'user_id' => $faculty->id,
        'request_status' => 'pending',
    ]);
});

test('service request store validates required fields', function () {
    $admin = srAdmin();

    $response = $this->actingAs($admin)->post(route('requests.store'), [
        'problem_description' => '',
        'services' => [],
    ]);

    $response->assertSessionHasErrors([
        'problem_description',
        'services',
    ]);
    $this->assertDatabaseCount('service_requests', 0);
});

test('requests index scopes non admin users to their own requests', function () {
    $faculty = srFaculty();
    $other = srFaculty();

    ServiceRequest::create([
        'user_id' => $faculty->id,
        'problem_description' => 'Mine',
        'request_status' => 'pending',
        'date_requested' => now(),
    ]);
    ServiceRequest::create([
        'user_id' => $other->id,
        'problem_description' => 'Not mine',
        'request_status' => 'pending',
        'date_requested' => now(),
    ]);

    $response = $this->actingAs($faculty)->get(route('requests.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('requests/my-requests')
        ->where('requests.data', fn ($requests) => $requests->count() === 1)
        ->where('requests.data.0.problem_description', 'Mine'),
    );
});

test('admin sees every request on the index', function () {
    $admin = srAdmin();
    $faculty = srFaculty();

    ServiceRequest::create([
        'user_id' => $faculty->id,
        'problem_description' => 'Faculty request',
        'request_status' => 'pending',
        'date_requested' => now(),
    ]);

    $response = $this->actingAs($admin)->get(route('requests.index'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('requests/index')
        ->where('requests.data', fn ($requests) => $requests->count() === 1),
    );
});

test('student create form only offers email and Microsoft 365', function () {
    $student = srStudent();
    srInformationServices();
    $network = ServiceCategory::create(['category_name' => 'Network Services']);
    ServiceType::create(['category_id' => $network->id, 'service_name' => 'Network Connection']);

    $response = $this->actingAs($student)->get(route('requests.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('requests/create')
        ->where('isStudent', true)
        ->has('categories', 1)
        ->where('categories.0.category_name', 'Information System Services')
        ->has('categories.0.service_types', 2)
        ->where(
            'categories.0.service_types',
            fn ($types) => $types->pluck('service_name')->sort()->values()->all() === ['E-mail', 'Microsoft 365'],
        ),
    );
});

test('student can submit an email request', function () {
    $student = srStudent();
    srInformationServices();
    $email = ServiceType::where('service_name', 'E-mail')->firstOrFail();

    $response = $this->actingAs($student)->post(route('requests.store'), [
        'problem_description' => 'Need an account for my research class.',
        'services' => [
            ['service_type_id' => $email->id, 'quantity' => 1],
        ],
    ]);

    $response->assertRedirect(route('requests.index'));
    $response->assertSessionHas('status');

    $this->assertDatabaseHas('service_requests', [
        'user_id' => $student->id,
        'problem_description' => 'Need an account for my research class.',
        'request_status' => 'pending',
    ]);
});

test('student cannot submit requests outside email and Microsoft 365', function () {
    $student = srStudent();
    $network = ServiceCategory::create(['category_name' => 'Network Services']);
    $type = ServiceType::create(['category_id' => $network->id, 'service_name' => 'Network Connection']);

    $response = $this->actingAs($student)->post(route('requests.store'), [
        'problem_description' => 'Please fix the lab network.',
        'services' => [
            ['service_type_id' => $type->id, 'quantity' => 1],
        ],
    ]);

    $response->assertSessionHasErrors('services.0.service_type_id');
    $this->assertDatabaseCount('service_requests', 0);
});

test('faculty create form still offers every service type', function () {
    $faculty = srFaculty();
    srInformationServices();

    $response = $this->actingAs($faculty)->get(route('requests.create'));

    $response->assertOk();
    $response->assertInertia(fn (Assert $page) => $page
        ->component('requests/create')
        ->where('isStudent', false)
        ->has('categories', 1)
        ->has('categories.0.service_types', 3),
    );
});

test('approving a pending request creates a job order and queues the approval email', function () {
    Mail::fake();

    $admin = srAdmin();
    $student = srStudent();
    $serviceRequest = ServiceRequest::create([
        'user_id' => $student->id,
        'problem_description' => 'Please create my email account.',
        'request_status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'approved',
            'priority_level' => 'medium',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($serviceRequest->fresh()->request_status)->toBe('approved');
    expect($serviceRequest->jobOrders()->count())->toBe(1);

    Mail::assertQueued(ServiceRequestApproved::class, function (ServiceRequestApproved $mail) use ($student, $serviceRequest) {
        return $mail->requesterName === $student->name
            && $mail->serviceRequestId === $serviceRequest->id;
    });
});

test('approving a pending request requires a priority level', function () {
    $admin = srAdmin();
    $student = srStudent();
    $serviceRequest = ServiceRequest::create([
        'user_id' => $student->id,
        'problem_description' => 'Please create my email account.',
        'request_status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'approved',
        ])
        ->assertSessionHasErrors('priority_level');

    expect($serviceRequest->fresh()->request_status)->toBe('pending');

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'approved',
            'priority_level' => 'urgent',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($serviceRequest->fresh()->priority_level)->toBe('urgent');
});

test('rejecting a pending request queues the rejection email', function () {
    Mail::fake();

    $admin = srAdmin();
    $faculty = srFaculty();
    $serviceRequest = ServiceRequest::create([
        'user_id' => $faculty->id,
        'problem_description' => 'Please replace the projector.',
        'request_status' => 'pending',
    ]);

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'rejected',
            'rejection_reason' => 'Budget not available.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    Mail::assertQueued(ServiceRequestRejected::class, function (ServiceRequestRejected $mail) use ($serviceRequest) {
        return $mail->serviceRequestId === $serviceRequest->id
            && $mail->rejectionReason === 'Budget not available.';
    });
});

test('a service request can be submitted with attachments', function () {
    Storage::fake('public');

    $faculty = srFaculty();
    $type = srServiceType();

    $response = $this->actingAs($faculty)->post(route('requests.store'), [
        ...srPayload($faculty, $type),
        'attachments' => [
            UploadedFile::fake()->create('diagnostic.pdf', 120, 'application/pdf'),
            UploadedFile::fake()->create('photo.jpg', 80, 'image/jpeg'),
        ],
    ]);

    $response->assertRedirect(route('requests.index'));
    $response->assertSessionHasNoErrors();

    $serviceRequest = ServiceRequest::query()->latest('id')->firstOrFail();
    $attachments = $serviceRequest->attachments;

    expect($attachments)->toHaveCount(2);

    foreach ($attachments as $attachment) {
        Storage::disk('public')->assertExists($attachment->file_path);
    }

    expect($attachments->pluck('file_name')->all())
        ->toContain('diagnostic.pdf')
        ->toContain('photo.jpg');
});

test('attachments reject unsupported file types', function () {
    Storage::fake('public');

    $faculty = srFaculty();
    $type = srServiceType();

    $this->actingAs($faculty)
        ->post(route('requests.store'), [
            ...srPayload($faculty, $type),
            'attachments' => [
                UploadedFile::fake()->create('payload.exe', 20, 'application/octet-stream'),
            ],
        ])
        ->assertSessionHasErrors('attachments.0');

    $this->assertDatabaseCount('service_requests', 0);
});

test('requesters and admins can download attachments', function () {
    Storage::fake('public');

    $owner = srFaculty();
    $other = srFaculty();
    $admin = srAdmin();

    $serviceRequest = ServiceRequest::create([
        'user_id' => $owner->id,
        'problem_description' => 'Printer jam.',
        'request_status' => 'pending',
    ]);

    Storage::disk('public')->put(
        "attachments/{$serviceRequest->id}/report.pdf",
        'file contents',
    );

    $attachment = Attachment::create([
        'request_id' => $serviceRequest->id,
        'file_name' => 'report.pdf',
        'file_path' => "attachments/{$serviceRequest->id}/report.pdf",
        'uploaded_at' => now(),
    ]);

    $this->actingAs($owner)
        ->get(route('attachments.download', $attachment))
        ->assertOk();

    $this->actingAs($admin)
        ->get(route('attachments.download', $attachment))
        ->assertOk();

    $this->actingAs($other)
        ->get(route('attachments.download', $attachment))
        ->assertForbidden();
});

test('faculty cannot view another users service request', function () {
    $faculty = srFaculty();
    $other = srFaculty();

    $serviceRequest = ServiceRequest::create([
        'user_id' => $other->id,
        'problem_description' => 'Not yours.',
        'request_status' => 'pending',
    ]);

    $this->actingAs($faculty)
        ->get(route('requests.show', $serviceRequest))
        ->assertForbidden();
});

test('requester can see the assigned technician on the request page', function () {
    $student = srStudent();
    $admin = srAdmin();

    $technician = User::factory()->create([
        'role_id' => $admin->role_id,
        'name' => 'Maria Santos',
        'expertise' => 'Hardware repair',
        'contact_no' => '09171234567',
    ]);

    $serviceRequest = ServiceRequest::create([
        'user_id' => $student->id,
        'problem_description' => 'Projector not turning on.',
        'request_status' => 'approved',
    ]);

    $serviceRequest->jobOrders()->create([
        'status' => 'in_progress',
        'assigned_to' => $technician->id,
        'date_assigned' => now(),
    ]);

    $this->actingAs($student)
        ->get(route('requests.show', $serviceRequest))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('requests/show')
            ->where('jobOrder.status', 'in_progress')
            ->where('jobOrder.technician.name', 'Maria Santos')
            ->where('jobOrder.technician.expertise', 'Hardware repair')
            ->where('jobOrder.technician.contact_no', '09171234567'),
        );
});

test('request page shows a pending assignment state before a technician is assigned', function () {
    $student = srStudent();

    $serviceRequest = ServiceRequest::create([
        'user_id' => $student->id,
        'problem_description' => 'Printer is offline.',
        'request_status' => 'approved',
    ]);

    $serviceRequest->jobOrders()->create([
        'status' => 'open',
    ]);

    $this->actingAs($student)
        ->get(route('requests.show', $serviceRequest))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('requests/show')
            ->where('jobOrder.status', 'open')
            ->where('jobOrder.technician', null),
        );
});

test('requester can view technician responses on the request page', function () {
    $student = srStudent();
    $admin = srAdmin();

    $technician = User::factory()->create([
        'role_id' => $admin->role_id,
        'name' => 'Maria Santos',
        'expertise' => 'Hardware repair',
    ]);

    $serviceRequest = ServiceRequest::create([
        'user_id' => $student->id,
        'problem_description' => 'Computer restarts randomly.',
        'request_status' => 'approved',
    ]);

    $jobOrder = $serviceRequest->jobOrders()->create([
        'status' => 'in_progress',
        'assigned_to' => $technician->id,
        'date_assigned' => now(),
    ]);

    $jobOrder->technicianResponses()->create([
        'technician_id' => $technician->id,
        'response_report' => 'Replaced the faulty power supply unit.',
        'response_type' => 'resolution',
        'date_responded' => now(),
        'date_resolved' => now(),
        'time_spent_minutes' => 45,
    ]);

    $this->actingAs($student)
        ->get(route('requests.show', $serviceRequest))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('requests/show')
            ->has('jobOrder.technician_responses', 1)
            ->where('jobOrder.technician_responses.0.response_report', 'Replaced the faulty power supply unit.')
            ->where('jobOrder.technician_responses.0.response_type', 'resolution')
            ->where('jobOrder.technician_responses.0.time_spent_minutes', 45)
            ->where('jobOrder.technician_responses.0.technician.name', 'Maria Santos'),
        );
});

test('status messages are shared for the global toast notification', function () {
    $admin = srAdmin();
    $type = srServiceType();

    $this->actingAs($admin)
        ->post(route('requests.store'), srPayload($admin, $type))
        ->assertRedirect(route('requests.index'));

    $this->actingAs($admin)
        ->get(route('requests.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.status', 'Service request submitted successfully.'),
        );
});

test('admin can request missing information and requester can resubmit', function () {
    Mail::fake();
    Storage::fake('public');

    $admin = srAdmin();
    $student = srStudent();
    srInformationServices();
    $emailType = ServiceType::where('service_name', 'E-mail')->firstOrFail();

    $serviceRequest = ServiceRequest::create([
        'user_id' => $student->id,
        'problem_description' => 'Need USTP email access.',
        'request_status' => 'pending',
    ]);
    $serviceRequest->requestServices()->create([
        'service_type_id' => $emailType->id,
        'quantity' => 1,
    ]);

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'needs_info',
        ])
        ->assertSessionHasErrors('info_requested_note');

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'needs_info',
            'info_requested_note' => 'Please indicate your student ID and attach your enrollment proof.',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($serviceRequest->fresh()->request_status)->toBe('needs_info')
        ->and($serviceRequest->fresh()->info_requested_note)->toBe('Please indicate your student ID and attach your enrollment proof.');

    Mail::assertQueued(ServiceRequestNeedsInfo::class, function (ServiceRequestNeedsInfo $mail) use ($serviceRequest) {
        return $mail->serviceRequestId === $serviceRequest->id
            && str_contains($mail->infoRequestedNote, 'enrollment proof');
    });

    $otherStudent = srStudent();
    $this->actingAs($otherStudent)
        ->post(route('requests.resubmit', $serviceRequest), [
            'problem_description' => 'Hijack attempt',
        ])
        ->assertForbidden();

    $this->actingAs($student)
        ->post(route('requests.resubmit', $serviceRequest), [
            'problem_description' => 'Need USTP email access for BSIT 3A, Student ID 2023300123.',
            'location' => 'IT Building',
            'contact_details' => '09171234567',
            'attachments' => [
                UploadedFile::fake()->create('cor.pdf', 80, 'application/pdf'),
            ],
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $updated = $serviceRequest->fresh();

    expect($updated->request_status)->toBe('pending')
        ->and($updated->info_requested_note)->toBeNull()
        ->and($updated->problem_description)->toContain('2023300123')
        ->and($updated->attachments()->count())->toBe(1);

    $this->assertDatabaseHas('notifications', [
        'user_id' => $admin->id,
        'notification_type' => 'service_request',
        'link' => '/requests/'.$serviceRequest->id,
    ]);

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'needs_info',
            'info_requested_note' => 'Clarify enrollment term.',
        ])
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->put(route('requests.update', $serviceRequest), [
            'request_status' => 'rejected',
            'rejection_reason' => 'Duplicate request.',
        ])
        ->assertSessionHasNoErrors();

    expect($serviceRequest->fresh()->request_status)->toBe('rejected')
        ->and($serviceRequest->fresh()->info_requested_note)->toBeNull()
        ->and($serviceRequest->fresh()->info_requested_at)->toBeNull();
});
