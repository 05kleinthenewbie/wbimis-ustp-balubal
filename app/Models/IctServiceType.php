<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string|null $default_action
 * @property bool $requires_repair_report
 * @property bool $student_eligible
 * @property int $sort_order
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IctServiceType extends Model
{
    protected $fillable = [
        'category_id',
        'name',
        'default_action',
        'requires_repair_report',
        'student_eligible',
        'sort_order',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'requires_repair_report' => 'boolean',
            'student_eligible' => 'boolean',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Parent service category.
     *
     * @return BelongsTo<IctServiceCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(IctServiceCategory::class, 'category_id');
    }

    /**
     * Job request service lines referencing this type.
     *
     * @return HasMany<JobRequestService, $this>
     */
    public function jobRequestServices(): HasMany
    {
        return $this->hasMany(JobRequestService::class, 'service_type_id');
    }

    /**
     * Scope to active service types.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    /**
     * Scope to service types eligible for verified students (E-mail and Microsoft 365).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeStudentEligible(Builder $query): Builder
    {
        return $query->where('student_eligible', true);
    }
}
