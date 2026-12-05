<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * 🔍 پشکنینی دیجیتاڵی (MPI = Multi-Point Inspection)
 * وەستا لەسەر تابلێت هەر خاڵێک دەپشکنێت: 🟢 باش · 🟡 ئاگاداربە · 🔴 پێویستی بە چاککردنە
 */
class Inspection extends Model
{
    public const STATUSES = [
        'in_progress' => 'لە پشکنیندایە',
        'completed' => 'تەواو بوو',
        'sent' => 'نێردرا بۆ کڕیار',
    ];

    protected $fillable = [
        'reference', 'vehicle_id', 'branch_id', 'customer_id', 'appointment_id',
        'inspector_id', 'template_id', 'odometer_reading',
        'status', 'public_token', 'summary', 'health_score', 'sent_at', 'viewed_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'completed_at' => 'datetime',
            'odometer_reading' => 'integer',
            'health_score' => 'integer',
        ];
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function isEditable(): bool
    {
        return $this->status === 'in_progress';
    }

    /** ژمارەی هەر ڕەنگێک: ['good' => 12, 'fair' => 3, 'poor' => 1, 'pending' => 0] */
    public function counts(): array
    {
        $counts = array_fill_keys(array_keys(InspectionItem::CONDITIONS), 0);
        foreach ($this->items as $item) {
            $counts[$item->condition] = ($counts[$item->condition] ?? 0) + 1;
        }

        return $counts;
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspector_id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(InspectionTemplate::class, 'template_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InspectionItem::class)->orderBy('sort_order')->orderBy('id');
    }

    public function media(): HasManyThrough
    {
        return $this->hasManyThrough(InspectionMedia::class, InspectionItem::class);
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }
}
