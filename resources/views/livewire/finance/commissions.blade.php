@php
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold">💵 {{ __('کۆمسیۆنی وەستاکان') }}</h1>
        <p class="text-sm text-slate-500">{{ __('کۆمسیۆن = ڕێژە × کرێی دەستی ئەو کارانەی تەواو بوون و پسوولەیان بۆ دەرچووە') }}</p>
    </div>

    <form wire:submit="saveRates" class="{{ $card }} flex flex-wrap items-end gap-3">
        <label class="text-sm">{{ __('ڕێژەی گشتی (%)') }}<input type="number" step="0.5" min="0" max="100" wire:model="defaultRate" class="{{ $input }} block w-32"></label>
        <label class="text-sm">{{ __('نرخی کاتژمێری کار (د.ع)') }} <span class="text-xs text-slate-400">({{ __('بۆ کارێک کە نرخی نییە') }})</span><input type="number" min="0" wire:model="hourRate" class="{{ $input }} block w-44"></label>
        <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 font-bold text-white">💾 {{ __('پاشەکەوت') }}</button>
        @error('defaultRate') <div class="w-full text-xs text-rose-600">{{ $message }}</div> @enderror
        <div class="ms-auto text-end"><div class="text-xs text-slate-500">{{ __('کۆی نەدراو') }}</div><div class="text-2xl font-black text-amber-600">{{ $money($total) }}</div></div>
    </form>

    <div class="space-y-3">
        @forelse ($pending as $row)
            @php $t = $row['technician']; @endphp
            <div class="{{ $card }}" wire:key="t-{{ $t->id }}">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="text-lg font-bold">🧑‍🔧 {{ $t->name }}</div>
                        <div class="text-sm text-slate-500">{{ $row['count'] }} {{ __('کار') }} · {{ __('کرێی دەست') }} {{ $money($row['labor']) }} × {{ $row['rate'] }}%</div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input type="number" step="0.5" min="0" max="100" wire:model="rates.{{ $t->id }}" placeholder="{{ __('گشتی') }}" title="{{ __('ڕێژەی تایبەت بەم وەستایە (بەتاڵ = گشتی)') }}" class="{{ $input }} w-24">
                        <button type="button" wire:click="saveTechRate({{ $t->id }})" class="rounded-lg px-2 py-2 text-xs text-blue-600">💾 %</button>
                        <button type="button" wire:click="$set('detailsFor', {{ $detailsFor === $t->id ? 'null' : $t->id }})" class="rounded-lg border border-slate-300 px-3 py-2 text-xs dark:border-slate-700">📋 {{ __('کارەکان') }}</button>
                        <button type="button" wire:click="pay({{ $t->id }})" wire:confirm="{{ __('دانی :amount د.ع بە :name؟', ['amount' => number_format($row['amount']), 'name' => $t->name]) }}" class="rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white">💵 {{ __('دان') }} {{ $money($row['amount']) }}</button>
                    </div>
                </div>
                @if ($detailsFor === $t->id)
                    <table class="mt-3 w-full text-sm">
                        @foreach ($row['jobs'] as $j)
                            <tr class="border-t border-slate-100 dark:border-slate-800">
                                <td class="p-2 text-xs text-slate-500">{{ $j->completed_at?->format('Y-m-d') }}</td>
                                <td class="p-2"><a href="{{ route('work-orders.show', $j->work_order_id) }}" class="text-blue-600">{{ $j->workOrder?->wo_number }}</a> · {{ $j->title }}</td>
                                <td class="p-2 text-end">{{ $money($fin->laborValue($j)) }}</td>
                            </tr>
                        @endforeach
                    </table>
                @endif
            </div>
        @empty
            <div class="{{ $card }} text-center text-slate-400">{{ __('هیچ کۆمسیۆنێکی نەدراو نییە.') }} 👍</div>
        @endforelse
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <div class="mb-3 font-bold">🧾 {{ __('دوایین پارەدانەکان') }}</div>
        <table class="w-full min-w-[560px] text-sm">
            <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('ڕێکەوت') }}</th><th class="p-2 text-start">{{ __('وەستا') }}</th><th class="p-2 text-start">{{ __('کار') }}</th><th class="p-2 text-end">{{ __('کرێی دەست') }}</th><th class="p-2 text-end">{{ __('کۆمسیۆن') }}</th></tr></thead>
            <tbody>
                @forelse ($payouts as $p)
                    <tr class="border-t border-slate-100 dark:border-slate-800">
                        <td class="p-2 text-xs">{{ $p->paid_at->format('Y-m-d H:i') }} <span class="text-slate-400">· {{ $p->payer?->name }}</span></td>
                        <td class="p-2 font-semibold">{{ $p->technician?->name }}</td>
                        <td class="p-2">{{ $p->jobs_count }}</td>
                        <td class="p-2 text-end">{{ $money($p->labor_total) }}</td>
                        <td class="p-2 text-end font-bold text-emerald-600">{{ $money($p->amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-4 text-center text-slate-400">—</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
