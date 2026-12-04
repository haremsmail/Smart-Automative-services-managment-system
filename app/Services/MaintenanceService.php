<?php

namespace App\Services;

use App\Models\CustomerNotification;
use App\Models\Equipment;
use App\Models\EquipmentMaintenance;
use App\Models\Expense;
use App\Models\MaintenanceReminder;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleDiagnostic;
use App\Models\WorkOrder;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M11 📡 چاککردنەوەی پێشبینیکراو و ئامێرەکان (IoT Maintenance & Equipment)
 *
 *  📡 IoT / OBD-II: ئامێری ناو ئۆتۆمبێل (یان سکانەری وەستا) کۆدی کێشە (DTC) دەنێرێت
 *      ← POST /api/v1/iot/diagnostics بە کلیلی ئامێر (X-Device-Key)
 *      ← کۆدی گرنگ/مەترسیدار ← خۆکار ئاگادارکردنەوە بۆ مۆبایلی کڕیار (Push) پێش ئەوەی ئۆتۆمبێلەکە بوەستێت
 *  ⏰ بیرخستنەوەی پێشوەختە: لە مێژووی چاککردنەوە (config/maintenance.php) کاتی داهاتوو پێشبینی دەکات
 *      ← php artisan maintenance:remind (ڕۆژانە) ← نامە بۆ کڕیار
 *  🏗️ ئامێرەکانی وۆرکشۆپ: لیفت، تەرازوو... خشتەی خزمەت و کالیبریشن، ئاگاداری بۆ ئەوانەی کاتیان هاتووە
 */
class MaintenanceService
{
    private const KEY_SETTING = 'iot_device_key_hash';

    public function __construct(private AuditService $audit) {}

    // ------------------------------------------------------------------ 📡 کۆدی کێشە (DTC)

    /** ناوی کۆد و ئاستی مەترسی لە فەرهەنگەکەوە ⬅️ [description, severity] */
    public function describe(string $code): array
    {
        $known = config('dtc.'.$code);
        if ($known) {
            return $known;
        }
        $system = ['P' => 'بزوێنەر و گێڕ', 'C' => 'شاسی (بریک، سووکان)', 'B' => 'لەشی ئۆتۆمبێل', 'U' => 'تۆڕی کۆمپیوتەر'][$code[0]] ?? '';

        return [__('کۆدی نەناسراو لە بەشی :s', ['s' => __($system)]), 'medium'];
    }

    public static function normalizeCode(string $code): ?string
    {
        $code = strtoupper(trim($code));

        return preg_match('/^[PCBU][0-9A-F]{4}$/', $code) ? $code : null;
    }

    /**
     * 📥 تۆمارکردنی کۆدێک بۆ ئۆتۆمبێلێک. هەمان کۆد ئەگەر پێشتر چالاک بێت، دووبارە نابێت (تەنها کاتەکەی نوێ دەبێتەوە).
     * کۆدی گرنگ ← یەک جار ئاگادارکردنەوە بۆ کڕیار.
     */
    public function recordCode(Vehicle $vehicle, string $code, string $source = 'manual', ?int $mileage = null, ?string $device = null, ?User $actor = null, ?int $workOrderId = null): VehicleDiagnostic
    {
        $norm = self::normalizeCode($code);
        if (! $norm) {
            throw new DomainException(__('کۆدی :code دروست نییە (نموونە: P0300).', ['code' => $code]));
        }
        [$description, $severity] = $this->describe($norm);

        return DB::transaction(function () use ($vehicle, $norm, $source, $mileage, $device, $actor, $workOrderId, $description, $severity) {
            if ($mileage && $mileage > (int) $vehicle->current_mileage) {
                $vehicle->update(['current_mileage' => $mileage]);
            }
            $diag = VehicleDiagnostic::where('vehicle_id', $vehicle->id)->where('dtc_code', $norm)->where('status', 'active')->first();
            if ($diag) {
                $diag->update(['scanned_at' => now(), 'mileage' => $mileage ?? $diag->mileage]);
            } else {
                $diag = VehicleDiagnostic::create([
                    'vehicle_id' => $vehicle->id, 'work_order_id' => $workOrderId, 'scanner_device' => $device, 'source' => $source,
                    'dtc_code' => $norm, 'description' => $description, 'severity' => $severity, 'mileage' => $mileage,
                    'status' => 'active', 'scanned_at' => now(),
                ]);
                $this->audit->record($actor, 'diagnostic.recorded', $diag, [], ['code' => $norm, 'vehicle' => $vehicle->plate_number, 'source' => $source]);
            }

            if ($diag->isUrgent() && ! $diag->notified_at) {
                CustomerNotification::create([
                    'customer_id' => $vehicle->customer_id, 'user_id' => $actor?->id, 'channel' => 'system',
                    'type' => 'diagnostic', 'ref_id' => $vehicle->id,
                    'title' => __('⚠️ کێشەیەک لە ئۆتۆمبێلەکەت دۆزرایەوە'),
                    'body' => $vehicle->plate_number.' · '.$norm.': '.__($diag->description).' — '.__('تکایە نۆرە بگرە پێش ئەوەی کێشەکە گەورە بێت.'),
                    'status' => 'sent', 'sent_at' => now(),
                ]);
                $diag->update(['notified_at' => now()]);
            }

            return $diag;
        });
    }

