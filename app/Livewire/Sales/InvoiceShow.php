<?php

namespace App\Livewire\Sales;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\SalesService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/** 🧾 وردەکاری پسوولە: وەرگرتنی پارە، هەڵوەشاندنەوە، چاپ، ناردن بە WhatsApp */
#[Layout('components.layouts.app')]
#[Title('پسوولە')]
class InvoiceShow extends Component
{
    #[Locked]
    public int $invoiceId;

    public string $method = 'cash';

    public string $amount = '';

    public string $ref = '';

    public string $voidReason = '';

    public function mount(Invoice $invoice): void
    {
        $this->authorize('sales.view');
        $this->invoiceId = $invoice->id;
        $this->amount = (string) $invoice->balance();
    }

    private function me(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function invoice(): Invoice
    {
        return Invoice::with(['lines', 'payments.receiver', 'customer', 'workOrder.vehicle', 'creator', 'branch'])->findOrFail($this->invoiceId);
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

    public function receive(SalesService $sales): void
    {
        $this->validate([
            'method' => 'required|in:'.implode(',', array_keys(Payment::METHODS)),
            'amount' => 'required|numeric|min:1',
            'ref' => 'nullable|string|max:80',
        ]);
        $this->run(function () use ($sales) {
            $sales->receivePayment($this->me(), $this->invoice(), $this->method, (float) $this->amount, trim($this->ref) ?: null);
            $this->amount = (string) $this->invoice()->balance();
            $this->ref = '';
        }, '💵 پارە وەرگیرا');
    }

    public function void(SalesService $sales): void
    {
        $this->validate(['voidReason' => 'required|string|min:3|max:255']);
        $this->run(fn () => $sales->void($this->me(), $this->invoice(), $this->voidReason), '↩️ پسوولە هەڵوەشێنرایەوە');
    }

    public function render()
    {
        return view('livewire.sales.invoice-show', ['invoice' => $this->invoice()]);
    }
}
