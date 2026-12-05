<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M9 🚚 کڕین و دابینکەران (Procurement & Vendor Management)
 *
 *  ⭐ تۆماری دابینکەران: هەڵسەنگاندنی خۆکار بە پێی کات، تەواوی، کوالیتی و نرخ (A/B/C/D)
 *  🤖 فەرمانی کڕینی خۆکار (PO Automation): هەموو ڕۆژێک لە پێشبینییەوە ڕەشنووس دروست دەبێت
 *  📤 ناردن: لینکی تایبەت + WhatsApp ← دابینکەر دەیبینێت و پشتڕاستی دەکاتەوە (بەبێ هەژمار)
 *  📥 وەرگرتنی بار (GRN): بڕی گەیشتوو، قبووڵکراو، ڕەتکراو + هۆکار ← تەنها قبووڵکراو دەچێتە کۆگا
 *  💸 قەرزی دابینکەر و پارەدان پێی
 */
class ProcurementService
{
    public function __construct(private InventoryService $inventory, private AuditService $audit) {}

    // ------------------------------------------------------------------ 🛒 فەرمان

    /** فەرمانی دەستی: $lines = [partId => ['qty' => 10, 'cost' => 9000]] */
    public function createOrder(User $actor, Supplier $supplier, array $lines, ?string $notes = null): PurchaseOrder
    {
        $this->authorize($actor, 'purchasing.manage');
        if (! $supplier->is_active) {
            throw new DomainException('ئەم دابینکەرە ناچالاکە.');
        }

        return DB::transaction(function () use ($actor, $supplier, $lines, $notes) {
            $po = PurchaseOrder::create([
                'po_number' => 'TMP-'.Str::random(12), 'supplier_id' => $supplier->id,
                'warehouse_id' => $this->inventory->defaultWarehouse($actor->branch_id)->id,
                'status' => 'draft', 'expected_at' => now()->addDays($supplier->lead_time_days)->toDateString(),
                'notes' => $notes, 'created_by' => $actor->id,
            ]);
            $po->update(['po_number' => sprintf('PO-%05d', $po->id)]);
            $this->syncLines($po, $lines);
            $this->audit->record($actor, 'purchase_order.created', $po, [], ['supplier' => $supplier->name, 'manual' => true]);

            return $po->fresh('lines');
        });
    }

    /** ✏️ گۆڕینی دێڕەکانی ڕەشنووس */
    public function updateDraft(User $actor, PurchaseOrder $po, array $lines, ?string $notes = null): PurchaseOrder
    {
        $this->authorize($actor, 'purchasing.manage');
        if ($po->status !== 'draft') {
            throw new DomainException('تەنها ڕەشنووس دەگۆڕدرێت.');
        }

        return DB::transaction(function () use ($po, $lines, $notes) {
            $po->lines()->delete();
            $this->syncLines($po, $lines);
            $po->update(['notes' => $notes]);

            return $po->fresh('lines');
        });
    }

    private function syncLines(PurchaseOrder $po, array $lines): void
    {
        $parts = Part::whereIn('id', array_keys($lines))->get()->keyBy('id');
        foreach ($lines as $partId => $l) {
            $qty = round((float) ($l['qty'] ?? 0), 2);
            $part = $parts[$partId] ?? null;
            if (! $part || $qty <= 0) {
                continue;
            }
            $cost = isset($l['cost']) && $l['cost'] !== '' ? round((float) $l['cost'], 2) : (float) $part->cost_price;
            if ($cost < 0) {
                throw new DomainException('نرخ ناتوانێت نێگەتیڤ بێت.');
            }
            $po->lines()->create([
                'part_id' => $part->id, 'ordered_quantity' => $qty, 'received_quantity' => 0,
                'unit_cost' => $cost, 'subtotal' => round($qty * $cost, 2),
            ]);
        }
        if (! $po->lines()->exists()) {
            throw new DomainException('هیچ پارچەیەک زیاد نەکراوە.');
        }
        $po->update(['total_amount' => $po->lines()->sum('subtotal')]);
    }

