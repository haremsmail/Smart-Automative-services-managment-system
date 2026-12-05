<?php

namespace App\Livewire\RepairRequests;

use App\Models\RepairRequest;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** 🚨 لیستی داواکارییەکانی چاککردنەوە کە لە ئەپی کڕیارەوە دێن */
#[Layout('components.layouts.app')]
#[Title('داواکاری چاککردنەوە')]
class Index extends Component
{
    use WithPagination;

    /** open = کراوەکان (بنەڕەت)، all = هەموو، یان دۆخێکی دیاریکراو */
    #[Url(except: 'open')]
    public string $status = 'open';

    public function mount(): void
    {
        $this->authorize('repair_requests.view');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $requests = RepairRequest::with(['customer', 'vehicle', 'branch', 'technician'])
            ->when($this->status === 'open', fn ($q) => $q->open())
            ->when(! in_array($this->status, ['open', 'all'], true), fn ($q) => $q->where('status', $this->status))
            // نوێترین و نەوەستاوەکان سەرەتا
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 WHEN status IN ('accepted','dispatched','arrived') THEN 1 ELSE 2 END")
            ->latest()
            ->paginate(20);

        return view('livewire.repair-requests.index', [
            'requests' => $requests,
            'pendingCount' => RepairRequest::where('status', 'pending')->count(),
        ]);
    }
}
