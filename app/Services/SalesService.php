<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerNotification;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Part;
use App\Models\Payment;
use App\Models\PosSession;
use App\Models\ServiceCatalog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * M8 💰 فرۆشتنی ڕاستەوخۆ و سندوق (Sales & Counter POS)
 *
 *  🗄️ سندوق: کردنەوە بە پارەی سەرەتا ← فرۆشتن ← داخستن بە ژماردنی پارە (Z-Report: زیادە/کەمی)
 *  ⚡ فرۆشتنی خێرا: پارچە (لە کۆگا کەم دەبێتەوە) + خزمەتگوزاری
 *  🏢 کۆمەڵ (Wholesale): نرخی کۆمەڵ + داشکاندنی کڕیار + فرۆشتن بە قەرز تا سنووری قەرز
 *  💳 پارەدان: کاش (لەگەڵ گەڕاندنەوەی پارە)، کارت، FIB/FastPay/ZainCash، دابەشکراو (Split)
 *  🧾 پسوولەی ئەلیکترۆنی: لینکی تایبەت + QR + WhatsApp
 *  🔧 پسوولە لە فەرمانی کار (M6) ← لە خەمڵاندنی پەسەندکراو + پارچە زیادەکان
 */
class SalesService
{
    public function __construct(private InventoryService $inventory, private AuditService $audit) {}

    // ------------------------------------------------------------------ 🗄️ سندوق

    public function currentSession(User $user): ?PosSession
    {
        return PosSession::where('cashier_id', $user->id)->where('status', 'open')->latest('id')->first();
    }

    public function openSession(User $actor, float $openingCash): PosSession
    {
        $this->authorize($actor, 'pos.open_session');
        if ($openingCash < 0) {
            throw new DomainException('پارەی سەرەتا ناتوانێت نێگەتیڤ بێت.');
        }
        if ($this->currentSession($actor)) {
            throw new DomainException('سندوقێکی کراوەت هەیە. سەرەتا دایبخە.');
        }

        $session = PosSession::create([
            'cashier_id' => $actor->id,
            'branch_id' => $actor->branch_id ?? Branch::where('is_active', true)->value('id'),
            'opening_cash' => $openingCash, 'status' => 'open', 'opened_at' => now(),
        ]);
        $this->audit->record($actor, 'pos.opened', $session, [], ['opening_cash' => $openingCash]);

        return $session;
    }

    /** 💵 کاشی چاوەڕوانکراو لە سندوق = سەرەتا + کاشی وەرگیراو − کاشی گەڕێنراوە */
    public function expectedCash(PosSession $session): float
    {
        return round((float) $session->opening_cash + (float) $session->payments()->where('payment_method', 'cash')->sum('amount'), 2);
    }

    /** 🔒 داخستن (Z-Report): پارەی ژمێردراو بەراورد دەکرێت بە چاوەڕوانکراو */
    public function closeSession(User $actor, PosSession $session, float $countedCash, ?string $notes = null): PosSession
    {
        if ($session->cashier_id !== $actor->id && ! $actor->hasPermission('sales.reports')) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
        if ($session->status !== 'open') {
            throw new DomainException('ئەم سندوقە پێشتر داخراوە.');
        }
        if ($countedCash < 0) {
            throw new DomainException('پارەی ژمێردراو ناتوانێت نێگەتیڤ بێت.');
        }

        $expected = $this->expectedCash($session);
        $diff = round($countedCash - $expected, 2);
        if (abs($diff) > 0 && trim((string) $notes) === '') {
            throw new DomainException(__('جیاوازی هەیە (:diff د.ع). تکایە هۆکارەکە بنووسە.', ['diff' => number_format($diff)]));
        }

        $session->update([
            'closing_cash' => $countedCash, 'expected_cash' => $expected, 'cash_difference' => $diff,
            'status' => 'closed', 'closed_at' => now(), 'notes' => $notes,
        ]);
        $this->audit->record($actor, 'pos.closed', $session, [], ['expected' => $expected, 'counted' => $countedCash, 'difference' => $diff]);

        return $session;
    }

    // ------------------------------------------------------------------ 💰 نرخ

    public function taxRate(): float
    {
        return max(0, min(100, (float) SystemSetting::get('tax_rate', 0)));
    }

    public function servicePriceFor(ServiceCatalog $service, ?Customer $customer): float
    {
        $discount = min(100, max(0, (float) ($customer?->discount_percent ?? 0)));

        return Part::roundIqd((float) $service->base_price * (1 - $discount / 100), $discount > 0);
    }