    /** 📤 ناردن بۆ دابینکەر: ڕەشنووس ← نێردرا + لینکی تایبەت */
    public function send(User $actor, PurchaseOrder $po): PurchaseOrder
    {
        $this->authorize($actor, 'purchasing.manage');
        if ($po->status !== 'draft') {
            throw new DomainException('تەنها ڕەشنووس دەتوانرێت بنێردرێت.');
        }
        $lead = (int) ($po->supplier?->lead_time_days ?? 3);
        $po->update([
            'status' => 'ordered', 'ordered_at' => now(), 'sent_at' => now(),
            'expected_at' => now()->addDays($lead)->toDateString(),
            'public_token' => $po->public_token ?: Str::random(40),
        ]);
        $this->audit->record($actor, 'purchase_order.ordered', $po);

        return $po;
    }

    public function cancel(User $actor, PurchaseOrder $po, string $reason): void
    {
        $this->authorize($actor, 'purchasing.manage');
        if (! in_array($po->status, ['draft', 'ordered'], true)) {
            throw new DomainException('فەرمانێک کە کاڵای گەیشتووە هەڵناوەشێتەوە.');
        }
        $po->update(['status' => 'cancelled', 'cancelled_at' => now(), 'notes' => trim(($po->notes ? $po->notes."\n" : '').'❌ '.$reason)]);
        $this->audit->record($actor, 'purchase_order.cancelled', $po, [], ['reason' => $reason]);
    }

    /** 💬 دەقی WhatsApp بۆ دابینکەر (لەگەڵ لینک) */
    public function whatsappText(PurchaseOrder $po): string
    {
        $po->loadMissing('lines.part', 'supplier');
        $lines = $po->lines->map(fn ($l) => '• '.$l->part?->name.' ('.($l->part?->oem_number ?: $l->part?->sku).') × '.(float) $l->ordered_quantity)->implode("\n");

        return __('سڵاو :name', ['name' => $po->supplier?->contact_person ?: $po->supplier?->name])."\n"
            .__('فەرمانی کڕینی :no', ['no' => $po->po_number])."\n\n".$lines."\n\n"
            .($po->public_token ? __('بینین و پشتڕاستکردنەوە:').' '.route('po.public', $po->public_token) : '');
    }

    // ------------------------------------------------------------------ 🔗 لای دابینکەر (بەبێ هەژمار)

    public function markViewedBySupplier(PurchaseOrder $po): void
    {
        if (! $po->supplier_viewed_at) {
            $po->forceFill(['supplier_viewed_at' => now()])->save();
        }
    }

    /** ✅ دابینکەر پشتڕاستی دەکاتەوە و ڕێکەوتی گەیاندن دەنووسێت */
    public function supplierConfirm(PurchaseOrder $po, ?string $deliveryDate, ?string $note): void
    {
        if ($po->status !== 'ordered') {
            throw new DomainException('ئەم فەرمانە ئێستا ناتوانرێت پشتڕاست بکرێتەوە.');
        }
        $date = $deliveryDate ? Carbon::parse($deliveryDate)->startOfDay() : null;
        if ($date && ($date->lt(today()) || $date->gt(today()->addDays(180)))) {
            throw new DomainException('ڕێکەوتی گەیاندن دروست نییە.');
        }
        $po->forceFill([
            'supplier_confirmed_at' => now(),
            'expected_at' => $date?->toDateString() ?? $po->expected_at,
            'supplier_note' => $note ? Str::limit(strip_tags($note), 490) : null,
        ])->save();
        $this->audit->record(null, 'purchase_order.supplier_confirmed', $po, [], ['expected_at' => $po->expected_at?->toDateString()]);
    }

    // ------------------------------------------------------------------ 📥 وەرگرتنی بار (GRN)