    /** ✅ کۆدەکە چاککرا و سڕایەوە */
    public function clearCode(User $actor, VehicleDiagnostic $diag): void
    {
        $this->authorize($actor, 'iot.manage');
        if ($diag->status !== 'active') {
            throw new DomainException('ئەم کۆدە پێشتر سڕاوەتەوە.');
        }
        $diag->update(['status' => 'cleared', 'cleared_at' => now(), 'cleared_by' => $actor->id]);
        $this->audit->record($actor, 'diagnostic.cleared', $diag, [], ['code' => $diag->dtc_code]);
    }

    // ------------------------------------------------------------------ 🔌 ئامێری IoT

    /** 🔑 کلیلێکی نوێ بۆ ئامێرەکانی IoT. تەنها یەک جار پیشان دەدرێت، لە داتابەیس تەنها hash پاشەکەوت دەکرێت. */
    public function generateDeviceKey(User $actor): string
    {
        $this->authorize($actor, 'iot.devices');
        $key = 'iot_'.Str::random(40);
        SystemSetting::put(self::KEY_SETTING, hash('sha256', $key), 'iot');
        $this->audit->record($actor, 'iot.key_generated');

        return $key;
    }

    public function hasDeviceKey(): bool
    {
        return (bool) SystemSetting::get(self::KEY_SETTING);
    }

    public function validDeviceKey(?string $key): bool
    {
        $hash = SystemSetting::get(self::KEY_SETTING);

        return $hash && $key && hash_equals($hash, hash('sha256', $key));
    }

    /**
     * 📥 داتای ئامێری IoT: {vin|plate, mileage?, codes: ["P0300", ...], device?}
     * ⬅️ ['vehicle' => plate, 'recorded' => n, 'urgent' => n]
     */
    public function ingest(array $data): array
    {
        $vehicle = ! empty($data['vin'])
            ? Vehicle::where('vin', strtoupper($data['vin']))->first()
            : Vehicle::where('plate_number', $data['plate'] ?? '')->first();
        if (! $vehicle) {
            throw new DomainException('ئۆتۆمبێلەکە نەدۆزرایەوە.');
        }
        $mileage = isset($data['mileage']) ? (int) $data['mileage'] : null;
        $urgent = 0;
        $codes = collect($data['codes'] ?? [])->map(fn ($c) => self::normalizeCode((string) $c))->filter()->unique();
        foreach ($codes as $code) {
            $diag = $this->recordCode($vehicle, $code, 'obd', $mileage, $data['device'] ?? null);
            $urgent += $diag->isUrgent() ? 1 : 0;
        }
        if ($codes->isEmpty() && $mileage && $mileage > (int) $vehicle->current_mileage) {
            $vehicle->update(['current_mileage' => $mileage]); // تەنها کیلۆمەتر (بۆ پێشبینی)
        }

        return ['vehicle' => $vehicle->plate_number, 'recorded' => $codes->count(), 'urgent' => $urgent];
    }

    // ------------------------------------------------------------------ ⏰ بیرخستنەوەی پێشوەختە

    /** مێژووی چاککردنەوەی ئۆتۆمبێلێک ⬅️ [[date, mileage, text], ...] نوێترین یەکەم */
    public function serviceHistory(Vehicle $vehicle): Collection
    {
        return WorkOrder::where('vehicle_id', $vehicle->id)->whereIn('status', ['ready', 'delivered'])
            ->with(['jobCards:id,work_order_id,title', 'invoices' => fn ($q) => $q->whereNull('voided_at')->with('lines:id,invoice_id,description')])
            ->get()
            ->map(fn (WorkOrder $wo) => [
                'date' => Carbon::parse($wo->delivered_at ?? $wo->ready_at ?? $wo->closed_at ?? $wo->updated_at)->startOfDay(),
                'mileage' => $wo->mileage_in ? (int) $wo->mileage_in : null,
                'text' => mb_strtolower($wo->jobCards->pluck('title')->merge($wo->invoices->flatMap->lines->pluck('description'))->implode(' | ')),
            ])
            ->sortByDesc('date')->values();
    }

