<?php

namespace App\Livewire\Sales;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\Payment;
use App\Models\ServiceCatalog;
use App\Models\User;
use App\Services\SalesService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * ⚡ ڕووکاری فرۆشتنی خێرا (Counter POS)
 *  - گەڕان یان سکانی بارکۆد (Enter) ← زیادکردن بۆ سەبەتە
 *  - کڕیاری کۆمەڵ ← نرخی کۆمەڵ و داشکاندن خۆکار دەگۆڕێت
 *  - پارەدان: کاش (گەڕاندنەوەی پارە)، کارت، FIB/FastPay/ZainCash، دابەشکراو، قەرز
 *  - ⌨️ F2 گەڕان · F9 پارەدان · Esc داخستن
 *
 * 🔒 سەبەتە تەنها ID و ژمارە هەڵدەگرێت. نرخ هەمیشە لە سێرڤەر حیساب دەکرێت.
 */
#[Layout('components.layouts.app')]
#[Title('سندوق (POS)')]
class Pos extends Component
{
    public string $openingCash = '0';

    public string $search = '';

    public string $tab = 'parts';

    /** @var array<string, array{type: string, id: int, qty: float}> */
    public array $cart = [];

    public string $customerSearch = '';

    public ?int $customerId = null;

    public string $discount = '';

    public bool $showPay = false;

    /** @var array<string, array{amount: string, ref: string, tendered: string}> */
    public array $pay = [];

    public string $notes = '';

    #[Locked]
    public ?int $lastInvoiceId = null;

    public bool $showClose = false;

    public string $counted = '';

    public string $closeNotes = '';