    /**
     * 🧮 دێڕەکانی سەبەتە ئامادە دەکات و نرخ لە سێرڤەر حیساب دەکات (هەرگیز نرخی وێبگەڕ قبووڵ ناکرێت).
     * $items = [['type' => 'part'|'service', 'id' => int, 'qty' => float], ...]
     */
    public function priceCart(array $items, ?Customer $customer): array
    {
        $parts = Part::whereIn('id', collect($items)->where('type', 'part')->pluck('id'))->get()->keyBy('id');
        $services = ServiceCatalog::whereIn('id', collect($items)->where('type', 'service')->pluck('id'))->get()->keyBy('id');

        $lines = [];
        foreach ($items as $item) {
            $qty = round((float) ($item['qty'] ?? 0), 2);
            if ($qty <= 0) {
                continue;
            }
            if (($item['type'] ?? null) === 'part' && ($p = $parts[$item['id']] ?? null)) {
                if (! $p->is_active) {
                    throw new DomainException(__('ئەم پارچەیە ناچالاکە: :name', ['name' => $p->name]));
                }
                $unit = $p->priceFor($customer);
                $lines[] = ['line_type' => 'part', 'part_id' => $p->id, 'service_id' => null, 'description' => $p->name.' ('.$p->sku.')',
                    'quantity' => $qty, 'unit_price' => $unit, 'list_price' => (float) $p->selling_price, 'unit_cost' => (float) $p->cost_price, 'model' => $p];
            } elseif (($item['type'] ?? null) === 'service' && ($s = $services[$item['id']] ?? null)) {
                $unit = $this->servicePriceFor($s, $customer);
                $lines[] = ['line_type' => 'service', 'part_id' => null, 'service_id' => $s->id, 'description' => $s->name,
                    'quantity' => $qty, 'unit_price' => $unit, 'list_price' => (float) $s->base_price, 'unit_cost' => 0.0, 'model' => $s];
            }
        }

        return $lines;
    }

    /** کۆی گشتی: [subtotal, discount, tax, total, cost, savings] */
    public function totals(array $lines, float $discount = 0): array
    {
        $subtotal = round(collect($lines)->sum(fn ($l) => $l['quantity'] * $l['unit_price']), 2);
        $discount = round(min(max(0, $discount), $subtotal), 2);
        $tax = round(($subtotal - $discount) * $this->taxRate() / 100, 2);

        return [
            'subtotal' => $subtotal,
            'discount' => $discount,
            'tax' => $tax,
            'total' => round($subtotal - $discount + $tax, 2),
            'cost' => round(collect($lines)->sum(fn ($l) => $l['quantity'] * $l['unit_cost']), 2),
            'savings' => round(collect($lines)->sum(fn ($l) => $l['quantity'] * max(0, $l['list_price'] - $l['unit_price'])), 2),
        ];
    }

    // ------------------------------------------------------------------ ⚡ فرۆشتن

