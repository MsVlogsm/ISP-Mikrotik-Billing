<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ServiceDistrict extends Model
{
    protected $table = 'service_districts';

    protected $fillable = ['name', 'code', 'division_name', 'coverage_status', 'coverage_note', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function upazilas(): HasMany
    {
        return $this->hasMany(ServiceUpazila::class, 'service_district_id');
    }

    public function scopePublicCoverage(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->whereNotNull('division_name')
            ->where('division_name', '<>', '');
    }
}
