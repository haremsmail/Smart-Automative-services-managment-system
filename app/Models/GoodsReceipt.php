<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 📥 وەرگرتنی بار (GRN): هەر جارێک کاڵا دەگات، بە پشکنینی قبووڵ/ڕەتکراو */
class GoodsReceipt extends Model
{
    protected $fillable = [
        'grn_number', 'purchase_order_id', 'supplier_id', 'received_by', 'supplier_invoice_no',
        'total_value', 'on_time', 'rating', 'notes',
    ];

    protected function casts(): array
    {
        return ['total_value' => 'decimal:2', 'on_time' => 'boolean', 'rating' => 'integer'];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class);
    }
}
