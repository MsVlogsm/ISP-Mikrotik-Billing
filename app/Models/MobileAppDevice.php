<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MobileAppDevice extends Model
{
    protected $fillable = [
        'installation_id',
        'device_name',
        'manufacturer',
        'model',
        'platform',
        'os_version',
        'app_version',
        'ip_address',
        'activated_at',
    ];

    protected function casts(): array
    {
        return [
            'activated_at' => 'datetime',
        ];
    }

    public function pairingSessions(): HasMany
    {
        return $this->hasMany(MobileAppPairingSession::class);
    }
}

[executed on device: aix.xlinkbd.net (a87a5a4d-4660-4979-a6af-48f7cb1908ba)]