    /** 🚗 تێکڕای کیلۆمەتری ڕۆژانە (لە مێژووی چاککردنەوە + کیلۆمەتری ئێستا). null = داتای پێویست نییە */
    public function dailyKm(Vehicle $vehicle, ?Collection $history = null): ?float
    {
        $points = ($history ?? $this->serviceHistory($vehicle))->filter(fn ($h) => $h['mileage'])->map(fn ($h) => [$h['date'], $h['mileage']]);
        if ($vehicle->current_mileage) {
            $points->push([$vehicle->updated_at->copy()->startOfDay(), (int) $vehicle->current_mileage]);
        }
        $points = $points->sortBy(fn ($p) => $p[0]->timestamp)->values();
        if ($points->count() < 2) {
            return null;
        }
        $first = $points->first();
        $last = $points->last();
        $days = $first[0]->diffInDays($last[0]);
        $km = $last[1] - $first[1];

        return $days >= 14 && $km > 0 ? round($km / $days, 1) : null;
    }

    public static function matches(string $text, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            $kw = mb_strtolower($kw);
            $hit = preg_match('/^[\x20-\x7e]+$/', $kw)
                ? preg_match('/\b'.preg_quote($kw, '/').'\b/u', $text)   // ئینگلیزی: وشەی تەواو (ac ≠ replace)
                : str_contains($text, $kw);                              // کوردی/عەرەبی: بەشێک لە وشە (زەیت ← زەیتی)
            if ($hit) {
                return true;
            }
        }

