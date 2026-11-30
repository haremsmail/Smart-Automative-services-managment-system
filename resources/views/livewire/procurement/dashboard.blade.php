@php
    $money = fn ($v) => number_format((float) $v);
    $box = 'rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900';
    $gradeTone = ['A' => 'bg-emerald-500', 'B' => 'bg-blue-500', 'C' => 'bg-amber-500', 'D' => 'bg-rose-500'];
@endphp

<div class="mx-auto max-w-6xl space-y-6" wire:poll.30s>
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🚚 {{ __('کڕین و دابینکەران') }}</h1>
            <p class="text-sm text-slate-500">{{ __('فەرمانی کڕین، وەرگرتنی بار و هەڵسەنگاندنی دابینکەران لە یەک شوێن') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('purchasing.manage')
                <a href="{{ route('procurement.orders.create') }}" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">➕ {{ __('فەرمانی نوێ') }}</a>
            @endcan
            <a href="{{ route('inventory.purchase-orders') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">🛒 {{ __('هەموو فەرمانەکان') }}</a>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-4">
        <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">📦 {{ __('فەرمانی کراوە') }}</div><div class="text-2xl font-black">{{ $money($openValue) }}</div></div>
        <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">⏰ {{ __('دواکەوتوو') }}</div><div class="text-2xl font-black {{ $late->count() ? 'text-rose-600' : 'text-emerald-600' }}">{{ $late->count() }}</div></div>
        <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">🛒 {{ __('کڕینی ئەم مانگە') }}</div><div class="text-2xl font-black">{{ $money($monthSpend) }}</div></div>
        <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">💳 {{ __('قەرزی دابینکەران') }}</div><div class="text-2xl font-black text-rose-600">{{ $money($payables) }}</div></div>
    </div>

    {{-- 🤖 داواکردنی خۆکار --}}
    <div class="flex flex-wrap items-center gap-4 rounded-2xl bg-gradient-to-l from-indigo-600 to-blue-700 p-5 text-white shadow">
        <div class="text-4xl">🤖</div>
        <div class="min-w-[200px] flex-1">
            <div class="text-lg font-black">{{ __('فەرمانی کڕینی خۆکار (PO Automation)') }}</div>
            <div class="text-sm text-blue-100">{{ __('هەموو ڕۆژێک ٧ی بەیانی سیستەم پارچە کەمەکان دەدۆزێتەوە و بۆ هەر دابینکەرێک ڕەشنووس دروست دەکات. تۆ تەنها پەسەندی دەکەیت.') }}</div>
            <div class="mt-1 text-sm">📈 {{ __('ئێستا') }} <b>{{ $suggestions }}</b> {{ __('پارچە پێویستی بە داواکردنە') }}</div>
        </div>
        @can('purchasing.manage')
            <div class="flex gap-2">
                <button type="button" wire:click="toggleAuto" class="rounded-xl px-4 py-2 text-sm font-bold {{ $auto ? 'bg-emerald-400 text-emerald-950' : 'bg-white/15' }}">{{ $auto ? '● '.__('چالاکە') : '○ '.__('ناچالاکە') }}</button>
                <button type="button" wire:click="runNow" wire:confirm="{{ __('ئێستا ڕەشنووس دروست بکرێت؟') }}" class="rounded-xl bg-white px-4 py-2 text-sm font-bold text-blue-700">▶️ {{ __('ئێستا ڕایبکە') }}</button>
            </div>
        @endcan
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        @foreach ([['⏰', 'دواکەوتوو — پەیوەندی بکە', $late, 'rose'], ['👁️', 'دابینکەر هێشتا نەیبینیوە', $unseen, 'amber'], ['📥', 'چاوەڕێی گەیشتن', $awaiting, 'blue']] as [$icon, $label, $list, $c])
            <div class="{{ $box }}">
                <div class="mb-2 font-bold">{{ $icon }} {{ __($label) }} <span class="text-sm text-slate-400">({{ $list->count() }})</span></div>
                @forelse ($list->take(6) as $po)
                    <a href="{{ route('inventory.purchase-orders', ['open' => $po->id]) }}" class="flex items-center gap-2 border-t border-slate-100 py-2 text-sm hover:text-blue-600 dark:border-slate-800">
                        <span class="font-mono font-bold">{{ $po->po_number }}</span><span class="truncate text-xs text-slate-500">{{ $po->supplier?->name }}</span>
                        <span class="ms-auto text-xs font-bold text-{{ $c }}-600">{{ $po->expected_at?->format('m-d') }}</span>
                    </a>
                @empty
                    <div class="text-sm text-slate-400">✅ {{ __('هیچ') }}</div>
                @endforelse
            </div>
        @endforeach
    </div>

    @if ($drafts->isNotEmpty())
        <div class="rounded-2xl border border-amber-300 bg-amber-50 p-4 text-sm dark:border-amber-800 dark:bg-amber-950/40">
            📝 <b>{{ $drafts->count() }}</b> {{ __('ڕەشنووس چاوەڕێی پەسەندکردن و ناردنە') }}:
            @foreach ($drafts as $d) <a href="{{ route('inventory.purchase-orders', ['open' => $d->id]) }}" class="ms-2 font-mono font-bold text-blue-600">{{ $d->po_number }}@if ($d->is_auto) 🤖@endif</a> @endforeach
        </div>
    @endif

    {{-- 🏆 ڕیزبەندی دابینکەران --}}
    <div class="{{ $box }} overflow-x-auto">
        <div class="mb-3 font-bold">🏆 {{ __('ڕیزبەندی دابینکەران') }}</div>
        <table class="w-full min-w-[720px] text-sm">
            <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('دابینکەر') }}</th><th class="p-2">{{ __('پلە') }}</th><th class="p-2">⏰</th><th class="p-2">📦</th><th class="p-2">✅</th><th class="p-2">⭐</th><th class="p-2">⏱️</th><th class="p-2 text-end">💳</th></tr></thead>
            <tbody>
                @foreach ($ranking as $row)
                    @php $cd = $row['card']; @endphp
                    <tr class="border-t border-slate-100 dark:border-slate-800">
                        <td class="p-2"><a href="{{ route('procurement.suppliers.show', $row['supplier']) }}" class="font-bold hover:text-blue-600">{{ $row['supplier']->name }}</a> <span class="text-xs text-slate-400">· {{ $cd['receipts'] }} {{ __('بار') }}</span></td>
                        <td class="p-2 text-center">@if ($cd['grade']) <span class="inline-flex h-8 w-8 items-center justify-center rounded-full font-black text-white {{ $gradeTone[$cd['grade']] }}">{{ $cd['grade'] }}</span> @else <span class="text-xs text-slate-400">{{ __('نوێ') }}</span> @endif</td>
                        <td class="p-2 text-center">{{ $cd['on_time'] !== null ? $cd['on_time'].'%' : '—' }}</td>
                        <td class="p-2 text-center">{{ $cd['fill'] !== null ? $cd['fill'].'%' : '—' }}</td>
                        <td class="p-2 text-center">{{ $cd['quality'] !== null ? $cd['quality'].'%' : '—' }}</td>
                        <td class="p-2 text-center">{{ $cd['rating'] ?? '—' }}</td>
                        <td class="p-2 text-center">{{ $cd['lead_days'] !== null ? $cd['lead_days'].'d' : '—' }}</td>
                        <td class="p-2 text-end {{ $cd['balance'] > 0 ? 'font-bold text-rose-600' : 'text-slate-400' }}">{{ $money($cd['balance']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