    /**
     * ✅ تەواوکردنی فرۆشتن.
     * $payments = [['method' => 'cash', 'amount' => 50000, 'tendered' => 60000], ['method' => 'card', 'amount' => 20000, 'ref' => '8812']]
     * ئەگەر پارەی دراو < کۆی گشتی ← ماوەکە دەبێتە قەرز (تەنها بۆ کڕیاری تۆمارکراو و تا سنووری قەرز)
     */
    public function checkout(User $actor, PosSession $session, array $items, ?Customer $customer, array $payments, float $discount = 0, ?string $notes = null): Invoice
    {
        $this->authorize($actor, 'sales.create');
        if ($session->status !== 'open' || $session->cashier_id !== $actor->id) {
            throw new DomainException('سندوقەکەت کراوە نییە.');
        }
        if ($discount > 0) {
            $this->authorize($actor, 'sales.discount');
        }

        $lines = $this->priceCart($items, $customer);
        if (! $lines) {
            throw new DomainException('سەبەتەکە بەتاڵە.');
        }
        $t = $this->totals($lines, $discount);
        $paid = $this->validatePayments($payments, $t['total']);
        $due = round($t['total'] - $paid, 2);

        if ($due > 0) {
            if (! $customer) {
                throw new DomainException('بۆ فرۆشتن بە قەرز، کڕیار هەڵبژێرە.');
            }
            if ($due > $customer->availableCredit()) {
                throw new DomainException(__('سنووری قەرز تێدەپەڕێت. قەرزی ماوەی ڕێگەپێدراو: :left د.ع', ['left' => number_format($customer->availableCredit())]));
            }
        }

        return DB::transaction(function () use ($actor, $session, $lines, $customer, $payments, $t, $paid, $due, $notes) {
            $invoice = Invoice::create([
                'invoice_number' => 'TMP-'.Str::random(12), 'invoice_type' => 'pos',
                'price_tier' => $customer?->isCompany() ? 'wholesale' : 'retail',
                'customer_id' => $customer?->id, 'branch_id' => $session->branch_id, 'pos_session_id' => $session->id,
                'subtotal' => $t['subtotal'], 'discount_amount' => $t['discount'], 'tax_amount' => $t['tax'],
                'grand_total' => $t['total'], 'cost_total' => $t['cost'], 'paid_amount' => $paid,
                'status' => $due <= 0 ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid'),
                'due_date' => $due > 0 ? now()->addDays($customer->payment_terms_days ?: 30)->toDateString() : null,
                'notes' => $notes, 'created_by' => $actor->id, 'public_token' => Str::random(40),
            ]);
            $invoice->update(['invoice_number' => sprintf('INV-%06d', $invoice->id)]);

            $warehouse = $this->inventory->defaultWarehouse($session->branch_id);
            foreach ($lines as $l) {
                $invoice->lines()->create([
                    'line_type' => $l['line_type'], 'part_id' => $l['part_id'], 'service_id' => $l['service_id'],
                    'description' => $l['description'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'],
                    'discount' => round(($l['list_price'] - $l['unit_price']) * $l['quantity'], 2),
                    'unit_cost' => $l['unit_cost'], 'subtotal' => round($l['quantity'] * $l['unit_price'], 2),
                ]);
                if ($l['line_type'] === 'part') {
                    // 📦 لە کۆگا کەم دەبێتەوە (ئەگەر بەس نەبوو ← هەڵە و هەموو فرۆشتنەکە هەڵدەوەشێتەوە)
                    $this->inventory->issue($actor, $l['model'], $warehouse, $l['quantity'], 'Invoice', $invoice->id, $invoice->invoice_number);
                }
            }

            foreach ($payments as $p) {
                if ((float) $p['amount'] <= 0) {
                    continue;
                }
                $this->recordPayment($actor, $invoice, $session, $p);
            }

            $this->audit->record($actor, 'invoice.created', $invoice, [], ['total' => $t['total'], 'paid' => $paid, 'customer' => $customer?->full_name]);

            return $invoice->fresh(['lines', 'payments', 'customer']);
        });
    }

    /** پشکنینی پارەدانەکان ⬅️ کۆی پارەی دراو */
    private function validatePayments(array $payments, float $total): float
    {
        $sum = 0.0;
        foreach ($payments as $p) {
            $method = $p['method'] ?? '';
            $amount = round((float) ($p['amount'] ?? 0), 2);
            if ($amount <= 0) {
                continue;
            }
            if (! isset(Payment::METHODS[$method])) {
                throw new DomainException('شێوازی پارەدان نەناسراوە.');
            }
            if (Payment::METHODS[$method]['needs_ref'] && trim((string) ($p['ref'] ?? '')) === '') {
                throw new DomainException(__('ژمارەی مامەڵە بۆ :method پێویستە.', ['method' => __(Payment::METHODS[$method]['label'])]));
            }
            if ($method === 'cash' && isset($p['tendered']) && (float) $p['tendered'] > 0 && (float) $p['tendered'] < $amount) {
                throw new DomainException('پارەی وەرگیراو لە بڕی پارەدان کەمترە.');
            }
            $sum += $amount;
        }
        if (round($sum, 2) > round($total, 2)) {
            throw new DomainException('پارەی دراو لە کۆی گشتی زیاترە.');
        }

        return round($sum, 2);
    }

    private function recordPayment(User $actor, Invoice $invoice, ?PosSession $session, array $p): Payment
    {
        $amount = round((float) $p['amount'], 2);
        $tendered = $p['method'] === 'cash' && ! empty($p['tendered']) ? round((float) $p['tendered'], 2) : null;

        return $invoice->payments()->create([
            'pos_session_id' => $session?->id, 'payment_method' => $p['method'], 'amount' => $amount,
            'tendered' => $tendered, 'change_given' => $tendered ? round($tendered - $amount, 2) : 0,
            'reference_no' => $p['ref'] ?? null, 'received_by' => $actor->id, 'paid_at' => now(),
        ]);
    }

    /** 💵 وەرگرتنی قەرز (یان پارەدانی پسوولەی کارگە) */
    public function receivePayment(User $actor, Invoice $invoice, string $method, float $amount, ?string $ref = null, ?float $tendered = null): Payment
    {
        $this->authorize($actor, 'payments.create');
        if ($invoice->voided_at) {
            throw new DomainException('ئەم پسوولەیە هەڵوەشێنراوەتەوە.');
        }

        return DB::transaction(function () use ($actor, $invoice, $method, $amount, $ref, $tendered) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $balance = $invoice->balance();
            if ($balance <= 0) {
                throw new DomainException('ئەم پسوولەیە تەواو دراوە.');
            }
            if ($amount > $balance) {
                throw new DomainException(__('بڕەکە لە قەرزی ماوە زیاترە (:left د.ع).', ['left' => number_format($balance)]));
            }
            $this->validatePayments([['method' => $method, 'amount' => $amount, 'ref' => $ref, 'tendered' => $tendered]], $balance);

            $payment = $this->recordPayment($actor, $invoice, $this->currentSession($actor), ['method' => $method, 'amount' => $amount, 'ref' => $ref, 'tendered' => $tendered]);
            $paid = round((float) $invoice->paid_amount + $amount, 2);
            $invoice->update(['paid_amount' => $paid, 'status' => $paid >= (float) $invoice->grand_total ? 'paid' : 'partial']);
            $this->audit->record($actor, 'invoice.payment', $invoice, [], ['method' => $method, 'amount' => $amount]);

            return $payment;
        });
    }

