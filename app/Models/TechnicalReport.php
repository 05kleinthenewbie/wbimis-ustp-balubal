<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property string $report_number
 * @property int $job_request_id
 * @property int $submitted_by_id
 * @property int|null $inventory_item_id
 * @property string|null $service_dates
 * @property string $diagnostic_summary
 * @property string|null $work_performed
 * @property string|null $parts_used
 * @property string|null $equipment_condition
 * @property string $recommendation
 * @property string $repair_outcome
 * @property string $approval_status
 * @property int $revision_no
 * @property int|null $previous_report_id
 * @property int|null $approver_id
 * @property string|null $approver_remarks
 * @property CarbonInterface|null $submitted_at
 * @property CarbonInterface|null $reviewed_at
 * @property CarbonInterface|null $deleted_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class TechnicalReport extends Model
{
    use SoftDeletes;

    public const APPROVAL_PENDING = 'pending';

    public const APPROVAL_APPROVED = 'approved';

    public const APPROVAL_REVISION_REQUESTED = 'revision_requested';

    public const APPROVAL_REJECTED = 'rejected';

    /** @var list<string> */
    public const APPROVAL_STATUSES = [
        self::APPROVAL_PENDING,
        self::APPROVAL_APPROVED,
        self::APPROVAL_REVISION_REQUESTED,
        self::APPROVAL_REJECTED,
    ];

    public const OUTCOME_REPAIRED = 'repaired';

    public const OUTCOME_FOR_PARTS = 'for_parts';

    public const OUTCOME_BEYOND_REPAIR = 'beyond_economical_repair';

    public const OUTCOME_FOR_DISPOSAL = 'for_disposal';

    public const OUTCOME_TEMP_REPLACEMENT = 'temp_replacement_needed';

    /** @var list<string> */
    public const OUTCOMES = [
        self::OUTCOME_REPAIRED,
        self::OUTCOME_FOR_PARTS,
        self::OUTCOME_BEYOND_REPAIR,
        self::OUTCOME_FOR_DISPOSAL,
        self::OUTCOME_TEMP_REPLACEMENT,
    ];

    protected $fillable = [
        'report_number',
        'job_request_id',
        'submitted_by_id',
        'inventory_item_id',
        'service_dates',
        'diagnostic_summary',
        'work_performed',
        'parts_used',
        'equipment_condition',
        'recommendation',
        'repair_outcome',
        'approval_status',
        'revision_no',
        'previous_report_id',
        'approver_id',
        'approver_remarks',
        'submitted_at',
        'reviewed_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'revision_no' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $report): void {
            if ($report->submitted_at === null) {
                $report->submitted_at = now();
            }

            if ($report->revision_no < 1) {
                $report->revision_no = 1;
            }

            if (blank($report->report_number)) {
                $report->report_number = 'TMP-'.Str::upper(Str::random(16));
            }
        });

        static::created(function (self $report): void {
            if (str_starts_with($report->report_number, 'TMP-')) {
                $year = ($report->submitted_at ?? now())->format('Y');
                $formatted = 'TR-'.$year.'-'.str_pad((string) $report->id, 5, '0', STR_PAD_LEFT);
                $report->newQuery()->whereKey($report->id)->update(['report_number' => $formatted]);
                $report->report_number = $formatted;
            }
        });
    }

    /**
     * Determine whether this report has reached a finalized decision and cannot be altered.
     */
    public function isFinalized(): bool
    {
        return in_array($this->approval_status, [
            self::APPROVAL_APPROVED,
            self::APPROVAL_REJECTED,
        ], true);
    }

    /**
     * Associated job request (repair request).
     *
     * @return BelongsTo<JobRequest, $this>
     */
    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(JobRequest::class, 'job_request_id');
    }

    /**
     * Technical staff member who submitted this report.
     *
     * @return BelongsTo<User, $this>
     */
    public function submittedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by_id');
    }

    /**
     * Linked inventory item evaluated in this repair report.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /**
     * ICT Director / ICT Coordinator who reviewed the report.
     *
     * @return BelongsTo<User, $this>
     */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver_id');
    }

    /**
     * Previous report revision superseded by this revision, if any.
     *
     * @return BelongsTo<TechnicalReport, $this>
     */
    public function previousReport(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_report_id');
    }

    /**
     * Newer revisions linked to this technical report.
     *
     * @return HasMany<TechnicalReport, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(self::class, 'previous_report_id')->latest('id');
    }

    /**
     * Attachments uploaded specifically for this technical report.
     *
     * @return HasMany<JobRequestAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(JobRequestAttachment::class, 'technical_report_id');
    }

    /**
     * Audit log entries for this technical report.
     *
     * @return HasMany<AuditLog, $this>
     */
    public function auditLogs(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'record_id')
            ->where('module_name', 'technical_reports');
    }
}
