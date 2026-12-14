<?php

use App\Models\Campus;
use App\Models\Department;
use App\Models\IctServiceType;
use App\Models\InventoryItem;
use App\Models\JobRequest;
use App\Models\JobRequestAttachment;
use App\Models\Role;
use App\Models\User;
use App\Services\IctSupport\JobRequestWorkflowService;
use App\Services\IctSupport\PriorityEvaluationService;
use Database\Seeders\DpmSettingsSeeder;
use Database\Seeders\IctServiceCatalogSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function portalUser(string $roleName, array $attributes = []): User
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

test('job request form renders with role-appropriate catalog, campuses, departments, and inventory', function () {
    $campus = Campus::firstOrCreate(['code' => 'BALUBAL'], ['name' => 'Balubal', 'is_active' => true, 'is_default' => true]);
    $department = Department::firstOrCreate(['name' => 'IT Department']);
    $faculty = portalUser('faculty', ['campus_id' => $campus->id, 'contact_no' => '09171234567']);
    $faculty->facultyProfile()->create(['department_id' => $department->id, 'employment_type' => 'teaching']);

    InventoryItem::factory()->create(['item_name' => 'Dell OptiPlex 7090', 'status' => 'active', 'condition' => 'working']);

    $this->actingAs($faculty)
        ->get(route('ict-support.requests.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/requests/create')
            ->where('isStudent', false)
            ->where('defaults.requester_name', $faculty->name)
            ->where('defaults.requester_contact', '09171234567')
            ->where('defaults.campus_id', $campus->id)
            ->where('defaults.department_id', $department->id)
            ->has('categories', 4)
            ->has('inventoryItems', 1)
            ->where('dpmMetadata.doc_code', 'FM-USTP-ICT-001')
        );

    $student = portalUser('student');

    $this->actingAs($student)
        ->get(route('ict-support.requests.create'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/requests/create')
            ->where('isStudent', true)
            ->has('categories', 1)
            ->has('categories.0.service_types', 2)
            ->has('inventoryItems', 0)
        );
});

test('job request submission validates required fields and attachments', function () {
    $faculty = portalUser('faculty');
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();

    $this->actingAs($faculty)
        ->post(route('ict-support.requests.store'), [])
        ->assertSessionHasErrors(['problem_description', 'services']);

    $invalidAttachment = UploadedFile::fake()->create('script.exe', 100, 'application/x-msdownload');

    $this->actingAs($faculty)
        ->post(route('ict-support.requests.store'), [
            'problem_description' => 'Need USTP email setup assistance.',
            'services' => [
                ['service_type_id' => $emailType->id, 'quantity' => 1],
            ],
            'attachments' => [$invalidAttachment],
        ])
        ->assertSessionHasErrors(['attachments.0']);

    $oversized = UploadedFile::fake()->create('huge.pdf', 6000, 'application/pdf');

    $this->actingAs($faculty)
        ->post(route('ict-support.requests.store'), [
            'problem_description' => 'Need USTP email setup assistance.',
            'services' => [
                ['service_type_id' => $emailType->id, 'quantity' => 1],
            ],
            'attachments' => [$oversized],
        ])
        ->assertSessionHasErrors(['attachments.0']);
});

test('job request submission creates request, links inventory, stores attachments, and redirects to details', function () {
    $faculty = portalUser('faculty');
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();
    $item = InventoryItem::factory()->create(['status' => 'active', 'condition' => 'working']);
    $file = UploadedFile::fake()->create('error-photo.png', 256, 'image/png');

    $response = $this->actingAs($faculty)->post(route('ict-support.requests.store'), [
        'location' => 'Faculty Room B',
        'requester_contact' => '09998887777',
        'problem_description' => 'Workstation computer will not turn on during morning lab.',
        'affects_entire_department' => false,
        'is_urgent' => true,
        'remote_support_requested' => true,
        'remote_support_permitted' => true,
        'services' => [
            ['service_type_id' => $hardwareType->id, 'action_requested' => 'Repair', 'quantity' => 1],
        ],
        'items' => [
            ['inventory_item_id' => $item->id, 'reported_issue' => 'No power LED'],
        ],
        'attachments' => [$file],
    ]);

    $created = JobRequest::latest('id')->firstOrFail();

    $response->assertRedirect(route('ict-support.requests.show', $created));

    expect($created->requester_id)->toBe($faculty->id)
        ->and($created->form_number)->toStartWith('JRF-')
        ->and($created->is_repair_request)->toBeTrue()
        ->and($created->remote_support_permitted)->toBeTrue()
        ->and($created->items()->count())->toBe(1)
        ->and($created->attachments()->count())->toBe(1);

    $attachment = $created->attachments()->firstOrFail();
    Storage::disk('local')->assertExists($attachment->file_path);
});

test('my job requests page scopes visibility, supports search and filters, and respects cancel policy', function () {
    $faculty = portalUser('faculty');
    $other = portalUser('faculty');
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();

    $workflow = app(JobRequestWorkflowService::class);
    $mineOne = $workflow->submit($faculty, [
        'problem_description' => 'Reset institutional email password.',
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
    ]);
    $mineTwo = $workflow->submit($faculty, [
        'problem_description' => 'Monitor backlight flickering.',
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 1]],
    ]);
    $otherRequest = $workflow->submit($other, [
        'problem_description' => 'Another faculty request that should stay private.',
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
    ]);

    $this->actingAs($faculty)
        ->get(route('ict-support.requests.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/requests/index')
            ->has('requests.data', 2)
            ->where('requests.data.0.can.cancel', false)
        );

    $this->actingAs($faculty)
        ->get(route('ict-support.requests.index', [
            'search' => $mineOne->form_number,
            'category_id' => $emailType->category_id,
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('requests.data', 1)
            ->where('requests.data.0.id', $mineOne->id)
        );

    $this->actingAs($faculty)
        ->get(route('ict-support.requests.index', ['search' => $otherRequest->form_number]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('requests.data', 0));
});

test('job request detail enforces authorization, secure attachment download, resubmit, and remote consent', function () {
    $coordinator = portalUser('ict_admin', [
        'ict_authority_level' => 'coordinator',
        'position' => 'Head, TSU',
    ]);
    $requester = portalUser('faculty');
    $stranger = portalUser('faculty');
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();

    Storage::disk('local')->put('job-request-attachments/test.txt', 'diagnostic log');

    $workflow = app(JobRequestWorkflowService::class);
    $jobRequest = $workflow->submit($requester, [
        'problem_description' => 'Cannot sign in to institutional email.',
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
        'attachments' => [
            ['original_name' => 'test.txt', 'file_path' => 'job-request-attachments/test.txt', 'mime_type' => 'text/plain', 'file_size' => 14],
        ],
    ]);

    /** @var JobRequestAttachment $attachment */
    $attachment = $jobRequest->attachments()->firstOrFail();

    // Unrelated user is blocked from detail view and attachment download.
    $this->actingAs($stranger)
        ->get(route('ict-support.requests.show', $jobRequest))
        ->assertForbidden();

    $this->actingAs($stranger)
        ->get(route('ict-support.requests.attachments.download', [$jobRequest, $attachment]))
        ->assertForbidden();

    // Requester views details without seeing internal pre-evaluation suggestion, downloads attachment, toggles consent, and resubmits.
    $this->actingAs($requester)
        ->get(route('ict-support.requests.show', $jobRequest))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/requests/show')
            ->where('jobRequest.id', $jobRequest->id)
            ->where('jobRequest.suggested_priority', null)
            ->where('can.grantRemoteSupport', true)
            ->where('can.evaluatePriority', false)
        );

    $this->actingAs($requester)
        ->get(route('ict-support.requests.attachments.download', [$jobRequest, $attachment]))
        ->assertOk();

    $this->actingAs($requester)
        ->patch(route('ict-support.requests.remote-permission', $jobRequest), [
            'remote_support_permitted' => true,
        ])
        ->assertRedirect(route('ict-support.requests.show', $jobRequest));

    expect($jobRequest->fresh()->remote_support_permitted)->toBeTrue();

    $workflow->requestMoreInfo($jobRequest->fresh(), $coordinator, 'Please provide alternate contact.');

    $this->actingAs($requester)
        ->post(route('ict-support.requests.resubmit', $jobRequest), [
            'problem_description' => 'Cannot sign in to email; updated contact attached.',
            'requester_contact' => '09123456789',
        ])
        ->assertRedirect(route('ict-support.requests.show', $jobRequest));

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_INCOMING);
});