    /**
     * ↩️ هەڵوەشاندنەوە: پارچەکان دەگەڕێنەوە کۆگا، پارەی دراو وەک گەڕاندنەوە تۆمار دەکرێت.
     * (پسوولەی کارگە پارچەکانی ناگەڕێنێتەوە، چونکە لە ئۆتۆمبێلەکەدا دانراون)
     */
    public function void(User $actor, Invoice $invoice, string $reason): void
    {
        $this->authorize($actor, 'sales.void');
        if ($invoice->voided_at) {
            throw new DomainException('پێشتر هەڵوەشێنراوەتەوە.');
        }
        if (mb_strlen(trim($reason)) < 3) {
            throw new DomainException('هۆکاری هەڵوەشاندنەوە بنووسە.');
        }

        DB::transaction(function () use ($actor, $invoice, $reason) {
            $invoice->load('lines.part', 'payments');
            if ($invoice->invoice_type === 'pos') {
                $warehouse = $this->inventory->defaultWarehouse($invoice->branch_id);
                foreach ($invoice->lines->where('line_type', 'part') as $line) {
                    if ($line->part) {
                        $this->inventory->restock($actor, $line->part, $warehouse, (float) $line->quantity, (float) $line->unit_cost, 'Invoice', $invoice->id, 'return', __('گەڕاندنەوە: :no', ['no' => $invoice->invoice_number]));
                    }
                }
            }
            // 💸 گەڕاندنەوەی پارە بە هەمان شێواز (بۆ ئەوەی داخستنی سندوق ڕاست بێت)
            $session = $this->currentSession($actor);
            foreach ($invoice->payments->groupBy('payment_method') as $method => $group) {
                $net = round((float) $group->sum('amount'), 2);
                if ($net > 0) {
                    $invoice->payments()->create([
                        'pos_session_id' => $session?->id, 'payment_method' => $method, 'amount' => -$net,
                        'received_by' => $actor->id, 'paid_at' => now(), 'notes' => 'refund',
                    ]);
                }
            }
            $invoice->update(['status' => 'void', 'voided_at' => now(), 'void_reason' => trim($reason), 'paid_amount' => 0]);
            app(WarrantyService::class)->voidForInvoice($invoice); // 🛡️ گەرەنتییەکانیشی هەڵدەوەشێنەوە
            $this->audit->record($actor, 'invoice.voided', $invoice, [], ['reason' => $reason, 'total' => (float) $invoice->grand_total]);
        });
    }

    // ------------------------------------------------------------------ 🔧 پسوولە لە فەرمانی کار

