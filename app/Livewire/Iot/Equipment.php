<?php

namespace App\Livewire\Iot;

use App\Models\Branch;
use App\Models\Equipment as EquipmentModel;
use App\Models\EquipmentMaintenance;
use App\Models\User;
use App\Services\MaintenanceService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** 🏗️ M11 ئامێرەکانی وۆرکشۆپ: لیست، خشتەی خزمەت/کالیبریشن، تۆماری کار و تێچوو */
#[Layout('components.layouts.app')]
#[Title('ئامێرەکانی وۆرکشۆپ')]
class Equipment extends Component
{
    public array $form = ['name' => '', 'equipment_type' => 'lift', 'serial_number' => '', 'branch_id' => '', 'purchase_date' => '', 'service_interval_days' => 180, 'next_service_due' => '', 'notes' => ''];

    #[Locked]
    public ?int $editingId = null;

    public bool $showForm = false;

    #[Locked]
    public ?int $openId = null;

    public array $log = ['kind' => 'service', 'service_type' => '', 'date' => '', 'cost' => '', 'performed_by' => '', 'notes' => ''];

    public function mount(): void
    {
        $this->authorize('equipment.manage');
        $this->log['date'] = today()->toDateString();
    }

    private function me(): User
    {
        /** @var User */
        return Auth::user();
    }

    public function create(): void
    {
        $this->editingId = null;
        $this->form = ['name' => '', 'equipment_type' => 'lift', 'serial_number' => '', 'branch_id' => (string) ($this->me()->branch_id ?? ''), 'purchase_date' => '', 'service_interval_days' => 180, 'next_service_due' => '', 'notes' => ''];
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $eq = EquipmentModel::findOrFail($id);
        $this->editingId = $eq->id;
        $this->form = [
            'name' => $eq->name, 'equipment_type' => $eq->equipment_type, 'serial_number' => (string) $eq->serial_number,
            'branch_id' => (string) ($eq->branch_id ?? ''), 'purchase_date' => $eq->purchase_date?->toDateString() ?? '',
            'service_interval_days' => $eq->service_interval_days, 'next_service_due' => $eq->next_service_due?->toDateString() ?? '', 'notes' => (string) $eq->notes,
        ];
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->showForm = false;
        $this->editingId = null;
    }

    public function save(MaintenanceService $svc): void
    {
        $this->validate([
            'form.name' => 'required|string|max:120',
            'form.equipment_type' => ['required', Rule::in(array_keys(EquipmentModel::TYPES))],
            'form.serial_number' => ['nullable', 'string', 'max:80', Rule::unique('equipment', 'serial_number')->ignore($this->editingId)],
            'form.branch_id' => 'nullable|exists:branches,id',
            'form.purchase_date' => 'nullable|date|before_or_equal:today',
            'form.service_interval_days' => 'required|integer|min:1|max:3650',
            'form.next_service_due' => 'nullable|date',
            'form.notes' => 'nullable|string|max:1000',
        ]);
        $data = array_map(fn ($v) => $v === '' ? null : $v, $this->form);
        try {
            $svc->saveEquipment($this->me(), $data, $this->editingId ? EquipmentModel::findOrFail($this->editingId) : null);
            $this->cancel();
            $this->dispatch('flash', message: __('💾 پاشەکەوت کرا'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function toggle(int $id): void
    {
        $this->openId = $this->openId === $id ? null : $id;
        $this->log = ['kind' => 'service', 'service_type' => '', 'date' => today()->toDateString(), 'cost' => '', 'performed_by' => '', 'notes' => ''];
    }

    public function saveLog(MaintenanceService $svc): void
    {
        $this->validate([
            'log.kind' => ['required', Rule::in(array_keys(EquipmentMaintenance::KINDS))],
            'log.service_type' => 'required|string|max:80',
            'log.date' => 'required|date|before_or_equal:today',
            'log.cost' => 'nullable|numeric|min:0',
            'log.performed_by' => 'nullable|string|max:100',
            'log.notes' => 'nullable|string|max:1000',
        ]);
        try {
            $svc->logMaintenance($this->me(), EquipmentModel::findOrFail($this->openId), $this->log['kind'], $this->log['service_type'], $this->log['date'], (float) ($this->log['cost'] ?: 0), $this->log['performed_by'] ?: null, $this->log['notes'] ?: null);
            $this->toggle($this->openId);
            $this->dispatch('flash', message: __('🔧 تۆمارکرا، کاتی خزمەتی داهاتوو نوێ کرایەوە'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function setStatus(int $id, string $status, MaintenanceService $svc): void
    {
        try {
            $svc->setEquipmentStatus($this->me(), EquipmentModel::findOrFail($id), $status);
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render()
    {
        $items = EquipmentModel::with('branch')->orderByRaw("CASE WHEN status = 'retired' THEN 1 ELSE 0 END")
            ->orderByRaw('next_service_due IS NULL')->orderBy('next_service_due')->get();

        return view('livewire.iot.equipment', [
            'items' => $items,
            'history' => $this->openId ? EquipmentMaintenance::where('equipment_id', $this->openId)->latest('service_date')->latest('id')->limit(10)->get() : collect(),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'stats' => [
                'total' => $items->where('status', '!=', 'retired')->count(),
                'overdue' => $items->filter->isOverdue()->count(),
                'soon' => $items->filter->isDueSoon()->count(),
                'down' => $items->whereIn('status', ['maintenance', 'broken'])->count(),
                'cost' => (float) EquipmentMaintenance::whereYear('service_date', now()->year)->sum('cost'),
            ],
        ]);
    }
}
