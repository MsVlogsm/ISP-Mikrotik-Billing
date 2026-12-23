<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UndoChange extends Model
{
    protected $fillable = [
        'undo_batch_id',
        'model_type',
        'connection_name',
        'table_name',
        'primary_key',
        'primary_value',
        'operation',
        'before_values',
        'after_values',
    ];

    protected function casts(): array
    {
        return [
            'before_values' => 'array',
            'after_values' => 'array',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(UndoBatch::class, 'undo_batch_id');
    }
}
