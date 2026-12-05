<div class="space-y-6">
    @if ($print)
        {{-- 🏷️ لەیبڵی QR بۆ چاپ --}}
        <div class="flex items-center justify-between print:hidden">
            <h1 class="text-xl font-bold">🏷️ {{ __('لەیبڵی QR') }} ({{ $levels->count() }})</h1>
            <div class="flex gap-2">
                <a href="{{ route('inventory.bins') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm dark:border-slate-700">← {{ __('گەڕانەوە') }}</a>
                <button type="button" onclick="window.print()" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">🖨️ {{ __('چاپکردن') }}</button>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 print:grid-cols-3">
            @foreach ($levels as $l)
                <div class="flex items-center gap-3 rounded-xl border-2 border-slate-800 bg-white p-3 text-slate-900" style="break-inside: avoid">
                    <div class="qr shrink-0" data-url="{{ route('inventory.parts.show', $l->part_id) }}"></div>
                    <div class="min-w-0">
                        <div class="font-mono text-2xl font-black">{{ $l->bin_location }}</div>
                        <div class="truncate text-xs font-bold">{{ $l->part?->name }}</div>
                        <div class="font-mono text-[10px]" dir="ltr">{{ $l->part?->sku }}</div>
                    </div>
                </div>
            @endforeach
        </div>
        <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
        <script>
            document.querySelectorAll('.qr').forEach((el) => new QRCode(el, { text: el.dataset.url, width: 72, height: 72, correctLevel: QRCode.CorrectLevel.M }));
        </script>
    @else
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <h1 class="text-2xl font-bold">🗺️ {{ __('نەخشەی کۆگا') }}</h1>
                <p class="text-sm text-slate-500">{{ __('هەر ڕاڕەوێک و ئەو پارچانەی تێیدان. کلیک لە پارچە بکە بۆ وردەکاری.') }}</p>
            </div>
            <div class="flex gap-2">
                <select wire:model.live="warehouse" class="rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">@foreach ($warehouses as $w)<option value="{{ $w->id }}">{{ $w->name }}</option>@endforeach</select>
                <a href="{{ route('inventory.bins', ['warehouse' => $warehouse, 'print' => 'all']) }}" class="rounded-xl bg-slate-800 px-4 py-2 text-sm font-bold text-white dark:bg-slate-700">🏷️ {{ __('هەموو لەیبڵەکان') }}</a>
            </div>
        </div>

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @forelse ($aisles as $aisle => $items)
                <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    <div class="mb-3 flex items-center gap-2">
                        <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-600 text-lg font-black text-white">{{ $aisle }}</span>
                        <span class="font-bold">{{ __('ڕاڕەوی') }} {{ $aisle }}</span>
                        <span class="ms-auto text-xs text-slate-500">{{ $items->count() }} {{ __('شوێن') }}</span>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($items as $l)
                            @php $low = (float) $l->quantity <= (float) ($l->part?->min_stock_level ?? 0); @endphp
                            <a href="{{ route('inventory.parts.show', $l->part_id) }}" class="rounded-xl border p-2 text-xs transition hover:ring-2 hover:ring-blue-400 {{ $low ? 'border-rose-300 bg-rose-50 dark:border-rose-900 dark:bg-rose-950/30' : 'border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800' }}">
                                <div class="font-mono font-black">{{ $l->bin_location }}</div>
                                <div class="truncate">{{ $l->part?->name }}</div>
                                <div class="font-bold {{ $low ? 'text-rose-600' : 'text-emerald-600' }}">{{ (float) $l->quantity }}</div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-slate-300 p-12 text-center text-slate-500 md:col-span-2 xl:col-span-3 dark:border-slate-700">{{ __('هێشتا هیچ شوێنێک دیاری نەکراوە. لە پەڕەی پارچە شوێن دابنێ (وەک A-03-2).') }}</div>
            @endforelse
        </div>

        @if ($noBin->isNotEmpty())
            <div class="rounded-2xl bg-amber-50 p-4 text-sm dark:bg-amber-950/30">
                ⚠️ {{ __('ئەم پارچانە شوێنیان نییە') }}:
                @foreach ($noBin as $l) <a href="{{ route('inventory.parts.show', $l->part_id) }}" class="font-semibold text-blue-600 hover:underline">{{ $l->part?->name }}</a>@if (! $loop->last)، @endif @endforeach
            </div>
        @endif
    @endif
</div>
