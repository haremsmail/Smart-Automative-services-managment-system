@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $input = 'w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
@endphp

<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-end">
        <div>
            <h1 class="text-2xl font-bold">📦 {{ __('پارچەکان و کۆگا') }}</h1>
            <p class="text-sm text-slate-500">{{ __('شوێنی هەر پارچەیەک، ژمارەی ماوە، و ئاگاداری کەمبوونەوە.') }}</p>
        </div>
        @can('inventory.manage')
            <div class="flex flex-wrap gap-2">
                <label class="flex cursor-pointer items-center gap-2 rounded-xl bg-violet-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-violet-700">
                    <span wire:loading.remove wire:target="ocrImage">📸 {{ __('ناسینەوە بە وێنە (OCR)') }}</span>
                    <span wire:loading wire:target="ocrImage">⏳ {{ __('AI دەخوێنێتەوە...') }}</span>
                    <input type="file" accept="image/*" capture="environment" wire:model="ocrImage" class="hidden">
                </label>
                <button type="button" wire:click="openForm" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">➕ {{ __('پارچەی نوێ') }}</button>
            </div>
        @endcan
    </div>
    @error('ocrImage') <div class="text-sm text-rose-600">{{ $message }}</div> @enderror
    @can('inventory.manage')
        @unless ($ocrReady) <p class="-mt-4 text-xs text-slate-500">🤖 {{ __('OCR پێویستی بە ANTHROPIC_API_KEY ە لە .env.') }}</p> @endunless
    @endcan

    {{-- ژمارەکان --}}
    <div class="grid gap-3 sm:grid-cols-3">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">{{ __('جۆری پارچە') }}</div><div class="text-2xl font-black">{{ number_format($totalParts) }}</div></div>
        <button type="button" wire:click="$set('filter', '{{ $filter === 'low' ? 'all' : 'low' }}')" class="{{ $card }} text-start {{ $lowCount ? 'border-rose-300 dark:border-rose-900' : '' }}">
            <div class="text-xs text-slate-500">⚠️ {{ __('کەمبووەتەوە') }}</div><div class="text-2xl font-black {{ $lowCount ? 'text-rose-600' : '' }}">{{ $lowCount }}</div>
        </button>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💰 {{ __('بەهای کۆگا') }}</div><div class="text-2xl font-black">{{ number_format($stockValue) }} <span class="text-sm font-normal">{{ __('د.ع') }}</span></div></div>
    </div>

    {{-- فۆرمی پارچەی نوێ --}}
    @if ($showForm)
        <form wire:submit="save" class="{{ $card }} space-y-4 ring-2 ring-blue-500">
            <div class="flex items-center justify-between"><h2 class="font-bold">➕ {{ __('پارچەی نوێ') }}</h2><button type="button" wire:click="$set('showForm', false)" class="text-slate-400">✕</button></div>
            @if ($ocrMessage) <p class="rounded-lg bg-violet-50 p-2 text-xs dark:bg-violet-950/30">{{ $ocrMessage }}</p> @endif
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([['sku', __('کۆدی پارچە (SKU) *'), 'ltr'], ['name', __('ناو *'), null], ['brand', __('براند'), null], ['oem_number', __('ژمارەی OEM'), 'ltr'], ['barcode', __('بارکۆد'), 'ltr']] as [$f, $label, $dir])
                    <div><label class="text-xs text-slate-500">{{ $label }}</label><input type="text" wire:model="form.{{ $f }}" @if ($dir) dir="ltr" @endif class="{{ $input }}">@error("form.$f") <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                @endforeach
                <div><label class="text-xs text-slate-500">{{ __('جۆر') }}</label><select wire:model="form.category_id" class="{{ $input }}"><option value="">—</option>@foreach ($categories as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach</select></div>
                <div><label class="text-xs text-slate-500">{{ __('دابینکەر') }}</label><select wire:model="form.preferred_supplier_id" class="{{ $input }}"><option value="">—</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select></div>
                <div><label class="text-xs text-slate-500">{{ __('یەکە') }}</label><select wire:model="form.unit" class="{{ $input }}">@foreach (['piece' => __('دانە'), 'set' => __('سێت'), 'liter' => __('لیتر'), 'box' => __('قوتوو')] as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div><label class="text-xs text-slate-500">{{ __('نرخی کڕین (د.ع) *') }}</label><input type="number" step="250" wire:model="form.cost_price" class="{{ $input }}">@error('form.cost_price') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                <div><label class="text-xs text-slate-500">{{ __('نرخی فرۆشتن (د.ع) *') }}</label><input type="number" step="250" wire:model="form.selling_price" class="{{ $input }}">@error('form.selling_price') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div> <div><label class="text-xs text-slate-500">🏢 {{ __('نرخی کۆمەڵ (د.ع)') }}</label><input type="number" step="250" wire:model="form.wholesale_price" placeholder="{{ __('ئارەزوومەندانە') }}" class="{{ $input }}">@error('form.wholesale_price') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                <div><label class="text-xs text-slate-500">{{ __('کەمترین ئاست ⚠️') }}</label><input type="number" wire:model="form.min_stock_level" class="{{ $input }}"></div>
                <div><label class="text-xs text-slate-500">{{ __('بڕی داواکردن') }}</label><input type="number" wire:model="form.reorder_quantity" class="{{ $input }}"></div>
                <div><label class="text-xs text-slate-500">{{ __('ژمارەی ئێستا لە کۆگا') }}</label><input type="number" wire:model="form.opening_qty" class="{{ $input }}"></div>
                <div><label class="text-xs text-slate-500">📍 {{ __('شوێن (وەک A-03-2)') }}</label><input type="text" wire:model="form.bin" dir="ltr" placeholder="A-03-2" class="{{ $input }} font-mono uppercase">@error('form.bin') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
            </div>
            <button type="submit" class="rounded-xl bg-emerald-600 px-6 py-2.5 text-sm font-bold text-white">💾 {{ __('پاشەکەوتکردن') }}</button>
        </form>
    @endif

    {{-- گەڕان --}}
    <div class="flex flex-wrap gap-2">
        <input type="search" wire:model.live.debounce.300ms="search" placeholder="🔎 {{ __('ناو، کۆد، OEM، بارکۆد، براند...') }}" class="min-w-[16rem] flex-1 rounded-xl border border-slate-300 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
        @foreach (['all' => __('هەموو'), 'low' => '⚠️ '.__('کەمبووەتەوە')] as $k => $v)
            <button type="button" wire:click="$set('filter', '{{ $k }}')" class="rounded-xl px-4 py-2 text-sm font-semibold {{ $filter === $k ? 'bg-blue-600 text-white' : 'border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-900' }}">{{ $v }}</button>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                <tr>
                    <th class="px-4 py-3 text-start">{{ __('پارچە') }}</th>
                    <th class="px-4 py-3 text-start">📍 {{ __('شوێن') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('ماوە') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('نرخ') }}</th>
                    <th class="px-4 py-3 text-start">{{ __('دابینکەر') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($parts as $p)
                    @php $stock = $p->totalStock(); $low = $stock <= (float) $p->min_stock_level; @endphp
                    <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                        <td class="px-4 py-3">
                            <a href="{{ route('inventory.parts.show', $p) }}" class="font-bold text-blue-600 hover:underline">{{ $p->name }}</a>
                            <div class="font-mono text-xs text-slate-500" dir="ltr">{{ $p->sku }}@if ($p->brand) · {{ $p->brand }} @endif</div>
                        </td>
                        <td class="px-4 py-3 font-mono font-bold">{{ $p->stockLevels->pluck('bin_location')->filter()->implode(', ') ?: '—' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $low ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' }}">{{ (float) $stock }}</span>
                            <span class="text-[11px] text-slate-400">/ {{ __('کەمترین') }} {{ (float) $p->min_stock_level }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs">{{ number_format((float) $p->selling_price) }} {{ __('د.ع') }}</td>
                        <td class="px-4 py-3 text-xs">{{ $p->preferredSupplier?->name ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-slate-500">{{ __('هیچ پارچەیەک نییە.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $parts->links() }}</div>
</div>