    /**
     * $lines = [poLineId => ['received' => 10, 'rejected' => 1, 'reason' => 'damaged', 'cost' => 9500]]
     *  - تەنها قبووڵکراو (received − rejected) دەچێتە کۆگا و لە «ماوە» کەم دەبێتەوە
     *  - نرخی تێچووی پارچە بە تێکڕای کێشراو (Weighted Average) نوێ دەبێتەوە
     */
    public function receive(User $actor, PurchaseOrder $po, array $lines, ?string $supplierInvoiceNo = null, ?int $rating = null, ?string $notes = null): GoodsReceipt
    {
        $this->authorize($actor, 'inventory.manage');
        if (! in_array($po->status, ['ordered', 'partial'], true)) {
            throw new DomainException('ئەم فەرمانە هێشتا نەنێردراوە بۆ دابینکەر.');
        }
        if ($rating !== null && ($rating < 1 || $rating > 5)) {
            throw new DomainException('هەڵسەنگاندن دەبێت لە ١ تا ٥ بێت.');
        }

        return DB::transaction(function () use ($actor, $po, $lines, $supplierInvoiceNo, $rating, $notes) {
            $po = PurchaseOrder::lockForUpdate()->with('lines.part', 'warehouse', 'supplier')->findOrFail($po->id);
            $warehouse = $po->warehouse ?? $this->inventory->defaultWarehouse($actor->branch_id);

            $grn = GoodsReceipt::create([
                'grn_number' => 'TMP-'.Str::random(12), 'purchase_order_id' => $po->id, 'supplier_id' => $po->supplier_id,
                'received_by' => $actor->id, 'supplier_invoice_no' => $supplierInvoiceNo ? trim($supplierInvoiceNo) : null,
                'on_time' => ! $po->expected_at || today()->lte($po->expected_at), 'rating' => $rating, 'notes' => $notes,
            ]);
            $grn->update(['grn_number' => sprintf('GRN-%05d', $grn->id)]);

            $value = 0.0;
            foreach ($po->lines as $line) {
                $in = $lines[$line->id] ?? null;
                $received = round((float) ($in['received'] ?? 0), 2);
                $rejected = round((float) ($in['rejected'] ?? 0), 2);
                if ($received <= 0) {
                    continue;
                }
                if ($rejected < 0 || $rejected > $received) {
                    throw new DomainException(__('بڕی ڕەتکراوە دروست نییە: :name', ['name' => $line->part->name]));
                }
                if ($rejected > 0 && empty($in['reason'])) {
                    throw new DomainException(__('هۆکاری ڕەتکردنەوە بنووسە: :name', ['name' => $line->part->name]));
                }
                $accepted = round($received - $rejected, 2);
                $remaining = round((float) $line->ordered_quantity - (float) $line->received_quantity, 2);
                if ($accepted > $remaining) {
                    throw new DomainException(__('زیاتر لە بڕی داواکراو: :name', ['name' => $line->part->name]));
                }
                $cost = isset($in['cost']) && $in['cost'] !== '' && $in['cost'] !== null ? round((float) $in['cost'], 2) : (float) $line->unit_cost;
                if ($cost < 0) {
                    throw new DomainException('نرخ ناتوانێت نێگەتیڤ بێت.');
                }

                $grn->lines()->create([
                    'purchase_order_line_id' => $line->id, 'part_id' => $line->part_id,
                    'received_qty' => $received, 'accepted_qty' => $accepted, 'rejected_qty' => $rejected,
                    'reject_reason' => $rejected > 0 ? Str::limit((string) $in['reason'], 250) : null, 'unit_cost' => $cost,
                ]);

                if ($accepted > 0) {
                    $this->updateAverageCost($line->part, $accepted, $cost);
                    $this->inventory->restock($actor, $line->part, $warehouse, $accepted, $cost, 'PurchaseOrder', $po->id, 'in', $grn->grn_number);
                    $line->increment('received_quantity', $accepted);
                    $value += $accepted * $cost;
                }
            }

            if (! $grn->lines()->exists()) {
                throw new DomainException('هیچ بڕێک نەنووسراوە.');
            }

            $grn->update(['total_value' => round($value, 2)]);
            $complete = $po->lines()->get()->every(fn ($l) => (float) $l->received_quantity >= (float) $l->ordered_quantity);
            $po->update(['status' => $complete ? 'received' : 'partial', 'received_at' => $complete ? now() : null]);
            $this->audit->record($actor, 'purchase_order.received', $po, [], ['grn' => $grn->grn_number, 'value' => round($value, 2)]);

            return $grn->fresh('lines');
        });
    }

