<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $job_request_id
 * @property int $service_type_id
 * @property string|null $action_requested
 * @property int $quantity
 * @property string|null $other_specification
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class JobRequestService extends Model
{
    protected $fillable = [
        'job_request_id',
        'service_type_id',
        'action_requested',
        'quantity',
        'other_specification',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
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
     * Selected service type.
     *
     * @return BelongsTo<IctServiceType, $this>
     */
    public function serviceType(): BelongsTo
    {
        return $this->belongsTo(IctServiceType::class, 'service_type_id');
    }
}
