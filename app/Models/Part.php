<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** 📦 پارچەی یەدەگ */
class Part extends Model
{
    protected $fillable = [
        'category_id', 'preferred_supplier_id', 'sku', 'barcode', 'oem_number', 'name', 'brand',
        'description', 'image_path', 'unit', 'cost_price', 'selling_price',
        'min_stock_level', 'reorder_quantity', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'cost_price' => 'decimal:2',
            'selling_price' => 'decimal:2',
            'min_stock_level' => 'decimal:2',
            'reorder_quantity' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** کۆی ژمارە لە هەموو کۆگاکان */
    public function totalStock(): float
    {
        return (float) ($this->relationLoaded('stockLevels') ? $this->stockLevels->sum('quantity') : $this->stockLevels()->sum('quantity'));
    }

    public function isLow(): bool
    {
        return $this->totalStock() <= (float) $this->min_stock_level;
    }

    /** پارچە کەمەکان: کۆی ژمارە ≤ کەمترین ئاست */
    public function scopeLowStock(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->whereRaw('(SELECT COALESCE(SUM(quantity), 0) FROM stock_levels WHERE stock_levels.part_id = parts.id) <= parts.min_stock_level');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(PartCategory::class, 'category_id');
    }

    public function preferredSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'preferred_supplier_id');
    }

    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class)->latest('id');
    }

    public function warehouses(): BelongsToMany
    {
        return $this->belongsToMany(Warehouse::class, 'stock_levels')->withPivot(['quantity', 'bin_location'])->withTimestamps();
    }
}
