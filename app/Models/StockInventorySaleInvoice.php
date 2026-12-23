<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockInventorySaleInvoice extends Model
{
    protected $fillable = [
        'invoice_no', 'client_id', 'invoice_date', 'subtotal_amount', 'discount_amount',
        'tax_amount', 'total_amount', 'paid_amount', 'status', 'notes', 'recorded_by',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'subtotal_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
    ];

    public function client(): BelongsTo
    {
        return $this->belongsTo(StockInventoryClient::class, 'client_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(StockInventorySaleInvoiceItem::class, 'sale_invoice_id');
    }
}
