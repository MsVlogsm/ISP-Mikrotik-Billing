<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockInventoryClient extends Model
{
    protected $fillable = ['name', 'contact_person', 'phone', 'email', 'website', 'address', 'status', 'notes'];

    public function saleInvoices(): HasMany
    {
        return $this->hasMany(StockInventorySaleInvoice::class, 'client_id');
    }
}
