<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int|null $campus_id
 */
class Facility extends Model
{
    protected $fillable = [
        'campus_id',
        'facility_name',
        'facility_type',
        'capacity',
        'location',
        'availability_status',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $facility): void {
            if ($facility->campus_id === null) {
                $facility->campus_id = Campus::defaultId();
            }
        });
    }

    /** @return BelongsTo<Campus, $this> */
    public function campus(): BelongsTo
    {
        return $this->belongsTo(Campus::class);
    }

    /**
     * Get all bookings for this facility.
     *
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