    /**
     * دێڕەکان: خەمڵاندنی پەسەندکراو (کرێی دەست + پارچە) + ئەو پارچانەی زیادە بەکارهاتوون و لە خەمڵاندندا نەبوون.
     * پارچەکان پێشتر لە کۆگا دەرچوون (لە کاتی کارکردن)، بۆیە دووبارە کەم ناکرێنەوە.
     */
    public function invoiceFromWorkOrder(User $actor, WorkOrder $wo): Invoice
    {
        $this->authorize($actor, 'sales.create');
        if (! in_array($wo->status, ['ready', 'delivered'], true)) {
            throw new DomainException('پسوولە تەنها دوای تێپەڕاندنی QC دروست دەکرێت.');
        }
        if ($existing = $wo->invoices()->whereNull('voided_at')->first()) {
            throw new DomainException(__('پێشتر پسوولەی :no دروستکراوە.', ['no' => $existing->invoice_number]));
        }

        $wo->load(['estimate.lines', 'jobCards.parts.part', 'customer']);
        $lines = [];
        $billedParts = [];
        foreach ($wo->estimate?->lines ?? [] as $l) {
            if ($l->approval_status !== 'approved') {
                continue;
            }
            $qty = (float) $l->quantity ?: 1;
            $total = round($qty * (float) $l->unit_price - (float) $l->discount, 2);
            $lines[] = ['line_type' => $l->part_id ? 'part' : 'service', 'part_id' => $l->part_id, 'service_id' => $l->service_id,
                'description' => $l->description, 'quantity' => $qty, 'unit_price' => round($total / $qty, 2), 'discount' => (float) $l->discount,
                'unit_cost' => $l->part_id ? (float) (Part::find($l->part_id)?->cost_price ?? 0) : 0.0];
            if ($l->part_id) {
                $billedParts[$l->part_id] = ($billedParts[$l->part_id] ?? 0) + $qty;
            }
        }
        foreach ($wo->jobCards->flatMap->parts->groupBy('part_id') as $partId => $used) {
            $qty = (float) $used->sum('quantity') - ($billedParts[$partId] ?? 0);
            if ($qty <= 0 || ! ($part = $used->first()->part)) {
                continue;
            }
            $lines[] = ['line_type' => 'part', 'part_id' => $part->id, 'service_id' => null,
                'description' => $part->name.' ('.$part->sku.') — '.__('پارچەی زیادە'), 'quantity' => $qty,
                'unit_price' => (float) $used->first()->unit_price, 'discount' => 0, 'unit_cost' => (float) $part->cost_price];
        }
        if (! $lines) {
            throw new DomainException('هیچ دێڕێکی پەسەندکراو نییە بۆ پسوولە.');
        }

        return DB::transaction(function () use ($actor, $wo, $lines) {
            $subtotal = round(collect($lines)->sum(fn ($l) => $l['quantity'] * $l['unit_price']), 2);
            $discount = round((float) ($wo->estimate?->discount_amount ?? 0), 2);
            $tax = round(($subtotal - $discount) * $this->taxRate() / 100, 2);
            $customer = $wo->customer;

            $invoice = Invoice::create([
                'invoice_number' => 'TMP-'.Str::random(12), 'invoice_type' => 'workshop',
                'price_tier' => $customer?->isCompany() ? 'wholesale' : 'retail',
                'work_order_id' => $wo->id, 'customer_id' => $wo->customer_id, 'branch_id' => $wo->branch_id,
                'subtotal' => $subtotal, 'discount_amount' => $discount, 'tax_amount' => $tax,
                'grand_total' => max(0, $subtotal - $discount + $tax),
                'cost_total' => round(collect($lines)->sum(fn ($l) => $l['quantity'] * $l['unit_cost']), 2),
                'paid_amount' => 0, 'status' => 'unpaid',
                'due_date' => now()->addDays($customer?->isCompany() ? ($customer->payment_terms_days ?: 30) : 0)->toDateString(),
                'created_by' => $actor->id, 'public_token' => Str::random(40),
            ]);
            $invoice->update(['invoice_number' => sprintf('INV-%06d', $invoice->id)]);
            foreach ($lines as $l) {
                $invoice->lines()->create($l + ['subtotal' => round($l['quantity'] * $l['unit_price'], 2)]);
            }

            if ($customer) {
                CustomerNotification::create([
                    'customer_id' => $customer->id, 'user_id' => $actor->id, 'channel' => 'system',
                    'type' => 'invoice', 'ref_id' => $invoice->id,
                    'title' => __('پسوولەی چاککردنەوە 🧾'),
                    'body' => $invoice->invoice_number.' · '.number_format((float) $invoice->grand_total).' '.__('د.ع'),
                    'status' => 'sent', 'sent_at' => now(),
                ]);
            }
            // 🛡️ M10: گەرەنتی خۆکار بۆ ئەو پارچە و خزمەتگوزارییانەی ماوەی گەرەنتییان هەیە
            app(WarrantyService::class)->createFromInvoice($invoice->fresh(), $actor);
            $this->audit->record($actor, 'invoice.created', $invoice, [], ['work_order' => $wo->wo_number, 'total' => (float) $invoice->grand_total]);

            return $invoice;
        });
    }

