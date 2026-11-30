@php
    $input = 'w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800';
    $money = fn ($v) => number_format((float) $v);
    $open = in_array($po->status, ['ordered', 'partial'], true);
@endphp

<div class="mx-auto max-w-5xl space-y-5">
    <div>
        <a href="{{ route('inventory.purchase-orders', ['open' => $po->id]) }}" class="text-sm text-slate-500 hover:text-blue-600">← {{ __('فەرمانەکانی کڕین') }}</a>
        <h1 class="mt-1 text-2xl font-bold">📥 {{ __('وەرگرتنی بار') }} · <span class="font-mono">{{ $po->po_number }}</span></h1>
        <p class="text-sm text-slate-500">🚚 {{ $po->supplier?->name }} · {{ __('چاوەڕوانکراو') }} {{ $po->expected_at?->format('Y-m-d') }}
            @if ($po->isLate()) <span class="font-bold text-rose-600">⏰ {{ __('دواکەوتووە') }}</span> @else <span class="font-bold text-emerald-600">✅ {{ __('لە کاتی خۆیدا') }}</span> @endif
        </p>
    </div>

    @if (! $open)
        <div class="rounded-2xl bg-slate-100 p-5 text-center text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ __('ئەم فەرمانە ئێستا وەرناگیرێت') }} ({{ $po->statusLabel() }})</div>
    @else
        <div class="rounded-2xl bg-blue-50 p-4 text-sm text-blue-800 dark:bg-blue-950/40 dark:text-blue-300">
            🔍 {{ __('هەر پارچەیەک بپشکنە: چەند گەیشت؟ چەندی شکاو یان هەڵەیە؟ تەنها پارچەی باش دەچێتە کۆگا.') }}
        </div>

        <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
            <table class="w-full min-w-[820px] text-sm">
                <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                    <tr><th class="p-3 text-start">{{ __('پارچە') }}</th><th class="p-3">{{ __('ماوە') }}</th><th class="p-3">📦 {{ __('گەیشتوو') }}</th><th class="p-3">❌ {{ __('ڕەتکراو') }}</th><th class="p-3">{{ __('هۆکار') }}</th><th class="p-3">💲 {{ __('نرخی یەکە') }}</th><th class="p-3 text-end">✅ {{ __('قبووڵ') }}</th></tr>
                </thead>
                <tbody>
                    @foreach ($po->lines as $l)
                        @php
                            $remaining = max(0, (float) $l->ordered_quantity - (float) $l->received_quantity);
                            $row = $lines[$l->id] ?? ['received' => 0, 'rejected' => 0, 'cost' => 0, 'reason' => ''];
                            $accepted = max(0, (float) ($row['received'] ?: 0) - (float) ($row['rejected'] ?: 0));
                            $priceUp = (float) ($row['cost'] ?: 0) > (float) $l->unit_cost;
                        @endphp
                        <tr class="border-t border-slate-100 dark:border-slate-800" wire:key="rl-{{ $l->id }}">
                            <td class="p-3"><div class="font-semibold">{{ $l->part?->name }}</div><div class="font-mono text-xs text-slate-500">{{ $l->part?->sku }}</div></td>
                            <td class="p-3 text-center font-bold">{{ $remaining }}</td>
                            <td class="p-3"><input type="number" min="0" wire:model.live.debounce.300ms="lines.{{ $l->id }}.received" class="{{ $input }} w-20" @disabled($remaining <= 0)></td>
                            <td class="p-3"><input type="number" min="0" wire:model.live.debounce.300ms="lines.{{ $l->id }}.rejected" class="{{ $input }} w-20 {{ (float) ($row['rejected'] ?: 0) > 0 ? 'border-rose-400 bg-rose-50 dark:bg-rose-950/40' : '' }}" @disabled($remaining <= 0)></td>
                            <td class="p-3">
                                @if ((float) ($row['rejected'] ?: 0) > 0)
                                    <select wire:model="lines.{{ $l->id }}.reason" class="{{ $input }}">
                                        <option value="">— {{ __('هۆکار') }} —</option>
                                        @foreach (\App\Models\GoodsReceiptLine::REJECT_REASONS as $k => $v) <option value="{{ $k }}">{{ __($v) }}</option> @endforeach
                                    </select>
                                @else
                                    <span class="text-xs text-slate-300">—</span>
                                @endif
                            </td>
                            <td class="p-3">
                                <input type="number" min="0" wire:model.live.debounce.400ms="lines.{{ $l->id }}.cost" class="{{ $input }} w-28 {{ $priceUp ? 'border-amber-400' : '' }}">
                                @if ($priceUp) <div class="text-[11px] font-bold text-amber-600">⬆️ {{ __('گرانتر لە فەرمان') }} ({{ $money($l->unit_cost) }})</div> @endif
                            </td>
                            <td class="p-3 text-end text-lg font-black {{ $accepted > $remaining ? 'text-rose-600' : 'text-emerald-600' }}">{{ $accepted }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 sm:grid-cols-2 dark:border-slate-800 dark:bg-slate-900">
            <div><label class="text-xs text-slate-500">🧾 {{ __('ژمارەی پسوولەی دابینکەر') }}</label><input type="text" wire:model="supplierInvoiceNo" dir="ltr" class="{{ $input }}"></div>
            <div>
                <label class="text-xs text-slate-500">⭐ {{ __('هەڵسەنگاندنی ئەم بارە') }}</label>
                <div class="mt-1 flex gap-1 text-2xl">
                    @for ($i = 1; $i <= 5; $i++)
                        <button type="button" wire:click="rate({{ $i }})" class="{{ $i <= $rating ? 'text-amber-400' : 'text-slate-300 dark:text-slate-600' }} hover:scale-110">★</button>
                    @endfor
                </div>
            </div>
            <textarea wire:model="notes" rows="2" placeholder="📝 {{ __('تێبینی') }}" class="{{ $input }} sm:col-span-2"></textarea>
            <div class="flex items-center gap-3 sm:col-span-2">
                <div>{{ __('بەهای قبووڵکراو') }}: <b class="text-xl">{{ $money($value) }}</b> {{ __('د.ع') }}</div>
                <button type="button" wire:click="submit" wire:loading.attr="disabled" class="ms-auto rounded-xl bg-emerald-600 px-6 py-3 font-black text-white shadow hover:bg-emerald-700">📥 {{ __('تۆمارکردن و خستنە کۆگا') }}</button>
            </div>
        </div>
    @endif

    @if ($po->receipts->isNotEmpty())
        <div class="rounded-2xl border border-slate-200 bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
            <div class="mb-2 font-bold">🗂️ {{ __('بارە وەرگیراوەکان') }}</div>
            @foreach ($po->receipts as $grn)
                <div class="border-t border-slate-100 py-2 text-sm dark:border-slate-800">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-mono font-bold">{{ $grn->grn_number }}</span><span class="text-xs text-slate-500">{{ $grn->created_at->format('Y-m-d H:i') }} · {{ $grn->receiver?->name }}</span>
                        @if ($grn->rating) <span class="text-amber-400">{{ str_repeat('★', $grn->rating) }}</span> @endif
                        <span class="{{ $grn->on_time ? 'text-emerald-600' : 'text-rose-600' }} text-xs font-bold">{{ $grn->on_time ? __('لە کاتی خۆیدا') : __('دواکەوت') }}</span>
                        <b class="ms-auto">{{ $money($grn->total_value) }}</b></div>
                    @foreach ($grn->lines as $gl)
                        <div class="text-xs text-slate-500">• {{ $gl->part?->name }}: ✅ {{ (float) $gl->accepted_qty }} @if ((float) $gl->rejected_qty > 0) · <span class="text-rose-600">❌ {{ (float) $gl->rejected_qty }} ({{ $gl->reject_reason }})</span> @endif</div>
                    @endforeach
                </div>
            @endforeach
        </div>
    @endif
</div>
