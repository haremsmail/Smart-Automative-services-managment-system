<?php

namespace App\Livewire\Finance;

use App\Models\Branch;
use App\Models\Expense;
use App\Models\User;
use App\Services\FinanceService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** 💸 M12 خەرجییەکان: تۆمارکردن (کرێ، مووچە، کارەبا...) و لیست بە پێی مانگ و جۆر */
#[Layout('components.layouts.app')]
#[Title('خەرجییەکان')]
class Expenses extends Component
{
    use WithPagination;

    #[Url]
    public string $month = '';

    #[Url]
    public string $category = '';

    public array $form = ['category' => 'rent', 'amount' => '', 'payment_method' => 'cash', 'vendor' => '', 'notes' => '', 'expense_date' => '', 'branch_id' => ''];

    public function mount(): void
    {
        $this->authorize('expenses.manage');
        $this->month = $this->month ?: now()->format('Y-m');
        $this->form['expense_date'] = today()->toDateString();
        $this->form['branch_id'] = (string) (Auth::user()->branch_id ?? '');
    }

    public function updatedMonth(): void
    {
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function save(FinanceService $fin): void
    {
        $this->validate([
            'form.category' => ['required', Rule::in(array_diff(array_keys(Expense::CATEGORIES), ['commissions']))],
            'form.amount' => 'required|numeric|min:1',
            'form.payment_method' => 'required|in:cash,transfer,card',
            'form.vendor' => 'nullable|string|max:120',
            'form.notes' => 'nullable|string|max:1000',
            'form.expense_date' => 'required|date|before_or_equal:today',
            'form.branch_id' => 'nullable|exists:branches,id',
        ]);
        try {
            /** @var User $me */
            $me = Auth::user();
            $fin->recordExpense($me, array_map(fn ($v) => $v === '' ? null : $v, $this->form));
            $this->form = ['category' => $this->form['category'], 'amount' => '', 'payment_method' => 'cash', 'vendor' => '', 'notes' => '', 'expense_date' => today()->toDateString(), 'branch_id' => $this->form['branch_id']];
            $this->dispatch('flash', message: __('💸 خەرجی تۆمارکرا'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function delete(int $id, FinanceService $fin): void
    {
        try {
            /** @var User $me */
            $me = Auth::user();
            $fin->deleteExpense($me, Expense::findOrFail($id));
            $this->dispatch('flash', message: __('سڕایەوە'), type: 'ok');
        } catch (DomainException|AuthorizationException $e) {
            $this->dispatch('flash', message: __($e->getMessage()), type: 'error');
        }
    }

    public function render()
    {
        $q = Expense::with(['recorder', 'branch'])
            ->when(preg_match('/^\d{4}-\d{2}$/', $this->month), fn ($w) => $w->whereYear('expense_date', (int) substr($this->month, 0, 4))->whereMonth('expense_date', (int) substr($this->month, 5, 2)))
            ->when($this->category !== '', fn ($w) => $w->where('category', $this->category));

        return view('livewire.finance.expenses', [
            'expenses' => (clone $q)->latest('expense_date')->latest('id')->paginate(20),
            'total' => (float) (clone $q)->sum('amount'),
            'byCategory' => (clone $q)->selectRaw('category, SUM(amount) as t')->groupBy('category')->orderByDesc('t')->pluck('t', 'category'),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
