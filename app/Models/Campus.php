<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Campus extends Model
{
    protected $fillable = [
        'code',
        'name',
        'is_active',
        'is_default',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_default' => 'boolean',
    ];

    /**
     * Official USTP campuses printed on FM-USTP-ICT-001.
     *
     * @return list<string>
     */
    public static function defaultNames(): array
    {
        return [
            'Alubijid',
            'Balubal',
            'Cagayan de Oro',
            'Claveria',
            'Jasaan',
            'Oroquieta',
            'Panaon',
            'Villanueva',
        ];
    }

    /**
     * Resolve the default campus ID safely even before migrations or seeding run.
     */
    public static function defaultId(): ?int
    {
        try {
            if (! Schema::hasTable('campuses')) {
                return null;
            }

            $id = static::query()->where('is_default', true)->value('id')
                ?? static::query()->where('code', 'BALUBAL')->value('id')
                ?? static::query()->orderBy('id')->value('id');

            return $id !== null ? (int) $id : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Return active campus names in alphabetical order for forms and print headers.
     *
     * @return list<string>
     */
    public static function activeNames(): array
    {
        try {
            if (! Schema::hasTable('campuses')) {
                return self::defaultNames();
            }

            $names = array_values(array_map(
                static fn (mixed $name): string => (string) $name,
                static::query()
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->pluck('name')
                    ->all(),
            ));

            return $names !== [] ? $names : self::defaultNames();
        } catch (Throwable) {
            return self::defaultNames();
        }
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<Facility, $this> */
    public function facilities(): HasMany
    {
        return $this->hasMany(Facility::class);
    }

    /** @return HasMany<InventoryItem, $this> */
    public function inventoryItems(): HasMany
    {
        return $this->hasMany(InventoryItem::class);
    }

    /** @return HasMany<JobRequest, $this> */
    public function jobRequests(): HasMany
    {
        return $this->hasMany(JobRequest::class);
    }
}
