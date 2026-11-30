@php
    $input = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $tone = ['paid' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300', 'partial' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300', 'unpaid' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300', 'void' => 'bg-slate-200 text-slate-500 line-through dark:bg-slate-800'];
@endphp

<div class="mx-auto max-w-6xl space-y-5" wire:poll.30s>
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🧾 {{ __('پسوولەکان') }}</h1>
            <p class="text-sm text-slate-500">{{ __('هەموو فرۆشتنەکانی سندوق و کارگە') }}</p>
        </div>
        @can('sales.create')
            <a href="{{ route('pos') }}" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">⚡ {{ __('فرۆشتنی نوێ') }}</a>
        @endcan
    </div>

    <div class="flex flex-wrap gap-2">
        <input type="search" wire:model.live.debounce.300ms="q" placeholder="🔎 {{ __('ژمارەی پسوولە، کڕیار یان مۆبایل') }}" class="{{ $input }} min-w-[220px] flex-1">
        <select wire:model.live="status" class="{{ $input }}">
            <option value="">{{ __('هەموو دۆخەکان') }}</option>
            @foreach (\App\Models\Invoice::STATUSES as $k => $v) <option value="{{ $k }}">{{ __($v) }}</option> @endforeach
            <option value="overdue">⏰ {{ __('دواکەوتوو') }}</option>
        </select>
        <select wire:model.live="type" class="{{ $input }}">
            <option value="">{{ __('هەموو جۆرەکان') }}</option>
            @foreach (\App\Models\Invoice::TYPES as $k => $v) <option value="{{ $k }}">{{ __($v) }}</option> @endforeach
        </select>
        <input type="date" wire:model.live="from" class="{{ $input }}">
        <input type="date" wire:model.live="to" class="{{ $input }}">
    </div>

    <div class="grid grid-cols-2 gap-3">
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><div class="text-xs text-slate-500">{{ __('کۆی فرۆشتن') }}</div><div class="text-2xl font-black">{{ number_format($sum['total']) }} <span class="text-sm">{{ __('د.ع') }}</span></div></div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900"><div class="text-xs text-slate-500">{{ __('قەرزی ماوە') }}</div><div class="text-2xl font-black text-rose-600">{{ number_format($sum['due']) }} <span class="text-sm">{{ __('د.ع') }}</span></div></div>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full min-w-[720px] text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                <tr><th class="p-3 text-start">{{ __('ژمارە') }}</th><th class="p-3 text-start">{{ __('کڕیار') }}</th><th class="p-3 text-start">{{ __('جۆر') }}</th><th class="p-3 text-start">{{ __('ڕێکەوت') }}</th><th class="p-3 text-end">{{ __('کۆی گشتی') }}</th><th class="p-3 text-end">{{ __('ماوە') }}</th><th class="p-3 text-start">{{ __('دۆخ') }}</th></tr>
            </thead>
            <tbody>
                @forelse ($invoices as $inv)
                    <tr class="cursor-pointer border-t border-slate-100 hover:bg-blue-50/50 dark:border-slate-800 dark:hover:bg-slate-800/50" onclick="window.location='{{ route('sales.invoices.show', $inv) }}'" wire:key="inv-{{ $inv->id }}">
                        <td class="p-3 font-mono font-bold text-blue-600">{{ $inv->invoice_number }}</td>
                        <td class="p-3">{{ $inv->customer?->full_name ?? __('کڕیاری ڕێبوار') }} @if ($inv->price_tier === 'wholesale') <span class="rounded bg-indigo-100 px-1.5 text-[10px] font-bold text-indigo-700">{{ __('کۆمەڵ') }}</span> @endif</td>
                        <td class="p-3 text-xs">{{ $inv->invoice_type === 'workshop' ? '🔧' : '⚡' }} {{ $inv->typeLabel() }} @if ($inv->workOrder) <span class="font-mono text-slate-500">{{ $inv->workOrder->wo_number }}</span> @endif</td>
                        <td class="p-3 text-xs text-slate-500">{{ $inv->created_at->format('Y-m-d H:i') }}</td>
                        <td class="p-3 text-end font-bold">{{ number_format((float) $inv->grand_total) }}</td>
                        <td class="p-3 text-end {{ $inv->balance() > 0 ? 'font-bold text-rose-600' : 'text-slate-400' }}">{{ number_format($inv->balance()) }} @if ($inv->isOverdue()) ⏰ @endif</td>
                        <td class="p-3"><span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $tone[$inv->status] ?? '' }}">{{ $inv->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-12 text-center text-slate-500">{{ __('هیچ پسوولەیەک نییە.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $invoices->links() }}
</div>
