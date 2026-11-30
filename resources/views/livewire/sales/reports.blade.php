@php
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $maxTop = max(1, (float) ($r['top']->max('total') ?? 1));
    $collected = max(1, $r['collected']);
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">📊 {{ __('ڕاپۆرتی فرۆشتن') }}</h1>
            <p class="text-sm text-slate-500">{{ $from->format('Y-m-d') }} → {{ $to->format('Y-m-d') }}</p>
        </div>
        <div class="flex rounded-xl border border-slate-300 p-1 dark:border-slate-700">
            @foreach (['today' => 'ئەمڕۆ', 'yesterday' => 'دوێنێ', 'week' => 'ئەم هەفتەیە', 'month' => 'ئەم مانگە'] as $k => $v)
                <button type="button" wire:click="$set('period', '{{ $k }}')" @class(['rounded-lg px-3 py-1.5 text-sm font-bold', 'bg-blue-600 text-white' => $period === $k])>{{ __($v) }}</button>
            @endforeach
        </div>
    </div>

    @if ($focus)
        {{-- 🔒 Z-Report ی سندوقێک --}}
        <div class="rounded-2xl border-2 border-slate-900 bg-white p-5 dark:border-slate-200 dark:bg-slate-900">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-lg font-black">🔒 Z-Report · {{ $focus->cashier?->name }}</div>
                <div class="text-sm text-slate-500">{{ $focus->opened_at->format('Y-m-d H:i') }} → {{ $focus->closed_at?->format('H:i') ?? __('کراوەیە') }}</div>
            </div>
            <div class="mt-3 grid grid-cols-2 gap-3 text-center md:grid-cols-4">
                <div><div class="text-xs text-slate-500">{{ __('پارەی سەرەتا') }}</div><div class="font-bold">{{ $money($focus->opening_cash) }}</div></div>
                <div><div class="text-xs text-slate-500">{{ __('چاوەڕوانکراو') }}</div><div class="font-bold">{{ $money($focus->expected_cash ?? 0) }}</div></div>
                <div><div class="text-xs text-slate-500">{{ __('ژمێردراو') }}</div><div class="font-bold">{{ $money($focus->closing_cash ?? 0) }}</div></div>
                <div><div class="text-xs text-slate-500">{{ __('جیاوازی') }}</div><div class="text-xl font-black {{ (float) $focus->cash_difference < 0 ? 'text-rose-600' : ((float) $focus->cash_difference > 0 ? 'text-amber-600' : 'text-emerald-600') }}">{{ (float) $focus->cash_difference == 0 ? '✅ 0' : $money($focus->cash_difference) }}</div></div>
            </div>
            @if ($focus->notes) <div class="mt-3 text-sm text-slate-500">📝 {{ $focus->notes }}</div> @endif
        </div>
    @endif

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💰 {{ __('فرۆشتن') }}</div><div class="text-2xl font-black">{{ $money($r['sales']) }}</div><div class="text-xs text-slate-500">{{ $r['count'] }} {{ __('پسوولە') }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">📈 {{ __('قازانج') }}</div><div class="text-2xl font-black text-emerald-600">{{ $money($r['profit']) }}</div><div class="text-xs text-slate-500">{{ $r['margin'] }}% {{ __('ڕێژەی قازانج') }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💵 {{ __('پارەی وەرگیراو') }}</div><div class="text-2xl font-black text-blue-600">{{ $money($r['collected']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💳 {{ __('قەرزی نوێ') }}</div><div class="text-2xl font-black text-rose-600">{{ $money($r['credit']) }}</div><div class="text-xs text-slate-500">🎁 {{ $money($r['discounts']) }} · ↩️ {{ $r['voids'] }}</div></div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="{{ $card }}">
            <div class="mb-3 font-bold">💳 {{ __('شێوازی پارەدان') }}</div>
            @forelse ($r['payments'] as $method => $p)
                <div class="mb-2">
                    <div class="flex justify-between text-sm"><span>{{ \App\Models\Payment::methodLabel($method) }} <span class="text-xs text-slate-400">({{ $p['count'] }})</span></span><b>{{ $money($p['total']) }}</b></div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-blue-500" style="width: {{ max(0, $p['total']) / $collected * 100 }}%"></div></div>
                </div>
            @empty
                <div class="text-sm text-slate-400">{{ __('هیچ پارەیەک نییە.') }}</div>
            @endforelse
            <div class="mt-4 flex gap-4 border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
                <span>⚡ {{ __('فرۆشتنی ڕاستەوخۆ') }}: <b>{{ $money($r['by_type']['pos'] ?? 0) }}</b></span>
                <span>🔧 {{ __('کارگە') }}: <b>{{ $money($r['by_type']['workshop'] ?? 0) }}</b></span>
            </div>
        </div>

        <div class="{{ $card }}">
            <div class="mb-3 font-bold">🏆 {{ __('باشترین فرۆشراوەکان') }}</div>
            @forelse ($r['top'] as $t)
                <div class="mb-2">
                    <div class="flex justify-between gap-2 text-sm"><span class="truncate">{{ $t->description }}</span><b>{{ $money($t->total) }}</b></div>
                    <div class="mt-1 flex items-center gap-2"><div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-emerald-500" style="width: {{ (float) $t->total / $maxTop * 100 }}%"></div></div><span class="text-xs text-slate-500">× {{ (float) $t->qty }}</span></div>
                </div>
            @empty
                <div class="text-sm text-slate-400">{{ __('هیچ فرۆشتنێک نییە.') }}</div>
            @endforelse
        </div>
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <div class="mb-3 font-bold">🗄️ {{ __('سندوقەکان (شەفتەکانی کاشێر)') }}</div>
        <table class="w-full min-w-[640px] text-sm">
            <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('کاشێر') }}</th><th class="p-2 text-start">{{ __('کات') }}</th><th class="p-2 text-end">{{ __('فرۆشتن') }}</th><th class="p-2 text-end">{{ __('جیاوازی') }}</th><th class="p-2"></th></tr></thead>
            <tbody>
                @foreach ($sessions as $s)
                    <tr class="border-t border-slate-100 dark:border-slate-800">
                        <td class="p-2 font-semibold">{{ $s->cashier?->name }}</td>
                        <td class="p-2 text-xs text-slate-500">{{ $s->opened_at->format('m-d H:i') }} → {{ $s->closed_at?->format('H:i') ?? '🟢' }}</td>
                        <td class="p-2 text-end">{{ $money($s->invoices_sum_grand_total ?? 0) }} <span class="text-xs text-slate-400">({{ $s->invoices_count }})</span></td>
                        <td class="p-2 text-end font-bold {{ (float) $s->cash_difference < 0 ? 'text-rose-600' : ((float) $s->cash_difference > 0 ? 'text-amber-600' : 'text-emerald-600') }}">{{ $s->status === 'closed' ? $money($s->cash_difference) : '—' }}</td>
                        <td class="p-2 text-end"><button type="button" wire:click="$set('session', {{ $s->id }})" class="text-xs font-bold text-blue-600">Z</button></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
