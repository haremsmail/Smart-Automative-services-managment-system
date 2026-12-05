<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    /** جۆری جووڵە: ژمارەی پۆزەتیڤ = هاتنە ژوورەوە، نێگەتیڤ = دەرچوون */
    public const TYPES = [
        'in' => '📥 وەرگرتن (کڕین)',
        'out' => '🔧 بەکارهێنان لە کار',
        'adjust' => '✏️ ڕاستکردنەوەی ژمارە',
        'return' => '↩️ گەڕاندنەوە',
        'transfer' => '🔁 گواستنەوە',
    ];

    protected $fillable = [
        'part_id', 'warehouse_id', 'movement_type', 'quantity',
        'unit_cost', 'reference_type', 'reference_id', 'notes', 'created_by'
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'unit_cost' => 'decimal:2',
        ];
    }

    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}