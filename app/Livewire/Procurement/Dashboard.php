<?php

namespace App\Livewire\Procurement;

use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\ProcurementService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🚚 داشبۆردی کڕین: چی دەبێت ئەمڕۆ بکرێت؟
 *  ⏰ فەرمانی دواکەوتوو · 👁️ دابینکەر نەیبینیوە · 📥 چاوەڕێی گەیشتن · 🤖 داواکردنی خۆکار · 🏆 ڕیزبەندی دابینکەران
 */
#[Layout('components.layouts.app')]
#[Title('کڕین و دابینکەران')]
class Dashboard extends Component
{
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

    public function toggleAuto(): void
    {
        $this->authorize('purchasing.manage');
        $on = ! (bool) SystemSetting::get('procurement.auto_reorder', false);
        SystemSetting::put('procurement.auto_reorder', $on ? '1' : '0', 'procurement');
        $this->dispatch('flash', message: $on ? __('🤖 داواکردنی خۆکار چالاک کرا (هەموو ڕۆژێک ٧ی بەیانی)') : __('داواکردنی خۆکار ناچالاک کرا'), type: 'ok');
    }

    public function runNow(ProcurementService $proc): void
    {
        try {
            $orders = $proc->autoReorder($this->me());
            $this->dispatch('flash', message: $orders->isEmpty() ? __('هیچ پارچەیەک پێویستی بە داواکردن نییە ✅') : __('🤖 :n فەرمانی ڕەشنووس دروستکرا', ['n' => $orders->count()]), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render(ProcurementService $proc, InventoryService $inv)
    {
        $open = PurchaseOrder::with('supplier')->open()->get();
        $ranking = Supplier::where('is_active', true)->get()
            ->map(fn ($s) => ['supplier' => $s, 'card' => $proc->scorecard($s)])
            ->sortByDesc(fn ($r) => $r['card']['score'] ?? -1)->values();

        return view('livewire.procurement.dashboard', [
            'late' => $open->filter->isLate()->values(),
            'unseen' => $open->where('status', 'ordered')->whereNull('supplier_viewed_at')->values(),
            'awaiting' => $open->whereIn('status', ['ordered', 'partial'])->reject->isLate()->sortBy('expected_at')->values(),
            'drafts' => $open->where('status', 'draft')->values(),
            'suggestions' => $inv->reorderSuggestions()->count(),
            'auto' => $proc->autoReorderEnabled(),
            'ranking' => $ranking,
            'openValue' => (float) $open->sum('total_amount'),
            'payables' => $ranking->sum(fn ($r) => max(0, $r['card']['balance'])),
            'monthSpend' => (float) GoodsReceipt::where('created_at', '>=', now()->startOfMonth())->sum('total_value'),
        ]);
    }
}
