<?php

namespace App\Http\Controllers;

use App\Mail\ServiceRequestApproved;
use App\Mail\ServiceRequestNeedsInfo;
use App\Mail\ServiceRequestRejected;
use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest as ServiceRequestModel;
use App\Models\ServiceType;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\PrioritizationService;
use App\Services\SlaService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class ServiceRequestController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $isAdmin = $user->role->role_name === 'ict_admin';

        $query = ServiceRequestModel::with(['user', 'requestServices.serviceType.category']);

        if (! $isAdmin) {
            $query->where('user_id', $user->id);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id', 'like', "%{$search}%")
                    ->orWhere('problem_description', 'like', "%{$search}%")
                    ->orWhereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('requestServices.serviceType', fn ($q) => $q->where('service_name', 'like', "%{$search}%"));
            });
        }

        $sort = $request->input('sort', 'status');
        if ($sort === 'oldest') {
            $query->oldest();
        } elseif ($sort === 'newest') {
            $query->latest();
        } else {
            $query->orderByRaw("CASE WHEN request_status = 'needs_info' THEN 1 WHEN request_status = 'pending' THEN 2 WHEN request_status = 'approved' THEN 3 WHEN request_status = 'rejected' THEN 4 WHEN request_status = 'completed' THEN 5 ELSE 6 END ASC")
                ->orderByRaw(PrioritizationService::priorityRankExpression())
                ->oldest('date_requested');
        }

        return Inertia::render($isAdmin ? 'requests/index' : 'requests/my-requests', [
            'requests' => $query->paginate(25)->withQueryString(),
            'isAdmin' => $isAdmin,
            'filters' => $request->only(['search', 'sort']),
        ]);
    }

    /**
     * Display the queue of service requests waiting for review.
     */
    public function approvals()
    {
        abort_unless(Auth::user()->role->role_name === 'ict_admin', 403);

        $requests = ServiceRequestModel::with(['user', 'requestServices.serviceType.category'])
            ->where('request_status', 'pending')
            ->orderByRaw(PrioritizationService::priorityRankExpression())
            ->oldest('date_requested')
            ->get();

        $summary = ServiceRequestModel::query()->toBase()
            ->selectRaw('COALESCE(SUM(CASE WHEN DATE(date_requested) = ? THEN 1 ELSE 0 END), 0) as today', [today()->toDateString()])
            ->selectRaw("COALESCE(SUM(CASE WHEN request_status = 'approved' THEN 1 ELSE 0 END), 0) as approved")
            ->selectRaw("COALESCE(SUM(CASE WHEN request_status = 'rejected' THEN 1 ELSE 0 END), 0) as rejected")
            ->selectRaw("COALESCE(SUM(CASE WHEN request_status = 'needs_info' THEN 1 ELSE 0 END), 0) as needs_info")
            ->first();

        return Inertia::render('requests/approvals', [
            'requests' => $requests,
            'stats' => [
                'pending' => $requests->count(),
                'today' => (int) ($summary->today ?? 0),
                'approved' => (int) ($summary->approved ?? 0),
                'rejected' => (int) ($summary->rejected ?? 0),
                'needs_info' => (int) ($summary->needs_info ?? 0),
            ],
            'slaReference' => SystemSetting::slaReference(),
        ]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $isStudent = Auth::user()->role->role_name === 'student';

        $categories = ServiceCategory::query()
            ->when(
                $isStudent,
                fn ($query) => $query
                    ->where('category_name', 'Information System Services')
                    ->with(['serviceTypes' => fn ($types) => $types->whereIn('service_name', ['E-mail', 'Microsoft 365'])]),
                fn ($query) => $query->with('serviceTypes'),
            )
            ->get();

        return Inertia::render('requests/create', [
            'categories' => $categories,
            'isStudent' => $isStudent,
            'slaReference' => SystemSetting::slaReference(),
        ]);
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $isStudent = Auth::user()->role->role_name === 'student';

        $serviceTypeIdRules = ['required', 'exists:service_types,id'];
        $messages = [];

        if ($isStudent) {
            $serviceTypeIdRules = ['required', Rule::in($this->studentAllowedServiceTypeIds())];
            $messages['problem_description.required'] = 'The purpose field is required.';
        }

        $validated = $request->validate([
            'problem_description' => ['required', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'contact_details' => ['nullable', 'string', 'max:255'],
            'services' => ['required', 'array', 'min:1'],
            'services.*.service_type_id' => $serviceTypeIdRules,
            'services.*.specification' => ['nullable', 'string'],
            'services.*.quantity' => ['required', 'integer', 'min:1'],
            'services.*.action_type' => ['nullable', 'string'],
            'attachments' => ['nullable', 'array', 'max:5'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:5120'],
        ], $messages);

        $serviceRequest = ServiceRequestModel::create([
            'user_id' => Auth::id(),
            'problem_description' => $validated['problem_description'],
            'location' => $validated['location'] ?? null,
            'contact_details' => $validated['contact_details'] ?? null,
            'request_status' => 'pending',
            'date_requested' => now(),
        ]);

        foreach ($validated['services'] as $service) {
            $serviceRequest->requestServices()->create($service);
        }

        $serviceRequest->load('requestServices.serviceType');
        $serviceRequest->update([
            'priority_level' => PrioritizationService::determinePriority($serviceRequest),
        ]);

        foreach ($request->file('attachments', []) as $file) {
            $serviceRequest->attachments()->create([
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $file->store('attachments/'.$serviceRequest->id, 'public'),
                'uploaded_at' => now(),
            ]);
        }

        return redirect()->route('requests.index')
            ->with('status', 'Service request submitted successfully.');
    }

    /**
     * Service type IDs a student account is allowed to request.
     *
     * @return Collection<int, int>
     */
    private function studentAllowedServiceTypeIds()
    {
        return ServiceType::query()
            ->whereIn('service_name', ['E-mail', 'Microsoft 365'])
            ->whereHas('category', fn ($query) => $query->where('category_name', 'Information System Services'))
            ->pluck('id');
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        $serviceRequest = ServiceRequestModel::with([
            'user',
            'requestServices.serviceType.category',
            'attachments',
            'jobOrders.technician',
            'jobOrders.technicianResponses.technician',
        ])->findOrFail($id);

        abort_unless(
            Auth::user()->role->role_name === 'ict_admin' || $serviceRequest->user_id === Auth::id(),
            403,
            'You can only view your own service requests.',
        );

        $jobOrder = $serviceRequest->jobOrders->sortByDesc('id')->first();
        $technician = $jobOrder?->technician;

        $serviceRequest->unsetRelation('jobOrders');

        return Inertia::render('requests/show', [
            'request' => $serviceRequest,
            'isAdmin' => Auth::user()->role->role_name === 'ict_admin',
            'isRequester' => $serviceRequest->user_id === Auth::id(),
            'isStudent' => Auth::user()->role->role_name === 'student',
            'slaReference' => SystemSetting::slaReference(),
            'jobOrder' => $jobOrder ? [
                'id' => $jobOrder->id,
                'job_order_number' => $jobOrder->job_order_number,
                'status' => $jobOrder->status,
                'date_assigned' => $jobOrder->date_assigned?->toISOString(),
                'date_in_progress' => $jobOrder->date_in_progress?->toISOString(),
                'date_completed' => $jobOrder->date_completed?->toISOString(),
                'technician' => $technician ? [
                    'name' => $technician->name,
                    'department' => $technician->department,
                    'position' => $technician->position,
                    'expertise' => $technician->expertise,
                    'contact_no' => $technician->contact_no,
                    'email' => str_ends_with((string) $technician->email, '@no-login.local')
                        ? null
                        : $technician->email,
                ] : null,
                'technician_responses' => $jobOrder->technicianResponses
                    ->sortBy('date_responded')
                    ->values()
                    ->map(fn ($response) => [
                        'id' => $response->id,
                        'response_type' => $response->response_type ?? 'progress',
                        'response_report' => $response->response_report,
                        'time_spent_minutes' => $response->time_spent_minutes,
                        'date_responded' => $response->date_responded?->toISOString(),
                        'date_resolved' => $response->date_resolved?->toISOString(),
                        'technician' => [
                            'name' => $response->technician?->name ?? 'ICT Technician',
                        ],
                    ]),
            ] : null,
        ]);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $user = Auth::user();

        if ($user->role->role_name !== 'ict_admin') {
            abort(403, 'Only the ICT Administrator can review service requests.');
        }

        $validated = $request->validate([
            'request_status' => ['required', 'in:pending,needs_info,approved,rejected,completed'],
            'priority_level' => ['nullable', 'required_if:request_status,approved', 'in:low,medium,high,urgent'],
            'rejection_reason' => ['nullable', 'string'],
            'info_requested_note' => ['nullable', 'required_if:request_status,needs_info', 'string', 'max:2000'],
        ]);

        $serviceRequest = ServiceRequestModel::findOrFail($id);
        $wasReviewable = in_array($serviceRequest->request_status, ['pending', 'needs_info'], true);
        $wasPending = $serviceRequest->request_status === 'pending';

        $updateData = $validated;

        if ($wasReviewable && $validated['request_status'] === 'approved') {
            $updateData['approved_by'] = $user->id;
            $updateData['date_approved'] = now();
            $updateData['sla_deadline'] = SlaService::calculateResponseDeadline($serviceRequest);
            $updateData['sla_status'] = 'on_track';
            $updateData['info_requested_note'] = null;
            $updateData['info_requested_at'] = null;
        }

        if ($wasReviewable && $validated['request_status'] === 'rejected') {
            $updateData['approved_by'] = $user->id;
            $updateData['date_approved'] = now();
            $updateData['info_requested_note'] = null;
            $updateData['info_requested_at'] = null;
        }

        if ($wasReviewable && $validated['request_status'] === 'needs_info') {
            $updateData['info_requested_at'] = now();
        }

        $original = $serviceRequest->only(['request_status', 'priority_level']);

        $serviceRequest->update($updateData);

        if ($wasReviewable && $validated['request_status'] === 'approved') {
            $serviceRequest->jobOrders()->create([
                'status' => 'open',
                'date_assigned' => null,
                'priority_level' => $validated['priority_level'] ?? null,
            ]);
        }

        if ($wasReviewable && in_array($validated['request_status'], ['approved', 'rejected', 'needs_info'], true)) {
            $note = $validated['info_requested_note'] ?? '';
            $message = $validated['request_status'] === 'needs_info'
                ? "Your service request #{$serviceRequest->form_number} needs additional information: {$note}"
                : "Your service request #{$serviceRequest->form_number} has been {$validated['request_status']}.";

            Notification::create([
                'user_id' => $serviceRequest->user_id,
                'message' => $message,
                'notification_type' => 'service_request',
                'link' => '/requests/'.$serviceRequest->id,
                'notification_status' => 'unread',
            ]);

            if ($validated['request_status'] === 'approved') {
                Mail::to($serviceRequest->user->email)->queue(
                    new ServiceRequestApproved($serviceRequest->user->name, $serviceRequest->id)
                );
            } elseif ($validated['request_status'] === 'needs_info') {
                Mail::to($serviceRequest->user->email)->queue(
                    new ServiceRequestNeedsInfo($serviceRequest->user->name, $serviceRequest->id, $note)
                );
            } else {
                Mail::to($serviceRequest->user->email)->queue(
                    new ServiceRequestRejected($serviceRequest->user->name, $serviceRequest->id, $validated['rejection_reason'] ?? null)
                );
            }
        }

        AuditLog::record(
            "Set request status to {$validated['request_status']}",
            'service_requests',
            $serviceRequest->id,
            null,
            $original,
            $serviceRequest->only(array_keys($original)),
        );

        return redirect()->back()->with('status', 'Request updated successfully.');
    }

    /**
     * Allow the original requester to supply missing details and resubmit.
     */
    public function resubmit(Request $request, ServiceRequestModel $serviceRequest)
    {
        abort_unless(
            $serviceRequest->user_id === Auth::id(),
            403,
            'You can only resubmit your own service requests.',
        );

        abort_unless(
            $serviceRequest->request_status === 'needs_info',
            422,
            'Only service requests awaiting additional information can be resubmitted.',
        );

        $existingAttachmentCount = $serviceRequest->attachments()->count();
        $remainingAttachmentSlots = max(0, 5 - $existingAttachmentCount);

        $messages = [];
        if (Auth::user()->role->role_name === 'student') {
            $messages['problem_description.required'] = 'The purpose field is required.';
        }

        $validated = $request->validate([
            'problem_description' => ['required', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'contact_details' => ['nullable', 'string', 'max:255'],
            'attachments' => ['nullable', 'array', 'max:'.$remainingAttachmentSlots],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,xls,xlsx', 'max:5120'],
        ], $messages);

        $original = $serviceRequest->only(['request_status', 'problem_description', 'info_requested_note']);

        $serviceRequest->load('requestServices.serviceType');
        $serviceRequest->update([
            'problem_description' => $validated['problem_description'],
            'location' => $validated['location'] ?? null,
            'contact_details' => $validated['contact_details'] ?? null,
            'request_status' => 'pending',
            'info_requested_note' => null,
            'info_requested_at' => null,
        ]);

        $serviceRequest->update([
            'priority_level' => PrioritizationService::determinePriority($serviceRequest),
        ]);

        foreach ($request->file('attachments', []) as $file) {
            $serviceRequest->attachments()->create([
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $file->store('attachments/'.$serviceRequest->id, 'public'),
                'uploaded_at' => now(),
            ]);
        }

        User::whereHas('role', fn ($query) => $query->where('role_name', 'ict_admin'))
            ->where('is_technician', false)
            ->each(function (User $admin) use ($serviceRequest): void {
                Notification::create([
                    'user_id' => $admin->id,
                    'message' => Auth::user()->name." updated and resubmitted service request #{$serviceRequest->form_number}.",
                    'notification_type' => 'service_request',
                    'link' => '/requests/'.$serviceRequest->id,
                    'notification_status' => 'unread',
                ]);
            });

        AuditLog::record(
            'Resubmitted service request with updated information',
            'service_requests',
            $serviceRequest->id,
            null,
            $original,
            $serviceRequest->only(['request_status', 'problem_description', 'info_requested_note']),
        );

        return redirect()->back()->with('status', 'Service request updated and resubmitted for review.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }
}
