<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerAdvanceTransaction extends Model
{
    protected $table = 'customer_advance_ledger_entries';

    protected $fillable = [
        'customer_unique_id',
        'direction',
        'transaction_type',
        'amount',
        'related_transaction_id',
        'reference_type',
        'reference_id',
        'idempotency_key',
        'bill_month',
        'notes',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'bill_month' => 'date',
    ];

    public function relatedTransaction()
    {
        return $this->belongsTo(self::class, 'related_transaction_id');
    }

    public function allocations()
    {
        return $this->hasMany(self::class, 'related_transaction_id');
    }
}
