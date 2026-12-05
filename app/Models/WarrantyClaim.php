<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 📝 M10 داواکاری گەرەنتی
 *   internal     ← کڕیار گەڕاوەتەوە بە کێشە لە کارێکی گەرەنتیدار: pending → approved / rejected
 *   manufacturer ← گەراج داوای پارە لە کۆمپانیای دایک دەکات: pending → submitted → approved → paid  (یان rejected)
 */
class WarrantyClaim extends Model
{
    public const TYPES = ['internal' => 'گەرەنتی ناوخۆیی', 'manufacturer' => 'کۆمپانیای دایک'];

    public const STATUSES = [
        'pending' => 'چاوەڕێ',
        'submitted' => 'نێردرا بۆ کۆمپانیا',
        'approved' => 'پەسەندکرا',
        'rejected' => 'ڕەتکرایەوە',
        'paid' => 'پارە وەرگیرا',
    ];

    protected $fillable = [
        'claim_number', 'claim_type', 'warranty_id', 'vehicle_id', 'supplier_id', 'part_id', 'work_order_id',
        'claim_date', 'mileage', 'defect_description', 'claimed_amount', 'reimbursement_amount', 'cost_amount',
        'status', 'submitted_at', 'resolved_at', 'paid_at', 'notes', 'created_by', 'decided_by',
    ];

    protected function casts(): array
    {
        return [
            'claim_date' => 'date',
            'claimed_amount' => 'decimal:2',
            'reimbursement_amount' => 'decimal:2',
            'cost_amount' => 'decimal:2',
            'submitted_at' => 'datetime',
            'resolved_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function statusLabel(): string
    {
        return __(self::STATUSES[$this->status] ?? $this->status);
    }

    public function typeLabel(): string
    {
        return __(self::TYPES[$this->claim_type] ?? $this->claim_type);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['pending', 'submitted'], true)
            || ($this->claim_type === 'manufacturer' && $this->status === 'approved');
    }

    public function warranty(): BelongsTo
    {
        return $this->belongsTo(Warranty::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
