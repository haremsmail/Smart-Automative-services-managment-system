@php $money = fn ($v) => number_format((float) $v); @endphp

<div class="space-y-4">
    <div class="rounded-3xl bg-white p-6 shadow-sm dark:bg-slate-900">
        <div class="text-xs font-bold uppercase tracking-wide text-blue-600">🛒 {{ __('فەرمانی کڕین') }}</div>
        <div class="mt-1 flex flex-wrap items-center gap-3">
            <h1 class="font-mono text-2xl font-black">{{ $po->po_number }}</h1>
            <span class="rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-blue-700">{{ $po->statusLabel() }}</span>
        </div>
        <div class="mt-2 text-sm text-slate-500">
            {{ __('بۆ') }}: <b class="text-slate-700 dark:text-slate-200">{{ $po->supplier?->name }}</b><br>
            {{ __('لە') }}: <b class="text-slate-700 dark:text-slate-200">AutoMaster · {{ $po->warehouse?->branch?->name }}</b>
            @if ($po->warehouse?->branch?->phone) · <span dir="ltr">{{ $po->warehouse->branch->phone }}</span> @endif
        </div>
        <div class="mt-1 text-xs text-slate-400">{{ __('ڕێکەوت') }}: {{ ($po->sent_at ?? $po->ordered_at)?->format('Y-m-d') }}</div>
    </div>

    <div class="overflow-hidden rounded-3xl bg-white shadow-sm dark:bg-slate-900">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800"><tr><th class="p-3 text-start">{{ __('پارچە') }}</th><th class="p-3 text-center">{{ __('ژمارە') }}</th><th class="p-3 text-end">{{ __('نرخ') }}</th></tr></thead>
            <tbody>
                @foreach ($po->lines as $l)
                    <tr class="border-t border-slate-100 dark:border-slate-800">
                        <td class="p-3"><div class="font-semibold">{{ $l->part?->name }}</div><div class="font-mono text-xs text-slate-500">{{ $l->part?->oem_number ?: $l->part?->sku }} @if ($l->part?->brand) · {{ $l->part->brand }} @endif</div></td>
                        <td class="p-3 text-center text-lg font-black">{{ (float) $l->ordered_quantity }}</td>
                        <td class="p-3 text-end">{{ $money($l->unit_cost) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr class="border-t-2 border-slate-200 dark:border-slate-700"><td colspan="2" class="p-3 font-bold">{{ __('کۆی گشتی') }}</td><td class="p-3 text-end text-lg font-black">{{ $money($po->total_amount) }} {{ __('د.ع') }}</td></tr></tfoot>
        </table>
    </div>

    @if ($po->notes) <div class="rounded-2xl bg-amber-50 p-4 text-sm text-amber-800 dark:bg-amber-950/40 dark:text-amber-300">📝 {{ $po->notes }}</div> @endif

    @if ($po->supplier_confirmed_at)
        <div class="rounded-3xl border-2 border-emerald-400 bg-emerald-50 p-6 text-center dark:bg-emerald-950/40">
            <div class="text-4xl">✅</div>
            <div class="mt-2 text-lg font-black text-emerald-700 dark:text-emerald-300">{{ __('سوپاس! فەرمانەکە پشتڕاستکرایەوە.') }}</div>
            <div class="text-sm text-slate-600 dark:text-slate-300">{{ __('ڕێکەوتی گەیاندن') }}: <b>{{ $po->expected_at?->format('Y-m-d') }}</b></div>
            @if ($po->supplier_note) <div class="mt-1 text-sm text-slate-500">📝 {{ $po->supplier_note }}</div> @endif
        </div>
    @elseif ($po->status === 'ordered')
        <form wire:submit="confirm" class="space-y-3 rounded-3xl bg-white p-6 shadow-sm dark:bg-slate-900">
            <div class="font-bold">📦 {{ __('کەی دەیگەیەنن؟') }}</div>
            <input type="date" wire:model="deliveryDate" min="{{ today()->toDateString() }}" class="w-full rounded-xl border border-slate-300 px-3 py-3 text-lg dark:border-slate-700 dark:bg-slate-800">
            @error('deliveryDate') <div class="text-sm text-rose-600">{{ $message }}</div> @enderror
            <textarea wire:model="note" rows="2" placeholder="{{ __('تێبینی (بۆ نموونە: پارچەیەک نییە، جێگرەوە هەیە ...)') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"></textarea>
            <button type="submit" class="w-full rounded-2xl bg-emerald-600 py-4 text-lg font-black text-white shadow hover:bg-emerald-700">✅ {{ __('پشتڕاستکردنەوەی فەرمان') }}</button>
        </form>
    @endif
</div>
