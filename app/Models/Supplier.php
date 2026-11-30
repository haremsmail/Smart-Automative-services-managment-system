<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 🚚 دابینکەر (کۆمپانیای فرۆشتنی پارچە) */
class Supplier extends Model
{
    protected $fillable = [
        'name', 'contact_person', 'phone', 'email', 'tax_number',
        'address', 'notes', 'payment_terms', 'payment_terms_days', 'lead_time_days', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'lead_time_days' => 'integer', 'payment_terms_days' => 'integer'];
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    public function parts(): HasMany
    {
        return $this->hasMany(Part::class, 'preferred_supplier_id');
    }

    /** 💳 قەرزی ئێمە بۆ ئەم دابینکەرە = بەهای کاڵای وەرگیراو − پارەی دراو */
    public function balance(): float
    {
        return round((float) $this->receipts()->sum('total_value') - (float) $this->payments()->sum('amount'), 2);
    }
}
