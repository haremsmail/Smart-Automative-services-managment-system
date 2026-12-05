<?php

namespace App\Livewire\Sales;

use App\Models\Customer;
use App\Services\AuditService;
use App\Services\SalesService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🏢 کڕیارانی کۆمەڵ و قەرز (Wholesale & Receivables)
 *  - قەرزی هەر کڕیارێک بە پێی کۆنی (٠-٣٠، ٣١-٦٠، ٦١-٩٠، +٩٠ ڕۆژ)
 *  - دانانی مەرجی کۆمەڵ: سنووری قەرز، داشکاندن، ماوەی پارەدان
 */
#[Layout('components.layouts.app')]
#[Title('کۆمەڵ و قەرز')]
class Receivables extends Component
{
    #[Locked]
    public ?int $editingId = null;

    public array $terms = ['customer_type' => 'wholesale', 'credit_limit' => '', 'discount_percent' => '', 'payment_terms_days' => 30];

    public string $find = '';

    public function mount(): void
    {
        $this->authorize('sales.reports');
    }

    public function edit(int $id): void
    {
        $this->authorize('customers.update');
        $c = Customer::findOrFail($id);
        $this->editingId = $c->id;
        $this->terms = [
            'customer_type' => $c->customer_type,
            'credit_limit' => (string) (float) $c->credit_limit,
            'discount_percent' => (string) (float) $c->discount_percent,
            'payment_terms_days' => (int) $c->payment_terms_days,
        ];
        $this->find = '';
    }

    public function cancel(): void
    {
        $this->editingId = null;
    }

    public function save(): void
    {
        $this->authorize('customers.update');
        $data = $this->validate([
            'terms.customer_type' => 'required|in:'.implode(',', array_keys(Customer::TYPES)),
            'terms.credit_limit' => 'required|numeric|min:0|max:1000000000',
            'terms.discount_percent' => 'required|numeric|min:0|max:50',
            'terms.payment_terms_days' => 'required|integer|min:0|max:180',
        ])['terms'];

        $c = Customer::findOrFail($this->editingId);
        $old = $c->only(array_keys($data));
        $c->update($data);
        app(AuditService::class)->record(auth()->user(), 'customer.terms_updated', $c, $old, $data);
        $this->editingId = null;
        $this->dispatch('flash', message: __('مەرجەکانی کڕیار پاشەکەوت کران ✅'), type: 'ok');
    }

    public function render(SalesService $sales)
    {
        $rows = $sales->receivables();

        return view('livewire.sales.receivables', [
            'rows' => $rows,
            'totals' => [
                'balance' => $rows->sum('balance'),
                '0_30' => $rows->sum(fn ($r) => $r['buckets']['0_30']),
                '31_60' => $rows->sum(fn ($r) => $r['buckets']['31_60']),
                '61_90' => $rows->sum(fn ($r) => $r['buckets']['61_90']),
                '90_plus' => $rows->sum(fn ($r) => $r['buckets']['90_plus']),
            ],
            'accounts' => Customer::where('customer_type', 'wholesale')->orderBy('full_name')->get(),
            'editing' => $this->editingId ? Customer::find($this->editingId) : null,
            'found' => mb_strlen(trim($this->find)) >= 2
                ? Customer::where(fn ($q) => $q->where('full_name', 'like', '%'.trim($this->find).'%')->orWhere('phone', 'like', '%'.trim($this->find).'%'))->limit(6)->get()
                : collect(),
        ]);
    }
}
