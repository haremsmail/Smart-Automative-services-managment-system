<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 🏗️ M11 ئامێرەکانی وۆرکشۆپ (لیفت، تەرازوو، ئامێری Alignment، کۆمپرێسەر...) */
class Equipment extends Model
{
    public const TYPES = [
        'lift' => 'لیفت',
        'alignment' => 'ئامێری Alignment',
        'balancer' => 'تەرازووی تایە',
        'scanner' => 'سکانەری OBD',
        'compressor' => 'کۆمپرێسەری هەوا',
        'ac' => 'ئامێری غازی AC',
        'other' => 'هی تر',
    ];

    public const STATUSES = ['operational' => 'کاردەکات', 'maintenance' => 'لە چاککردنەوەدایە', 'broken' => 'تێکچووە', 'retired' => 'لابراوە'];

    protected $table = 'equipment';

    protected $fillable = [
        'branch_id', 'name', 'serial_number', 'equipment_type', 'purchase_date',
        'next_service_due', 'service_interval_days', 'last_service_at', 'status', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'next_service_due' => 'date',
            'last_service_at' => 'date',
            'service_interval_days' => 'integer',
        ];
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->equipment_type] ?? $this->equipment_type);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    /** ⏰ کاتی خزمەتی تێپەڕیوە */
    public function isOverdue(): bool
    {
        return $this->status !== 'retired' && $this->next_service_due && $this->next_service_due->lt(today());
    }

    /** ⚠️ لە ماوەی ٧ ڕۆژدا کاتی خزمەتیەتی */
    public function isDueSoon(): bool
    {
        return $this->status !== 'retired' && $this->next_service_due && ! $this->isOverdue() && $this->next_service_due->lte(today()->addDays(7));
    }

    public function scopeNeedsService(Builder $q): Builder
    {
        return $q->where('status', '!=', 'retired')->whereNotNull('next_service_due')->whereDate('next_service_due', '<=', today()->addDays(7));
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(EquipmentMaintenance::class)->latest('service_date')->latest('id');
    }
}
