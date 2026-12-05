<?php

namespace App\Livewire\Inventory;

use App\Models\Supplier;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** 🚚 دابینکەران: زیادکردن و دەستکاریکردن. ماوەی گەیاندن (Lead time) بۆ پێشبینی داواکردن گرنگە */
#[Layout('components.layouts.app')]
#[Title('دابینکەران')]
class Suppliers extends Component
{
    private const EMPTY = ['name' => '', 'contact_person' => '', 'phone' => '', 'lead_time_days' => 3, 'address' => ''];

    public array $form = self::EMPTY;

    /** ئەگەر null بێت = زیادکردنی نوێ، ئەگینا = دەستکاریکردنی ئەو دابینکەرە */
    #[Locked]
    public ?int $editingId = null;

    public function mount(): void
    {
        $this->authorize('inventory.view');
    }

    public function edit(int $id): void
    {
        $this->authorize('purchasing.manage');
        $s = Supplier::findOrFail($id);
        $this->editingId = $s->id;
        $this->form = $s->only(array_keys(self::EMPTY));
        $this->resetValidation();
    }

    public function cancel(): void
    {
        $this->editingId = null;
        $this->form = self::EMPTY;
        $this->resetValidation();
    }

    public function save(): void
    {
        $this->authorize('purchasing.manage');
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:150', Rule::unique('suppliers', 'name')->ignore($this->editingId)],
            'form.contact_person' => 'nullable|string|max:100',
            'form.phone' => 'nullable|string|max:30',
            'form.lead_time_days' => 'required|integer|min:0|max:120',
            'form.address' => 'nullable|string|max:255',
        ])['form'];

        if ($this->editingId) {
            Supplier::findOrFail($this->editingId)->update($data);
            $msg = __('دابینکەر نوێکرایەوە ✅');
        } else {
            Supplier::create($data + ['is_active' => true]);
            $msg = __('دابینکەر زیادکرا ✅');
        }

        $this->cancel();
        $this->dispatch('flash', message: $msg, type: 'ok');
    }

    public function render()
    {
        return view('livewire.inventory.suppliers', [
            'suppliers' => Supplier::withCount('purchaseOrders')->orderBy('name')->get(),
        ]);
    }
}
