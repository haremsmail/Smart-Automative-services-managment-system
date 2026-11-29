<?php

namespace App\Livewire\Inventory;

use App\Models\Part;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** 📦 پارچەیەک: ژمارە و شوێن لە هەر کۆگایەک، وەرگرتن/ڕاستکردنەوە، مێژووی جووڵە، بەکارهێنانی ڕۆژانە، QR */
#[Layout('components.layouts.app')]
#[Title('پارچە')]
class PartShow extends Component
{
    #[Locked]
    public int $partId;

    public ?int $warehouseId = null;
    public array $bins = [];
    public ?float $receiveQty = null;
    public ?float $receiveCost = null;
    public ?float $countQty = null;
    public string $countReason = '';

    public function mount(Part $part, InventoryService $inv): void
    {
        $this->authorize('inventory.view');
        $this->partId = $part->id;
        $this->warehouseId = $inv->defaultWarehouse(auth()->user()->branch_id)->id;
        $this->bins = $part->stockLevels()->pluck('bin_location', 'warehouse_id')->map(fn ($b) => (string) $b)->all();
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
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

    public function saveBin(int $warehouseId, InventoryService $inv): void
    {
        $this->run(fn () => $inv->setBin($this->me(), Part::findOrFail($this->partId), Warehouse::findOrFail($warehouseId), $this->bins[$warehouseId] ?? null), '📍 شوێن پاشەکەوت کرا');
    }

    public function receive(InventoryService $inv): void
    {
        $this->validate(['receiveQty' => 'required|numeric|min:0.01', 'receiveCost' => 'nullable|numeric|min:0']);
        $this->run(function () use ($inv) {
            $inv->receive($this->me(), Part::findOrFail($this->partId), Warehouse::findOrFail($this->warehouseId), (float) $this->receiveQty, $this->receiveCost);
            $this->receiveQty = null;
        }, '📥 وەرگیرا');
    }

    public function adjust(InventoryService $inv): void
    {
        $this->validate(['countQty' => 'required|numeric|min:0', 'countReason' => 'required|string|max:200'], ['countReason.required' => __('هۆکاری ڕاستکردنەوە بنووسە.')]);
        $this->run(function () use ($inv) {
            $inv->adjust($this->me(), Part::findOrFail($this->partId), Warehouse::findOrFail($this->warehouseId), (float) $this->countQty, $this->countReason);
            $this->countQty = null;
            $this->countReason = '';
        }, '✏️ ژمارە ڕاستکرایەوە');
    }

    public function render(InventoryService $inv)
    {
        $part = Part::with(['stockLevels.warehouse', 'category', 'preferredSupplier'])->findOrFail($this->partId);
        $daily = $inv->dailyUsage($part);
        $stock = $part->totalStock();

        return view('livewire.inventory.part-show', [
            'part' => $part,
            'stock' => $stock,
            'daily' => $daily,
            'daysLeft' => $daily > 0 ? (int) floor($stock / $daily) : null,
            'movements' => $part->stockMovements()->with(['creator', 'warehouse'])->limit(30)->get(),
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
        ])->title($part->name);
    }
}
