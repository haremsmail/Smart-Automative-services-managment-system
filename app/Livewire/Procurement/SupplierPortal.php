<?php

namespace App\Livewire\Procurement;

use App\Models\PurchaseOrder;
use App\Services\ProcurementService;
use DomainException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🔗 لای دابینکەر (بەبێ هەژمار): لینکی /po/{token} لە WhatsApp دەکرێتەوە.
 * دابینکەر فەرمانەکە دەبینێت، ڕێکەوتی گەیاندن دەنووسێت و «✅ پشتڕاستکردنەوە» دادەگرێت.
 * تەنها ئەو زانیارییانە پیشان دەدرێن کە پێویستن (ناو، کۆد، ژمارە، نرخی ڕێککەوتوو).
 */
#[Layout('components.layouts.public')]
#[Title('فەرمانی کڕین')]
class SupplierPortal extends Component
{
    #[Locked]
    public string $token;

    public string $deliveryDate = '';

    public string $note = '';

    public function mount(string $token, ProcurementService $proc): void
    {
        $po = PurchaseOrder::where('public_token', $token)->firstOrFail();
        $proc->markViewedBySupplier($po);
        $this->token = $token;
        $this->deliveryDate = $po->expected_at?->toDateString() ?? '';
    }

    private function po(): PurchaseOrder
    {
        return PurchaseOrder::with(['lines.part', 'supplier', 'warehouse.branch'])->where('public_token', $this->token)->firstOrFail();
    }

    public function confirm(ProcurementService $proc): void
    {
        $this->validate([
            'deliveryDate' => 'required|date|after_or_equal:today',
            'note' => 'nullable|string|max:490',
        ]);
        try {
            $proc->supplierConfirm($this->po(), $this->deliveryDate, $this->note ?: null);
            session()->flash('confirmed', true);
        } catch (DomainException $e) {
            $this->addError('deliveryDate', __($e->getMessage()));
        }
    }

    public function render()
    {
        return view('livewire.procurement.supplier-portal', ['po' => $this->po()]);
    }
}
