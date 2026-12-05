<?php

namespace App\Livewire\WorkOrders;

use App\Models\JobCard;
use App\Models\WorkOrder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** 🔧 تابلۆی فەرمانەکانی کار (Kanban) + ئەوەی ئێستا هەر وەستایەک کاری لەسەر دەکات */
#[Layout('components.layouts.app')]
#[Title('فەرمانی کار')]
class Index extends Component
{
    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        $this->authorize('workorders.view');
    }

    public function render()
    {
        $orders = WorkOrder::with(['vehicle', 'customer', 'jobCards.technician'])
            ->whereIn('status', WorkOrder::OPEN)
            ->when(trim($this->search) !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('wo_number', 'like', '%'.trim($this->search).'%')
                ->orWhereHas('vehicle', fn ($v) => $v->where('plate_number', 'like', '%'.trim($this->search).'%'))))
            ->latest()
            ->get();

        return view('livewire.work-orders.index', [
            'columns' => collect(['open', 'in_progress', 'qc', 'ready'])->mapWithKeys(fn ($s) => [$s => $orders->where('status', $s)]),
            // 📺 ڕاستەوخۆ: هەر وەستایەک ئێستا لەسەر چی کار دەکات
            'live' => JobCard::with(['technician', 'workOrder.vehicle', 'openLog'])->where('status', 'in_progress')->get(),
            'delivered' => WorkOrder::with('vehicle')->where('status', 'delivered')->latest('delivered_at')->limit(5)->get(),
        ]);
    }
}
