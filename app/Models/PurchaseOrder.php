<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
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

    /** فەرمانانەی هێشتا کاڵاکەیان چاوەڕوان دەکرێت */
    public const OPEN = ['draft', 'ordered', 'partial'];

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    protected $fillable = [
        'po_number', 'supplier_id', 'warehouse_id', 'status',
        'total_amount', 'ordered_at', 'sent_at', 'expected_at', 'received_at',
        'notes', 'created_by', 'public_token', 'supplier_viewed_at', 'supplier_confirmed_at',
        'supplier_note', 'is_auto', 'cancelled_at',
    ];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
            'ordered_at' => 'datetime',
            'sent_at' => 'datetime',
            'expected_at' => 'date',
            'received_at' => 'datetime',
            'supplier_viewed_at' => 'datetime',
            'supplier_confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'is_auto' => 'boolean',
        ];
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    /** ⏰ دواکەوتووە: کاتی گەیشتن تێپەڕیوە و هێشتا هەمووی نەگەیشتووە */
    public function isLate(): bool
    {
        return in_array($this->status, ['ordered', 'partial'], true) && $this->expected_at && $this->expected_at->endOfDay()->isPast();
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

    public function receipts(): HasMany
    {
        return $this->hasMany(GoodsReceipt::class)->latest();
    }
}
