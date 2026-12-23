<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockInventorySaleInvoiceItem extends Model
{
    protected $fillable = ['sale_invoice_id', 'product_id', 'quantity', 'unit_price', 'line_total'];

    protected $casts = [
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StockInventorySaleInvoice::class, 'sale_invoice_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(StockInventoryProduct::class, 'product_id');
    }
}
