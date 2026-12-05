<?php

namespace App\Livewire\Estimates;

use App\Models\Estimate;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\EstimateService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** 💬 لیستی خەمڵاندنەکان (M5) */
#[Layout('components.layouts.app')]
#[Title('خەمڵاندن و پەسەندکردن')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    public string $plate = '';
    public ?int $vehicle_id = null;

    public function mount(): void
    {
        $this->authorize('estimates.view');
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
    }

    /** خەمڵاندنی بەتاڵ (بەبێ پشکنین) */
    public function create(EstimateService $service)
    {
        $this->validate(['vehicle_id' => 'required|exists:vehicles,id'], ['vehicle_id.required' => 'ئۆتۆمبێلێک هەڵبژێرە.']);

        /** @var User $me */
        $me = Auth::user();

        try {
            $estimate = $service->create($me, Vehicle::findOrFail($this->vehicle_id));
        } catch (DomainException|AuthorizationException $e) {
            $this->addError('vehicle_id', $e->getMessage());

            return null;
        }

        return $this->redirectRoute('estimates.show', $estimate);
    }

    public function render()
    {
        $query = Estimate::with(['vehicle', 'customer'])->withCount('lines')->latest();
        if ($this->status === 'expired') {
            $query->where('status', 'sent')->where('expires_at', '<', now());
        } elseif ($this->status === 'sent') {
            $query->where('status', 'sent')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
        } elseif ($this->status !== '') {
            $query->where('status', $this->status);
        }

        return view('livewire.estimates.index', [
            'estimates' => $query->paginate(20),
            'waiting' => Estimate::where('status', 'sent')->where('expires_at', '>=', now())->count(),
            'matches' => strlen(trim($this->plate)) >= 2 && ! $this->vehicle_id
                ? Vehicle::with('customer')->where('plate_number', 'like', '%'.trim($this->plate).'%')->limit(6)->get()
                : collect(),
        ]);
    }
}
