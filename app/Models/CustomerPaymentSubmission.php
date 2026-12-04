<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerPaymentSubmission extends Model
{
    protected $fillable = [
        'customer_id', 'payment_method', 'amount', 'transaction_reference', 'reference_hash',
        'paid_at', 'proof_path', 'customer_note', 'status', 'reviewed_by', 'reviewed_at',
        'review_note', 'collection_summary_id',
    ];

    protected $casts = ['amount' => 'decimal:2', 'paid_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(CustomersInfo::class, 'customer_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function collectionSummary(): BelongsTo
    {
        return $this->belongsTo(CollectionSummary::class, 'collection_summary_id');
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', 'pending');
    }

    public static function referenceHash(string $method, string $reference): string
    {
        return hash('sha256', strtolower(trim($method).'|'.trim($reference)));
    }
}