    /** 🧮 تێکڕای کێشراو: (ژمارەی کۆن × نرخی کۆن + ژمارەی نوێ × نرخی نوێ) ÷ کۆی ژمارە */
    private function updateAverageCost(Part $part, float $qty, float $cost): void
    {
        $stock = max(0, (float) StockLevel::where('part_id', $part->id)->sum('quantity'));
        $avg = ($stock + $qty) > 0 ? (($stock * (float) $part->cost_price) + ($qty * $cost)) / ($stock + $qty) : $cost;
        $part->update(['cost_price' => round($avg, 2)]);
    }

    // ------------------------------------------------------------------ 🤖 داواکردنی خۆکار

    /**
     * 🤖 لە پێشبینییەوە ڕەشنووسی فەرمان دروست دەکات (بۆ هەر دابینکەرێک یەک فەرمان).
     * پارچەی بێ دابینکەر و ئەوانەی پێشتر لە ڕێگادان پشتگوێ دەخرێن.
     * $actor = null ← سیستەم (فەرمانی ڕۆژانەی Scheduler)
     */
    public function autoReorder(?User $actor = null): Collection
    {
        if ($actor) {
            $this->authorize($actor, 'purchasing.manage');
        }
        $suggestions = $this->inventory->reorderSuggestions()->filter(fn ($s) => $s['supplier'] && $s['supplier']->is_active);
        if ($suggestions->isEmpty()) {
            return collect();
        }

        return DB::transaction(function () use ($actor, $suggestions) {
            return $suggestions->groupBy(fn ($s) => $s['supplier']->id)->map(function (Collection $group) use ($actor) {
                $supplier = $group->first()['supplier'];
                $po = PurchaseOrder::create([
                    'po_number' => 'TMP-'.Str::random(12), 'supplier_id' => $supplier->id,
                    'warehouse_id' => $this->inventory->defaultWarehouse($actor?->branch_id)->id,
                    'status' => 'draft', 'expected_at' => now()->addDays($supplier->lead_time_days)->toDateString(),
                    'created_by' => $actor?->id, 'is_auto' => true,
                    'notes' => __('🤖 دروستکراو بە داواکردنی خۆکار'),
                ]);
                $po->update(['po_number' => sprintf('PO-%05d', $po->id)]);
                $this->syncLines($po, $group->mapWithKeys(fn ($s) => [$s['part']->id => ['qty' => $s['suggested_qty']]])->all());
                $this->audit->record($actor, 'purchase_order.created', $po, [], ['supplier' => $supplier->name, 'auto' => true]);

                return $po;
            })->values();
        });
    }

    public function autoReorderEnabled(): bool
    {
        return (bool) SystemSetting::get('procurement.auto_reorder', false);
    }

    // ------------------------------------------------------------------ ⭐ هەڵسەنگاندنی دابینکەر

