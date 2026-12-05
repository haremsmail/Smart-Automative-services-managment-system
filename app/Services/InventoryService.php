<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * M7 📦 کۆگای زیرەک
 *  - هاتن / دەرچوون / ڕاستکردنەوە (هەموو جووڵەیەک تۆمار دەکرێت)
 *  - 📍 شوێنی پارچە (Bin Location) وەک A-03-2
 *  - 📈 داواکردنی خۆکار (Predictive Reordering) بە پێی بەکارهێنانی ٩٠ ڕۆژی ڕابردوو
 *  - 🛒 فەرمانی کڕین: ڕەشنووس ← داواکرا ← وەرگیرا
 */
class InventoryService
{
    /** 📍 شێوەی شوێن: ڕاڕەو(A-Z) - ڕەف(00-99) - نهۆم(1-9) ← A-03-2 */
    public const BIN_PATTERN = '/^[A-Z]{1,2}-\d{2}-\d{1,2}$/';

    /** ڕۆژانی پاراستن: بڕێکی زیادە بۆ ئەوەی هەرگیز تەواو نەبێت */
    public const SAFETY_DAYS = 7;

    /** ماوەی شیکردنەوەی بەکارهێنان (ڕۆژ) */
    public const USAGE_WINDOW = 90;

    public function __construct(private AuditService $audit) {}

    // ------------------------------------------------------------------ کۆگا

    /** کۆگای سەرەکیی لقێک (ئەگەر نەبوو دروست دەکرێت) */
    public function defaultWarehouse(?int $branchId = null): Warehouse
    {
        $branchId ??= Branch::where('is_active', true)->value('id');

        return Warehouse::firstOrCreate(
            ['branch_id' => $branchId, 'code' => 'MAIN-'.($branchId ?? 0)],
            ['name' => 'کۆگای سەرەکی', 'is_active' => true],
        );
    }

    private function level(Part $part, Warehouse $warehouse, bool $lock = true): StockLevel
    {
        $q = StockLevel::where('part_id', $part->id)->where('warehouse_id', $warehouse->id);
        $level = $lock ? $q->lockForUpdate()->first() : $q->first();

        return $level ?? StockLevel::create(['part_id' => $part->id, 'warehouse_id' => $warehouse->id, 'quantity' => 0]);
    }

    public function stock(Part $part, Warehouse $warehouse): float
    {
        return (float) StockLevel::where('part_id', $part->id)->where('warehouse_id', $warehouse->id)->value('quantity');
    }

    // ------------------------------------------------------------------ جووڵەکان

    /** 📥 هاتنە ژوورەوە (کڕین، گەڕاندنەوە) */
    public function receive(User $actor, Part $part, Warehouse $warehouse, float $qty, ?float $unitCost = null, ?string $referenceType = null, ?int $referenceId = null, string $type = 'in', ?string $notes = null): StockMovement
    {
        $this->authorize($actor, 'inventory.manage');

        return $this->restock($actor, $part, $warehouse, $qty, $unitCost, $referenceType, $referenceId, $type, $notes);
    }

    /**
     * 📥 زیادکردن بۆ کۆگا بەبێ پشکنینی مۆڵەتی کۆگا.
     * تەنها خزمەتگوزارییەکان بەکاریدەهێنن کە خۆیان مۆڵەتیان پشکنیوە (گەڕاندنەوەی فرۆشتن، وەرگرتنی بار).
     */
    public function restock(User $actor, Part $part, Warehouse $warehouse, float $qty, ?float $unitCost = null, ?string $referenceType = null, ?int $referenceId = null, string $type = 'in', ?string $notes = null): StockMovement
    {
        if ($qty <= 0) {
            throw new DomainException('ژمارە دەبێت لە سفر زیاتر بێت.');
        }

        return DB::transaction(function () use ($actor, $part, $warehouse, $qty, $unitCost, $referenceType, $referenceId, $type, $notes) {
            $level = $this->level($part, $warehouse);
            $level->increment('quantity', $qty);

            return StockMovement::create([
                'part_id' => $part->id, 'warehouse_id' => $warehouse->id, 'movement_type' => $type,
                'quantity' => $qty, 'unit_cost' => $unitCost ?? $part->cost_price,
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
                'notes' => $notes, 'created_by' => $actor->id,
            ]);
        });
    }

    /** 🔧 دەرچوون (بەکارهێنان لە کار). ئەگەر بەس نەبوو ← هەڵە */
    public function issue(User $actor, Part $part, Warehouse $warehouse, float $qty, ?string $referenceType = null, ?int $referenceId = null, ?string $notes = null): StockMovement
    {
        if ($qty <= 0) {
            throw new DomainException('ژمارە دەبێت لە سفر زیاتر بێت.');
        }

        return DB::transaction(function () use ($actor, $part, $warehouse, $qty, $referenceType, $referenceId, $notes) {
            $level = $this->level($part, $warehouse);
            if ((float) $level->quantity < $qty) {
                throw new DomainException(__('بڕی پێویست لە کۆگا نییە: :name (ماوە: :left)', ['name' => $part->name, 'left' => (float) $level->quantity]));
            }
            $level->decrement('quantity', $qty);

            return StockMovement::create([
                'part_id' => $part->id, 'warehouse_id' => $warehouse->id, 'movement_type' => 'out',
                'quantity' => -$qty, 'unit_cost' => $part->cost_price,
                'reference_type' => $referenceType, 'reference_id' => $referenceId,
                'notes' => $notes, 'created_by' => $actor->id,
            ]);
        });
    }

