<?php

namespace App\Livewire\WorkOrders;

use App\Models\JobCard;
use App\Models\Part;
use App\Models\QcCheck;
use App\Models\Role;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\WorkOrderService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 🔧 فەرمانی کار: Job Cardـەکان، دابەشکردنی وەستا، Flat Rate لە بەرامبەر کاتی ڕاستەقینە،
 * پارچە بەکارهاتووەکان، ✅ QC و 🚗 ڕادەستکردنەوە
 */
#[Layout('components.layouts.app')]
#[Title('فەرمانی کار')]
class Show extends Component
{
    #[Locked]
    public int $workOrderId;

    /** @var array<int, ?int> jobId => technicianId */
    public array $assign = [];

    public array $qc = [];
    public string $findings = '';

    public string $newTitle = '';
    public ?float $newHours = 1;

    // پارچە
    public ?int $partJob = null;
    public string $partSearch = '';
    public ?int $partId = null;
    public float $partQty = 1;

    public function mount(WorkOrder $workOrder): void
    {
        $this->authorize('workorders.view');
        $this->workOrderId = $workOrder->id;
        $this->assign = $workOrder->jobCards()->pluck('technician_id', 'id')->all();
        $this->qc = array_fill_keys(array_keys(QcCheck::CHECKLIST), false);
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function wo(): WorkOrder
    {
        return WorkOrder::findOrFail($this->workOrderId);
    }

    private function job(int $id): JobCard
    {
        return JobCard::where('work_order_id', $this->workOrderId)->findOrFail($id);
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

    public function updatedAssign($value, $jobId): void
    {
        $this->run(fn () => app(WorkOrderService::class)->assign($this->me(), $this->job((int) $jobId), $value ? (int) $value : null), 'وەستا دیاری کرا');
    }

    public function addJob(WorkOrderService $s): void
    {
        $this->validate(['newTitle' => 'required|string|max:200', 'newHours' => 'required|numeric|min:0.1|max:100']);
        $this->run(function () use ($s) {
            $job = $s->addJob($this->me(), $this->wo(), $this->newTitle, (float) $this->newHours);
            $this->assign[$job->id] = null;
            $this->newTitle = '';
        }, 'کار زیادکرا');
    }

    public function openParts(int $jobId): void
    {
        $this->partJob = $jobId;
        $this->partSearch = '';
        $this->partId = null;
        $this->partQty = 1;
    }

    public function usePart(WorkOrderService $s): void
    {
        $this->validate(['partId' => 'required|exists:parts,id', 'partQty' => 'required|numeric|min:0.01|max:1000'], ['partId.required' => __('پارچەیەک هەڵبژێرە.')]);
        $this->run(function () use ($s) {
            $s->usePart($this->me(), $this->job((int) $this->partJob), Part::findOrFail($this->partId), (float) $this->partQty);
            $this->partJob = null;
        }, 'پارچە زیادکرا و لە کۆگا کەم کرایەوە');
    }

    public function reopen(int $jobId, WorkOrderService $s): void
    {
        $this->run(fn () => $s->reopenJob($this->me(), $this->job($jobId)), 'کارەکە دووبارە کرایەوە');
    }

    public function submitQc(WorkOrderService $s): void
    {
        $this->run(function () use ($s) {
            $check = $s->submitQc($this->me(), $this->wo(), $this->qc, $this->findings ?: null);
            $this->qc = array_fill_keys(array_keys(QcCheck::CHECKLIST), false);
            $this->findings = '';
            if (! $check->passed) {
                throw new DomainException('QC تێنەپەڕی: فەرمانەکە گەڕایەوە بۆ وەستا.');
            }
        }, '✅ QC تێپەڕی: کڕیار ئاگادار کرایەوە');
    }

    public function deliver(WorkOrderService $s): void
    {
        $this->run(fn () => $s->deliver($this->me(), $this->wo()), '🚗 ئۆتۆمبێل ڕادەست کرایەوە');
    }

    /** 🧾 M8: پسوولە لە خەمڵاندنی پەسەندکراو + پارچە زیادەکان */
    public function createInvoice(\App\Services\SalesService $sales): void
    {
        try {
            $invoice = $sales->invoiceFromWorkOrder($this->me(), $this->wo());
            $this->redirectRoute('sales.invoices.show', $invoice);
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }
    public function render()
    {
        $wo = WorkOrder::with(['vehicle', 'customer', 'advisor', 'estimate', 'inspection', 'jobCards.technician', 'jobCards.openLog', 'jobCards.parts.part', 'jobCards.timeLogs', 'qcChecks.inspector', 'invoices'])->findOrFail($this->workOrderId);

        return view('livewire.work-orders.show', [
            'wo' => $wo,
            'technicians' => User::where('status', 'active')->where('role_id', Role::where('name', 'technician')->value('id'))->orderBy('name')->get(['id', 'name']),
            'partResults' => $this->partJob && strlen(trim($this->partSearch)) >= 2
                ? Part::with('stockLevels')->where('is_active', true)->where(fn ($q) => $q->where('name', 'like', '%'.trim($this->partSearch).'%')->orWhere('sku', 'like', '%'.trim($this->partSearch).'%'))->limit(8)->get()
                : collect(),
        ])->title($wo->wo_number);
    }
}
