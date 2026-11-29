@php
    $tone = ['draft' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300', 'ordered' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300', 'partial' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300', 'received' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300', 'cancelled' => 'bg-rose-100 text-rose-700'];
@endphp

<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🛒 {{ __('فەرمانەکانی کڕین') }}</h1>
            <p class="text-sm text-slate-500">{{ __('لە پەڕەی داواکردنی خۆکارەوە دروست دەبن. کاتێک کاڵا گەیشت، «وەرگرتن» دابگرە.') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('inventory.reorder') }}" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">📈 {{ __('داواکردنی خۆکار') }}</a>
            <a href="{{ route('inventory.suppliers') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">🚚 {{ __('دابینکەران') }}</a>
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($orders as $po)
            <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900" wire:key="po-{{ $po->id }}">
                <button type="button" wire:click="toggle({{ $po->id }})" class="flex w-full flex-wrap items-center gap-3 p-4 text-start hover:bg-slate-50 dark:hover:bg-slate-800/50">
                    <span class="font-mono font-black text-blue-600">{{ $po->po_number }}</span>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $tone[$po->status] ?? '' }}">{{ $po->statusLabel() }}</span>
                    <span class="text-sm">🚚 {{ $po->supplier?->name }}</span>
                    <span class="text-xs text-slate-500">{{ $po->lines->count() }} {{ __('پارچە') }} · {{ __('چاوەڕوانکراو') }} {{ $po->expected_at?->format('Y-m-d') }}</span>
                    <span class="ms-auto font-bold">{{ number_format((float) $po->total_amount) }} {{ __('د.ع') }}</span>
                </button>
                @if ($open === $po->id)
                    <div class="space-y-3 border-t border-slate-100 p-4 dark:border-slate-800">
                        <table class="w-full text-sm">
                            <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('پارچە') }}</th><th class="p-2 text-start">{{ __('داواکراو') }}</th><th class="p-2 text-start">{{ __('گەیشتوو') }}</th><th class="p-2 text-start">{{ __('نرخ') }}</th>@if (in_array($po->status, ['ordered', 'partial'], true))<th class="p-2 text-start">📥 {{ __('ئێستا') }}</th>@endif</tr></thead>
                            <tbody>
                                @foreach ($po->lines as $l)
                                    <tr class="border-t border-slate-100 dark:border-slate-800">
                                        <td class="p-2">{{ $l->part?->name }} <span class="font-mono text-xs text-slate-500">{{ $l->part?->sku }}</span></td>
                                        <td class="p-2">{{ (float) $l->ordered_quantity }}</td>
                                        <td class="p-2 {{ (float) $l->received_quantity >= (float) $l->ordered_quantity ? 'font-bold text-emerald-600' : '' }}">{{ (float) $l->received_quantity }}</td>
                                        <td class="p-2 text-xs">{{ number_format((float) $l->unit_cost) }}</td>
                                        @if (in_array($po->status, ['ordered', 'partial'], true))
                                            <td class="p-2"><input type="number" min="0" step="1" wire:model="receive.{{ $l->id }}" class="w-20 rounded-lg border border-slate-300 px-2 py-1 text-sm dark:border-slate-700 dark:bg-slate-800"></td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        <div class="flex gap-2">
                            @if ($po->status === 'draft')
                                @can('purchasing.manage')
                                    <button type="button" wire:click="markOrdered({{ $po->id }})" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">📤 {{ __('ناردن بۆ دابینکەر') }}</button>
                                @endcan
                                @if ($po->supplier?->phone)
                                    <a href="https://wa.me/{{ \App\Services\EstimateService::internationalPhone($po->supplier->phone) }}?text={{ rawurlencode($po->po_number."\n".$po->lines->map(fn ($l) => '• '.$l->part?->name.' ('.$l->part?->sku.') × '.(float) $l->ordered_quantity)->implode("\n")) }}" target="_blank" rel="noopener" class="rounded-xl bg-green-600 px-4 py-2 text-sm font-bold text-white">WhatsApp</a>
                                @endif
                            @elseif (in_array($po->status, ['ordered', 'partial'], true))
                                @can('inventory.manage')
                                    <button type="button" wire:click="receiveGoods" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white">📥 {{ __('وەرگرتن و خستنە کۆگا') }}</button>
                                @endcan
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 p-12 text-center text-slate-500 dark:border-slate-700">{{ __('هێشتا هیچ فەرمانێکی کڕین نییە.') }}</div>
        @endforelse
    </div>
</div>
