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
        'whatsapp', 'email', 'address', 'latitude', 'longitude', 'tax_number', 'credit_limit', 'notes',
    ];

    protected function casts(): array
    {
        return ['credit_limit' => 'decimal:2', 'latitude' => 'float', 'longitude' => 'float'];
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
}