    /**
     * ⭐ کارتی هەڵسەنگاندن (0-100) لە داتای ڕاستەقینەوە:
     *   ⏰ لەکاتی خۆیدا  35% — ڕێژەی بارە گەیشتووەکان لە کاتی خۆیدا
     *   📦 تەواوی       25% — قبووڵکراو ÷ داواکراو (لە فەرمانە داخراوەکاندا)
     *   ✅ کوالیتی      30% — قبووڵکراو ÷ گەیشتوو (ڕەتکراوەکان دەیکەنە خوارەوە)
     *   ⭐ هەڵسەنگاندن 10% — تێکڕای ئەستێرەی کۆگادار
     */
    public function scorecard(Supplier $supplier): array
    {
        $receipts = $supplier->receipts()->with('lines')->get();
        $lines = $receipts->flatMap->lines;
        $receivedQty = (float) $lines->sum('received_qty');
        $acceptedQty = (float) $lines->sum('accepted_qty');

        $closedOrders = $supplier->purchaseOrders()->whereIn('status', ['partial', 'received'])->with('lines')->get();
        $ordered = (float) $closedOrders->flatMap->lines->sum('ordered_quantity');
        $filled = (float) $closedOrders->flatMap->lines->sum('received_quantity');

        $onTime = $receipts->count() ? $receipts->where('on_time', true)->count() / $receipts->count() * 100 : null;
        $quality = $receivedQty > 0 ? $acceptedQty / $receivedQty * 100 : null;
        $fill = $ordered > 0 ? min(100, $filled / $ordered * 100) : null;
        $ratingAvg = $receipts->whereNotNull('rating')->avg('rating');

        // ⏱️ ماوەی گەیاندنی ڕاستەقینە (ناردن ← یەکەم بار)
        $leadDays = $supplier->purchaseOrders()->whereNotNull('sent_at')->with(['receipts' => fn ($q) => $q->oldest()])->get()
            ->map(fn ($po) => ($first = $po->receipts->sortBy('created_at')->first()) ? $po->sent_at->diffInDays($first->created_at) : null)
            ->filter(fn ($d) => $d !== null)->avg();

        $score = null;
        if ($receipts->count()) {
            $score = round(
                0.35 * ($onTime ?? 100) + 0.25 * ($fill ?? 100) + 0.30 * ($quality ?? 100) + 0.10 * (($ratingAvg ?? 4) / 5 * 100)
            );
        }

        return [
            'score' => $score,
            'grade' => $score === null ? null : ($score >= 90 ? 'A' : ($score >= 75 ? 'B' : ($score >= 60 ? 'C' : 'D'))),
            'on_time' => $onTime === null ? null : round($onTime),
            'fill' => $fill === null ? null : round($fill),
            'quality' => $quality === null ? null : round($quality, 1),
            'rating' => $ratingAvg === null ? null : round($ratingAvg, 1),
            'lead_days' => $leadDays === null ? null : round($leadDays, 1),
            'promised_lead' => $supplier->lead_time_days,
            'receipts' => $receipts->count(),
            'rejected_qty' => round($receivedQty - $acceptedQty, 2),
            'orders' => $supplier->purchaseOrders()->count(),
            'open_orders' => $supplier->purchaseOrders()->open()->count(),
            'spend' => round((float) $receipts->sum('total_value'), 2),
            'balance' => $supplier->balance(),
        ];
    }

    /**
     * 💲 بەراوردی نرخ: دوایین نرخی هەر دابینکەرێک بۆ پارچەیەک (لە بارە وەرگیراوەکانەوە)
     * ⬅️ [supplier, last_cost, date, qty] بە ڕیزبەندی هەرزانترین
     */
    public function priceComparison(Part $part): Collection
    {
        return GoodsReceiptLine::with('receipt.supplier')->where('part_id', $part->id)->latest('id')->get()
            ->groupBy(fn ($l) => $l->receipt->supplier_id)
            ->map(fn ($g) => [
                'supplier' => $g->first()->receipt->supplier,
                'last_cost' => (float) $g->first()->unit_cost,
                'date' => $g->first()->created_at,
                'qty' => (float) $g->sum('accepted_qty'),
            ])
            ->sortBy('last_cost')->values();
    }

    // ------------------------------------------------------------------ 💸 پارەدان بە دابینکەر

    public function paySupplier(User $actor, Supplier $supplier, float $amount, string $method, ?string $ref = null, ?string $paidOn = null, ?string $notes = null): SupplierPayment
    {
        $this->authorize($actor, 'suppliers.pay');
        if ($amount <= 0) {
            throw new DomainException('بڕی پارە دەبێت لە سفر زیاتر بێت.');
        }
        if (! isset(SupplierPayment::METHODS[$method])) {
            throw new DomainException('شێوازی پارەدان نەناسراوە.');
        }
        if ($amount > $supplier->balance() + 0.001) {
            throw new DomainException(__('بڕەکە لە قەرزی ماوە زیاترە (:left د.ع).', ['left' => number_format($supplier->balance())]));
        }

        $payment = $supplier->payments()->create([
            'amount' => round($amount, 2), 'method' => $method, 'reference_no' => $ref,
            'paid_on' => $paidOn ?: today()->toDateString(), 'notes' => $notes, 'created_by' => $actor->id,
        ]);
        $this->audit->record($actor, 'supplier.paid', $supplier, [], ['amount' => $amount, 'method' => $method]);

        return $payment;
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
