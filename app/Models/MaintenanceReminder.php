<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⏰ M11 بیرخستنەوەی چاککردنەوەی پێشوەختە (بۆ نموونە: گۆڕینی زەیت هەر ٥٠٠٠ کم یان ٦ مانگ)
 *   pending → sent (بۆ کڕیار نێردرا) → completed (کارەکەی کرد) | cancelled
 */
class MaintenanceReminder extends Model
{
    public const STATUSES = ['pending' => 'چاوەڕێ', 'sent' => 'نێردرا', 'completed' => 'ئەنجامدرا', 'cancelled' => 'هەڵوەشایەوە'];

    protected $fillable = [
        'vehicle_id', 'customer_id', 'service_type', 'rule_key', 'due_date', 'due_mileage',
        'last_service_mileage', 'last_service_date', 'status', 'sent_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'due_mileage' => 'integer',
            'last_service_mileage' => 'integer',
            'last_service_date' => 'date',
            'sent_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
