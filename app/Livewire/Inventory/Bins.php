<?php

namespace App\Livewire\Inventory;

use App\Models\StockLevel;
use App\Models\Warehouse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * 🗺️ نەخشەی کۆگا: هەموو شوێنەکان بە پێی ڕاڕەو (A, B, C…)
 * 🏷️ لەیبڵی QR: سکان بە مۆبایل ← پەڕەی پارچەکە دەکرێتەوە
 */
#[Layout('components.layouts.app')]
#[Title('نەخشەی کۆگا')]
class Bins extends Component
{
    #[Url]
    public ?int $warehouse = null;

    /** چاپکردنی لەیبڵ: id ی پارچە، یان 'all' */
    #[Url]
    public ?string $print = null;

    public function mount(): void
    {
        $this->authorize('inventory.view');
        $this->warehouse ??= Warehouse::where('is_active', true)->value('id');
    }

    public function render()
    {
        $levels = StockLevel::with('part')
            ->where('warehouse_id', $this->warehouse)
            ->whereNotNull('bin_location')
            ->when($this->print && $this->print !== 'all', fn ($q) => $q->where('part_id', (int) $this->print))
            ->orderBy('bin_location')
            ->get();

        return view('livewire.inventory.bins', [
            'aisles' => $levels->groupBy(fn ($l) => explode('-', $l->bin_location)[0]),
            'levels' => $levels,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
            'noBin' => StockLevel::with('part')->where('warehouse_id', $this->warehouse)->whereNull('bin_location')->where('quantity', '>', 0)->get(),
        ]);
    }
}
