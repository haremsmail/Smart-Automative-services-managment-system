<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** یەک دێڕی خەمڵاندن: کار یان پارچە، بە نرخ و کات. کڕیار جیا پەسەندی دەکات. */
class EstimateLine extends Model
{
    public const TYPES = ['labor' => 'کار', 'part' => 'پارچە', 'service' => 'خزمەتگوزاری'];

    public const PRIORITIES = ['urgent' => '🔴 پێویستە ئێستا', 'recommended' => '🟡 پێشنیار دەکرێت'];

    public const DECISIONS = ['pending' => 'چاوەڕێ', 'approved' => '✅ پەسەندکرا', 'declined' => '❌ ڕەتکرایەوە'];

    protected $fillable = [
        'estimate_id', 'line_type', 'service_id', 'part_id', 'inspection_item_id',
        'description', 'quantity', 'estimated_hours', 'priority', 'unit_price', 'discount', 'subtotal',
        'approval_status', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'estimated_hours' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'discount' => 'decimal:2',
            'subtotal' => 'decimal:2',
            'decided_at' => 'datetime',
        ];
    }

    public function computeSubtotal(): float
    {
        return max(0, round((float) $this->quantity * (float) $this->unit_price - (float) $this->discount, 2));
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ServiceCatalog::class, 'service_id');
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function inspectionItem(): BelongsTo
    {
        return $this->belongsTo(InspectionItem::class);
    }
}
