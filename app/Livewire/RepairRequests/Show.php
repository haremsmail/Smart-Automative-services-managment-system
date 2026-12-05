<?php

namespace App\Livewire\RepairRequests;

use App\Models\AuditLog;
use App\Models\RepairRequest;
use App\Models\User;
use App\Services\RepairRequestService;
use DomainException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🚨 وردەکاری داواکاری چاککردنەوە: نەخشە، 🤖 AI Dispatch، و گۆڕینی دۆخ.
 */
#[Layout('components.layouts.app')]
#[Title('داواکاری چاککردنەوە')]
class Show extends Component
{
    /** 🔒 وێبگەڕ ناتوانێت بیگۆڕێت (پاراستن لە دەستکاریکردن) */
    #[Locked]
    public int $requestId;
    public string $notes = '';
    public string $reject_reason = '';

    public function mount(RepairRequest $repairRequest): void
    {
        $this->authorize('repair_requests.view');
        $this->requestId = $repairRequest->id;
    }

    private function model(): RepairRequest
    {
        return RepairRequest::with(['customer', 'vehicle', 'branch', 'technician', 'handler'])->findOrFail($this->requestId);
    }

    private function actor(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function run(callable $action, string $ok): void
    {
        try {
            $action();
            $this->dispatch('flash', message: $ok, type: 'ok');
        } catch (DomainException $e) {
            $this->dispatch('flash', message: $e->getMessage(), type: 'error');
        }
    }

    public function accept(RepairRequestService $s): void
    {
        $this->run(fn () => $s->accept($this->actor(), $this->model()), 'داواکاری وەرگیرا.');
    }

    public function dispatchTechnician(string $technicianId, RepairRequestService $s): void
    {
        $this->run(fn () => $s->dispatch($this->actor(), $this->model(), $technicianId === 'auto' ? 'auto' : (int) $technicianId), 'وەستا نێردرا 🚗');
    }

    public function arrived(RepairRequestService $s): void
    {
        $this->run(fn () => $s->markArrived($this->actor(), $this->model()), 'وەستا گەیشت.');
    }

    public function close(string $outcome, RepairRequestService $s): void
    {
        $this->run(fn () => $s->close($this->actor(), $this->model(), $outcome, $this->notes ?: null), 'داواکاری داخرا ✅');
    }

    public function reject(RepairRequestService $s): void
    {
        $this->run(fn () => $s->reject($this->actor(), $this->model(), $this->reject_reason ?: null), 'داواکاری ڕەتکرایەوە.');
    }

    public function render(RepairRequestService $service)
    {
        $r = $this->model();

        return view('livewire.repair-requests.show', [
            'r' => $r,
            'ranking' => in_array($r->status, ['pending', 'accepted'], true) ? $service->rankTechnicians($r) : collect(),
            'history' => AuditLog::with('user')->where('model_type', 'RepairRequest')->where('model_id', $r->id)->latest('created_at')->get(),
        ])->title($r->reference);
    }
}
