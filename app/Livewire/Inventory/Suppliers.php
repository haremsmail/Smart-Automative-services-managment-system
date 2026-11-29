<?php

namespace App\Livewire\Inventory;

use App\Models\Supplier;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** 🚚 دابینکەران: ماوەی گەیاندن (Lead time) بۆ پێشبینی داواکردن گرنگە */
#[Layout('components.layouts.app')]
#[Title('دابینکەران')]
class Suppliers extends Component
{
    public array $form = ['name' => '', 'contact_person' => '', 'phone' => '', 'lead_time_days' => 3, 'address' => ''];

    public function mount(): void
    {
        $this->authorize('inventory.view');
    }

    public function save(): void
    {
        $this->authorize('purchasing.manage');
        $data = $this->validate([
            'form.name' => 'required|string|max:150|unique:suppliers,name',
            'form.contact_person' => 'nullable|string|max:100',
            'form.phone' => 'nullable|string|max:30',
            'form.lead_time_days' => 'required|integer|min:0|max:120',
            'form.address' => 'nullable|string|max:255',
        ])['form'];

        Supplier::create($data + ['is_active' => true]);
        $this->form = ['name' => '', 'contact_person' => '', 'phone' => '', 'lead_time_days' => 3, 'address' => ''];
        $this->dispatch('flash', message: __('دابینکەر زیادکرا ✅'), type: 'ok');
    }

    public function render()
    {
        return view('livewire.inventory.suppliers', [
            'suppliers' => Supplier::withCount('purchaseOrders')->orderBy('name')->get(),
        ]);
    }
}
