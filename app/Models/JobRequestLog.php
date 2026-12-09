<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $job_request_id
 * @property int $actor_id
 * @property int|null $inventory_item_id
 * @property string $log_type
 * @property string|null $from_status
 * @property string|null $to_status
 * @property string $remarks
 * @property string|null $remote_tool_used
 * @property CarbonInterface|null $service_performed_at
 * @property string|null $diagnosis
 * @property string|null $troubleshooting_steps
 * @property string|null $actions_taken
 * @property string|null $parts_used
 * @property string|null $condition_before
 * @property string|null $condition_after
 * @property string|null $service_outcome
 * @property string|null $recommendations
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class JobRequestLog extends Model
{
    public const TYPE_INTAKE = 'intake';

    public const TYPE_EVALUATION = 'evaluation';

    public const TYPE_ASSIGNMENT = 'assignment';

    public const TYPE_FINDING = 'finding';

    public const TYPE_REMOTE_SUPPORT = 'remote_support';

    public const TYPE_EQUIPMENT_CONDITION = 'equipment_condition';

    public const TYPE_FOLLOW_UP = 'follow_up';

    public const TYPE_VERIFICATION = 'verification';

    public const TYPE_REOPEN = 'reopen';

    public const TYPE_REPAIR_REPORT = 'repair_report';

    public const TYPE_CLOSURE = 'closure';

    public const OUTCOME_ONGOING = 'ongoing';

    public const OUTCOME_RESOLVED = 'resolved';

    public const OUTCOME_AWAITING_PARTS = 'awaiting_parts';

    public const OUTCOME_FOR_REPAIR_REPORT = 'for_repair_report';

    public const OUTCOME_UNREPAIRABLE = 'unrepairable';

    /** @var list<string> */
    public const SERVICE_OUTCOMES = [
        self::OUTCOME_ONGOING,
        self::OUTCOME_RESOLVED,
        self::OUTCOME_AWAITING_PARTS,
        self::OUTCOME_FOR_REPAIR_REPORT,
        self::OUTCOME_UNREPAIRABLE,
    ];

    protected $fillable = [
        'job_request_id',
        'actor_id',
        'inventory_item_id',
        'log_type',
        'from_status',
        'to_status',
        'remarks',
        'remote_tool_used',
        'service_performed_at',
        'diagnosis',
        'troubleshooting_steps',
        'actions_taken',
        'parts_used',
        'condition_before',
        'condition_after',
        'service_outcome',
        'recommendations',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'service_performed_at' => 'datetime',
        ];
    }

    /**
     * Parent job request.
     *
     * @return BelongsTo<JobRequest, $this>
     */
    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(JobRequest::class, 'job_request_id');
    }

    /**
     * User who performed this logged action.
     *
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Linked inventory item referenced in this technical service log, if any.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    /**
     * Supporting attachments uploaded with this service log entry.
     *
     * @return HasMany<JobRequestAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(JobRequestAttachment::class, 'job_request_log_id');
    }
}
