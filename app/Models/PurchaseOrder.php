<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 🛒 فەرمانی کڕین لە دابینکەر */
class PurchaseOrder extends Model
{
    public const STATUSES = [
        'draft' => 'ڕەشنووس',
        'ordered' => 'نێردرا بۆ دابینکەر',
        'partial' => 'بەشێکی گەیشت',
        'received' => 'هەمووی گەیشت',
        'cancelled' => 'هەڵوەشێنرایەوە',
    ];

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    protected $fillable = [
        'po_number', 'supplier_id', 'warehouse_id', 'status',
        'total_amount', 'ordered_at', 'expected_at', 'received_at',
        'notes', 'created_by'
    ];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'ordered_at' => 'datetime',
            'expected_at' => 'date',
            'received_at' => 'datetime',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }
}