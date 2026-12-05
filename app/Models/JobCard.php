<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 📋 فەرمانی کاری وەستا (Job Card): یەک کار + ڕێنمایی + کاتی خەمڵێنراو (Flat Rate) + کاتی ڕاستەقینە
 */
class JobCard extends Model
{
    public const STATUSES = [
        'pending' => 'چاوەڕێ',
        'in_progress' => 'لە کاردایە',
        'paused' => 'وەستێنراوە',
        'done' => 'تەواو بوو',
    ];

    /** هۆکاری وەستاندن */
    public const PAUSE_REASONS = [
        'part' => '📦 چاوەڕێی پارچە',
        'break' => '☕ پشوو',
        'other_job' => '🔁 کارێکی تر',
        'customer' => '📞 چاوەڕێی ڕەزامەندی کڕیار',
        'other' => '❓ هۆکاری تر',
    ];

    protected $fillable = [
        'work_order_id', 'service_id', 'estimate_line_id', 'sort_order', 'technician_id',
        'title', 'instructions', 'flat_rate_hours', 'status', 'started_at', 'actual_minutes', 'completed_at', 'commission_payout_id',
    ];

    protected function casts(): array
    {
        return [
            'flat_rate_hours' => 'decimal:2',
            'actual_minutes' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    /** کاتی ڕاستەقینە بە خولەک، لەگەڵ ئەو ماوەیەی ئێستا کاری لەسەر دەکرێت */
    public function liveMinutes(): int
    {
        $running = $this->relationLoaded('openLog') ? $this->openLog : $this->openLog()->first();

        return $this->actual_minutes + ($running ? (int) $running->started_at->diffInMinutes(now()) : 0);
    }

    /**
     * 📊 کارایی (Efficiency) = کاتی خەمڵێنراو ÷ کاتی ڕاستەقینە
     * 100% = ڕێک لە کاتی خۆیدا · زیاتر لە 100% = خێراتر · کەمتر = هێواشتر
     */
    public function efficiency(): ?int
    {
        $actual = $this->liveMinutes();
        if ($actual <= 0 || (float) $this->flat_rate_hours <= 0) {
            return null;
        }

        return (int) round(((float) $this->flat_rate_hours * 60) / $actual * 100);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalog::class, 'service_id');
    }

    public function estimateLine(): BelongsTo
    {
        return $this->belongsTo(EstimateLine::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function timeLogs(): HasMany
    {
        return $this->hasMany(JobTimeLog::class)->orderBy('started_at');
    }

    /** ماوەی کاری کراوە (هێشتا کۆتایی نەهاتووە) */
    public function openLog(): HasOne
    {
        return $this->hasOne(JobTimeLog::class)->whereNull('ended_at')->latestOfMany('started_at');
    }

    public function parts(): HasMany
    {
        return $this->hasMany(JobCardPart::class);
    }

    public function copilotMessages(): HasMany
    {
        return $this->hasMany(CopilotMessage::class)->orderBy('id');
    }
}
