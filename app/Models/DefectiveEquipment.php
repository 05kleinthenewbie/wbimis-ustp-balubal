<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DefectiveEquipment extends Model
{
    protected $fillable = [
        'item_id',
        'damage_description',
        'repair_status',
        'date_reported',
    ];

    protected $casts = [
        'date_reported' => 'datetime',
    ];

    /**
     * Get the inventory item flagged as defective.
     */
    public function inventoryItem(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'item_id');
    }
}
