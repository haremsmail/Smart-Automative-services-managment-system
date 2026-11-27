<?php

namespace App\Livewire\Inspections;

use App\Models\Inspection;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\InspectionService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** 🔍 لیستی پشکنینەکان + دەستپێکردنی پشکنینی نوێ */
#[Layout('components.layouts.app')]
#[Title('پشکنینی دیجیتاڵی')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    // فۆرمی پشکنینی نوێ
    public string $plate = '';
    public ?int $vehicle_id = null;
    public ?int $odometer = null;

    public function mount(): void
    {
        $this->authorize('inspections.view');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedPlate(): void
    {
        $this->vehicle_id = null;
    }

    public function pickVehicle(int $id): void
    {
        $v = Vehicle::findOrFail($id);
        $this->vehicle_id = $v->id;
        $this->plate = $v->plate_number;
        $this->odometer = $v->current_mileage;
    }

    public function start(InspectionService $service)
    {
        $this->validate([
            'vehicle_id' => 'required|exists:vehicles,id',
            'odometer' => 'nullable|integer|min:0|max:5000000',
        ], ['vehicle_id.required' => 'ئۆتۆمبێلێک هەڵبژێرە.']);

        /** @var User $me */
        $me = Auth::user();

        try {
            $inspection = $service->start($me, Vehicle::findOrFail($this->vehicle_id), $this->odometer);
        } catch (DomainException|AuthorizationException $e) {
            $this->addError('vehicle_id', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('inspections.show', $inspection, navigate: false);
    }

    public function render()
    {
        $matches = strlen(trim($this->plate)) >= 2 && ! $this->vehicle_id
            ? Vehicle::with('customer')->where('plate_number', 'like', '%'.trim($this->plate).'%')->limit(6)->get()
            : collect();

        return view('livewire.inspections.index', [
            'inspections' => Inspection::with(['vehicle', 'customer', 'inspector'])
                ->withCount(['items as poor_count' => fn ($q) => $q->where('condition', 'poor'), 'items as fair_count' => fn ($q) => $q->where('condition', 'fair')])
                ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
                ->latest()
                ->paginate(20),
            'matches' => $matches,
        ]);
    }
}
