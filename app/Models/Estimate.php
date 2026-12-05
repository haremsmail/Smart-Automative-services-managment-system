<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 💬 خەمڵاندنی تێچوو و کات (Estimate) کە ڕاوێژکار دەینووسێت و کڕیار پەسەندی دەکات.
 * کڕیار دەتوانێت هەر پارچەیەک جیا پەسەند یان ڕەت بکاتەوە.
 */
class Estimate extends Model
{
    public const STATUSES = [
        'draft' => 'ڕەشنووس',
        'sent' => 'نێردرا، چاوەڕێی کڕیار',
        'approved' => 'پەسەندکرا',
        'partially_approved' => 'بەشێکی پەسەندکرا',
        'declined' => 'ڕەتکرایەوە',
        'expired' => 'بەسەرچوو',
    ];

    public const VALID_DAYS = 7;

    protected $fillable = [
        'estimate_number', 'work_order_id', 'customer_id', 'vehicle_id', 'branch_id', 'created_by',
        'inspection_id', 'subtotal', 'tax_amount', 'discount_amount',
        'grand_total', 'status', 'public_token', 'customer_ip', 'sent_at', 'sent_via', 'viewed_at',
        'approved_at', 'decided_at', 'expires_at', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'grand_total' => 'decimal:2',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'approved_at' => 'datetime',
            'decided_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** دۆخی ڕاستەقینە: ئەگەر نێردرابێت و کاتەکەی تێپەڕیبێت ← بەسەرچوو */
    public function effectiveStatus(): string
    {
        if ($this->status === 'sent' && $this->expires_at && $this->expires_at->isPast()) {
            return 'expired';
        }

        return $this->status;
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->effectiveStatus()] ?? $this->status);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** کڕیار دەتوانێت ئێستا بڕیار بدات؟ */
    public function awaitingCustomer(): bool
    {
        return $this->effectiveStatus() === 'sent';
    }

    public function totalHours(): float
    {
        return (float) $this->lines->sum(fn ($l) => (float) $l->estimated_hours);
    }

    public function approvedTotal(): float
    {
        return (float) $this->lines->where('approval_status', 'approved')->sum('subtotal');
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(EstimateLine::class)->orderByRaw("CASE WHEN priority = 'urgent' THEN 0 ELSE 1 END")->orderBy('id');
    }
}
