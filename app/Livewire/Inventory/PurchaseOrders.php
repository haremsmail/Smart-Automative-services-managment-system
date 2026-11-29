<?php

namespace App\Livewire\Inventory;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 🛒 فەرمانەکانی کڕین: ڕەشنووس ← نێردرا ← 📥 وەرگرتن (بەشێک یان هەمووی) */
#[Layout('components.layouts.app')]
#[Title('فەرمانی کڕین')]
class PurchaseOrders extends Component
{
    #[Url]
    public ?int $open = null;

    /** @var array<int, float> lineId => بڕی وەرگیراو */
    public array $receive = [];

    public function mount(): void
    {
        $this->authorize('inventory.view');
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    public function toggle(int $id): void
    {
        $this->open = $this->open === $id ? null : $id;
        $this->receive = [];
        if ($this->open) {
            foreach (PurchaseOrder::with('lines')->find($id)?->lines ?? [] as $l) {
                $this->receive[$l->id] = max(0, (float) $l->ordered_quantity - (float) $l->received_quantity);
            }
        }
    }

    private function run(callable $fn, string $ok): void
    {
        try {
            $fn();
            $this->dispatch('flash', message: __($ok), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function markOrdered(int $id, InventoryService $inv): void
    {
        $this->run(fn () => $inv->markOrdered($this->me(), PurchaseOrder::findOrFail($id)), '📤 نێردرا بۆ دابینکەر');
    }

    public function receiveGoods(InventoryService $inv): void
    {
        $this->run(function () use ($inv) {
            $inv->receivePurchaseOrder($this->me(), PurchaseOrder::findOrFail($this->open), $this->receive);
            $this->toggle((int) $this->open);
        }, '📥 کاڵا وەرگیرا و خرایە کۆگا');
    }

    public function render()
    {
        return view('livewire.inventory.purchase-orders', [
            'orders' => PurchaseOrder::with(['supplier', 'lines.part', 'creator'])->latest()->limit(50)->get(),
        ]);
    }
}
