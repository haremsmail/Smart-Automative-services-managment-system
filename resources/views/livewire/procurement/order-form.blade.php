@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $money = fn ($v) => number_format((float) $v);
@endphp

<div class="mx-auto max-w-4xl space-y-5">
    <div>
        <a href="{{ route('inventory.purchase-orders') }}" class="text-sm text-slate-500 hover:text-blue-600">← {{ __('فەرمانەکانی کڕین') }}</a>
        <h1 class="mt-1 text-2xl font-bold">{{ $orderId ? '✏️ '.__('دەستکاریکردنی ڕەشنووس') : '➕ '.__('فەرمانی کڕینی نوێ') }}</h1>
    </div>

    <div class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900">
        <div>
            <label class="text-xs text-slate-500">🚚 {{ __('دابینکەر') }}</label>
            <select wire:model.live="supplierId" class="{{ $input }}">
                <option value="">— {{ __('هەڵبژێرە') }} —</option>
                @foreach ($suppliers as $s) <option value="{{ $s->id }}">{{ $s->name }} ({{ $s->lead_time_days }} {{ __('ڕۆژ') }})</option> @endforeach
            </select>
            @error('supplierId') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
        </div>
        <div class="flex items-end">
            @if ($supplier)
                <button type="button" wire:click="addLowStock" class="w-full rounded-xl border border-amber-300 bg-amber-50 py-2 text-sm font-bold text-amber-800 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-300">⚠️ {{ __('زیادکردنی پارچە کەمەکانی ئەم دابینکەرە') }}</button>
            @endif
        </div>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
        <div class="relative">
            <input type="text" wire:model.live.debounce.300ms="search" placeholder="🔎 {{ __('زیادکردنی پارچە: ناو، SKU یان OEM') }}" class="{{ $input }}">
            @if ($results->isNotEmpty())
                <div class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-800">
                    @foreach ($results as $r)
                        <button type="button" wire:click="addPart({{ $r->id }})" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-blue-50 dark:hover:bg-slate-700">
                            <span class="font-semibold">{{ $r->name }}</span><span class="font-mono text-xs text-slate-500">{{ $r->sku }}</span>
                            <span class="ms-auto text-xs">📦 {{ (float) $r->stock }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="mt-4 space-y-2">
            @forelse ($lines as $partId => $l)
                @php $p = $parts[$partId] ?? null; $best = $compare[$partId] ?? null; @endphp
                @if ($p)
                    <div class="flex flex-wrap items-center gap-3 rounded-xl border border-slate-100 p-3 dark:border-slate-800" wire:key="line-{{ $partId }}">
                        <div class="min-w-[180px] flex-1">
                            <div class="font-semibold">{{ $p->name }}</div>
                            <div class="font-mono text-xs text-slate-500">{{ $p->sku }} @if ($p->oem_number) · OEM {{ $p->oem_number }} @endif</div>
                            @if ($best && (int) $best['supplier']->id !== (int) $supplierId)
                                <div class="mt-0.5 text-xs text-emerald-600">💡 {{ __('هەرزانترین') }}: {{ $best['supplier']->name }} · {{ $money($best['last_cost']) }}</div>
                            @endif
                        </div>
                        <div class="w-24"><label class="text-[11px] text-slate-500">{{ __('ژمارە') }}</label><input type="number" min="1" wire:model.live.debounce.400ms="lines.{{ $partId }}.qty" class="{{ $input }}"></div>
                        <div class="w-32"><label class="text-[11px] text-slate-500">{{ __('نرخی یەکە') }}</label><input type="number" min="0" wire:model.live.debounce.400ms="lines.{{ $partId }}.cost" class="{{ $input }}"></div>
                        <div class="w-28 text-end font-bold">{{ $money((float) ($l['qty'] ?: 0) * (float) ($l['cost'] ?: 0)) }}</div>
                        <button type="button" wire:click="removePart({{ $partId }})" class="text-slate-300 hover:text-rose-600">🗑</button>
                    </div>
                @endif
            @empty
                <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-sm text-slate-500 dark:border-slate-700">{{ __('هێشتا هیچ پارچەیەک زیاد نەکراوە.') }}</div>
            @endforelse
            @error('lines') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
        </div>

        <textarea wire:model="notes" rows="2" placeholder="📝 {{ __('تێبینی بۆ دابینکەر') }}" class="{{ $input }} mt-4"></textarea>

        <div class="mt-4 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
            <div class="text-lg">{{ __('کۆی گشتی') }}: <b class="text-2xl">{{ $money($total) }}</b> {{ __('د.ع') }}</div>
            <div class="ms-auto flex gap-2">
                <button type="button" wire:click="save(false)" class="rounded-xl border border-slate-300 px-5 py-2.5 font-bold dark:border-slate-700">💾 {{ __('ڕەشنووس') }}</button>
                <button type="button" wire:click="save(true)" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white">📤 {{ __('پاشەکەوت و ناردن') }}</button>
            </div>
        </div>
    </div>
</div>
