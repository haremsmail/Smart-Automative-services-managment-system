<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 🧾 پسوولەی فرۆشتن: لە سندوق (POS) یان لە فەرمانی کار (کارگە) */
class Invoice extends Model
{
    public const STATUSES = [
        'unpaid' => 'نەدراو',
        'partial' => 'بەشێکی دراوە',
        'paid' => 'دراوە',
        'void' => 'هەڵوەشێنراوە',
    ];

    public const TYPES = [
        'pos' => 'فرۆشتنی ڕاستەوخۆ',
        'workshop' => 'کارگە',
    ];

    protected $fillable = [
        'invoice_number', 'invoice_type', 'price_tier', 'work_order_id', 'customer_id', 'branch_id', 'pos_session_id',
        'subtotal', 'tax_amount', 'discount_amount', 'grand_total', 'cost_total',
        'paid_amount', 'status', 'due_date', 'notes', 'created_by', 'public_token', 'voided_at', 'void_reason',
    ];

    protected $hidden = ['public_token'];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'cost_total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'due_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->invoice_type] ?? $this->invoice_type);
    }

    public function balance(): float
    {
        return $this->voided_at ? 0.0 : max(0, round((float) $this->grand_total - (float) $this->paid_amount, 2));
    }

    public function profit(): float
    {
        return round((float) $this->grand_total - (float) $this->cost_total, 2);
    }

    public function isOverdue(): bool
    {
        return $this->balance() > 0 && $this->due_date && $this->due_date->isPast() && ! $this->due_date->isToday();
    }

    /** هەموو پسوولە کراوەکان (قەرزیان ماوە) */
    public function scopeOutstanding(Builder $q): Builder
    {
        return $q->whereNull('voided_at')->whereIn('status', ['unpaid', 'partial']);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function posSession(): BelongsTo
    {
        return $this->belongsTo(PosSession::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('paid_at');
    }
}
