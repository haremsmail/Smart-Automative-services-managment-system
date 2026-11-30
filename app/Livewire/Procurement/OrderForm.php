<?php

namespace App\Livewire\Procurement;

use App\Models\Part;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\ProcurementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** ✏️ فەرمانی کڕینی دەستی: دابینکەر هەڵبژێرە، پارچە زیاد بکە (نرخی دوایین کڕین پیشان دەدرێت) */
#[Layout('components.layouts.app')]
#[Title('فەرمانی کڕینی نوێ')]
class OrderForm extends Component
{
    #[Locked]
    public ?int $orderId = null;

    public ?int $supplierId = null;

    public string $search = '';

    /** @var array<int, array{qty: string, cost: string}> partId => */
    public array $lines = [];

    public string $notes = '';

    public function mount(?PurchaseOrder $purchaseOrder = null): void
    {
        $this->authorize('purchasing.manage');
        if ($purchaseOrder?->exists) {
            abort_unless($purchaseOrder->status === 'draft', 403);
            $this->orderId = $purchaseOrder->id;
            $this->supplierId = $purchaseOrder->supplier_id;
            $this->notes = (string) $purchaseOrder->notes;
            foreach ($purchaseOrder->lines as $l) {
                $this->lines[$l->part_id] = ['qty' => (string) (float) $l->ordered_quantity, 'cost' => (string) (float) $l->unit_cost];
            }
        } else {
            $this->supplierId = (int) request('supplier') ?: null;
        }
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    public function addPart(int $id): void
    {
        $part = Part::find($id);
        if ($part && ! isset($this->lines[$id])) {
            $this->lines[$id] = ['qty' => (string) max(1, (float) $part->reorder_quantity), 'cost' => (string) (float) $part->cost_price];
        }
        $this->search = '';
    }

    public function removePart(int $id): void
    {
        unset($this->lines[$id]);
    }

    /** 📦 هەموو پارچەکانی ئەم دابینکەرە کە کەمن */
    public function addLowStock(): void
    {
        if (! $this->supplierId) {
            return;
        }
        foreach (Part::lowStock()->where('preferred_supplier_id', $this->supplierId)->get() as $p) {
            $this->addPart($p->id);
        }
    }

    public function save(bool $send = false): void
    {
        $this->validate([
            'supplierId' => 'required|exists:suppliers,id',
            'lines' => 'required|array|min:1',
            'lines.*.qty' => 'required|numeric|min:0.01|max:100000',
            'lines.*.cost' => 'nullable|numeric|min:0|max:100000000',
            'notes' => 'nullable|string|max:1000',
        ], [], ['lines' => __('پارچەکان')]);
        $proc = app(ProcurementService::class);

        try {
            $supplier = Supplier::findOrFail($this->supplierId);
            if ($this->orderId) {
                $po = PurchaseOrder::findOrFail($this->orderId);
                if ($po->supplier_id !== $supplier->id) {
                    $po->update(['supplier_id' => $supplier->id]);
                }
                $po = $proc->updateDraft($this->me(), $po, $this->lines, $this->notes ?: null);
            } else {
                $po = $proc->createOrder($this->me(), $supplier, $this->lines, $this->notes ?: null);
            }
            if ($send) {
                $proc->send($this->me(), $po);
            }
            session()->flash('success', $send ? __('📤 :no نێردرا بۆ دابینکەر', ['no' => $po->po_number]) : __('💾 :no پاشەکەوت کرا', ['no' => $po->po_number]));
            $this->redirectRoute('inventory.purchase-orders', ['open' => $po->id]);
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render(ProcurementService $proc)
    {
        $parts = Part::with('preferredSupplier')->whereIn('id', array_keys($this->lines))->get()->keyBy('id');
        $q = trim($this->search);

        return view('livewire.procurement.order-form', [
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(),
            'supplier' => $this->supplierId ? Supplier::find($this->supplierId) : null,
            'parts' => $parts,
            'compare' => $parts->map(fn ($p) => $proc->priceComparison($p)->first()),
            'results' => mb_strlen($q) >= 2
                ? Part::where('is_active', true)->where(fn ($w) => $w->where('name', 'like', "%{$q}%")->orWhere('sku', 'like', "%{$q}%")->orWhere('oem_number', 'like', "%{$q}%"))
                    ->withSum('stockLevels as stock', 'quantity')->limit(8)->get()
                : collect(),
            'total' => collect($this->lines)->sum(fn ($l) => (float) ($l['qty'] ?: 0) * (float) ($l['cost'] ?: 0)),
        ]);
    }
}