    // ------------------------------------------------------------------ 📊 ڕاپۆرت

    /** 📊 ڕاپۆرتی ڕۆژانە/ماوە: فرۆشتن، قازانج، شێوازی پارەدان، باشترین پارچەکان */
    public function report(CarbonInterface $from, CarbonInterface $to, ?int $branchId = null): array
    {
        $invoices = Invoice::query()->whereBetween('created_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId));
        $valid = (clone $invoices)->whereNull('voided_at');

        $payments = Payment::query()->whereBetween('paid_at', [$from, $to])
            ->when($branchId, fn ($q) => $q->whereHas('invoice', fn ($i) => $i->where('branch_id', $branchId)))
            ->selectRaw('payment_method, SUM(amount) as total, COUNT(*) as n')->groupBy('payment_method')->get()
            ->mapWithKeys(fn ($r) => [$r->payment_method => ['total' => round((float) $r->total, 2), 'count' => (int) $r->n]]);

        $sales = round((float) (clone $valid)->sum('grand_total'), 2);
        $cost = round((float) (clone $valid)->sum('cost_total'), 2);

        $top = InvoiceLine::query()
            ->whereHas('invoice', fn ($q) => $q->whereNull('voided_at')->whereBetween('created_at', [$from, $to])->when($branchId, fn ($b) => $b->where('branch_id', $branchId)))
            ->selectRaw('description, SUM(quantity) as qty, SUM(subtotal) as total')
            ->groupBy('description')->orderByDesc('total')->limit(8)->get();

        return [
            'count' => (clone $valid)->count(),
            'sales' => $sales,
            'cost' => $cost,
            'profit' => round($sales - $cost, 2),
            'margin' => $sales > 0 ? round(($sales - $cost) / $sales * 100, 1) : 0,
            'discounts' => round((float) (clone $valid)->sum('discount_amount'), 2),
            'credit' => round((float) (clone $valid)->selectRaw('COALESCE(SUM(grand_total - paid_amount),0) as c')->value('c'), 2),
            'voids' => (clone $invoices)->whereNotNull('voided_at')->count(),
            'by_type' => (clone $valid)->selectRaw('invoice_type, SUM(grand_total) as t')->groupBy('invoice_type')->pluck('t', 'invoice_type')->map(fn ($v) => round((float) $v, 2)),
            'payments' => $payments,
            'collected' => round((float) $payments->sum('total'), 2),
            'top' => $top,
        ];
    }

    /**
     * 💳 قەرزی کڕیاران بە پێی کۆنی (Aging): 0-30، 31-60، 61-90، +90 ڕۆژ
     * ⬅️ [customer, balance, credit_limit, buckets[], oldest]
     */
    public function receivables(): Collection
    {
        return Invoice::outstanding()->whereNotNull('customer_id')->with('customer')->get()
            ->groupBy('customer_id')
            ->map(function (Collection $invoices) {
                $buckets = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, '90_plus' => 0.0];
                foreach ($invoices as $inv) {
                    $age = (int) $inv->created_at->diffInDays(now());
                    $key = $age <= 30 ? '0_30' : ($age <= 60 ? '31_60' : ($age <= 90 ? '61_90' : '90_plus'));
                    $buckets[$key] = round($buckets[$key] + $inv->balance(), 2);
                }

                return [
                    'customer' => $invoices->first()->customer,
                    'balance' => round($invoices->sum(fn ($i) => $i->balance()), 2),
                    'invoices' => $invoices->count(),
                    'overdue' => $invoices->filter->isOverdue()->count(),
                    'buckets' => $buckets,
                    'oldest' => $invoices->min('created_at'),
                ];
            })
            ->filter(fn ($r) => $r['customer'] && $r['balance'] > 0)
            ->sortByDesc('balance')->values();
    }

    private function authorize(User $actor, string $permission): void
    {
        if (! $actor->hasPermission($permission)) {
            throw new AuthorizationException('مۆڵەتت نییە.');
        }
    }
}
