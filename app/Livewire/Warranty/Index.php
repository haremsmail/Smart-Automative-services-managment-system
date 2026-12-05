<?php

namespace App\Livewire\Warranty;

use App\Models\Part;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\WarrantyClaim;
use App\Services\WarrantyService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * 🛡️ M10 گەرەنتی و داواکارییەکان
 *   تابی «گەرەنتی»: گەڕان بە تابلۆ/VIN/مۆبایل ← ئایا گەرەنتی کاردەکات؟ + گەرەنتی دەستی + کردنەوەی داواکاری
 *   تابی «داواکاری»: داواکاری ناوخۆیی (کڕیار) و کۆمپانیای دایک، بە هەموو قۆناغەکانیان
 */
#[Layout('components.layouts.app')]
#[Title('گەرەنتی و داواکارییەکان')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $tab = 'warranties';

    #[Url]
    public string $q = '';

    #[Url]
    public string $status = 'open';

    /** گەرەنتی دەستی */
    public ?int $manualVehicleId = null;

    public array $manual = ['description' => '', 'months' => 6, 'km' => '', 'terms' => ''];

    /** داواکاری ناوخۆیی بۆ گەرەنتییەک */
    public ?int $claimWarrantyId = null;

    public array $internal = ['defect' => '', 'mileage' => ''];

    /** داواکاری کۆمپانیای دایک */
    public array $mfr = ['supplier_id' => '', 'plate' => '', 'part_id' => '', 'defect' => '', 'amount' => '', 'mileage' => ''];

    /** بڕیار: [claimId => ['amount' => , 'notes' => ]] */
    public array $decision = [];

    public function mount(): void
    {
        $this->authorize('warranty.view');
    }

    public function updatedTab(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    private function me(): User
    {
        /** @var User */
        return Auth::user();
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

    // ---------------------------------------------------------------- 🛡️ گەرەنتی

    public function startManual(int $vehicleId): void
    {
        $this->manualVehicleId = $vehicleId;
        $this->claimWarrantyId = null;
    }

    public function saveManual(WarrantyService $svc): void
    {
        $this->validate([
            'manual.description' => 'required|string|min:3|max:250',
            'manual.months' => 'required|integer|min:1|max:120',
            'manual.km' => 'nullable|integer|min:100|max:500000',
            'manual.terms' => 'nullable|string|max:1000',
        ]);
        $this->run(function () use ($svc) {
            $svc->createManual($this->me(), Vehicle::findOrFail($this->manualVehicleId), $this->manual['description'], (int) $this->manual['months'], $this->manual['km'] ? (int) $this->manual['km'] : null, $this->manual['terms'] ?: null);
            $this->manualVehicleId = null;
            $this->manual = ['description' => '', 'months' => 6, 'km' => '', 'terms' => ''];
        }, '🛡️ گەرەنتی تۆمارکرا');
    }

    public function startClaim(int $warrantyId): void
    {
        $this->claimWarrantyId = $warrantyId;
        $this->manualVehicleId = null;
        $this->internal = ['defect' => '', 'mileage' => (string) (Warranty::find($warrantyId)?->vehicle?->current_mileage ?: '')];
    }

    public function saveInternalClaim(WarrantyService $svc): void
    {
        $this->validate([
            'internal.defect' => 'required|string|min:5|max:2000',
            'internal.mileage' => 'nullable|integer|min:0|max:2000000',
        ]);
        $this->run(function () use ($svc) {
            $svc->openInternalClaim($this->me(), Warranty::findOrFail($this->claimWarrantyId), $this->internal['defect'], $this->internal['mileage'] !== '' ? (int) $this->internal['mileage'] : null);
            $this->claimWarrantyId = null;
            $this->tab = 'claims';
            $this->status = 'open';
        }, '📝 داواکاری گەرەنتی کرایەوە');
    }

    public function voidWarranty(int $id, string $reason, WarrantyService $svc): void
    {
        if (mb_strlen(trim($reason)) < 3) {
            $this->dispatch('flash', message: __('هۆکار بنووسە.'), type: 'error');

            return;
        }
        $this->run(fn () => $svc->void($this->me(), Warranty::findOrFail($id), trim($reason)), 'گەرەنتی هەڵوەشێنرایەوە');
    }

    // ---------------------------------------------------------------- 🏭 کۆمپانیای دایک

    public function saveManufacturerClaim(WarrantyService $svc): void
    {
        $this->validate([
            'mfr.supplier_id' => 'required|exists:suppliers,id',
            'mfr.plate' => 'nullable|string|max:30',
            'mfr.part_id' => 'nullable|exists:parts,id',
            'mfr.defect' => 'required|string|min:5|max:2000',
            'mfr.amount' => 'required|numeric|min:1',
            'mfr.mileage' => 'nullable|integer|min:0|max:2000000',
        ]);
        $vehicleId = null;
        if ($this->mfr['plate'] !== '') {
            $vehicleId = Vehicle::where('plate_number', trim($this->mfr['plate']))->orWhere('vin', strtoupper(trim($this->mfr['plate'])))->value('id');
            if (! $vehicleId) {
                $this->addError('mfr.plate', __('ئۆتۆمبێلەکە نەدۆزرایەوە.'));

                return;
            }
        }
        $this->run(function () use ($svc, $vehicleId) {
            $svc->openManufacturerClaim($this->me(), (int) $this->mfr['supplier_id'], $this->mfr['defect'], (float) $this->mfr['amount'], $vehicleId, $this->mfr['part_id'] ? (int) $this->mfr['part_id'] : null, null, $this->mfr['mileage'] !== '' ? (int) $this->mfr['mileage'] : null);
            $this->mfr = ['supplier_id' => '', 'plate' => '', 'part_id' => '', 'defect' => '', 'amount' => '', 'mileage' => ''];
        }, '🏭 داواکاری کۆمپانیا تۆمارکرا');
    }

    public function submit(int $id, WarrantyService $svc): void
    {
        $this->run(fn () => $svc->submit($this->me(), WarrantyClaim::findOrFail($id)), '📤 نێردرا بۆ کۆمپانیا');
    }

    public function decide(int $id, bool $approve, WarrantyService $svc): void
    {
        $claim = WarrantyClaim::findOrFail($id);
        $amount = (float) ($this->decision[$id]['amount'] ?? 0);
        $notes = trim((string) ($this->decision[$id]['notes'] ?? '')) ?: null;
        $this->run(function () use ($svc, $claim, $approve, $amount, $notes) {
            $claim->claim_type === 'internal'
                ? $svc->decideInternal($this->me(), $claim, $approve, $amount, $notes)
                : $svc->decideManufacturer($this->me(), $claim, $approve, $approve ? $amount : 0, $notes);
            unset($this->decision[$claim->id]);
        }, $approve ? '✅ پەسەندکرا' : '❌ ڕەتکرایەوە');
    }

    public function markPaid(int $id, WarrantyService $svc): void
    {
        $this->run(fn () => $svc->markPaid($this->me(), WarrantyClaim::findOrFail($id)), '💵 پارە وەرگیرا');
    }

    public function render(WarrantyService $svc)
    {
        $claims = WarrantyClaim::with(['vehicle.customer', 'supplier', 'part', 'warranty', 'creator'])
            ->when($this->status === 'open', fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['pending', 'submitted'])
                ->orWhere(fn ($m) => $m->where('claim_type', 'manufacturer')->where('status', 'approved'))))
            ->when(in_array($this->status, ['internal', 'manufacturer'], true), fn ($q) => $q->where('claim_type', $this->status))
            ->when($this->status === 'closed', fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['rejected', 'paid'])
                ->orWhere(fn ($i) => $i->where('claim_type', 'internal')->where('status', 'approved'))))
            ->latest('id');

        return view('livewire.warranty.index', [
            'stats' => $svc->stats(),
            'found' => $this->tab === 'warranties' ? $svc->lookup($this->q) : collect(),
            'recent' => $this->tab === 'warranties' && mb_strlen(trim($this->q)) < 3
                ? Warranty::with(['vehicle', 'customer'])->latest('id')->limit(12)->get() : collect(),
            'claims' => $this->tab === 'claims' ? $claims->paginate(15) : null,
            'suppliers' => Supplier::orderBy('name')->get(['id', 'name']),
            'parts' => $this->tab === 'claims' ? Part::where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'sku']) : collect(),
            'claimWarranty' => $this->claimWarrantyId ? Warranty::with('vehicle')->find($this->claimWarrantyId) : null,
            'manualVehicle' => $this->manualVehicleId ? Vehicle::find($this->manualVehicleId) : null,
        ]);
    }
}
