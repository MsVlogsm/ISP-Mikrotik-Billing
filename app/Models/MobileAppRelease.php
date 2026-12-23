<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MobileAppRelease extends Model
{
    protected $fillable = [
        'track', 'package_name', 'version_code', 'version_name',
        'minimum_supported_version_code', 'release_notes', 'mandatory',
        'file_path', 'file_sha256', 'file_size', 'published', 'published_by',
    ];

    protected function casts(): array
    {
        return [
            'version_code' => 'integer',
            'minimum_supported_version_code' => 'integer',
            'mandatory' => 'boolean',
            'file_size' => 'integer',
            'published' => 'boolean',
        ];
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}