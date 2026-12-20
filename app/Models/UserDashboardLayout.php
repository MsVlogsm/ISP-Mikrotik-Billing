<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserDashboardLayout extends Model
{
    protected $fillable = [
        'user_id',
        'dashboard_type',
        'layout',
    ];

    protected function casts(): array
    {
        return [
            'layout' => 'array',
        ];
    }
}
