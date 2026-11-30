<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    public const TYPES = [
        'retail' => 'تاکەکەس',
        'wholesale' => 'کۆمپانیا / فلیت',
    ];

    protected $fillable = [
        'user_id', 'customer_type', 'full_name', 'phone',
        'whatsapp', 'email', 'address', 'latitude', 'longitude', 'tax_number', 'credit_limit', 'discount_percent', 'payment_terms_days', 'notes',
    ];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'discount_percent' => 'decimal:2', 'payment_terms_days' => 'integer', 'latitude' => 'float', 'longitude' => 'float'];
    }

    public function repairRequests(): HasMany
    {
        return $this->hasMany(RepairRequest::class);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->customer_type] ?? $this->customer_type);
    }

    public function isCompany(): bool
    {
        return $this->customer_type === 'wholesale';
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function reminders(): HasMany
    {
        return $this->hasMany(MaintenanceReminder::class);
    }

    /** 💳 قەرزی ماوە (هەموو پسوولە هەڵنەوەشێنراوەکان: کۆی گشتی − پارەی دراو) */
    public function balance(): float
    {
        return round((float) $this->invoices()->whereNull('voided_at')->selectRaw('COALESCE(SUM(grand_total - paid_amount), 0) as b')->value('b'), 2);
    }

    /** ماوەی قەرز کە هێشتا دەتوانێت بیبات */
    public function availableCredit(): float
    {
        return max(0, round((float) $this->credit_limit - $this->balance(), 2));
    }
}