    /** ✏️ ڕاستکردنەوە (دوای ژماردنی دەستی): ژمارەی نوێ دادەنێت */
    public function adjust(User $actor, Part $part, Warehouse $warehouse, float $newQty, string $reason): ?StockMovement
    {
        $this->authorize($actor, 'inventory.manage');
        if ($newQty < 0) {
            throw new DomainException('ژمارە ناتوانێت نێگەتیڤ بێت.');
        }
        if (trim($reason) === '') {
            throw new DomainException('هۆکاری ڕاستکردنەوە بنووسە.');
        }

        return DB::transaction(function () use ($actor, $part, $warehouse, $newQty, $reason) {
            $level = $this->level($part, $warehouse);
            $delta = round($newQty - (float) $level->quantity, 2);
            if ($delta == 0.0) {
                return null;
            }
            $level->update(['quantity' => $newQty]);

            $movement = StockMovement::create([
                'part_id' => $part->id, 'warehouse_id' => $warehouse->id, 'movement_type' => 'adjust',
                'quantity' => $delta, 'unit_cost' => $part->cost_price, 'notes' => $reason, 'created_by' => $actor->id,
            ]);
            $this->audit->record($actor, 'stock.adjusted', $part, [], ['delta' => $delta, 'reason' => $reason]);

            return $movement;
        });
    }

    /** 📍 دانانی شوێنی پارچە: A-03-2 */
    public function setBin(User $actor, Part $part, Warehouse $warehouse, ?string $bin): void
    {
        $this->authorize($actor, 'inventory.manage');
        $bin = $bin ? strtoupper(trim($bin)) : null;
        if ($bin !== null && ! preg_match(self::BIN_PATTERN, $bin)) {
            throw new DomainException('شوێنی پارچە دەبێت وەک A-03-2 بێت (ڕاڕەو-ڕەف-نهۆم).');
        }

        DB::transaction(fn () => $this->level($part, $warehouse)->update(['bin_location' => $bin]));
    }

    // ------------------------------------------------------------------ 📈 داواکردنی خۆکار

    /** تێکڕای بەکارهێنانی ڕۆژانە لە ٩٠ ڕۆژی ڕابردوو */
    public function dailyUsage(Part $part): float
    {
        $used = -1 * (float) StockMovement::where('part_id', $part->id)
            ->where('movement_type', 'out')
            ->where('created_at', '>=', now()->subDays(self::USAGE_WINDOW))
            ->sum('quantity');

        return round($used / self::USAGE_WINDOW, 3);
    }

    /**
     * 🧠 پێشبینی:
     *   خاڵی داواکردن = بەکارهێنانی ڕۆژانە × (ماوەی گەیاندنی دابینکەر + ٧ ڕۆژی پاراستن)
     *   ئەگەر ژمارەی ئێستا ≤ خاڵی داواکردن ← داوا بکە
     *   بڕی پێشنیارکراو = بەشی ٣٠ ڕۆژ + خاڵی داواکردن − ژمارەی ئێستا (لانیکەم بڕی داواکردنی پارچەکە)
     *
     * ⬅️ [part, stock, daily_usage, days_left, lead_time, reorder_point, suggested_qty, supplier, reason]
     */
    public function reorderSuggestions(): Collection
    {
        $usage = StockMovement::query()
            ->where('movement_type', 'out')
            ->where('created_at', '>=', now()->subDays(self::USAGE_WINDOW))
            ->selectRaw('part_id, -SUM(quantity) as used')
            ->groupBy('part_id')
            ->pluck('used', 'part_id');

        $onOrder = $this->onOrder();

        return Part::with(['preferredSupplier', 'stockLevels'])
            ->where('is_active', true)
            ->get()
            ->map(function (Part $part) use ($usage, $onOrder) {
                $stock = $part->totalStock();
                $incoming = (float) ($onOrder[$part->id] ?? 0);
                $daily = round(((float) ($usage[$part->id] ?? 0)) / self::USAGE_WINDOW, 3);
                $lead = $part->preferredSupplier?->lead_time_days ?? 3;
                $reorderPoint = max((float) $part->min_stock_level, ceil($daily * ($lead + self::SAFETY_DAYS)));

                // 🚚 ئەوەی پێشتر داواکراوە و لە ڕێگادایە حیساب دەکرێت (بۆ ئەوەی دووجار داوا نەکرێت)
                if ($stock + $incoming > $reorderPoint) {
                    return null;
                }

                $suggested = max((float) $part->reorder_quantity ?: 1, ceil($daily * 30 + $reorderPoint - $stock - $incoming));

                return [
                    'part' => $part,
                    'stock' => $stock,
                    'on_order' => $incoming,
                    'daily_usage' => $daily,
                    'days_left' => $daily > 0 ? (int) floor($stock / $daily) : null,
                    'lead_time' => $lead,
                    'reorder_point' => $reorderPoint,
                    'suggested_qty' => $suggested,
                    'supplier' => $part->preferredSupplier,
                    'reason' => $daily > 0
                        ? __('ڕۆژانە :daily بەکاردێت، :days ڕۆژی تر تەواو دەبێت', ['daily' => $daily, 'days' => $daily > 0 ? (int) floor($stock / $daily) : 0])
                        : __('لە کەمترین ئاست کەمترە (:min)', ['min' => (float) $part->min_stock_level]),
                ];
            })
            ->filter()
            ->sortBy(fn ($s) => $s['days_left'] ?? -1)
            ->values();
    }

