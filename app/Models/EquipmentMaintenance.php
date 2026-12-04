<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** 🔧 M11 تۆماری خزمەت / کالیبریشن / چاککردنەوەی ئامێرێک */
class EquipmentMaintenance extends Model
{
    public const KINDS = ['service' => 'خزمەتی خولی', 'calibration' => 'کالیبریشن', 'repair' => 'چاککردنەوە'];

    protected $table = 'equipment_maintenance';

    protected $fillable = [
        'equipment_id', 'kind', 'service_type', 'performed_by', 'service_date', 'cost', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'service_date' => 'date',
            'cost' => 'decimal:2',
        ];
    }

    public function kindLabel(): string
    {
        return __(self::KINDS[$this->kind] ?? $this->kind);
    }

    public function equipment(): BelongsTo
    {
        return $this->belongsTo(Equipment::class);
    }
}
