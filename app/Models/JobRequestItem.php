<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $job_request_id
 * @property int $inventory_item_id
 * @property string|null $reported_issue
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class JobRequestItem extends Model
{
    protected $fillable = [
        'job_request_id',
        'inventory_item_id',
        'reported_issue',
    ];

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
     * Linked inventory item.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
