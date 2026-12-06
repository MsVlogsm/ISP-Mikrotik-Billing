<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPackageChangeRequest extends Model
{
    protected $fillable = [
        'customer_id',
        'current_package_id',
        'requested_package_id',
        'current_package_name',
        'requested_package_name',
        'requested_monthly_price',
        'status',
        'customer_note',
        'review_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'requested_monthly_price' => 'decimal:2',
        'reviewed_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomersInfo::class, 'customer_id');
    }

    public function currentPackage(): BelongsTo
    {
        return $this->belongsTo(PackageList::class, 'current_package_id');
    }

    public function requestedPackage(): BelongsTo
    {
        return $this->belongsTo(PackageList::class, 'requested_package_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}