test('incoming requests page is restricted to authorized ict personnel and supports intake actions', function () {
    $coordinator = portalUser('ict_admin', [
        'ict_authority_level' => 'coordinator',
        'position' => 'Head, TSU',
    ]);
    $faculty = portalUser('faculty');
    $student = portalUser('student');
    $designatedTech = portalUser('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $emailType = IctServiceType::where('name', 'E-mail')->firstOrFail();

    $jobRequest = app(JobRequestWorkflowService::class)->submit($faculty, [
        'problem_description' => 'Urgent mailbox lockout.',
        'is_urgent' => true,
        'services' => [['service_type_id' => $emailType->id, 'quantity' => 1]],
    ]);

    foreach ([$student, $faculty, $designatedTech] as $unauthorizedUser) {
        $this->actingAs($unauthorizedUser)
            ->get(route('ict-support.incoming.index'))
            ->assertForbidden();
    }

    $this->actingAs($coordinator)
        ->get(route('ict-support.incoming.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/incoming')
            ->has('requests.data', 1)
            ->where('stats.incoming', 1)
            ->where('stats.urgent', 1)
        );

    $this->actingAs($coordinator)
        ->post(route('ict-support.incoming.acknowledge', $jobRequest))
        ->assertRedirect();

    expect($jobRequest->fresh()->responded_at)->not->toBeNull();

    $this->actingAs($coordinator)
        ->post(route('ict-support.incoming.request-info', $jobRequest), [
            'info_requested_note' => 'Provide screenshot of login error.',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_NEEDS_INFO);

    $this->actingAs($coordinator)
        ->post(route('ict-support.incoming.reject', $jobRequest), [
            'rejection_reason' => 'Duplicate ticket already resolved.',
        ])
        ->assertRedirect();

    expect($jobRequest->fresh()->status)->toBe(JobRequest::STATUS_REJECTED);
});

test('priority evaluation page enforces coordinator policy and records evaluation via workflow service', function () {
    $coordinator = portalUser('ict_admin', [
        'ict_authority_level' => 'coordinator',
        'position' => 'Head, TSU',
    ]);
    $restrictedStaffAdmin = portalUser('ict_admin', ['ict_authority_level' => 'staff']);
    $faculty = portalUser('faculty');
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();

    $jobRequest = app(JobRequestWorkflowService::class)->submit($faculty, [
        'problem_description' => 'All computers in Registrar department have no network access.',
        'affects_entire_department' => true,
        'services' => [['service_type_id' => $hardwareType->id, 'quantity' => 2]],
    ]);

    foreach ([$faculty, $restrictedStaffAdmin] as $unauthorizedUser) {
        $this->actingAs($unauthorizedUser)
            ->get(route('ict-support.priority-evaluation.index'))
            ->assertForbidden();

        $this->actingAs($unauthorizedUser)
            ->post(route('ict-support.priority-evaluation.evaluate', $jobRequest), [
                'priority_level' => JobRequest::PRIORITY_HIGH,
                'priority_basis' => 'Unauthorized attempt',
            ])
            ->assertForbidden();
    }

    $this->actingAs($coordinator)
        ->get(route('ict-support.priority-evaluation.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('ict-support/priority-evaluation')
            ->has('requests.data', 1)
            ->where('requests.data.0.suggested_priority', JobRequest::PRIORITY_HIGH)
        );

    $this->actingAs($coordinator)
        ->post(route('ict-support.priority-evaluation.evaluate', $jobRequest), [
            'priority_level' => JobRequest::PRIORITY_URGENT,
            'priority_basis' => 'Department-wide registrar outage blocking enrollment operations.',
            'is_urgent' => true,
            'affects_entire_department' => true,
            'estimated_downtime_days' => 6,
        ])
        ->assertRedirect(route('ict-support.priority-evaluation.index', ['request' => $jobRequest->id, 'status' => 'all']));

    $evaluated = $jobRequest->fresh();

    expect($evaluated->status)->toBe(JobRequest::STATUS_EVALUATED)
        ->and($evaluated->priority_level)->toBe(JobRequest::PRIORITY_URGENT)
        ->and($evaluated->evaluated_by_id)->toBe($coordinator->id)
        ->and($evaluated->needs_temp_replacement)->toBeTrue();
});

test('printable FM-USTP-ICT-001 job request form renders for authorized users and blocks unauthorized access', function () {
    $faculty = portalUser('faculty');
    $otherFaculty = portalUser('faculty');
    $student = portalUser('student');
    $assignedTech = portalUser('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true, 'expertise' => 'Network Specialist']);
    $unassignedTech = portalUser('faculty', ['employment_type' => 'non_teaching', 'is_designated_technician' => true]);
    $coordinator = portalUser('ict_admin', [
        'ict_authority_level' => 'coordinator',
        'position' => 'Head, TSU',
    ]);

    $campus = Campus::firstOrCreate(['name' => 'Balubal'], ['code' => 'BAL', 'is_active' => true]);
    $hardwareType = IctServiceType::where('name', 'Computer/Laptop')->firstOrFail();

    $workflow = app(JobRequestWorkflowService::class);

    $jobRequest = $workflow->submit($faculty, [
        'campus_id' => $campus->id,
        'problem_description' => 'Desktop workstation shuts down unexpectedly.',
        'requester_contact' => '09171234567',
        'remote_support_requested' => true,
        'remote_support_permitted' => true,
        'services' => [[
            'service_type_id' => $hardwareType->id,
            'action_requested' => 'Troubleshoot',
            'quantity' => 1,
        ]],
    ]);

    JobRequestAttachment::create([
        'job_request_id' => $jobRequest->id,
        'uploaded_by_id' => $faculty->id,
        'original_name' => 'photo.png',
        'file_path' => 'ict-support/attachments/photo.png',
        'mime_type' => 'image/png',
        'file_size' => 1024,
    ]);

    $jobRequest = app(PriorityEvaluationService::class)->evaluate($jobRequest, $coordinator, JobRequest::PRIORITY_MEDIUM, 'Standard repair');
    $jobRequest = $workflow->assignStaff($jobRequest, $coordinator, $assignedTech);
    $jobRequest = $workflow->startService($jobRequest, $assignedTech);
    $jobRequest = $workflow->completeTask($jobRequest, $assignedTech, 'Replaced overheating CPU fan.', 'Monitor thermal performance.');

    $this->get(route('ict-support.requests.print', $jobRequest))
        ->assertRedirect(route('login'));

    foreach ([$otherFaculty, $student, $unassignedTech] as $unauthorizedUser) {
        $this->actingAs($unauthorizedUser)
            ->get(route('ict-support.requests.print', $jobRequest))
            ->assertForbidden();
    }

    foreach ([$faculty, $assignedTech, $coordinator] as $authorizedUser) {
        $this->actingAs($authorizedUser)
            ->get(route('ict-support.requests.print', $jobRequest))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('ict-support/requests/print')
                ->where('jobRequest.form_number', $jobRequest->form_number)
                ->where('jobRequest.assigned_staff.name', $assignedTech->name)
                ->where('jobRequest.assigned_staff.designation', '')
                ->where('supervisor.name', $coordinator->name)
                ->where('supervisor.designation', '')
                ->where('hasAttachment', true)
                ->where('finalRemark', 'task_completed')
                ->where('dpmMetadata.doc_code', 'FM-USTP-ICT-001')
                ->has('jobRequest.services', 1)
                ->has('campuses')
            );
    }
});
