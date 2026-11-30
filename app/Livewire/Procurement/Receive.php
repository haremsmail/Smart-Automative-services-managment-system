<?php

namespace App\Livewire\Procurement;

use App\Models\GoodsReceiptLine;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\ProcurementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 📥 وەرگرتنی بار (Goods Receiving): بۆ هەر پارچەیەک
 *   گەیشتوو · ڕەتکراو (شکاو، هەڵە، ساختە ...) · نرخی ڕاستەقینە
 * تەنها قبووڵکراو دەچێتە کۆگا. ئەستێرەی هەڵسەنگاندنیش بۆ دابینکەر تۆمار دەکرێت.
 */
#[Layout('components.layouts.app')]
#[Title('وەرگرتنی بار')]
class Receive extends Component
{
    #[Locked]
    public int $orderId;

    /** @var array<int, array{received: string, rejected: string, reason: string, cost: string}> */
    public array $lines = [];

    public string $supplierInvoiceNo = '';

    public int $rating = 0;

    public string $notes = '';

    public function mount(PurchaseOrder $purchaseOrder): void
    {
        $this->authorize('inventory.manage');
        $this->orderId = $purchaseOrder->id;
        foreach ($purchaseOrder->lines as $l) {
            $this->lines[$l->id] = [
                'received' => (string) max(0, (float) $l->ordered_quantity - (float) $l->received_quantity),
                'rejected' => '0', 'reason' => '', 'cost' => (string) (float) $l->unit_cost,
            ];
        }
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    public function rate(int $stars): void
    {
        $this->rating = max(0, min(5, $stars));
    }

    public function submit(ProcurementService $proc): void
    {
        $this->validate([
            'lines.*.received' => 'nullable|numeric|min:0',
            'lines.*.rejected' => 'nullable|numeric|min:0',
            'lines.*.cost' => 'nullable|numeric|min:0',
            'lines.*.reason' => 'nullable|string|max:250',
            'supplierInvoiceNo' => 'nullable|string|max:60',
            'notes' => 'nullable|string|max:1000',
        ]);

        $payload = collect($this->lines)->map(fn ($l) => [
            'received' => (float) ($l['received'] ?: 0), 'rejected' => (float) ($l['rejected'] ?: 0),
            'reason' => $l['reason'] ? (GoodsReceiptLine::REJECT_REASONS[$l['reason']] ?? $l['reason']) : null,
            'cost' => $l['cost'],
        ])->all();

        try {
            $grn = $proc->receive($this->me(), PurchaseOrder::findOrFail($this->orderId), $payload, $this->supplierInvoiceNo ?: null, $this->rating ?: null, $this->notes ?: null);
            session()->flash('success', __('📥 :grn تۆمارکرا و کاڵا خرایە کۆگا', ['grn' => $grn->grn_number]));
            $this->redirectRoute('inventory.purchase-orders', ['open' => $this->orderId]);
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render()
    {
        $po = PurchaseOrder::with(['lines.part', 'supplier', 'receipts.lines.part', 'receipts.receiver'])->findOrFail($this->orderId);

        return view('livewire.procurement.receive', [
            'po' => $po,
            'value' => collect($this->lines)->sum(fn ($l) => max(0, (float) ($l['received'] ?: 0) - (float) ($l['rejected'] ?: 0)) * (float) ($l['cost'] ?: 0)),
        ]);
    }
}
