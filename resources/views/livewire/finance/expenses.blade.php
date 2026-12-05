@php
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">💸 {{ __('خەرجییەکان') }}</h1>
            <p class="text-sm text-slate-500">{{ __('هەموو خەرجییەک لێرە تۆمار بکە بۆ ئەوەی ڕاپۆرتی قازانج و زەرەر ڕاست بێت') }}</p>
        </div>
        <div class="flex gap-2">
            <input type="month" wire:model.live="month" class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800">
            <select wire:model.live="category" class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                <option value="">{{ __('هەموو جۆرەکان') }}</option>
                @foreach (\App\Models\Expense::CATEGORIES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach
            </select>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-4 lg:col-span-2">
            <div class="{{ $card }}">
                <div class="flex items-center justify-between"><span class="font-bold">{{ __('کۆی گشتی') }}</span><span class="text-2xl font-black text-rose-600">{{ $money($total) }}</span></div>
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($byCategory as $cat => $t)
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs dark:bg-slate-800">{{ \App\Models\Expense::categoryLabel($cat) }}: <b>{{ $money($t) }}</b></span>
                    @endforeach
                </div>
            </div>

            <div class="{{ $card }} overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('ڕێکەوت') }}</th><th class="p-2 text-start">{{ __('جۆر') }}</th><th class="p-2 text-start">{{ __('وەرگر / تێبینی') }}</th><th class="p-2 text-end">{{ __('بڕ') }}</th><th class="p-2"></th></tr></thead>
                    <tbody>
                        @forelse ($expenses as $e)
                            <tr class="border-t border-slate-100 dark:border-slate-800" wire:key="e-{{ $e->id }}">
                                <td class="p-2 text-xs">{{ $e->expense_date->format('Y-m-d') }}</td>
                                <td class="p-2 font-semibold">{{ \App\Models\Expense::categoryLabel($e->category) }}</td>
                                <td class="p-2">{{ $e->vendor }} <span class="text-xs text-slate-500">{{ $e->notes }}</span> <span class="text-xs text-slate-400">· {{ $e->recorder?->name }}</span></td>
                                <td class="p-2 text-end font-bold">{{ $money($e->amount) }}</td>
                                <td class="p-2 text-end">@if ($e->category !== 'commissions')<button type="button" wire:click="delete({{ $e->id }})" wire:confirm="{{ __('دڵنیای لە سڕینەوە؟') }}" class="text-xs text-rose-600">✕</button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="p-6 text-center text-slate-400">{{ __('هیچ خەرجییەک لەم مانگەدا نییە.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
                {{ $expenses->links() }}
            </div>
        </div>

        <form wire:submit="save" class="{{ $card }} h-fit space-y-2">
            <div class="font-bold">➕ {{ __('خەرجی نوێ') }}</div>
            <select wire:model="form.category" class="{{ $input }}">
                @foreach (\App\Models\Expense::CATEGORIES as $k => $v) @if ($k !== 'commissions')<option value="{{ $k }}">{{ __($v) }}</option>@endif @endforeach
            </select>
            <input type="number" min="1" wire:model="form.amount" placeholder="{{ __('بڕ (د.ع)') }}" class="{{ $input }}">
            @error('form.amount') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
            <div class="grid grid-cols-2 gap-2">
                <input type="date" wire:model="form.expense_date" class="{{ $input }}">
                <select wire:model="form.payment_method" class="{{ $input }}"><option value="cash">💵 {{ __('کاش') }}</option><option value="transfer">🏦 {{ __('حەواڵە') }}</option><option value="card">💳 {{ __('کارت') }}</option></select>
            </div>
            @error('form.expense_date') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
            <input type="text" wire:model="form.vendor" placeholder="{{ __('دراوە بە کێ؟') }}" class="{{ $input }}">
            <select wire:model="form.branch_id" class="{{ $input }}"><option value="">— {{ __('لق') }} —</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select>
            <textarea wire:model="form.notes" rows="2" placeholder="{{ __('تێبینی') }}" class="{{ $input }}"></textarea>
            <button type="submit" class="w-full rounded-xl bg-rose-600 py-2 font-bold text-white">💾 {{ __('تۆمارکردن') }}</button>
            <p class="text-xs text-slate-500">💡 {{ __('کۆمسیۆن و چاککردنەوەی ئامێر خۆکار تۆمار دەکرێن.') }}</p>
        </form>
    </div>
</div>
