<?php

namespace App\Livewire\Inventory;

use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\ProcurementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * 🛒 فەرمانەکانی کڕین: ڕەشنووس ← 📤 نێردرا (👁️ بینرا ← ✅ پشتڕاستکرایەوە) ← 📥 وەرگرتنی بار ← تەواو
 * M9: لینکی تایبەت بۆ دابینکەر، هەڵوەشاندنەوە، و وەرگرتن بە پشکنینی قبووڵ/ڕەتکراو
 */
#[Layout('components.layouts.app')]
#[Title('فەرمانی کڕین')]
class PurchaseOrders extends Component
{
    #[Url]
    public ?int $open = null;

    #[Url]
    public string $status = '';

    public string $cancelReason = '';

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
        $this->cancelReason = '';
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

    /** 📤 ناردن ← ڕاستەوخۆ WhatsApp دەکرێتەوە لەگەڵ لینکی دابینکەر */
    public function send(int $id, ProcurementService $proc): void
    {
        $po = PurchaseOrder::with('supplier')->findOrFail($id);
        $this->run(function () use ($proc, $po) {
            $proc->send($this->me(), $po);
            if ($po->supplier?->phone) {
                $this->dispatch('open-url', url: 'https://wa.me/'.\App\Services\EstimateService::internationalPhone($po->supplier->phone).'?text='.rawurlencode($proc->whatsappText($po->fresh())));
            }
        }, '📤 نێردرا بۆ دابینکەر');
    }

    public function cancel(int $id, ProcurementService $proc): void
    {
        if (mb_strlen(trim($this->cancelReason)) < 3) {
            $this->dispatch('flash', message: __('هۆکاری هەڵوەشاندنەوە بنووسە.'), type: 'error');

            return;
        }
        $this->run(fn () => $proc->cancel($this->me(), PurchaseOrder::findOrFail($id), trim($this->cancelReason)), '❌ فەرمان هەڵوەشێنرایەوە');
    }

    public function render(ProcurementService $proc)
    {
        $orders = PurchaseOrder::with(['supplier', 'lines.part', 'creator'])
            ->when(isset(PurchaseOrder::STATUSES[$this->status]), fn ($q) => $q->where('status', $this->status))
            ->when($this->status === 'late', fn ($q) => $q->whereIn('status', ['ordered', 'partial'])->whereDate('expected_at', '<', today()))
            ->latest('id')->limit(60)->get();

        return view('livewire.inventory.purchase-orders', [
            'orders' => $orders,
            'proc' => $proc,
        ]);
    }
}
