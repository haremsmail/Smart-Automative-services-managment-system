@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $money = fn ($v) => number_format((float) $v);
    $box = 'rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900';
    $gradeTone = ['A' => 'from-emerald-500 to-teal-600', 'B' => 'from-blue-500 to-indigo-600', 'C' => 'from-amber-500 to-orange-600', 'D' => 'from-rose-500 to-red-700'];
    $statusTone = ['draft' => 'bg-slate-100 text-slate-600', 'ordered' => 'bg-blue-100 text-blue-700', 'partial' => 'bg-amber-100 text-amber-700', 'received' => 'bg-emerald-100 text-emerald-700', 'cancelled' => 'bg-rose-100 text-rose-700'];
    $metrics = [
        ['⏰', 'لە کاتی خۆیدا', $card['on_time'], '%'],
        ['📦', 'تەواوی بار', $card['fill'], '%'],
        ['✅', 'کوالیتی', $card['quality'], '%'],
        ['⭐', 'هەڵسەنگاندن', $card['rating'], '/5'],
    ];
@endphp

<div class="mx-auto max-w-6xl space-y-5">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <a href="{{ route('inventory.suppliers') }}" class="text-sm text-slate-500 hover:text-blue-600">← {{ __('دابینکەران') }}</a>
            <h1 class="mt-1 text-2xl font-black">🚚 {{ $supplier->name }}</h1>
            <div class="text-sm text-slate-500">{{ $supplier->contact_person }} @if ($supplier->phone) · <span dir="ltr">{{ $supplier->phone }}</span> @endif · {{ __('بەڵێنی گەیاندن') }}: {{ $supplier->lead_time_days }} {{ __('ڕۆژ') }}</div>
        </div>
        <div class="flex gap-2">
            @if ($supplier->phone)
                <a href="https://wa.me/{{ \App\Services\EstimateService::internationalPhone($supplier->phone) }}" target="_blank" rel="noopener" class="rounded-xl bg-green-600 px-4 py-2 text-sm font-bold text-white">💬 WhatsApp</a>
            @endif
            @can('purchasing.manage')
                <a href="{{ route('procurement.orders.create', ['supplier' => $supplier->id]) }}" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">➕ {{ __('فەرمانی نوێ') }}</a>
            @endcan
        </div>
    </div>

    {{-- ⭐ کارتی هەڵسەنگاندن --}}
    <div class="grid gap-4 lg:grid-cols-4">
        <div class="flex flex-col items-center justify-center rounded-2xl bg-gradient-to-br {{ $gradeTone[$card['grade']] ?? 'from-slate-400 to-slate-600' }} p-6 text-white shadow-lg">
            <div class="text-xs font-bold uppercase opacity-80">{{ __('پلەی دابینکەر') }}</div>
            <div class="text-6xl font-black">{{ $card['grade'] ?? '—' }}</div>
            <div class="text-sm opacity-90" dir="ltr">{{ $card['score'] !== null ? $card['score'].' / 100' : __('هێشتا هیچ بارێک نەگەیشتووە') }}</div>
        </div>
        <div class="grid grid-cols-2 gap-3 lg:col-span-3 md:grid-cols-4">
            @foreach ($metrics as [$icon, $label, $val, $unit])
                <div class="{{ $box }} !p-4">
                    <div class="text-xs text-slate-500">{{ $icon }} {{ __($label) }}</div>
                    <div class="text-2xl font-black">{{ $val ?? '—' }}<span class="text-sm text-slate-400">{{ $val !== null ? $unit : '' }}</span></div>
                    @if ($val !== null && $unit === '%')
                        <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full rounded-full {{ $val >= 90 ? 'bg-emerald-500' : ($val >= 70 ? 'bg-amber-500' : 'bg-rose-500') }}" style="width: {{ min(100, $val) }}%"></div></div>
                    @endif
                </div>
            @endforeach
            <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">⏱️ {{ __('گەیاندنی ڕاستەقینە') }}</div><div class="text-2xl font-black">{{ $card['lead_days'] ?? '—' }} <span class="text-sm text-slate-400">{{ __('ڕۆژ') }}</span></div><div class="text-[11px] text-slate-400">{{ __('بەڵێن') }}: {{ $card['promised_lead'] }}</div></div>
            <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">❌ {{ __('ڕەتکراو') }}</div><div class="text-2xl font-black text-rose-600">{{ $card['rejected_qty'] + 0 }}</div></div>
            <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">🛒 {{ __('کۆی کڕین') }}</div><div class="text-xl font-black">{{ $money($card['spend']) }}</div><div class="text-[11px] text-slate-400">{{ $card['orders'] }} {{ __('فەرمان') }} · {{ $card['open_orders'] }} {{ __('کراوە') }}</div></div>
            <div class="{{ $box }} !p-4"><div class="text-xs text-slate-500">💳 {{ __('قەرزی ئێمە') }}</div><div class="text-xl font-black {{ $card['balance'] > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $money($card['balance']) }}</div></div>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        <div class="{{ $box }}">
            <div class="mb-2 font-bold">🛒 {{ __('دوایین فەرمانەکان') }}</div>
            @forelse ($orders as $po)
                <a href="{{ route('inventory.purchase-orders', ['open' => $po->id]) }}" class="flex items-center gap-2 border-t border-slate-100 py-2 text-sm hover:text-blue-600 dark:border-slate-800">
                    <span class="font-mono font-bold">{{ $po->po_number }}</span>
                    <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $statusTone[$po->status] ?? '' }}">{{ $po->statusLabel() }}</span>
                    @if ($po->isLate()) <span class="text-xs font-bold text-rose-600">⏰</span> @endif
                    @if ($po->supplier_confirmed_at) <span class="text-xs" title="{{ __('دابینکەر پشتڕاستی کردەوە') }}">✅</span> @elseif ($po->supplier_viewed_at) <span class="text-xs" title="{{ __('دابینکەر بینیویەتی') }}">👁️</span> @endif
                    <span class="ms-auto">{{ $money($po->total_amount) }}</span>
                </a>
            @empty
                <div class="text-sm text-slate-400">{{ __('هیچ فەرمانێک نییە.') }}</div>
            @endforelse
        </div>

        <div class="{{ $box }}">
            <div class="mb-2 font-bold">💲 {{ __('نرخی دوایین کڕین') }}</div>
            @forelse ($prices as $pr)
                <div class="flex items-center justify-between border-t border-slate-100 py-2 text-sm dark:border-slate-800">
                    <span>{{ $pr->part?->name }} <span class="font-mono text-xs text-slate-500">{{ $pr->part?->sku }}</span></span>
                    <span><b>{{ $money($pr->unit_cost) }}</b> <span class="text-xs text-slate-400">{{ $pr->created_at->format('m-d') }}</span></span>
                </div>
            @empty
                <div class="text-sm text-slate-400">{{ __('هێشتا هیچ بارێک وەرنەگیراوە.') }}</div>
            @endforelse
            @if ($parts->isNotEmpty())
                <div class="mb-1 mt-4 text-xs font-bold text-slate-500">📦 {{ __('پارچەکانی ئەم دابینکەرە') }}</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach ($parts as $p)
                        <a href="{{ route('inventory.parts.show', $p) }}" class="rounded-lg px-2 py-1 text-xs {{ $p->isLow() ? 'bg-rose-100 font-bold text-rose-700' : 'bg-slate-100 dark:bg-slate-800' }}">{{ $p->name }} · {{ (float) $p->stock }}</a>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="{{ $box }}">
            <div class="mb-2 font-bold">📥 {{ __('بارە وەرگیراوەکان') }}</div>
            @forelse ($receipts as $grn)
                <div class="flex items-center gap-2 border-t border-slate-100 py-2 text-sm dark:border-slate-800">
                    <span class="font-mono font-bold">{{ $grn->grn_number }}</span>
                    <span class="text-xs text-slate-500">{{ $grn->created_at->format('Y-m-d') }}</span>
                    <span class="text-xs font-bold {{ $grn->on_time ? 'text-emerald-600' : 'text-rose-600' }}">{{ $grn->on_time ? '⏰✅' : '⏰❌' }}</span>
                    @if ($grn->lines->sum('rejected_qty') > 0) <span class="text-xs font-bold text-rose-600">❌ {{ (float) $grn->lines->sum('rejected_qty') }}</span> @endif
                    @if ($grn->rating) <span class="text-xs text-amber-400">{{ str_repeat('★', $grn->rating) }}</span> @endif
                    <b class="ms-auto">{{ $money($grn->total_value) }}</b>
                </div>
            @empty
                <div class="text-sm text-slate-400">{{ __('هیچ بارێک نییە.') }}</div>
            @endforelse
        </div>

        <div class="{{ $box }}">
            <div class="mb-2 font-bold">💸 {{ __('پارەدان بە دابینکەر') }}</div>
            @foreach ($payments as $p)
                <div class="flex items-center justify-between border-t border-slate-100 py-2 text-sm dark:border-slate-800">
                    <span>{{ __(\App\Models\SupplierPayment::METHODS[$p->method] ?? $p->method) }} @if ($p->reference_no) <span class="font-mono text-xs text-slate-500">#{{ $p->reference_no }}</span> @endif <span class="text-xs text-slate-400">{{ $p->paid_on->format('Y-m-d') }}</span></span>
                    <b>{{ $money($p->amount) }}</b>
                </div>
            @endforeach
            @can('suppliers.pay')
                @if ($card['balance'] > 0)
                    <form wire:submit="paySupplier" class="mt-3 grid gap-2 border-t border-slate-100 pt-3 sm:grid-cols-2 dark:border-slate-800">
                        <input type="number" min="1" wire:model="pay.amount" placeholder="{{ __('بڕ') }} ({{ __('زۆرترین') }} {{ $money($card['balance']) }})" class="{{ $input }}">
                        <select wire:model="pay.method" class="{{ $input }}">@foreach (\App\Models\SupplierPayment::METHODS as $k => $v) <option value="{{ $k }}">{{ __($v) }}</option> @endforeach</select>
                        <input type="text" wire:model="pay.ref" placeholder="{{ __('ژمارەی مامەڵە / چەک') }}" class="{{ $input }}">
                        <input type="date" wire:model="pay.date" class="{{ $input }}">
                        @error('pay.amount') <div class="text-xs text-rose-600 sm:col-span-2">{{ $message }}</div> @enderror
                        <button type="submit" class="rounded-xl bg-emerald-600 py-2 font-bold text-white sm:col-span-2">💸 {{ __('تۆمارکردنی پارەدان') }}</button>
                    </form>
                @endif
            @endcan
        </div>
    </div>
</div>
