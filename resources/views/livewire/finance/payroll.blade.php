@php
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $methods = ['cash' => '💵 '.__('کاش'), 'transfer' => '🏦 '.__('حەواڵە'), 'card' => '💳 '.__('کارت')];
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">💵 {{ __('مووچەی مانگانە') }}</h1>
            <p class="text-sm text-slate-500">{{ __('سافی = مووچە + پاداشت − بڕین · هەر کارمەندێک مانگی یەک جار') }}</p>
        </div>
        <label class="text-sm">{{ __('مانگ') }}
            <input type="month" wire:model.live="period" max="{{ now()->format('Y-m') }}" class="{{ $input }} block">
        </label>
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">{{ __('کۆی مووچەکان') }}</div><div class="text-2xl font-black">{{ $money($totalSalaries) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">{{ __('دراوە لەم مانگەدا') }}</div><div class="text-2xl font-black text-emerald-600">{{ $money($paidTotal) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">{{ __('ماوە (کارمەند)') }}</div><div class="text-2xl font-black {{ $unpaidCount ? 'text-amber-600' : 'text-emerald-600' }}">{{ $unpaidCount }}</div></div>
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <table class="w-full min-w-[760px] text-sm">
            <thead class="text-xs text-slate-500">
                <tr>
                    <th class="p-2 text-start">{{ __('کارمەند') }}</th>
                    <th class="p-2 text-start">{{ __('مووچەی مانگانە') }}</th>
                    <th class="p-2 text-start">{{ __('کۆمسیۆنی نەدراو') }}</th>
                    <th class="p-2 text-end">{{ __('دۆخ') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $r)
                    @php $u = $r['user']; @endphp
                    <tr class="border-t border-slate-100 align-top dark:border-slate-800" wire:key="u-{{ $u->id }}">
                        <td class="p-2">
                            <div class="font-semibold">{{ $u->name }}</div>
                            <div class="text-xs text-slate-500">{{ __($u->role?->display_name ?? '') }} · {{ $u->branch?->name ?? '—' }}</div>
                        </td>
                        <td class="p-2">
                            <div class="flex items-center gap-1">
                                <input type="number" min="0" step="1000" wire:model="salaries.{{ $u->id }}" placeholder="0" class="{{ $input }} w-36" @disabled($r['payment'])>
                                @unless ($r['payment'])
                                    <button type="button" wire:click="saveSalary({{ $u->id }})" class="rounded-lg px-2 py-2 text-xs text-blue-600" title="{{ __('پاشەکەوت') }}">💾</button>
                                @endunless
                            </div>
                        </td>
                        <td class="p-2">
                            @if ($r['commission'] > 0)
                                <a href="{{ route('finance.commissions') }}" class="font-semibold text-amber-600 hover:underline">{{ $money($r['commission']) }}</a>
                            @else
                                <span class="text-slate-400">—</span>
                            @endif
                        </td>
                        <td class="p-2 text-end">
                            @if ($r['payment'])
                                <div class="font-bold text-emerald-600">✅ {{ __('دراوە') }} {{ $money($r['payment']->net_amount) }}</div>
                                <div class="text-xs text-slate-500">{{ $r['payment']->paid_at->format('Y-m-d') }} · {{ $r['payment']->payer?->name }}</div>
                            @elseif ($r['salary'] > 0)
                                <button type="button" wire:click="openPay({{ $u->id }})" class="rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white">💵 {{ __('دان') }} {{ $money($r['salary']) }}</button>
                            @else
                                <span class="text-xs text-slate-400">{{ __('مووچە دانەنراوە') }}</span>
                            @endif
                        </td>
                    </tr>
                    @if ($payFor === $u->id)
                        <tr class="bg-emerald-50/50 dark:bg-emerald-950/20" wire:key="p-{{ $u->id }}">
                            <td colspan="4" class="p-3">
                                <form wire:submit="confirmPay" class="flex flex-wrap items-end gap-3">
                                    <label class="text-sm">➕ {{ __('پاداشت') }}<input type="number" min="0" step="1000" wire:model.live.debounce.300ms="pay.bonus" placeholder="0" class="{{ $input }} block w-32"></label>
                                    <label class="text-sm">➖ {{ __('بڕین') }}<input type="number" min="0" step="1000" wire:model.live.debounce.300ms="pay.deduction" placeholder="0" class="{{ $input }} block w-32"></label>
                                    <label class="text-sm">{{ __('شێواز') }}
                                        <select wire:model="pay.method" class="{{ $input }} block">@foreach ($methods as $k => $m)<option value="{{ $k }}">{{ $m }}</option>@endforeach</select>
                                    </label>
                                    <label class="min-w-48 flex-1 text-sm">{{ __('تێبینی') }}<input type="text" wire:model="pay.notes" maxlength="300" placeholder="{{ __('بۆ نموونە: ٢ ڕۆژ غیاب') }}" class="{{ $input }} block w-full"></label>
                                    @php $net = $r['salary'] + (float) ($pay['bonus'] ?: 0) - (float) ($pay['deduction'] ?: 0); @endphp
                                    <div class="text-end"><div class="text-xs text-slate-500">{{ __('سافی') }}</div><div class="text-xl font-black {{ $net > 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $money($net) }}</div></div>
                                    <button type="submit" wire:confirm="{{ __('دانی مووچەی :period بە :name؟', ['period' => $period, 'name' => $u->name]) }}" class="rounded-xl bg-emerald-600 px-4 py-2 font-bold text-white">✅ {{ __('دان') }}</button>
                                    @error('pay.*') <div class="w-full text-xs text-rose-600">{{ $message }}</div> @enderror
                                </form>
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr><td colspan="4" class="p-4 text-center text-slate-400">—</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <div class="mb-3 font-bold">🧾 {{ __('دوایین پارەدانەکان') }}</div>
        <table class="w-full min-w-[640px] text-sm">
            <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('ڕێکەوت') }}</th><th class="p-2 text-start">{{ __('کارمەند') }}</th><th class="p-2 text-start">{{ __('مانگ') }}</th><th class="p-2 text-end">{{ __('مووچە') }}</th><th class="p-2 text-end">+/−</th><th class="p-2 text-end">{{ __('سافی') }}</th></tr></thead>
            <tbody>
                @forelse ($history as $h)
                    <tr class="border-t border-slate-100 dark:border-slate-800">
                        <td class="p-2 text-xs">{{ $h->paid_at->format('Y-m-d H:i') }} <span class="text-slate-400">· {{ $h->payer?->name }}</span></td>
                        <td class="p-2 font-semibold">{{ $h->user?->name }}</td>
                        <td class="p-2" dir="ltr">{{ $h->period }}</td>
                        <td class="p-2 text-end">{{ $money($h->base_salary) }}</td>
                        <td class="p-2 text-end text-xs"><span class="text-emerald-600">+{{ $money($h->bonus) }}</span> <span class="text-rose-600">−{{ $money($h->deduction) }}</span></td>
                        <td class="p-2 text-end font-bold text-emerald-600">{{ $money($h->net_amount) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-4 text-center text-slate-400">—</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
