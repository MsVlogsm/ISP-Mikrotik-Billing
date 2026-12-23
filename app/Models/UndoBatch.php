<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class UndoBatch extends Model
{
    protected $fillable = [
        'uuid',
        'causer_type',
        'causer_id',
        'label',
        'status',
        'is_undoable',
        'reason',
        'undone_at',
        'redone_at',
    ];

    protected function casts(): array
    {
        return [
            'is_undoable' => 'boolean',
            'undone_at' => 'datetime',
            'redone_at' => 'datetime',
        ];
    }

    public function changes(): HasMany
    {
        return $this->hasMany(UndoChange::class);
    }
}
