<?php

namespace App\Livewire\Sales;

use App\Models\Invoice;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** 🧾 لیستی پسوولەکان: گەڕان، فلتەر بە دۆخ/جۆر/ڕێکەوت */
#[Layout('components.layouts.app')]
#[Title('پسوولەکان')]
class Invoices extends Component
{
    use WithPagination;

    #[Url]
    public string $q = '';

    #[Url]
    public string $status = '';

    #[Url]
    public string $type = '';

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('sales.view');
    }

    public function updating($name): void
    {
        if (in_array($name, ['q', 'status', 'type', 'from', 'to'], true)) {
            $this->resetPage();
        }
    }

    public function render()
    {
        $base = Invoice::query()
            ->when(trim($this->q) !== '', function ($b) {
                $q = trim($this->q);
                $b->where(fn ($w) => $w->where('invoice_number', 'like', "%{$q}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('full_name', 'like', "%{$q}%")->orWhere('phone', 'like', "%{$q}%")));
            })
            ->when($this->status === 'overdue', fn ($b) => $b->outstanding()->whereDate('due_date', '<', today()))
            ->when(in_array($this->status, array_keys(Invoice::STATUSES), true), fn ($b) => $b->where('status', $this->status))
            ->when(isset(Invoice::TYPES[$this->type]), fn ($b) => $b->where('invoice_type', $this->type))
            ->when($this->from, fn ($b) => $b->whereDate('created_at', '>=', $this->from))
            ->when($this->to, fn ($b) => $b->whereDate('created_at', '<=', $this->to));

        return view('livewire.sales.invoices', [
            'invoices' => (clone $base)->with(['customer', 'workOrder'])->latest('id')->paginate(25),
            'sum' => [
                'total' => (float) (clone $base)->whereNull('voided_at')->sum('grand_total'),
                'due' => (float) (clone $base)->whereNull('voided_at')->selectRaw('COALESCE(SUM(grand_total - paid_amount),0) as d')->value('d'),
            ],
        ]);
    }
}
