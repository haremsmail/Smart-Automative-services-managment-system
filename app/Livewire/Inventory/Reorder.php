<?php

namespace App\Livewire\Inventory;

use App\Models\User;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 📈 داواکردنی خۆکار (Predictive Reordering)
 * سیستەم بە پێی بەکارهێنانی ٩٠ ڕۆژ و ماوەی گەیاندنی دابینکەر پێشبینی دەکات کەی هەر پارچەیەک تەواو دەبێت،
 * و فەرمانی کڕین بە یەک کلیک دروست دەکات.
 */
#[Layout('components.layouts.app')]
#[Title('داواکردنی خۆکار')]
class Reorder extends Component
{
    /** @var array<int, float> partId => بڕ */
    public array $qty = [];

    /** @var array<int, bool> */
    public array $selected = [];

    public function mount(InventoryService $inv): void
    {
        $this->authorize('inventory.view');
        foreach ($inv->reorderSuggestions() as $s) {
            $this->qty[$s['part']->id] = $s['suggested_qty'];
            $this->selected[$s['part']->id] = $s['supplier'] !== null;
        }
    }

    public function createOrders(InventoryService $inv)
    {
        /** @var User $me */
        $me = Auth::user();
        $lines = collect($this->selected)->filter()->keys()->mapWithKeys(fn ($id) => [$id => (float) ($this->qty[$id] ?? 0)])->filter(fn ($q) => $q > 0)->all();

        try {
            $orders = $inv->createPurchaseOrders($me, $lines);
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');

            return null;
        }

        session()->flash('success', __(':n فەرمانی کڕین دروستکرا', ['n' => $orders->count()]));

        return $this->redirectRoute('inventory.purchase-orders');
    }

    public function render(InventoryService $inv)
    {
        return view('livewire.inventory.reorder', ['suggestions' => $inv->reorderSuggestions()]);
    }
}
