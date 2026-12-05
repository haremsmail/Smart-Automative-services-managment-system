<?php

namespace App\Livewire\Estimates;

use App\Models\Estimate;
use App\Services\EstimateService;
use DomainException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * ✅ دوگمەی ڕەزامەندی دیجیتاڵی: کڕیار لە مۆبایلەکەی هەر پارچەیەک جیا پەسەند یان ڕەت دەکاتەوە.
 * لینک: /a/{token} (بە WhatsApp یان SMS دەنێردرێت)
 */
#[Layout('components.layouts.public')]
#[Title('پەسەندکردنی چاککردنەوە')]
class PublicApproval extends Component
{
    /** 🔒 وێبگەڕ ناتوانێت بیگۆڕێت (پاراستن لە دەستکاریکردن) */
    #[Locked]
    public string $token;

    /** @var array<int, string> lineId => approved|declined */
    public array $decisions = [];

    public function mount(string $token, EstimateService $service): void
    {
        $estimate = Estimate::where('public_token', $token)->firstOrFail();
        $service->markViewed($estimate);
        $this->token = $token;
    }

    private function estimate(): Estimate
    {
        return Estimate::with(['lines', 'vehicle', 'customer', 'branch', 'inspection'])->where('public_token', $this->token)->firstOrFail();
    }

    public function choose(int $lineId, string $decision): void
    {
        if (in_array($decision, ['approved', 'declined'], true)) {
            $this->decisions[$lineId] = $decision;
        }
    }

    public function approveAll(): void
    {
        foreach ($this->estimate()->lines as $line) {
            $this->decisions[$line->id] = 'approved';
        }
    }

    public function submit(EstimateService $service): void
    {
        try {
            $service->decide($this->estimate(), $this->decisions, request()->ip());
            $this->dispatch('decided');
        } catch (DomainException $e) {
            $this->addError('decisions', $e->getMessage());
        }
    }

    public function render()
    {
        $e = $this->estimate();
        $selectedTotal = $e->lines->filter(fn ($l) => ($this->decisions[$l->id] ?? null) === 'approved')->sum('subtotal');

        return view('livewire.estimates.public-approval', ['e' => $e, 'selectedTotal' => (float) $selectedTotal]);
    }
}
