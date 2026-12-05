<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 🛡️ M10 گەرەنتی ناوخۆیی: گەرەنتی گەراج لەسەر پارچە یان کرێی دەست.
 * کاتێک پسوولەی کارگە دروست دەبێت، بۆ هەر دێڕێک کە ماوەی گەرەنتی هەیە خۆکار دروست دەبێت.
 * بەسەردەچێت بە: ڕێکەوت (end_date) یان کیلۆمەتر (start_mileage + mileage_limit) ـ هەر کامیان یەکەم.
 */
class Warranty extends Model
{
    protected $table = 'warranties';

    protected $fillable = [
        'warranty_number', 'invoice_line_id', 'vehicle_id', 'customer_id', 'description',
        'start_date', 'end_date', 'start_mileage', 'mileage_limit', 'terms', 'status', 'source', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'mileage_limit' => 'integer',
            'start_mileage' => 'integer',
        ];
    }

    /** کیلۆمەتری کۆتایی (null = سنووری کیلۆمەتر نییە) */
    public function endMileage(): ?int
    {
        return $this->mileage_limit ? (int) $this->start_mileage + $this->mileage_limit : null;
    }

    /**
     * ✅ ئایا ئێستا گەرەنتییەکە کار دەکات؟ ⬅️ [bool, هۆکار]
     */
    public function check(?int $currentMileage = null): array
    {
        if ($this->status === 'void') {
            return [false, __('هەڵوەشاوەتەوە')];
        }
        if ($this->end_date->lt(today())) {
            return [false, __('ماوەکەی تەواو بووە (:date)', ['date' => $this->end_date->format('Y-m-d')])];
        }
        $end = $this->endMileage();
        $km = $currentMileage ?? $this->vehicle?->current_mileage;
        if ($end && $km && $km > $end) {
            return [false, __('کیلۆمەتر تێپەڕیوە (:km)', ['km' => number_format($end)])];
        }

        return [true, __('کاردەکات تا :date', ['date' => $this->end_date->format('Y-m-d')])];
    }

    public function isValid(?int $currentMileage = null): bool
    {
        return $this->check($currentMileage)[0];
    }

    public function daysLeft(): int
    {
        return max(0, (int) today()->diffInDays($this->end_date, false));
    }

    /** گەرەنتی کە هێشتا بە ڕێکەوت تەواو نەبووە */
    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active')->whereDate('end_date', '>=', today());
    }

    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(WarrantyClaim::class);
    }
}
