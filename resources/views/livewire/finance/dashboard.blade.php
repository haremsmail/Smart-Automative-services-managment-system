@php
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'rounded-xl border border-slate-300 bg-white px-3 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800';
    $maxTrend = max(1, (float) $trend->max(fn ($m) => max($m['revenue'], $m['cogs'] + $m['expenses'])));
    $maxExp = max(1, (float) ($pl['expenses']->max() ?? 1));
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col justify-between gap-3 lg:flex-row lg:items-end">
        <div>
            <h1 class="text-2xl font-bold">📊 {{ __('حسابات و شیکاری دارایی') }}</h1>
            <p class="text-sm text-slate-500">{{ $rangeFrom->format('Y-m-d') }} → {{ $rangeTo->format('Y-m-d') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex rounded-xl border border-slate-300 p-1 dark:border-slate-700">
                @foreach (['today' => 'ئەمڕۆ', 'month' => 'ئەم مانگە', 'last_month' => 'مانگی پێشوو', 'quarter' => 'ئەم چارەکە', 'year' => 'ئەمساڵ'] as $k => $v)
                    <button type="button" wire:click="$set('period', '{{ $k }}')" @class(['rounded-lg px-2.5 py-1.5 text-xs font-bold', 'bg-blue-600 text-white' => $period === $k])>{{ __($v) }}</button>
                @endforeach
            </div>
            <input type="date" wire:model.live="from" wire:change="$set('period', 'custom')" class="{{ $input }}">
            <input type="date" wire:model.live="to" wire:change="$set('period', 'custom')" class="{{ $input }}">
            <button type="button" onclick="window.print()" class="rounded-xl border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700">🖨️</button>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💰 {{ __('داهات (بێ باج)') }}</div><div class="text-2xl font-black">{{ $money($pl['revenue']) }}</div><div class="text-xs text-slate-500">{{ $pl['invoices'] }} {{ __('پسوولە') }} · {{ __('تێکڕا') }} {{ $money($pl['avg_ticket']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">📦 {{ __('قازانجی سەرەتایی') }}</div><div class="text-2xl font-black text-blue-600">{{ $money($pl['gross_profit']) }}</div><div class="text-xs text-slate-500">{{ $pl['gross_margin'] }}%</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💸 {{ __('خەرجییەکان') }}</div><div class="text-2xl font-black text-rose-600">{{ $money($pl['expense_total']) }}</div></div>
        <div class="{{ $card }} {{ $pl['net'] >= 0 ? 'border-emerald-300' : 'border-rose-300' }}"><div class="text-xs text-slate-500">📈 {{ __('قازانجی کۆتایی (Net)') }}</div><div class="text-2xl font-black {{ $pl['net'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $money($pl['net']) }}</div><div class="text-xs text-slate-500">{{ $pl['net_margin'] }}%</div></div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- 🧾 قازانج و زەرەر --}}
        <div class="{{ $card }}">
            <div class="mb-3 font-bold">🧾 {{ __('قازانج و زەرەر (P&L)') }}</div>
            <table class="w-full text-sm">
                <tr><td class="py-1.5">🔧 {{ __('کرێی دەست (خزمەتگوزاری)') }}</td><td class="text-end">{{ $money($pl['labor']) }}</td></tr>
                <tr><td class="py-1.5">📦 {{ __('فرۆشتنی پارچە') }}</td><td class="text-end">{{ $money($pl['parts']) }}</td></tr>
                <tr class="text-xs text-slate-500"><td class="py-1">− {{ __('داشکاندن') }} / ± {{ __('جیاوازی') }}</td><td class="text-end">{{ $money($pl['revenue'] - $pl['labor'] - $pl['parts']) }}</td></tr>
                <tr class="border-t border-slate-200 font-bold dark:border-slate-700"><td class="py-1.5">= {{ __('داهات') }}</td><td class="text-end">{{ $money($pl['revenue']) }}</td></tr>
                <tr class="text-rose-600"><td class="py-1.5">− {{ __('تێچووی پارچە (COGS)') }}</td><td class="text-end">{{ $money($pl['cogs']) }}</td></tr>
                <tr class="border-t border-slate-200 font-bold dark:border-slate-700"><td class="py-1.5">= {{ __('قازانجی سەرەتایی') }}</td><td class="text-end">{{ $money($pl['gross_profit']) }}</td></tr>
                @if ($pl['warranty_income'] > 0)
                    <tr class="text-emerald-600"><td class="py-1.5">+ {{ __('پارەی گەرەنتی لە کۆمپانیا') }}</td><td class="text-end">{{ $money($pl['warranty_income']) }}</td></tr>
                @endif
                @foreach ($pl['expenses'] as $cat => $amount)
                    <tr class="text-rose-600"><td class="py-1">− {{ \App\Models\Expense::categoryLabel($cat) }}</td><td class="text-end">{{ $money($amount) }}</td></tr>
                @endforeach
                <tr class="border-t-2 border-slate-900 text-lg font-black dark:border-slate-200"><td class="py-2">= {{ __('قازانجی کۆتایی') }}</td><td class="text-end {{ $pl['net'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $money($pl['net']) }}</td></tr>
                <tr class="text-xs text-slate-500"><td class="pt-2">🏛️ {{ __('باجی کۆکراوە (جیا لە داهات)') }}</td><td class="pt-2 text-end">{{ $money($pl['tax']) }}</td></tr>
            </table>
        </div>

        {{-- 📅 ڕەوتی ٦ مانگ --}}
        <div class="{{ $card }}">
            <div class="mb-3 font-bold">📅 {{ __('ڕەوتی ٦ مانگی دوایی') }}</div>
            <div class="flex h-48 items-end gap-3">
                @foreach ($trend as $m)
                    <div class="flex flex-1 flex-col items-center gap-1" title="{{ __('داهات') }} {{ $money($m['revenue']) }} · {{ __('قازانج') }} {{ $money($m['net']) }}">
                        <div class="flex h-40 w-full items-end justify-center gap-1">
                            <div class="w-1/2 rounded-t bg-blue-500" style="height: {{ $m['revenue'] / $maxTrend * 100 }}%"></div>
                            <div class="w-1/2 rounded-t bg-rose-400" style="height: {{ ($m['cogs'] + $m['expenses']) / $maxTrend * 100 }}%"></div>
                        </div>
                        <div class="text-[10px] text-slate-500">{{ $m['month'] }}</div>
                        <div class="text-[10px] font-bold {{ $m['net'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $money($m['net']) }}</div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-4 text-xs"><span><span class="inline-block size-2 rounded bg-blue-500"></span> {{ __('داهات') }}</span><span><span class="inline-block size-2 rounded bg-rose-400"></span> {{ __('تێچوو + خەرجی') }}</span></div>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="{{ $card }}">
            <div class="mb-3 font-bold">💧 {{ __('پارەی هاتوو و ڕۆیشتوو') }}</div>
            <div class="space-y-1.5 text-sm">
                <div class="flex justify-between"><span>⬇️ {{ __('لە کڕیاران') }}</span><b class="text-emerald-600">{{ $money($cash['customers']) }}</b></div>
                @if ($cash['warranty'] > 0)<div class="flex justify-between"><span>⬇️ {{ __('گەرەنتی کۆمپانیا') }}</span><b class="text-emerald-600">{{ $money($cash['warranty']) }}</b></div>@endif
                <div class="flex justify-between"><span>⬆️ {{ __('بۆ دابینکەران') }}</span><b class="text-rose-600">{{ $money($cash['suppliers']) }}</b></div>
                <div class="flex justify-between"><span>⬆️ {{ __('خەرجییەکان') }}</span><b class="text-rose-600">{{ $money($cash['expenses']) }}</b></div>
                <div class="flex justify-between border-t border-slate-200 pt-2 text-base dark:border-slate-700"><span>= {{ __('ماوە') }}</span><b class="{{ $cash['net'] >= 0 ? 'text-emerald-600' : 'text-rose-600' }}">{{ $money($cash['net']) }}</b></div>
            </div>
            <div class="mt-4 grid grid-cols-2 gap-2 border-t border-slate-100 pt-3 text-center dark:border-slate-800">
                <a href="{{ route('sales.receivables') }}" class="rounded-xl bg-amber-50 p-2 dark:bg-amber-950/30"><div class="text-xs text-slate-500">💳 {{ __('قەرزی کڕیاران') }}</div><div class="font-black text-amber-600">{{ $money($balances['receivable']) }}</div></a>
                <a href="{{ route('procurement.dashboard') }}" class="rounded-xl bg-rose-50 p-2 dark:bg-rose-950/30"><div class="text-xs text-slate-500">🚚 {{ __('قەرزی دابینکەران') }}</div><div class="font-black text-rose-600">{{ $money($balances['payable']) }}</div></a>
            </div>
        </div>

        <div class="{{ $card }}">
            <div class="mb-3 flex items-center justify-between font-bold">💸 {{ __('خەرجی بە پێی جۆر') }} @can('expenses.manage')<a href="{{ route('finance.expenses') }}" class="text-xs text-blue-600">➕</a>@endcan</div>
            @forelse ($pl['expenses'] as $cat => $amount)
                <div class="mb-2">
                    <div class="flex justify-between text-sm"><span>{{ \App\Models\Expense::categoryLabel($cat) }}</span><b>{{ $money($amount) }}</b></div>
                    <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full bg-rose-400" style="width: {{ $amount / $maxExp * 100 }}%"></div></div>
                </div>
            @empty
                <div class="text-sm text-slate-400">{{ __('هیچ خەرجییەک نییە.') }}</div>
            @endforelse
        </div>

        <div class="{{ $card }}">
            <div class="mb-2 font-bold">🏆 {{ __('باشترین وەستاکان') }} <span class="text-xs font-normal text-slate-500">({{ __('کرێی دەست') }})</span></div>
            @forelse ($leaders['technicians'] as $i => $t)
                <div class="flex justify-between py-1 text-sm"><span>{{ ['🥇', '🥈', '🥉'][$i] ?? '▫️' }} {{ $t['name'] }} <span class="text-xs text-slate-400">({{ $t['jobs'] }})</span></span><b>{{ $money($t['labor']) }}</b></div>
            @empty
                <div class="text-sm text-slate-400">—</div>
            @endforelse
            <div class="mb-2 mt-4 font-bold">👑 {{ __('باشترین کڕیاران') }}</div>
            @forelse ($leaders['customers'] as $c)
                <div class="flex justify-between py-1 text-sm"><span>{{ $c['name'] }} <span class="text-xs text-slate-400">({{ $c['invoices'] }})</span></span><b>{{ $money($c['total']) }}</b></div>
            @empty
                <div class="text-sm text-slate-400">—</div>
            @endforelse
        </div>
    </div>
</div>
