<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * 🔧 فەرمانی کار (Work Order): هەموو ئەو کارانەی لەسەر ئۆتۆمبێلێک دەکرێن.
 * لە خەمڵاندنی پەسەندکراو (M5) دروست دەبێت ← Job Card بۆ هەر کارێک ← QC ← ئامادەیە ← دراوەتەوە
 */
class WorkOrder extends Model
{
    public const STATUSES = [
        'open' => 'کراوە، چاوەڕێی دەستپێکردن',
        'in_progress' => 'لە چاککردندایە',
        'qc' => 'چاوەڕێی پشکنینی کوالیتی',
        'ready' => 'ئامادەیە بۆ وەرگرتن',
        'delivered' => 'دراوەتەوە بە کڕیار',
        'cancelled' => 'هەڵوەشێنرایەوە',
    ];

    public const OPEN = ['open', 'in_progress', 'qc', 'ready'];

    protected $fillable = [
        'wo_number', 'branch_id', 'appointment_id', 'estimate_id', 'inspection_id', 'customer_id',
        'vehicle_id', 'bay_id', 'advisor_id', 'mileage_in', 'status',
        'customer_complaint', 'diagnosis', 'promised_at', 'started_at', 'ready_at', 'delivered_at', 'closed_at',
    ];

    protected function casts(): array
    {
        return [
            'promised_at' => 'datetime',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'closed_at' => 'datetime',
            'mileage_in' => 'integer',
        ];
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** پێشکەوتن: [تەواوبوو، کۆ] */
    public function progress(): array
    {
        $jobs = $this->relationLoaded('jobCards') ? $this->jobCards : $this->jobCards()->get();

        return [$jobs->where('status', 'done')->count(), $jobs->count()];
    }

    /** ⏱️ کۆی کاتی خەمڵێنراو و ڕاستەقینە (کاتژمێر) */
    public function hours(): array
    {
        $jobs = $this->relationLoaded('jobCards') ? $this->jobCards : $this->jobCards()->get();

        return [(float) $jobs->sum('flat_rate_hours'), round($jobs->sum('actual_minutes') / 60, 2)];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(Inspection::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class)->withTrashed();
    }

    public function bay(): BelongsTo
    {
        return $this->belongsTo(ServiceBay::class, 'bay_id');
    }

    public function advisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'advisor_id');
    }

    public function jobCards(): HasMany
    {
        return $this->hasMany(JobCard::class)->orderBy('sort_order')->orderBy('id');
    }

    public function estimates(): HasMany
    {
        return $this->hasMany(Estimate::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** دوایین پشکنینی کوالیتی */
    public function qcCheck(): HasOne
    {
        return $this->hasOne(QcCheck::class)->latestOfMany('id');
    }

    public function qcChecks(): HasMany
    {
        return $this->hasMany(QcCheck::class)->latest('id');
    }

    public function diagnostics(): HasMany
    {
        return $this->hasMany(VehicleDiagnostic::class);
    }
}
