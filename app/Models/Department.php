<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    protected $fillable = ['name'];

    /** @return HasMany<FacultyProfile, $this> */
    public function facultyProfiles(): HasMany
    {
        return $this->hasMany(FacultyProfile::class);
    }

    /** @return HasMany<AssetCustodian, $this> */
    public function assetCustodians(): HasMany
    {
        return $this->hasMany(AssetCustodian::class);
    }

    /** @return HasMany<JobRequest, $this> */
    public function jobRequests(): HasMany
    {
        return $this->hasMany(JobRequest::class);
    }
}