        return false;
    }

    /**
     * 🔮 بیرخستنەوەکان بۆ هەموو ئۆتۆمبێلەکان دروست/نوێ دەکاتەوە. ⬅️ ژمارەی بیرخستنەوەی نوێ
     */
    public function generateReminders(?Vehicle $only = null): int
    {
        $rules = config('maintenance.rules', []);
        $created = 0;
        $vehicles = $only ? collect([$only]) : Vehicle::whereHas('workOrders', fn ($q) => $q->whereIn('status', ['ready', 'delivered']))->get();

        foreach ($vehicles as $vehicle) {
            $history = $this->serviceHistory($vehicle);
            $perDay = $this->dailyKm($vehicle, $history);

            foreach ($rules as $key => $rule) {
                $last = $history->first(fn ($h) => self::matches($h['text'], $rule['keywords']));
                if (! $last) {
                    continue;
                }
                $dueDate = $last['date']->copy()->addMonths($rule['every_months']);
                $dueKm = $rule['every_km'] && $last['mileage'] ? $last['mileage'] + $rule['every_km'] : null;
                if ($dueKm && $perDay) {
                    $byKm = $last['date']->copy()->addDays((int) ceil($rule['every_km'] / $perDay));
                    $dueDate = $byKm->lt($dueDate) ? $byKm : $dueDate; // هەر کامیان زووتر بێت
                }

                $open = MaintenanceReminder::where('vehicle_id', $vehicle->id)->where('rule_key', $key)->whereIn('status', ['pending', 'sent'])->first();
                if ($open && $open->last_service_date?->isSameDay($last['date'])) {
                    if ($open->status === 'pending') {
                        $open->update(['due_date' => $dueDate->toDateString(), 'due_mileage' => $dueKm]);
                    }

                    continue;
                }
                $open?->update(['status' => 'completed', 'completed_at' => now()]); // کارەکە دووبارە کرایەوە

                MaintenanceReminder::create([
                    'vehicle_id' => $vehicle->id, 'customer_id' => $vehicle->customer_id, 'rule_key' => $key,
                    'service_type' => $rule['label'], 'due_date' => $dueDate->toDateString(), 'due_mileage' => $dueKm,
                    'last_service_mileage' => $last['mileage'], 'last_service_date' => $last['date']->toDateString(), 'status' => 'pending',
                ]);
                $created++;
            }
        }

        return $created;
    }

    /** 📲 ئەو بیرخستنەوانەی کاتیان نزیکە ← ئاگادارکردنەوە بۆ کڕیار. ⬅️ ژمارەی نێردراو */
    public function sendDueReminders(?User $actor = null): int
    {
        $limit = today()->addDays((int) config('maintenance.days_before', 7));
        $due = MaintenanceReminder::with('vehicle')->where('status', 'pending')
            ->where(fn ($q) => $q->whereDate('due_date', '<=', $limit)
                ->orWhereHas('vehicle', fn ($v) => $v->whereColumn('vehicles.current_mileage', '>=', 'maintenance_reminders.due_mileage')))
            ->get();

        foreach ($due as $r) {
            $this->notifyReminder($r, $actor);
        }

        return $due->count();
    }

    /** 📲 ناردنی یەک بیرخستنەوە (دەستی یان خۆکار) */
    public function notifyReminder(MaintenanceReminder $r, ?User $actor = null): void
    {
        if (in_array($r->status, ['completed', 'cancelled'], true)) {
            throw new DomainException('ئەم بیرخستنەوەیە داخراوە.');
        }
        $when = $r->due_date?->isPast() ? __('کاتەکەی هاتووە') : __('تا :date', ['date' => $r->due_date?->format('Y-m-d')]);
        CustomerNotification::create([
            'customer_id' => $r->customer_id, 'user_id' => $actor?->id, 'channel' => 'system', 'type' => 'reminder', 'ref_id' => $r->vehicle_id,
            'title' => __('🔧 کاتی چاککردنەوەی ئۆتۆمبێلەکەتە'),
            'body' => $r->vehicle?->plate_number.' · '.__($r->service_type).' · '.$when.($r->due_mileage ? ' / '.number_format($r->due_mileage).' '.__('کم') : '').' — '.__('نۆرە بگرە لە ئەپەکە.'),
            'status' => 'sent', 'sent_at' => now(),
        ]);
        $r->update(['status' => 'sent', 'sent_at' => now()]);
    }

    public function closeReminder(User $actor, MaintenanceReminder $r, bool $done): void
    {
        $this->authorize($actor, 'iot.manage');
        $r->update(['status' => $done ? 'completed' : 'cancelled', 'completed_at' => now()]);
    }

    // ------------------------------------------------------------------ 🏗️ ئامێرەکانی وۆرکشۆپ

    public function saveEquipment(User $actor, array $data, ?Equipment $equipment = null): Equipment
    {
        $this->authorize($actor, 'equipment.manage');
        $data['service_interval_days'] = max(1, min(3650, (int) ($data['service_interval_days'] ?? 180)));
        if (! $equipment && empty($data['next_service_due'])) {
            $data['next_service_due'] = today()->addDays($data['service_interval_days'])->toDateString();
        }
        $eq = $equipment ? tap($equipment)->update($data) : Equipment::create($data + ['status' => 'operational']);
        $this->audit->record($actor, $equipment ? 'equipment.updated' : 'equipment.created', $eq, [], ['name' => $eq->name]);

        return $eq;
    }

    /**
     * 🔧 تۆماری خزمەت/کالیبریشن/چاککردنەوە ← کاتی خزمەتی داهاتوو خۆکار دیاری دەکرێت.
     * تێچوو ← خەرجییەکی ئامێر لە ڕاپۆرتی دارایی.
     */
    public function logMaintenance(User $actor, Equipment $eq, string $kind, string $serviceType, string $date, float $cost = 0, ?string $performedBy = null, ?string $notes = null): EquipmentMaintenance
    {
        $this->authorize($actor, 'equipment.manage');
        if (! array_key_exists($kind, EquipmentMaintenance::KINDS)) {
            throw new DomainException('جۆری کار هەڵەیە.');
        }
        $day = Carbon::parse($date)->startOfDay();
        if ($day->gt(today())) {
            throw new DomainException('ڕێکەوت نابێت لە داهاتوودا بێت.');
        }

        return DB::transaction(function () use ($actor, $eq, $kind, $serviceType, $day, $cost, $performedBy, $notes) {
            $log = $eq->maintenances()->create([
                'kind' => $kind, 'service_type' => trim($serviceType), 'performed_by' => $performedBy,
                'service_date' => $day->toDateString(), 'cost' => max(0, round($cost, 2)), 'notes' => $notes, 'created_by' => $actor->id,
            ]);
            if (! $eq->last_service_at || $day->gte($eq->last_service_at)) {
                $eq->update([
                    'last_service_at' => $day->toDateString(),
                    'next_service_due' => $day->copy()->addDays($eq->service_interval_days ?: 180)->toDateString(),
                    'status' => $eq->status === 'retired' ? 'retired' : 'operational',
                ]);
            }
            if ($cost > 0) {
                Expense::create([
                    'branch_id' => $eq->branch_id, 'category' => 'equipment', 'amount' => round($cost, 2), 'payment_method' => 'cash',
                    'vendor' => $performedBy, 'notes' => $eq->name.' · '.$log->kindLabel().' · '.$serviceType,
                    'expense_date' => $day->toDateString(), 'recorded_by' => $actor->id,
                ]);
            }
            $this->audit->record($actor, 'equipment.maintained', $eq, [], ['kind' => $kind, 'cost' => $cost]);

            return $log;
        });
    }

    public function setEquipmentStatus(User $actor, Equipment $eq, string $status): void
    {
        $this->authorize($actor, 'equipment.manage');
        if (! array_key_exists($status, Equipment::STATUSES)) {
            throw new DomainException('دۆخ هەڵەیە.');
        }
        $old = $eq->status;
        $eq->update(['status' => $status]);
        $this->audit->record($actor, 'equipment.status', $eq, ['status' => $old], ['status' => $status]);
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
