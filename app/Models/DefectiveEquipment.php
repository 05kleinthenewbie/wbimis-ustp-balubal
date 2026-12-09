<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DefectiveEquipment extends Model
{
    protected $fillable = [
        'item_id',
        'job_request_id',
        'damage_description',
        'repair_status',
        'date_reported',
    ];

    protected $casts = [
        'date_reported' => 'datetime',
    ];

    /**
     * Get the inventory item flagged as defective.
     *
     * @return BelongsTo<InventoryItem, $this>
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }

    /**
     * Get the job request from which this defect was flagged, if any.
     *
     * @return BelongsTo<JobRequest, $this>
     */
    public function jobRequest(): BelongsTo
    {
        return $this->belongsTo(JobRequest::class, 'job_request_id');
    }
}
