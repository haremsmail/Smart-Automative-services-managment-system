<?php

namespace App\Livewire\Inventory;

use App\Models\Part;
use App\Models\PartCategory;
use App\Models\Supplier;
use App\Models\User;
use App\Services\InventoryService;
use App\Services\PartOcrService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

/**
 * 📦 پارچەکان: گەڕان، کەمبوونەوە، بەهای کۆگا، زیادکردنی پارچە
 * 📸 OCR: وێنەی پارچە ← AI ژمارەکەی دەخوێنێتەوە ← دەیدۆزێتەوە یان فۆرمەکە پڕ دەکاتەوە
 */
#[Layout('components.layouts.app')]
#[Title('پارچەکان')]
class Parts extends Component
{
    use WithFileUploads;
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: 'all')]
    public string $filter = 'all';

    public bool $showForm = false;
    public array $form = [];

    public $ocrImage = null;
    public ?string $ocrMessage = null;

    public function mount(): void
    {
        $this->authorize('inventory.view');
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->form = ['sku' => '', 'oem_number' => '', 'barcode' => '', 'name' => '', 'brand' => '', 'category_id' => null, 'preferred_supplier_id' => null, 'unit' => 'piece',
            'cost_price' => null, 'selling_price' => null, 'wholesale_price' => null, 'min_stock_level' => 2, 'reorder_quantity' => 10, 'opening_qty' => 0, 'bin' => ''];
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    public function openForm(): void
    {
        $this->authorize('inventory.manage');
        $this->resetForm();
        $this->showForm = true;
    }

    /** 📸 OCR */
    public function updatedOcrImage(PartOcrService $ocr): void
    {
        $this->authorize('inventory.manage');
        $this->validate(['ocrImage' => 'image|mimes:jpg,jpeg,png,webp|max:8192']);

        $result = $ocr->read($this->ocrImage);
        $this->ocrImage = null;
        $this->ocrMessage = $result['message'];
        if (! $result['ok']) {
            $this->dispatch('flash', message: $result['message'], type: 'error');

            return;
        }

        if ($result['match']) {
            $this->dispatch('flash', message: __('✅ ئەم پارچەیە لە کۆگا هەیە: :name', ['name' => $result['match']->name]), type: 'ok');
            $this->redirectRoute('inventory.parts.show', $result['match']);

            return;
        }

        // نییە ← فۆرمی پارچەی نوێ پڕ دەکرێتەوە
        $d = $result['data'];
        $this->resetForm();
        $this->form = array_merge($this->form, [
            'sku' => $d['part_number'] ?: ($d['oem_number'] ?? ''), 'oem_number' => $d['oem_number'] ?? '', 'barcode' => $d['barcode'] ?? '',
            'name' => $d['name'] ?? '', 'brand' => $d['brand'] ?? '',
        ]);
        $this->showForm = true;
        $this->dispatch('flash', message: __('🤖 پارچەیەکی نوێیە: فۆرمەکە پڕ کرایەوە، پشکنینی بکە.'), type: 'ok');
    }

    public function save(InventoryService $inv): void
    {
        $this->authorize('inventory.manage');
        $data = $this->validate([
            'form.sku' => ['required', 'string', 'max:60', Rule::unique('parts', 'sku')],
            'form.oem_number' => 'nullable|string|max:60',
            'form.barcode' => 'nullable|string|max:60',
            'form.name' => 'required|string|max:150',
            'form.brand' => 'nullable|string|max:80',
            'form.category_id' => 'nullable|exists:part_categories,id',
            'form.preferred_supplier_id' => 'nullable|exists:suppliers,id',
            'form.unit' => 'required|string|max:20',
            'form.cost_price' => 'required|numeric|min:0',
            'form.selling_price' => 'required|numeric|min:0',
            'form.wholesale_price' => 'nullable|numeric|min:0|lte:form.selling_price',
            'form.min_stock_level' => 'required|numeric|min:0',
            'form.reorder_quantity' => 'required|numeric|min:1',
            'form.opening_qty' => 'nullable|numeric|min:0',
            'form.bin' => ['nullable', 'regex:'.InventoryService::BIN_PATTERN],
        ], ['form.bin.regex' => __('شوێن دەبێت وەک A-03-2 بێت.')])['form'];

        /** @var User $me */
        $me = Auth::user();
        try {
            $part = Part::create(collect($data)->except(['opening_qty', 'bin'])->map(fn ($v) => $v === '' ? null : $v)->all() + ['is_active' => true]);
            $w = $inv->defaultWarehouse($me->branch_id);
            if ((float) ($data['opening_qty'] ?? 0) > 0) {
                $inv->receive($me, $part, $w, (float) $data['opening_qty'], (float) $data['cost_price'], notes: __('ژمارەی سەرەتایی'));
            }
            if (! empty($data['bin'])) {
                $inv->setBin($me, $part, $w, $data['bin']);
            }
        } catch (DomainException $e) {
            $this->addError('form.sku', $e->getMessage());

            return;
        }

        $this->showForm = false;
        $this->dispatch('flash', message: __('پارچە زیادکرا ✅'), type: 'ok');
    }

    public function render(InventoryService $inv)
    {
        $term = trim($this->search);

        return view('livewire.inventory.parts', [
            'parts' => Part::with(['stockLevels', 'category', 'preferredSupplier'])
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('sku', 'like', "%$term%")->orWhere('oem_number', 'like', "%$term%")->orWhere('barcode', $term)->orWhere('brand', 'like', "%$term%")))
                ->when($this->filter === 'low', fn ($q) => $q->lowStock())
                ->orderBy('name')
                ->paginate(25),
            'lowCount' => Part::lowStock()->count(),
            'totalParts' => Part::where('is_active', true)->count(),
            'stockValue' => $inv->stockValue(),
            'categories' => PartCategory::orderBy('name')->get(['id', 'name']),
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'ocrReady' => app(PartOcrService::class)->isConfigured(),
        ]);
    }
}
