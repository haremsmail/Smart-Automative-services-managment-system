@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $input = 'rounded-lg border border-slate-300 px-2.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $low = $stock <= (float) $part->min_stock_level;
    $tone = ['in' => 'text-emerald-600', 'return' => 'text-emerald-600', 'out' => 'text-rose-600', 'adjust' => 'text-amber-600', 'transfer' => 'text-blue-600'];
@endphp

<div class="mx-auto max-w-5xl space-y-5">
    <div class="{{ $card }}">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
            <div>
                <a href="{{ route('inventory.parts') }}" class="text-xs text-blue-600">← {{ __('پارچەکان') }}</a>
                <h1 class="text-2xl font-black">{{ $part->name }}</h1>
                <div class="font-mono text-sm text-slate-500" dir="ltr">{{ $part->sku }}@if ($part->oem_number) · OEM {{ $part->oem_number }} @endif @if ($part->barcode) · {{ $part->barcode }} @endif</div>
                <div class="text-xs text-slate-500">{{ $part->brand }} @if ($part->category) · {{ $part->category->name }} @endif @if ($part->preferredSupplier) · 🚚 {{ $part->preferredSupplier->name }} ({{ $part->preferredSupplier->lead_time_days }} {{ __('ڕۆژ') }}) @endif</div>
            </div>
            <div class="grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl px-4 py-2 {{ $low ? 'bg-rose-50 dark:bg-rose-950/40' : 'bg-emerald-50 dark:bg-emerald-950/40' }}"><div class="text-xl font-black {{ $low ? 'text-rose-600' : 'text-emerald-600' }}">{{ (float) $stock }}</div><div class="text-[11px]">{{ __('ماوە') }}</div></div>
                <div class="rounded-xl bg-blue-50 px-4 py-2 dark:bg-blue-950/40"><div class="text-xl font-black text-blue-600">{{ $daily }}</div><div class="text-[11px]">{{ __('بەکارهێنانی ڕۆژانە') }}</div></div>
                <div class="rounded-xl bg-violet-50 px-4 py-2 dark:bg-violet-950/40"><div class="text-xl font-black text-violet-600">{{ $daysLeft ?? '∞' }}</div><div class="text-[11px]">{{ __('ڕۆژی ماوە') }}</div></div>
            </div>
        </div>
        @if ($low) <p class="mt-3 rounded-xl bg-rose-50 p-2 text-sm text-rose-700 dark:bg-rose-950/40 dark:text-rose-300">⚠️ {{ __('لە کەمترین ئاست کەمترە.') }} <a href="{{ route('inventory.reorder') }}" class="font-bold underline">{{ __('داواکردن') }} ←</a></p> @endif
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- 📍 شوێن لە هەر کۆگایەک + QR --}}
        <div class="{{ $card }} space-y-3">
            <h2 class="font-bold">📍 {{ __('شوێن لە کۆگا (Bin Location)') }}</h2>
            @foreach ($part->stockLevels as $lvl)
                <div class="flex items-center gap-2 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50" wire:key="lvl-{{ $lvl->id }}">
                    <div class="min-w-0 flex-1 text-sm"><b>{{ $lvl->warehouse?->name }}</b> · {{ __('ماوە') }}: <b>{{ (float) $lvl->quantity }}</b></div>
                    @can('inventory.manage')
                        <input type="text" wire:model="bins.{{ $lvl->warehouse_id }}" dir="ltr" placeholder="A-03-2" class="{{ $input }} w-28 font-mono uppercase">
                        <button type="button" wire:click="saveBin({{ $lvl->warehouse_id }})" class="rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white">💾</button>
                    @else
                        <span class="font-mono font-bold">{{ $lvl->bin_location ?? '—' }}</span>
                    @endcan
                </div>
            @endforeach
            <p class="text-[11px] text-slate-500">{{ __('شێوە: ڕاڕەو - ڕەف - نهۆم. نموونە: A-03-2 = ڕاڕەوی A، ڕەفی ٣، نهۆمی ٢') }}</p>
            <a href="{{ route('inventory.bins', ['print' => $part->id]) }}" target="_blank" class="inline-block rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold dark:border-slate-700">🏷️ {{ __('چاپکردنی لەیبڵی QR') }}</a>
        </div>

        {{-- 📥 وەرگرتن و ✏️ ڕاستکردنەوە --}}
        @can('inventory.manage')
            <div class="{{ $card }} space-y-4">
                <div>
                    <label class="text-xs text-slate-500">{{ __('کۆگا') }}</label>
                    <select wire:model="warehouseId" class="{{ $input }} w-full">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
                </div>
                <form wire:submit="receive" class="space-y-2">
                    <h3 class="text-sm font-bold">📥 {{ __('وەرگرتنی کاڵا') }}</h3>
                    <div class="flex gap-2">
                        <input type="number" step="1" wire:model="receiveQty" placeholder="{{ __('ژمارە') }}" class="{{ $input }} flex-1">
                        <input type="number" step="250" wire:model="receiveCost" placeholder="{{ __('نرخی یەکە') }}" class="{{ $input }} flex-1">
                        <button type="submit" class="rounded-lg bg-emerald-600 px-4 text-sm font-bold text-white">📥</button>
                    </div>
                    @error('receiveQty') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                </form>
                <form wire:submit="adjust" class="space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                    <h3 class="text-sm font-bold">✏️ {{ __('ڕاستکردنەوە دوای ژماردن') }}</h3>
                    <div class="flex gap-2">
                        <input type="number" step="1" wire:model="countQty" placeholder="{{ __('ژمارەی ڕاستەقینە') }}" class="{{ $input }} w-36">
                        <input type="text" wire:model="countReason" placeholder="{{ __('هۆکار (وەک: یەکێک شکاوە)') }}" class="{{ $input }} flex-1">
                        <button type="submit" class="rounded-lg bg-amber-500 px-4 text-sm font-bold text-white">✏️</button>
                    </div>
                    @error('countReason') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                </form>
            </div>
        @endcan
    </div>

    {{-- 📊 مێژووی جووڵە --}}
    <div class="{{ $card }} p-0">
        <h2 class="border-b border-slate-100 px-5 py-3 font-bold dark:border-slate-800">📊 {{ __('مێژووی جووڵە') }}</h2>
        <div class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($movements as $m)
                <div class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm">
                    <div class="min-w-0">
                        <span>{{ __(\App\Models\StockMovement::TYPES[$m->movement_type] ?? $m->movement_type) }}</span>
                        <span class="text-xs text-slate-500">· {{ $m->creator?->name }} · {{ $m->created_at->format('Y-m-d H:i') }} @if ($m->notes) · {{ $m->notes }} @endif</span>
                    </div>
                    <span class="font-mono font-black {{ $tone[$m->movement_type] ?? '' }}" dir="ltr">{{ (float) $m->quantity > 0 ? '+' : '' }}{{ (float) $m->quantity }}</span>
                </div>
            @empty
                <div class="px-5 py-8 text-center text-sm text-slate-500">{{ __('هێشتا هیچ جووڵەیەک نییە.') }}</div>
            @endforelse
        </div>
    </div>
</div>
