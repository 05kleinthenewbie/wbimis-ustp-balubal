<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Program extends Model
{
    protected $fillable = ['code', 'name'];

    /**
     * Return active student program codes from DB with config fallback.
     *
     * @return list<string>
     */
    public static function activeCodes(): array
    {
        try {
            if (Schema::hasTable('programs')) {
                $codes = static::query()->orderBy('code')->pluck('code')->values()->all();

                if ($codes !== []) {
                    return $codes;
                }
            }
        } catch (Throwable) {
            // Fall back to static configuration before migrations run.
        }

        return array_keys((array) config('student-verification.programs', []));
    }

    /** @return HasMany<StudentProfile, $this> */
    public function studentProfiles(): HasMany
    {
        return $this->hasMany(StudentProfile::class);
    }
}
