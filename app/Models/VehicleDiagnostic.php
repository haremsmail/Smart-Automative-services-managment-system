<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 📡 M11 کۆدی کێشە (DTC) کە لە ئۆتۆمبێلەوە خوێندراوەتەوە
 *   source: manual (وەستا بە دەست/سکانەر نووسیویەتی) | obd (ئامێری IoT ی ناو ئۆتۆمبێل ناردوویەتی)
 *   status: active (ئێستا هەیە) | cleared (چاککرا و سڕایەوە)
 */
class VehicleDiagnostic extends Model
{
    public const SEVERITIES = ['low' => 'کەم', 'medium' => 'مامناوەند', 'high' => 'گرنگ', 'critical' => 'مەترسیدار'];

    protected $fillable = [
        'vehicle_id', 'work_order_id', 'scanner_device', 'source', 'dtc_code', 'description',
        'severity', 'mileage', 'status', 'scanned_at', 'notified_at', 'cleared_at', 'cleared_by',
    ];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'datetime',
            'notified_at' => 'datetime',
            'cleared_at' => 'datetime',
        ];
    }

    public function severityLabel(): string
    {
        return __(self::SEVERITIES[$this->severity] ?? (string) $this->severity);
    }

    public function isUrgent(): bool
    {
        return in_array($this->severity, ['high', 'critical'], true);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }
}
