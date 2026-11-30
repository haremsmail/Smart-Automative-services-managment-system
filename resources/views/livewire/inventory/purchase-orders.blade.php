@php
    $tone = ['draft' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300', 'ordered' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300', 'partial' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300', 'received' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300', 'cancelled' => 'bg-rose-100 text-rose-700'];
    $money = fn ($v) => number_format((float) $v);
@endphp

<div class="mx-auto max-w-5xl space-y-6" wire:poll.30s x-data x-on:open-url.window="window.open($event.detail.url, '_blank', 'noopener')">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🛒 {{ __('فەرمانەکانی کڕین') }}</h1>
            <p class="text-sm text-slate-500">{{ __('ڕەشنووس ← نێردرا ← دابینکەر پشتڕاستی دەکاتەوە ← وەرگرتنی بار بە پشکنین') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('purchasing.manage')
                <a href="{{ route('procurement.orders.create') }}" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">➕ {{ __('فەرمانی نوێ') }}</a>
            @endcan
            <a href="{{ route('inventory.reorder') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">📈 {{ __('داواکردنی خۆکار') }}</a>
            <a href="{{ route('procurement.dashboard') }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">🚚 {{ __('داشبۆردی کڕین') }}</a>
        </div>
    </div>

    <div class="flex flex-wrap gap-1.5">
        @foreach (['' => 'هەمووی'] + \App\Models\PurchaseOrder::STATUSES + ['late' => '⏰ دواکەوتوو'] as $k => $v)
            <button type="button" wire:click="$set('status', '{{ $k }}')" @class(['rounded-full px-3 py-1 text-xs font-bold', 'bg-blue-600 text-white' => $status === $k, 'bg-slate-100 dark:bg-slate-800' => $status !== $k])>{{ __($v) }}</button>
        @endforeach
    </div>

    <div class="space-y-3">
        @forelse ($orders as $po)
            <div class="overflow-hidden rounded-2xl border bg-white shadow-sm dark:bg-slate-900 {{ $po->isLate() ? 'border-rose-300 dark:border-rose-800' : 'border-slate-200 dark:border-slate-800' }}" wire:key="po-{{ $po->id }}">
                <button type="button" wire:click="toggle({{ $po->id }})" class="flex w-full flex-wrap items-center gap-3 p-4 text-start hover:bg-slate-50 dark:hover:bg-slate-800/50">
                    <span class="font-mono font-black text-blue-600">{{ $po->po_number }}</span>
                    <span class="rounded-full px-2.5 py-0.5 text-xs font-bold {{ $tone[$po->status] ?? '' }}">{{ $po->statusLabel() }}</span>
                    @if ($po->is_auto) <span class="rounded-full bg-indigo-100 px-2 py-0.5 text-[11px] font-bold text-indigo-700" title="{{ __('دروستکراو بە داواکردنی خۆکار') }}">🤖</span> @endif
                    @if ($po->isLate()) <span class="rounded-full bg-rose-600 px-2 py-0.5 text-[11px] font-bold text-white">⏰ {{ __('دواکەوتوو') }}</span> @endif
                    @if ($po->supplier_confirmed_at) <span class="text-xs font-bold text-emerald-600">✅ {{ __('پشتڕاستکرایەوە') }}</span>
                    @elseif ($po->supplier_viewed_at) <span class="text-xs font-bold text-blue-600">👁️ {{ __('بینرا') }}</span> @endif
                    <span class="text-sm">🚚 {{ $po->supplier?->name }}</span>
                    <span class="text-xs text-slate-500">{{ $po->lines->count() }} {{ __('پارچە') }} · {{ __('چاوەڕوانکراو') }} {{ $po->expected_at?->format('Y-m-d') }}</span>
                    <span class="ms-auto font-bold">{{ $money($po->total_amount) }} {{ __('د.ع') }}</span>
                </button>
                @if ($open === $po->id)
                    <div class="space-y-3 border-t border-slate-100 p-4 dark:border-slate-800">
                        @if ($po->supplier_note) <div class="rounded-xl bg-blue-50 p-3 text-sm text-blue-800 dark:bg-blue-950/40 dark:text-blue-300">💬 {{ __('تێبینی دابینکەر') }}: {{ $po->supplier_note }}</div> @endif
                        <table class="w-full text-sm">
                            <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">{{ __('پارچە') }}</th><th class="p-2 text-start">{{ __('داواکراو') }}</th><th class="p-2 text-start">{{ __('گەیشتوو') }}</th><th class="p-2 text-start">{{ __('نرخ') }}</th><th class="p-2 text-end">{{ __('کۆ') }}</th></tr></thead>
                            <tbody>
                                @foreach ($po->lines as $l)
                                    <tr class="border-t border-slate-100 dark:border-slate-800">
                                        <td class="p-2">{{ $l->part?->name }} <span class="font-mono text-xs text-slate-500">{{ $l->part?->sku }}</span></td>
                                        <td class="p-2">{{ (float) $l->ordered_quantity }}</td>
                                        <td class="p-2 {{ (float) $l->received_quantity >= (float) $l->ordered_quantity ? 'font-bold text-emerald-600' : '' }}">{{ (float) $l->received_quantity }}</td>
                                        <td class="p-2 text-xs">{{ $money($l->unit_cost) }}</td>
                                        <td class="p-2 text-end text-xs">{{ $money($l->subtotal) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                        @if ($po->notes) <div class="whitespace-pre-line text-xs text-slate-500">📝 {{ $po->notes }}</div> @endif
                        <div class="text-[11px] text-slate-400">{{ __('دروستکەر') }}: {{ $po->creator?->name ?? '🤖 '.__('سیستەم') }} · {{ $po->created_at->format('Y-m-d H:i') }}</div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($po->status === 'draft')
                                @can('purchasing.manage')
                                    <button type="button" wire:click="send({{ $po->id }})" class="rounded-xl bg-blue-600 px-4 py-2 text-sm font-bold text-white">📤 {{ __('ناردن بۆ دابینکەر') }} {{ $po->supplier?->phone ? '(WhatsApp)' : '' }}</button>
                                    <a href="{{ route('procurement.orders.edit', $po) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">✏️ {{ __('دەستکاری') }}</a>
                                @endcan
                            @endif
                            @if (in_array($po->status, ['ordered', 'partial'], true))
                                @can('inventory.manage')
                                    <a href="{{ route('procurement.orders.receive', $po) }}" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white">📥 {{ __('وەرگرتنی بار') }}</a>
                                @endcan
                                @if ($po->supplier?->phone && $po->public_token)
                                    <a href="https://wa.me/{{ \App\Services\EstimateService::internationalPhone($po->supplier->phone) }}?text={{ rawurlencode($proc->whatsappText($po)) }}" target="_blank" rel="noopener" class="rounded-xl bg-green-600 px-4 py-2 text-sm font-bold text-white">💬 {{ __('دووبارە ناردن') }}</a>
                                @endif
                                @if ($po->public_token)
                                    <a href="{{ route('po.public', $po->public_token) }}" target="_blank" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">🔗 {{ __('لینکی دابینکەر') }}</a>
                                @endif
                            @endif
                            <a href="{{ route('procurement.suppliers.show', $po->supplier_id) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">⭐ {{ __('دابینکەر') }}</a>
                            @if (in_array($po->status, ['draft', 'ordered'], true))
                                @can('purchasing.manage')
                                    <div class="ms-auto flex gap-2">
                                        <input type="text" wire:model="cancelReason" placeholder="{{ __('هۆکاری هەڵوەشاندنەوە') }}" class="w-44 rounded-lg border border-slate-300 px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800">
                                        <button type="button" wire:click="cancel({{ $po->id }})" wire:confirm="{{ __('دڵنیایت؟') }}" class="rounded-xl bg-rose-100 px-3 py-2 text-xs font-bold text-rose-700">❌ {{ __('هەڵوەشاندنەوە') }}</button>
                                    </div>
                                @endcan
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 p-12 text-center text-slate-500 dark:border-slate-700">{{ __('هێشتا هیچ فەرمانێکی کڕین نییە.') }}</div>
        @endforelse
    </div>
</div>
