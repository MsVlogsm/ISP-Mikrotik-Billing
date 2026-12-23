<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceUpazila extends Model
{
    protected $table = 'service_upazilas';

    protected $fillable = ['service_district_id', 'name', 'code', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function district(): BelongsTo
    {
        return $this->belongsTo(ServiceDistrict::class, 'service_district_id');
    }
}