    /** 🚚 بڕی لە ڕێگادا: partId => (داواکراو − گەیشتوو) لە فەرمانە کراوەکان */
    public function onOrder(): Collection
    {
        return \App\Models\PurchaseOrderLine::query()
            ->whereHas('purchaseOrder', fn ($q) => $q->whereIn('status', PurchaseOrder::OPEN))
            ->selectRaw('part_id, SUM(ordered_quantity - received_quantity) as qty')
            ->groupBy('part_id')
            ->pluck('qty', 'part_id')
            ->map(fn ($q) => max(0, (float) $q));
    }
    /**
     * 🛒 فەرمانی کڕینی ڕەشنووس بۆ هەر دابینکەرێک.
     * $lines = [partId => qty]
     * ⬅️ لیستی فەرمانە دروستکراوەکان
     */
    public function createPurchaseOrders(User $actor, array $lines, ?Warehouse $warehouse = null): Collection
    {
        $this->authorize($actor, 'purchasing.manage');
        $warehouse ??= $this->defaultWarehouse($actor->branch_id);

        $parts = Part::with('preferredSupplier')->whereIn('id', array_keys($lines))->get();
        if ($parts->isEmpty()) {
            throw new DomainException('هیچ پارچەیەک هەڵنەبژێردراوە.');
        }
        if ($parts->contains(fn ($p) => ! $p->preferred_supplier_id)) {
            throw new DomainException(__('ئەم پارچەیە دابینکەری نییە: :name', ['name' => $parts->first(fn ($p) => ! $p->preferred_supplier_id)->name]));
        }

        return DB::transaction(function () use ($actor, $parts, $lines, $warehouse) {
            return $parts->groupBy('preferred_supplier_id')->map(function ($group, $supplierId) use ($actor, $lines, $warehouse) {
                $supplier = Supplier::findOrFail($supplierId);
                $po = PurchaseOrder::create([
                    'po_number' => 'TMP-'.uniqid(), 'supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id,
                    'status' => 'draft', 'expected_at' => now()->addDays($supplier->lead_time_days)->toDateString(),
                    'created_by' => $actor->id,
                ]);
                $po->update(['po_number' => sprintf('PO-%05d', $po->id)]);

                foreach ($group as $part) {
                    $qty = max(1, (float) $lines[$part->id]);
                    $po->lines()->create([
                        'part_id' => $part->id, 'ordered_quantity' => $qty, 'received_quantity' => 0,
                        'unit_cost' => $part->cost_price, 'subtotal' => round($qty * (float) $part->cost_price, 2),
                    ]);
                }
                $po->update(['total_amount' => $po->lines()->sum('subtotal')]);
                $this->audit->record($actor, 'purchase_order.created', $po, [], ['supplier' => $supplier->name]);

                return $po;
            })->values();
        });
    }

    /** 📤 ناردن بۆ دابینکەر (M9: لینکی تایبەت بۆ دابینکەر دروست دەبێت) */
    public function markOrdered(User $actor, PurchaseOrder $po): void
    {
        app(ProcurementService::class)->send($actor, $po);
    }

    /**
     * 📥 وەرگرتنی خێرا: هەمووی قبووڵ دەکرێت. $received = [lineId => qty]
     * بۆ پشکنینی وردتر (ڕەتکردنەوە، نرخی ڕاستەقینە، هەڵسەنگاندن) ProcurementService::receive بەکاربهێنە.
     */
    public function receivePurchaseOrder(User $actor, PurchaseOrder $po, array $received): void
    {
        app(ProcurementService::class)->receive($actor, $po, collect($received)->map(fn ($q) => ['received' => (float) $q])->all());
    }

    /** 💰 بەهای کۆگا (بە نرخی کڕین) */
    public function stockValue(): float
    {
        return (float) StockLevel::join('parts', 'parts.id', '=', 'stock_levels.part_id')
            ->selectRaw('COALESCE(SUM(stock_levels.quantity * parts.cost_price), 0) as v')
            ->value('v');
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