    public function mount(): void
    {
        $this->authorize('sales.create');
        $this->resetPay();
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function resetPay(): void
    {
        $this->pay = collect(Payment::METHODS)->map(fn () => ['amount' => '', 'ref' => '', 'tendered' => ''])->all();
    }

    private function run(callable $fn, ?string $ok = null): bool
    {
        try {
            $fn();
            if ($ok) {
                $this->dispatch('flash', message: __($ok), type: 'ok');
            }

            return true;
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');

            return false;
        }
    }

    // ------------------------------------------------------------------ 🗄️ سندوق

    public function openSession(SalesService $sales): void
    {
        $this->validate(['openingCash' => 'required|numeric|min:0|max:100000000']);
        $this->run(fn () => $sales->openSession($this->me(), (float) $this->openingCash), '🗄️ سندوق کرایەوە');
    }

    public function closeSession(SalesService $sales): void
    {
        $this->validate(['counted' => 'required|numeric|min:0|max:1000000000', 'closeNotes' => 'nullable|string|max:500']);
        $session = $sales->currentSession($this->me());
        if (! $session) {
            return;
        }
        if ($this->run(fn () => $sales->closeSession($this->me(), $session, (float) $this->counted, $this->closeNotes ?: null), '🔒 سندوق داخرا')) {
            $this->redirectRoute('sales.reports', ['session' => $session->id]);
        }
    }

    // ------------------------------------------------------------------ 🛒 سەبەتە

    public function add(string $type, int $id): void
    {
        if (! in_array($type, ['part', 'service'], true)) {
            return;
        }
        $key = $type.'-'.$id;
        if (isset($this->cart[$key])) {
            $this->cart[$key]['qty'] += 1;
        } else {
            $this->cart[$key] = ['type' => $type, 'id' => $id, 'qty' => 1];
        }
        $this->lastInvoiceId = null;
    }

    /** 🔫 سکانەر: SKU / بارکۆد / ژمارەی OEM ی ڕاست ← ڕاستەوخۆ زیاد دەکرێت */
    public function scan(): void
    {
        $code = trim($this->search);
        if ($code === '') {
            return;
        }
        $part = Part::where('is_active', true)->where(fn ($q) => $q->where('sku', $code)->orWhere('barcode', $code)->orWhere('oem_number', $code))->first();
        if ($part) {
            $this->add('part', $part->id);
            $this->search = '';
        } elseif (($matches = $this->partResults())->count() === 1) {
            $this->add('part', $matches->first()->id);
            $this->search = '';
        }
    }

    public function setQty(string $key, $qty): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }
        $qty = round((float) $qty, 2);
        if ($qty <= 0) {
            unset($this->cart[$key]);
        } else {
            $this->cart[$key]['qty'] = min($qty, 9999);
        }
    }

    public function inc(string $key, int $by): void
    {
        if (isset($this->cart[$key])) {
            $this->setQty($key, $this->cart[$key]['qty'] + $by);
        }
    }

    public function remove(string $key): void
    {
        unset($this->cart[$key]);
    }

    public function clearCart(): void
    {
        $this->cart = [];
        $this->customerId = null;
        $this->discount = '';
        $this->notes = '';
        $this->showPay = false;
        $this->resetPay();
    }

    public function pickCustomer(int $id): void
    {
        $this->customerId = Customer::whereKey($id)->exists() ? $id : null;
        $this->customerSearch = '';
    }

    public function clearCustomer(): void
    {
        $this->customerId = null;
    }

    // ------------------------------------------------------------------ 💳 پارەدان

    public function openPay(): void
    {
        if (! $this->cart) {
            return;
        }
        $this->resetPay();
        $this->showPay = true;
    }

    /** 💯 هەموو ماوەکە بەم شێوازە */
    public function payAll(string $method, SalesService $sales): void
    {
        if (! isset($this->pay[$method])) {
            return;
        }
        $remaining = max(0, $this->totals($sales)['total'] - $this->paidSum() + (float) ($this->pay[$method]['amount'] ?: 0));
        $this->pay[$method]['amount'] = (string) $remaining;
    }

    /** 💵 دوگمە خێراکانی کاش: 25,000 / 50,000 / ... */
    public function tender(int $amount, SalesService $sales): void
    {
        $due = max(0, $this->totals($sales)['total'] - ($this->paidSum() - (float) ($this->pay['cash']['amount'] ?: 0)));
        $this->pay['cash']['tendered'] = (string) $amount;
        $this->pay['cash']['amount'] = (string) min($amount, $due);
    }

    private function paidSum(): float
    {
        return round(collect($this->pay)->sum(fn ($p) => (float) ($p['amount'] ?: 0)), 2);
    }

    public function checkout(SalesService $sales): void
    {
        $session = $sales->currentSession($this->me());
        if (! $session) {
            return;
        }
        $this->validate([
            'discount' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'pay.*.amount' => 'nullable|numeric|min:0',
            'pay.*.tendered' => 'nullable|numeric|min:0',
            'pay.*.ref' => 'nullable|string|max:80',
        ]);

        $payments = collect($this->pay)->map(fn ($p, $m) => [
            'method' => $m, 'amount' => (float) ($p['amount'] ?: 0), 'ref' => trim($p['ref']) ?: null,
            'tendered' => $m === 'cash' && $p['tendered'] !== '' ? (float) $p['tendered'] : null,
        ])->filter(fn ($p) => $p['amount'] > 0)->values()->all();

        $invoice = null;
        $ok = $this->run(function () use ($sales, $session, $payments, &$invoice) {
            $invoice = $sales->checkout($this->me(), $session, array_values($this->cart), $this->customer(), $payments, (float) ($this->discount ?: 0), $this->notes ?: null);
        });
        if ($ok && $invoice) {
            $this->clearCart();
            $this->lastInvoiceId = $invoice->id;
            $this->dispatch('flash', message: __('✅ فرۆشرا: :no', ['no' => $invoice->invoice_number]), type: 'ok');
        }
    }

    // ------------------------------------------------------------------ 🧮

    private function customer(): ?Customer
    {
        return $this->customerId ? Customer::find($this->customerId) : null;
    }

    private function lines(SalesService $sales): array
    {
        try {
            return $sales->priceCart(array_values($this->cart), $this->customer());
        } catch (DomainException) {
            return [];
        }
    }

    private function totals(SalesService $sales): array
    {
        return $sales->totals($this->lines($sales), (float) ($this->discount ?: 0));
    }

    private function partResults()
    {
        $q = trim($this->search);

        return Part::query()->where('is_active', true)
            ->withSum('stockLevels as stock', 'quantity')
            ->when($q !== '', fn ($b) => $b->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")
                ->orWhere('oem_number', 'like', "%{$q}%")->orWhere('barcode', $q)->orWhere('brand', 'like', "%{$q}%")))
            ->orderBy('name')->limit(24)->get();
    }

    public function render(SalesService $sales)
    {
        $session = $sales->currentSession($this->me());
        $customer = $this->customer();
        $lines = $this->lines($sales);
        $keys = array_keys($this->cart);
        // دێڕە نرخکراوەکان بە کلیلی سەبەتە ڕیز دەکرێن
        $byKey = [];
        foreach ($lines as $l) {
            $byKey[$l['line_type'].'-'.($l['part_id'] ?? $l['service_id'])] = $l;
        }
        $totals = $sales->totals($lines, (float) ($this->discount ?: 0));
        $paid = $this->paidSum();
        $cash = $this->pay['cash'] ?? ['amount' => '', 'tendered' => ''];

        return view('livewire.sales.pos', [
            'session' => $session,
            'expectedCash' => $session ? $sales->expectedCash($session) : 0,
            'sessionSales' => $session ? (float) $session->invoices()->whereNull('voided_at')->sum('grand_total') : 0,
            'sessionCount' => $session ? $session->invoices()->whereNull('voided_at')->count() : 0,
            'parts' => $this->tab === 'parts' ? $this->partResults() : collect(),
            'services' => $this->tab === 'services' ? ServiceCatalog::where('is_active', true)->when(trim($this->search) !== '', fn ($q) => $q->where('name', 'like', '%'.trim($this->search).'%'))->orderBy('name')->limit(24)->get() : collect(),
            'customer' => $customer,
            'customerBalance' => $customer?->balance() ?? 0,
            'customerCredit' => $customer?->availableCredit() ?? 0,
            'customerResults' => mb_strlen(trim($this->customerSearch)) >= 2
                ? Customer::where(fn ($q) => $q->where('full_name', 'like', '%'.trim($this->customerSearch).'%')->orWhere('phone', 'like', '%'.trim($this->customerSearch).'%'))->limit(6)->get()
                : collect(),
            'rows' => collect($keys)->map(fn ($k) => isset($byKey[$k]) ? ['key' => $k, 'qty' => $this->cart[$k]['qty']] + $byKey[$k] : null)->filter()->values(),
            'totals' => $totals,
            'paid' => $paid,
            'remaining' => round($totals['total'] - $paid, 2),
            'change' => ($cash['tendered'] !== '' && (float) $cash['tendered'] > (float) ($cash['amount'] ?: 0)) ? round((float) $cash['tendered'] - (float) ($cash['amount'] ?: 0), 2) : 0,
            'lastInvoice' => $this->lastInvoiceId ? Invoice::find($this->lastInvoiceId) : null,
            'canDiscount' => $this->me()->hasPermission('sales.discount'),
        ]);
    }
}
