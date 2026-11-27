<?php

namespace App\Models;

use App\Support\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 🚨 داواکاری چاککردنەوە: ئۆتۆمبێلی کڕیار لە شوێنێک تێکچووە و گەراج یارمەتی دەنێرێت.
 */
class RepairRequest extends Model
{
    /** جۆری کێشە ← شارەزایی پێویست (بۆ AI Dispatch) */
    public const ISSUE_TYPES = [
        'battery' => ['label' => 'باتری', 'skill' => 'electrical'],
        'flat_tire' => ['label' => 'پەنچەری تایە', 'skill' => 'tires'],
        'overheating' => ['label' => 'گەرمبوونی بزوێنەر', 'skill' => 'engine'],
        'wont_start' => ['label' => 'ئیش ناکات / دەست پێناکات', 'skill' => 'electrical'],
        'brakes' => ['label' => 'کێشەی بریک', 'skill' => 'brakes'],
        'accident' => ['label' => 'ڕووداو', 'skill' => null],
        'other' => ['label' => 'کێشەی تر', 'skill' => null],
    ];

    public const STATUSES = [
        'pending' => 'نێردرا، چاوەڕێی وەڵام',
        'accepted' => 'وەرگیرا',
        'dispatched' => 'وەستا لە ڕێگادایە',
        'arrived' => 'وەستا گەیشت',
        'resolved' => 'لە شوێنی خۆی چاککرا',
        'towed' => 'ڕاکێشرا بۆ گەراج',
        'rejected' => 'ڕەتکرایەوە',
        'cancelled' => 'هەڵوەشێنرایەوە',
    ];

    /** دۆخە کراوەکان (هێشتا کاری لەسەرە) */
    public const OPEN = ['pending', 'accepted', 'dispatched', 'arrived'];

    /** گۆڕانی دۆخ: تەنها ئەم ڕێگایانە ڕێگەپێدراون */
    public const TRANSITIONS = [
        'pending' => ['accepted', 'dispatched', 'rejected', 'cancelled'],
        'accepted' => ['dispatched', 'rejected', 'cancelled'],
        'dispatched' => ['arrived', 'cancelled'],
        'arrived' => ['resolved', 'towed'],
        'resolved' => [],
        'towed' => [],
        'rejected' => [],
        'cancelled' => [],
    ];

    protected $fillable = [
        'reference', 'customer_id', 'vehicle_id', 'branch_id', 'technician_id',
        'technician_latitude', 'technician_longitude', 'technician_location_at',
        'issue_type', 'description', 'latitude', 'longitude', 'location_note', 'distance_km',
        'status', 'cancel_reason', 'resolution_notes',
        'accepted_at', 'dispatched_at', 'arrived_at', 'closed_at', 'handled_by',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'distance_km' => 'float',
            'technician_latitude' => 'float',
            'technician_longitude' => 'float',
            'technician_location_at' => 'datetime',
            'accepted_at' => 'datetime',
            'dispatched_at' => 'datetime',
            'arrived_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', self::OPEN);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function canMoveTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function issueLabel(): string
    {
        return __(self::ISSUE_TYPES[$this->issue_type]['label'] ?? $this->issue_type);
    }

    public function requiredSkill(): ?string
    {
        return self::ISSUE_TYPES[$this->issue_type]['skill'] ?? null;
    }

    public function mapUrl(): string
    {
        return "https://www.google.com/maps?q={$this->latitude},{$this->longitude}";
    }

    /** 📡 دۆخەکانی کە شوێنی وەستا تێیدا دەبینرێت و دەنێردرێت */
    public const TRACKING = ['dispatched', 'arrived'];

    public function isTracking(): bool
    {
        return in_array($this->status, self::TRACKING, true);
    }

    public function hasTechnicianLocation(): bool
    {
        return $this->technician_latitude !== null && $this->technician_longitude !== null;
    }

    /** دووری وەستا لە ئۆتۆمبێلی کڕیار (کم) */
    public function technicianDistanceKm(): ?float
    {
        if (! $this->hasTechnicianLocation()) {
            return null;
        }

        return Geo::distanceKm($this->technician_latitude, $this->technician_longitude, $this->latitude, $this->longitude);
    }

    /** ڕێنمایی Google Maps بۆ وەستا: لە شوێنی خۆیەوە بۆ لای کڕیار */
    public function navigationUrl(): string
    {
        return "https://www.google.com/maps/dir/?api=1&destination={$this->latitude},{$this->longitude}&travelmode=driving";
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

    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
