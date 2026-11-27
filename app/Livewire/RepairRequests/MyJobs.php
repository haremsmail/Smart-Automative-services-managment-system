<?php

namespace App\Livewire\RepairRequests;

use App\Models\RepairRequest;
use App\Models\User;
use App\Services\RepairRequestService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🧰 کاری من (لای وەستا)
 * - شوێنی کڕیار لەسەر نەخشە + ڕێنمایی Google Maps
 * - تەلەفۆنی وەستا خۆکارانە هەر ١٠ چرکە شوێنی خۆی دەنێرێت ← کڕیار لە ئەپەکەدا دەیبینێت
 * - دوگمەی «گەیشتم»
 */
#[Layout('components.layouts.app')]
#[Title('کاری من')]
class MyJobs extends Component
{
    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    /** بانگ دەکرێت لە JavaScript (navigator.geolocation) */
    public function shareLocation(int $requestId, float $lat, float $lng, RepairRequestService $s): void
    {
        $request = RepairRequest::find($requestId);
        if (! $request) {
            return;
        }

        try {
            $s->updateTechnicianLocation($this->me(), $request, $lat, $lng);
        } catch (DomainException|AuthorizationException) {
            // بێدەنگ: ئەگەر داواکارییەکە داخرا، پەڕەکە لە poll ی داهاتوودا نوێ دەبێتەوە
        }
    }

    public function arrived(int $requestId, RepairRequestService $s): void
    {
        $request = RepairRequest::findOrFail($requestId);

        try {
            $s->markArrived($this->me(), $request);
            $this->dispatch('flash', message: 'گەیشتنت تۆمار کرا 📍', type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: $e->getMessage(), type: 'error');
        }
    }

    public function render(RepairRequestService $s)
    {
        return view('livewire.repair-requests.my-jobs', [
            'jobs' => $s->activeJobsFor($this->me()),
        ]);
    }
}
