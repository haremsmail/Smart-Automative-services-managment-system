<?php

namespace App\Livewire\Procurement;

use App\Models\GoodsReceiptLine;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\ProcurementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** 🚚 پرۆفایلی دابینکەر: کارتی هەڵسەنگاندن ⭐، فەرمانەکان، بارەکان، پارچەکان و نرخیان، قەرز و پارەدان */
#[Layout('components.layouts.app')]
#[Title('دابینکەر')]
class SupplierShow extends Component
{
    #[Locked]
    public int $supplierId;

    public array $pay = ['amount' => '', 'method' => 'transfer', 'ref' => '', 'date' => '', 'notes' => ''];

    public function mount(Supplier $supplier): void
    {
        $this->authorize('inventory.view');
        $this->supplierId = $supplier->id;
        $this->pay['date'] = today()->toDateString();
    }

    public function paySupplier(ProcurementService $proc): void
    {
        $this->validate([
            'pay.amount' => 'required|numeric|min:1',
            'pay.method' => 'required|in:'.implode(',', array_keys(SupplierPayment::METHODS)),
            'pay.ref' => 'nullable|string|max:80',
            'pay.date' => 'required|date|before_or_equal:today',
            'pay.notes' => 'nullable|string|max:500',
        ]);
        try {
            /** @var User $me */
            $me = Auth::user();
            $proc->paySupplier($me, Supplier::findOrFail($this->supplierId), (float) $this->pay['amount'], $this->pay['method'], $this->pay['ref'] ?: null, $this->pay['date'], $this->pay['notes'] ?: null);
            $this->pay = ['amount' => '', 'method' => 'transfer', 'ref' => '', 'date' => today()->toDateString(), 'notes' => ''];
            $this->dispatch('flash', message: __('💸 پارەدان تۆمارکرا'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render(ProcurementService $proc)
    {
        $supplier = Supplier::findOrFail($this->supplierId);

        // 💲 نرخی دوایین کڕینی هەر پارچەیەک لەم دابینکەرە
        $prices = GoodsReceiptLine::with('part')
            ->whereHas('receipt', fn ($q) => $q->where('supplier_id', $supplier->id))
            ->latest('id')->get()->unique('part_id')->take(15);

        return view('livewire.procurement.supplier-show', [
            'supplier' => $supplier,
            'card' => $proc->scorecard($supplier),
            'orders' => $supplier->purchaseOrders()->withCount('lines')->latest('id')->limit(10)->get(),
            'receipts' => $supplier->receipts()->with('lines')->latest('id')->limit(8)->get(),
            'payments' => $supplier->payments()->with('creator')->latest('paid_on')->limit(8)->get(),
            'prices' => $prices,
            'parts' => $supplier->parts()->withSum('stockLevels as stock', 'quantity')->orderBy('name')->limit(20)->get(),
        ]);
    }
}
