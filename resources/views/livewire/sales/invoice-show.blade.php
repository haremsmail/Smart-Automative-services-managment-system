@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $money = fn ($v) => number_format((float) $v);
    $tone = ['paid' => 'bg-emerald-100 text-emerald-700', 'partial' => 'bg-amber-100 text-amber-700', 'unpaid' => 'bg-rose-100 text-rose-700', 'void' => 'bg-slate-200 text-slate-500'];
    $receiptUrl = $invoice->public_token ? route('receipt.show', $invoice->public_token) : null;
    $phone = $invoice->customer ? ($invoice->customer->whatsapp ?: $invoice->customer->phone) : null;
@endphp

<div class="mx-auto max-w-5xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('sales.invoices') }}" class="text-sm text-slate-500 hover:text-blue-600">← {{ __('پسوولەکان') }}</a>
            <h1 class="mt-1 flex flex-wrap items-center gap-3 text-2xl font-black">
                <span class="font-mono">{{ $invoice->invoice_number }}</span>
                <span class="rounded-full px-3 py-1 text-sm font-bold {{ $tone[$invoice->status] ?? '' }}">{{ $invoice->statusLabel() }}</span>
                @if ($invoice->isOverdue()) <span class="rounded-full bg-rose-600 px-3 py-1 text-sm font-bold text-white">⏰ {{ __('دواکەوتوو') }}</span> @endif
            </h1>
            <div class="mt-1 text-sm text-slate-500">
                {{ $invoice->invoice_type === 'workshop' ? '🔧' : '⚡' }} {{ $invoice->typeLabel() }} · {{ $invoice->created_at->format('Y-m-d H:i') }} · {{ $invoice->creator?->name }}
                @if ($invoice->workOrder) · <a href="{{ route('work-orders.show', $invoice->workOrder) }}" class="font-mono text-blue-600">{{ $invoice->workOrder->wo_number }}</a> @endif
            </div>
        </div>
        @if ($receiptUrl)
            <div class="flex flex-wrap gap-2">
                <a href="{{ $receiptUrl }}?print=1" target="_blank" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white dark:bg-white dark:text-slate-900">🖨️ {{ __('چاپکردن') }}</a>
                <a href="https://wa.me/{{ $phone ? \App\Services\EstimateService::internationalPhone($phone) : '' }}?text={{ rawurlencode(__('پسوولەکەت').' '.$invoice->invoice_number.' · '.$money($invoice->grand_total).' '.__('د.ع')."\n".$receiptUrl) }}" target="_blank" rel="noopener" class="rounded-xl bg-green-600 px-4 py-2 text-sm font-bold text-white">💬 WhatsApp</a>
                <button type="button" x-data x-on:click="navigator.clipboard.writeText('{{ $receiptUrl }}'); $dispatch('flash', { message: '{{ __('لینک کۆپی کرا') }}', type: 'ok' })" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">🔗 {{ __('لینک') }}</button>
            </div>
        @endif
    </div>

    @if ($invoice->voided_at)
        <div class="rounded-2xl border border-rose-300 bg-rose-50 p-4 text-sm text-rose-700 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-300">↩️ {{ __('هەڵوەشێنرایەوە لە') }} {{ $invoice->voided_at->format('Y-m-d H:i') }}: {{ $invoice->void_reason }}</div>
    @endif

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="text-xs text-slate-500">{{ __('کڕیار') }}</div>
                @if ($invoice->customer)
                    <a href="{{ route('customers.show', $invoice->customer) }}" class="text-lg font-bold hover:text-blue-600">{{ $invoice->customer->isCompany() ? '🏢' : '👤' }} {{ $invoice->customer->full_name }}</a>
                    <span class="text-sm text-slate-500" dir="ltr">{{ $invoice->customer->phone }}</span>
                    @if ($invoice->due_date && $invoice->balance() > 0) <div class="mt-1 text-sm">📅 {{ __('کۆتا ڕێکەوتی پارەدان') }}: <b>{{ $invoice->due_date->format('Y-m-d') }}</b></div> @endif
                @else
                    <div class="text-lg font-bold">👤 {{ __('کڕیاری ڕێبوار') }}</div>
                @endif
            </div>

            <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="w-full text-sm">
                    <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60"><tr><th class="p-3 text-start">{{ __('بابەت') }}</th><th class="p-3 text-center">{{ __('ژمارە') }}</th><th class="p-3 text-end">{{ __('نرخ') }}</th><th class="p-3 text-end">{{ __('کۆ') }}</th></tr></thead>
                    <tbody>
                        @foreach ($invoice->lines as $l)
                            <tr class="border-t border-slate-100 dark:border-slate-800">
                                <td class="p-3">{{ $l->line_type === 'part' ? '📦' : '🔧' }} {{ $l->description }} @if ((float) $l->discount > 0) <span class="text-xs text-emerald-600">(-{{ $money($l->discount) }})</span> @endif</td>
                                <td class="p-3 text-center">{{ (float) $l->quantity }}</td>
                                <td class="p-3 text-end">{{ $money($l->unit_price) }}</td>
                                <td class="p-3 text-end font-semibold">{{ $money($l->subtotal) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="border-t-2 border-slate-200 text-sm dark:border-slate-700">
                        <tr><td colspan="3" class="px-3 pt-3 text-end text-slate-500">{{ __('کۆی سەرەتایی') }}</td><td class="px-3 pt-3 text-end">{{ $money($invoice->subtotal) }}</td></tr>
                        @if ((float) $invoice->discount_amount > 0) <tr><td colspan="3" class="px-3 text-end text-slate-500">{{ __('داشکاندن') }}</td><td class="px-3 text-end text-emerald-600">-{{ $money($invoice->discount_amount) }}</td></tr> @endif
                        @if ((float) $invoice->tax_amount > 0) <tr><td colspan="3" class="px-3 text-end text-slate-500">{{ __('باج') }}</td><td class="px-3 text-end">{{ $money($invoice->tax_amount) }}</td></tr> @endif
                        <tr><td colspan="3" class="px-3 pb-3 pt-1 text-end font-bold">{{ __('کۆی گشتی') }}</td><td class="px-3 pb-3 pt-1 text-end text-xl font-black text-blue-600">{{ $money($invoice->grand_total) }}</td></tr>
                    </tfoot>
                </table>
            </div>

            @can('sales.reports')
                <div class="rounded-2xl border border-slate-200 bg-white p-4 text-sm dark:border-slate-800 dark:bg-slate-900">
                    📈 {{ __('تێچوو') }}: {{ $money($invoice->cost_total) }} · {{ __('قازانج') }}: <b class="{{ $invoice->profit() >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $money($invoice->profit()) }}</b>
                    @if ((float) $invoice->grand_total > 0) ({{ round($invoice->profit() / (float) $invoice->grand_total * 100, 1) }}%) @endif
                </div>
            @endcan
        </div>

        <div class="space-y-5">
            <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex justify-between text-sm"><span class="text-slate-500">{{ __('دراو') }}</span><b class="text-emerald-600">{{ $money($invoice->paid_amount) }}</b></div>
                <div class="mt-1 flex justify-between"><span class="text-slate-500">{{ __('ماوە') }}</span><b class="text-2xl {{ $invoice->balance() > 0 ? 'text-rose-600' : '' }}">{{ $money($invoice->balance()) }}</b></div>

                <div class="mt-4 space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                    @forelse ($invoice->payments as $p)
                        <div class="flex items-center justify-between text-sm">
                            <div>{{ \App\Models\Payment::methodLabel($p->payment_method) }} @if ($p->reference_no) <span class="font-mono text-xs text-slate-500">#{{ $p->reference_no }}</span> @endif
                                <div class="text-[11px] text-slate-400">{{ $p->paid_at->format('Y-m-d H:i') }} · {{ $p->receiver?->name }}</div></div>
                            <b class="{{ (float) $p->amount < 0 ? 'text-rose-600' : '' }}">{{ $money($p->amount) }}</b>
                        </div>
                    @empty
                        <div class="text-sm text-slate-400">{{ __('هێشتا هیچ پارەیەک نەدراوە.') }}</div>
                    @endforelse
                </div>

                @if ($invoice->balance() > 0)
                    @can('payments.create')
                        <form wire:submit="receive" class="mt-4 space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                            <div class="text-sm font-bold">💵 {{ __('وەرگرتنی پارە') }}</div>
                            <select wire:model.live="method" class="{{ $input }}">
                                @foreach (\App\Models\Payment::METHODS as $k => $m) <option value="{{ $k }}">{{ $m['icon'] }} {{ __($m['label']) }}</option> @endforeach
                            </select>
                            <input type="number" min="1" wire:model="amount" dir="ltr" class="{{ $input }} text-lg font-bold">
                            @error('amount') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                            @if (\App\Models\Payment::METHODS[$method]['needs_ref'] ?? false)
                                <input type="text" wire:model="ref" placeholder="{{ __('ژمارەی مامەڵە') }}" dir="ltr" class="{{ $input }}">
                            @endif
                            <button type="submit" class="w-full rounded-xl bg-emerald-600 py-2.5 font-bold text-white">✅ {{ __('وەرگرتن') }}</button>
                        </form>
                    @endcan
                @endif
            </div>

            @if (! $invoice->voided_at)
                @can('sales.void')
                    <details class="rounded-2xl border border-rose-200 bg-white p-4 dark:border-rose-900 dark:bg-slate-900">
                        <summary class="cursor-pointer text-sm font-bold text-rose-600">↩️ {{ __('هەڵوەشاندنەوە / گەڕاندنەوە') }}</summary>
                        <form wire:submit="void" class="mt-3 space-y-2">
                            <p class="text-xs text-slate-500">{{ __('پارچەکان دەگەڕێنەوە کۆگا و پارەی دراو وەک گەڕاندنەوە تۆمار دەکرێت.') }}</p>
                            <input type="text" wire:model="voidReason" placeholder="{{ __('هۆکار') }}" class="{{ $input }}">
                            @error('voidReason') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                            <button type="submit" wire:confirm="{{ __('دڵنیایت؟ ئەمە ناگەڕێتەوە.') }}" class="w-full rounded-xl bg-rose-600 py-2 text-sm font-bold text-white">{{ __('هەڵوەشاندنەوە') }}</button>
                        </form>
                    </details>
                @endcan
            @endif
        </div>
    </div>
</div>
