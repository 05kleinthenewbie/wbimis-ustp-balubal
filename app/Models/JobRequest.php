<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $form_number
 * @property string $doc_code
 * @property string $revision_no
 * @property string $effective_date
 * @property int $requester_id
 * @property int|null $campus_id
 * @property int|null $department_id
 * @property string|null $requester_contact
 * @property int|null $received_by_id
 * @property int|null $evaluated_by_id
 * @property int|null $assigned_staff_id
 * @property int|null $closed_by_id
 * @property string $request_channel
 * @property string|null $location
 * @property string $problem_description
 * @property bool $affects_entire_department
 * @property bool $is_repair_request
 * @property string|null $suggested_priority
 * @property string|null $priority_level
 * @property string|null $priority_basis
 * @property bool $is_urgent
 * @property string $status
 * @property string|null $info_requested_note
 * @property string|null $rejection_reason
 * @property CarbonInterface|null $requested_at
 * @property CarbonInterface|null $response_due_at
 * @property CarbonInterface|null $responded_at
 * @property CarbonInterface|null $evaluated_at
 * @property CarbonInterface|null $assigned_at
 * @property CarbonInterface|null $resolution_due_at
 * @property CarbonInterface|null $out_of_commission_since
 * @property bool $needs_temp_replacement
 * @property int|null $replacement_inventory_item_id
 * @property CarbonInterface|null $replacement_issued_at
 * @property bool $remote_support_requested
 * @property bool $remote_support_permitted
 * @property CarbonInterface|null $remote_support_permitted_at
 * @property string|null $staff_findings
 * @property string|null $recommendation
 * @property CarbonInterface|null $completed_at
 * @property bool|null $requester_verified
 * @property string|null $verification_remarks
 * @property CarbonInterface|null $verified_at
 * @property int|null $rating
 * @property string|null $feedback_comment
 * @property CarbonInterface|null $closed_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class JobRequest extends Model
{
    use SoftDeletes;

    public const STATUS_INCOMING = 'incoming';

    public const STATUS_NEEDS_INFO = 'needs_info';

    public const STATUS_EVALUATED = 'evaluated';

    public const STATUS_ASSIGNED = 'assigned';

    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_PENDING_VERIFICATION = 'pending_verification';

    public const STATUS_REOPENED = 'reopened';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_REPORT_PENDING = 'report_pending';

    public const STATUS_REPAIR_APPROVED = 'repair_approved';

    public const STATUS_CLOSED = 'closed';

    public const STATUS_REJECTED = 'rejected';

    /** @var list<string> */
    public const STATUSES = [
        self::STATUS_INCOMING,
        self::STATUS_NEEDS_INFO,
        self::STATUS_EVALUATED,
        self::STATUS_ASSIGNED,
        self::STATUS_IN_PROGRESS,
        self::STATUS_COMPLETED,
        self::STATUS_PENDING_VERIFICATION,
        self::STATUS_REOPENED,
        self::STATUS_VERIFIED,
        self::STATUS_REPORT_PENDING,
        self::STATUS_REPAIR_APPROVED,
        self::STATUS_CLOSED,
        self::STATUS_REJECTED,
    ];

    public const PRIORITY_URGENT = 'urgent';

    public const PRIORITY_HIGH = 'high';

    public const PRIORITY_MEDIUM = 'medium';

    public const PRIORITY_LOW = 'low';

    /** @var list<string> */
    public const PRIORITIES = [
        self::PRIORITY_URGENT,
        self::PRIORITY_HIGH,
        self::PRIORITY_MEDIUM,
        self::PRIORITY_LOW,
    ];

    public const CHANNEL_PORTAL = 'portal';

    public const CHANNEL_PHONE = 'phone';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_WALK_IN = 'walk_in';

    /** @var list<string> */
    public const CHANNELS = [
        self::CHANNEL_PORTAL,
        self::CHANNEL_PHONE,
        self::CHANNEL_EMAIL,
        self::CHANNEL_WALK_IN,
    ];

    protected $fillable = [
        'form_number',
        'doc_code',
        'revision_no',
        'effective_date',
        'requester_id',
        'campus_id',
        'department_id',
        'requester_contact',
        'received_by_id',
        'evaluated_by_id',
        'assigned_staff_id',
        'closed_by_id',
        'request_channel',
        'location',
        'problem_description',
        'affects_entire_department',
        'is_repair_request',
        'suggested_priority',
        'priority_level',
        'priority_basis',
        'is_urgent',
        'status',
        'info_requested_note',
        'rejection_reason',
        'requested_at',
        'response_due_at',
        'responded_at',
        'evaluated_at',
        'assigned_at',
        'resolution_due_at',
        'out_of_commission_since',
        'needs_temp_replacement',
        'replacement_inventory_item_id',
        'replacement_issued_at',
        'remote_support_requested',
        'remote_support_permitted',
        'remote_support_permitted_at',
        'staff_findings',
        'recommendation',
        'completed_at',
        'requester_verified',
        'verification_remarks',
        'verified_at',
        'rating',
        'feedback_comment',
        'closed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'affects_entire_department' => 'boolean',
            'is_repair_request' => 'boolean',
            'is_urgent' => 'boolean',
            'needs_temp_replacement' => 'boolean',
            'remote_support_requested' => 'boolean',
            'remote_support_permitted' => 'boolean',
            'requester_verified' => 'boolean',
            'rating' => 'integer',
            'requested_at' => 'datetime',
            'response_due_at' => 'datetime',
            'responded_at' => 'datetime',
            'evaluated_at' => 'datetime',
            'assigned_at' => 'datetime',
            'resolution_due_at' => 'datetime',
            'out_of_commission_since' => 'datetime',
            'replacement_issued_at' => 'datetime',
            'remote_support_permitted_at' => 'datetime',
            'completed_at' => 'datetime',
            'verified_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $jobRequest): void {
            if ($jobRequest->campus_id === null) {
                $jobRequest->campus_id = Campus::defaultId();
            }

            if (blank($jobRequest->doc_code) || blank($jobRequest->revision_no) || blank($jobRequest->effective_date)) {
                $metadata = SystemSetting::dpmFormMetadata();
                $jobRequest->doc_code = $jobRequest->doc_code ?: $metadata['doc_code'];
                $jobRequest->revision_no = $jobRequest->revision_no ?: $metadata['revision_no'];
                $jobRequest->effective_date = $jobRequest->effective_date ?: $metadata['effective_date'];
            }

            if ($jobRequest->requested_at === null) {
                $jobRequest->requested_at = now();
            }

            if (blank($jobRequest->form_number)) {
                $jobRequest->form_number = 'TMP-'.Str::upper(Str::random(16));
            }
        });

        static::created(function (self $jobRequest): void {
            if (str_starts_with($jobRequest->form_number, 'TMP-')) {
                $prefix = SystemSetting::dpmFormMetadata()['form_number_prefix'] ?: 'JRF';
                $year = ($jobRequest->requested_at ?? now())->format('Y');
                $formatted = $prefix.'-'.$year.'-'.str_pad((string) $jobRequest->id, 5, '0', STR_PAD_LEFT);
                $jobRequest->newQuery()->whereKey($jobRequest->id)->update(['form_number' => $formatted]);
                $jobRequest->form_number = $formatted;
            }
        });
    }

    /**
     * Determine whether this request requires a Technical Report approval (DPM Note 4.3, repairs only).
     */
    public function requiresRepairReport(): bool
    {
        if ($this->is_repair_request) {
            return true;
        }

        if ($this->relationLoaded('services')) {
            return $this->services->contains(
                fn (JobRequestService $service): bool => (bool) $service->serviceType?->requires_repair_report
            );
        }

        return $this->services()
            ->whereHas('serviceType', fn (Builder $query) => $query->where('requires_repair_report', true))
            ->exists();
    }

    /**
     * Requester who submitted the job request.
     *
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * Campus associated with this request.
     *
     * @return BelongsTo<Campus, $this>
     */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /**
     * Department associated with this request.
     *
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * ICT personnel who received the request (DPM Note 1).
     *
     * @return BelongsTo<User, $this>
     */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id');
    }

    /**
     * ICT Coordinator / Head, TSU who evaluated and prioritized the request (DPM Note 2).
     *
     * @return BelongsTo<User, $this>
     */
    public function evaluatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'evaluated_by_id');
    }

    /**
     * Dispatched technical staff assigned to resolve the problem (DPM Note 2.2 / Note 3).
     *
     * @return BelongsTo<User, $this>
     */
    public function assignedStaff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_staff_id');
    }

    /**
     * ICT administrator or coordinator who closed the job request (DPM Note 4.4).
     *
     * @return BelongsTo<User, $this>
     */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_id');
    }

    /**
     * Temporary replacement equipment issued from Inventory (DPM Note 2.1.e).
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function replacementItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'replacement_inventory_item_id');
    }

    /**
     * Requested service lines from FM-USTP-ICT-001.
     *
     * @return HasMany<JobRequestService, $this>
     */
    public function services(): HasMany
    {
        return $this->hasMany(JobRequestService::class, 'job_request_id');
    }

    /**
     * Linked inventory item pivot rows.
     *
     * @return HasMany<JobRequestItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(JobRequestItem::class, 'job_request_id');
    }

    /**
     * Inventory items linked to this job request.
     *
     * @return BelongsToMany<InventoryItem, $this>
     */
    public function inventoryItems(): BelongsToMany
    {
        return $this->belongsToMany(InventoryItem::class, 'job_request_items', 'job_request_id', 'inventory_item_id')
            ->withPivot('reported_issue')
            ->withTimestamps();
    }

    /**
     * Supporting files uploaded with this request.
     *
     * @return HasMany<JobRequestAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(JobRequestAttachment::class, 'job_request_id');
    }

    /**
     * Activity and technical support logs.
     *
     * @return HasMany<JobRequestLog, $this>
     */
    public function logs(): HasMany
    {
        return $this->hasMany(JobRequestLog::class, 'job_request_id')->latest('id');
    }

    /**
     * Repair technical reports filed under this job request (DPM Note 4.3).
     *
     * @return HasMany<TechnicalReport, $this>
     */
    public function technicalReports(): HasMany
    {
        return $this->hasMany(TechnicalReport::class, 'job_request_id')->latest('id');
    }

    /**
     * Defective equipment records flagged from this job request.
     *
     * @return HasMany<DefectiveEquipment, $this>
     */
    public function defectiveRecords(): HasMany
    {
        return $this->hasMany(DefectiveEquipment::class, 'job_request_id');
    }

    /**
     * Audit log entries for this job request.
     *
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'record_id')
            ->where('module_name', 'job_requests');
    }
}
