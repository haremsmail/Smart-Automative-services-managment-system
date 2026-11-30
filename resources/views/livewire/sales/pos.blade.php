@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $money = fn ($v) => number_format((float) $v);
@endphp

<div class="space-y-4"
     x-data
     x-on:keydown.window.f2.prevent="$refs.search?.focus()"
     x-on:keydown.window.f9.prevent="$wire.openPay()"
     x-on:keydown.window.escape="$wire.set('showPay', false)">

    @if (! $session)
        {{-- 🗄️ کردنەوەی سندوق --}}
        <div class="mx-auto max-w-md rounded-3xl border border-slate-200 bg-white p-8 text-center shadow-sm dark:border-slate-800 dark:bg-slate-900">
            <div class="text-5xl">🗄️</div>
            <h1 class="mt-3 text-2xl font-black">{{ __('سندوق داخراوە') }}</h1>
            <p class="mt-1 text-sm text-slate-500">{{ __('بۆ دەستپێکردنی فرۆشتن، پارەی ناو سندوق بژمێرە و بینووسە.') }}</p>
            <form wire:submit="openSession" class="mt-6 space-y-3 text-start">
                <label class="text-xs font-semibold text-slate-500">{{ __('پارەی سەرەتا (د.ع)') }}</label>
                <input type="number" min="0" step="250" wire:model="openingCash" dir="ltr" class="{{ $input }} text-center text-2xl font-black">
                @error('openingCash') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                <button type="submit" class="w-full rounded-xl bg-blue-600 py-3 text-lg font-bold text-white hover:bg-blue-700">🔓 {{ __('کردنەوەی سندوق') }}</button>
            </form>
        </div>
    @else
        {{-- 📊 شریتی سەرەوە --}}
        <div class="flex flex-wrap items-center gap-3 rounded-2xl bg-gradient-to-l from-slate-900 to-blue-900 px-5 py-3 text-white shadow">
            <div class="text-lg font-black">⚡ {{ __('فرۆشتنی خێرا') }}</div>
            <span class="rounded-full bg-emerald-500/20 px-2.5 py-0.5 text-xs font-bold text-emerald-300">● {{ __('سندوق کراوەیە') }} · {{ $session->opened_at->format('H:i') }}</span>
            <div class="ms-auto flex flex-wrap items-center gap-4 text-sm">
                <span>🧾 {{ $sessionCount }}</span>
                <span>💰 {{ $money($sessionSales) }}</span>
                <span>💵 {{ __('لە سندوق') }}: <b>{{ $money($expectedCash) }}</b></span>
                <span class="hidden text-xs text-slate-300 lg:inline">⌨️ F2 {{ __('گەڕان') }} · F9 {{ __('پارەدان') }}</span>
                <button type="button" wire:click="$set('showClose', true)" class="rounded-lg bg-white/10 px-3 py-1.5 text-xs font-bold hover:bg-white/20">🔒 {{ __('داخستنی سندوق') }}</button>
            </div>
        </div>

        @if ($lastInvoice)
            {{-- ✅ دوایین فرۆشتن --}}
            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-emerald-300 bg-emerald-50 px-5 py-3 dark:border-emerald-800 dark:bg-emerald-950/40">
                <span class="text-2xl">✅</span>
                <div>
                    <div class="font-bold">{{ __('فرۆشرا') }}: <span class="font-mono">{{ $lastInvoice->invoice_number }}</span> · {{ $money($lastInvoice->grand_total) }} {{ __('د.ع') }}</div>
                    @php $lastChange = (float) $lastInvoice->payments()->sum('change_given'); @endphp
                    @if ($lastChange > 0)
                        <div class="text-lg font-black text-emerald-700 dark:text-emerald-300">💵 {{ __('گەڕاندنەوەی پارە') }}: {{ $money($lastChange) }} {{ __('د.ع') }}</div>
                    @endif
                </div>
                <div class="ms-auto flex flex-wrap gap-2">
                    <a href="{{ route('receipt.show', $lastInvoice->public_token) }}?print=1" target="_blank" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-bold text-white dark:bg-white dark:text-slate-900">🖨️ {{ __('چاپکردن') }}</a>
                    <a href="https://wa.me/{{ $lastInvoice->customer?->phone ? \App\Services\EstimateService::internationalPhone($lastInvoice->customer->whatsapp ?: $lastInvoice->customer->phone) : '' }}?text={{ rawurlencode(__('پسوولەکەت').' '.$lastInvoice->invoice_number.': '.route('receipt.show', $lastInvoice->public_token)) }}" target="_blank" rel="noopener" class="rounded-xl bg-green-600 px-4 py-2 text-sm font-bold text-white">💬 {{ __('پسوولەی ئەلیکترۆنی') }}</a>
                    <a href="{{ route('sales.invoices.show', $lastInvoice) }}" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">{{ __('وردەکاری') }}</a>
                </div>
            </div>
        @endif

        <div class="grid gap-4 lg:grid-cols-5">
            {{-- 🔎 کاڵاکان --}}
            <div class="space-y-3 lg:col-span-3">
                <div class="flex gap-2">
                    <div class="relative flex-1">
                        <input x-ref="search" type="text" wire:model.live.debounce.250ms="search" wire:keydown.enter.prevent="scan" autofocus
                               placeholder="🔎 {{ __('ناو، SKU، OEM یان سکانی بارکۆد ...') }}" class="{{ $input }} py-3 text-base">
                    </div>
                    <div class="flex rounded-xl border border-slate-300 p-1 dark:border-slate-700">
                        <button type="button" wire:click="$set('tab', 'parts')" @class(['rounded-lg px-3 text-sm font-bold', 'bg-blue-600 text-white' => $tab === 'parts'])>📦 {{ __('پارچە') }}</button>
                        <button type="button" wire:click="$set('tab', 'services')" @class(['rounded-lg px-3 text-sm font-bold', 'bg-blue-600 text-white' => $tab === 'services'])>🔧 {{ __('خزمەتگوزاری') }}</button>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 xl:grid-cols-4">
                    @foreach ($parts as $p)
                        @php $stock = (float) $p->stock; @endphp
                        <button type="button" wire:key="p-{{ $p->id }}" wire:click="add('part', {{ $p->id }})" @disabled($stock <= 0)
                                class="group flex flex-col rounded-2xl border border-slate-200 bg-white p-3 text-start shadow-sm transition hover:-translate-y-0.5 hover:border-blue-400 hover:shadow-md disabled:cursor-not-allowed disabled:opacity-40 dark:border-slate-800 dark:bg-slate-900">
                            <div class="line-clamp-2 text-sm font-bold leading-snug">{{ $p->name }}</div>
                            <div class="mt-0.5 font-mono text-[11px] text-slate-500">{{ $p->sku }}</div>
                            <div class="mt-auto flex items-end justify-between pt-2">
                                <span class="font-black text-blue-600">{{ $money($p->priceFor($customer)) }}</span>
                                <span @class(['rounded-full px-2 py-0.5 text-[11px] font-bold', 'bg-rose-100 text-rose-700' => $stock <= 0, 'bg-amber-100 text-amber-700' => $stock > 0 && $stock <= (float) $p->min_stock_level, 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300' => $stock > (float) $p->min_stock_level])>{{ $stock + 0 }}</span>
                            </div>
                        </button>
                    @endforeach
                    @foreach ($services as $s)
                        <button type="button" wire:key="s-{{ $s->id }}" wire:click="add('service', {{ $s->id }})"
                                class="flex flex-col rounded-2xl border border-slate-200 bg-white p-3 text-start shadow-sm transition hover:-translate-y-0.5 hover:border-indigo-400 hover:shadow-md dark:border-slate-800 dark:bg-slate-900">
                            <div class="text-sm font-bold">🔧 {{ $s->name }}</div>
                            <div class="mt-0.5 text-[11px] text-slate-500">{{ (float) $s->standard_hours }} {{ __('کاتژمێر') }}</div>
                            <div class="mt-auto pt-2 font-black text-indigo-600">{{ $money(app(\App\Services\SalesService::class)->servicePriceFor($s, $customer)) }}</div>
                        </button>
                    @endforeach
                    @if ($parts->isEmpty() && $services->isEmpty())
                        <div class="col-span-full rounded-2xl border border-dashed border-slate-300 p-10 text-center text-slate-500 dark:border-slate-700">{{ __('هیچ ئەنجامێک نییە.') }}</div>
                    @endif
                </div>
            </div>

            {{-- 🛒 سەبەتە --}}
            <div class="lg:col-span-2">
                <div class="sticky top-20 flex flex-col rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
                    {{-- 👤 کڕیار --}}
                    <div class="border-b border-slate-100 p-4 dark:border-slate-800">
                        @if ($customer)
                            <div class="flex items-start gap-3">
                                <div class="flex h-10 w-10 items-center justify-center rounded-full {{ $customer->isCompany() ? 'bg-indigo-100 text-indigo-700' : 'bg-slate-100 text-slate-600' }} text-lg">{{ $customer->isCompany() ? '🏢' : '👤' }}</div>
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold">{{ $customer->full_name }}
                                        @if ($customer->isCompany()) <span class="rounded-full bg-indigo-600 px-2 py-0.5 text-[10px] font-bold text-white">{{ __('کۆمەڵ') }}</span> @endif
                                        @if ((float) $customer->discount_percent > 0) <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">-{{ (float) $customer->discount_percent }}%</span> @endif
                                    </div>
                                    <div class="text-xs text-slate-500" dir="ltr">{{ $customer->phone }}</div>
                                    @if ((float) $customer->credit_limit > 0 || $customerBalance > 0)
                                        <div class="mt-1 text-xs">💳 {{ __('قەرز') }}: <b class="{{ $customerBalance > 0 ? 'text-rose-600' : '' }}">{{ $money($customerBalance) }}</b> · {{ __('ماوەی ڕێگەپێدراو') }}: <b class="text-emerald-600">{{ $money($customerCredit) }}</b></div>
                                    @endif
                                </div>
                                <button type="button" wire:click="clearCustomer" class="text-slate-400 hover:text-rose-600">✕</button>
                            </div>
                        @else
                            <div class="relative">
                                <input type="text" wire:model.live.debounce.300ms="customerSearch" placeholder="👤 {{ __('کڕیاری ڕێبوار — یان بگەڕێ بە ناو/مۆبایل') }}" class="{{ $input }}">
                                @if ($customerResults->isNotEmpty())
                                    <div class="absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl dark:border-slate-700 dark:bg-slate-800">
                                        @foreach ($customerResults as $c)
                                            <button type="button" wire:click="pickCustomer({{ $c->id }})" class="flex w-full items-center gap-2 px-3 py-2 text-start text-sm hover:bg-blue-50 dark:hover:bg-slate-700">
                                                <span>{{ $c->isCompany() ? '🏢' : '👤' }}</span><span class="font-semibold">{{ $c->full_name }}</span><span class="ms-auto text-xs text-slate-500" dir="ltr">{{ $c->phone }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>

                    {{-- دێڕەکان --}}
                    <div class="max-h-[46vh] flex-1 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800">
                        @forelse ($rows as $r)
                            <div class="flex items-center gap-2 px-4 py-2.5" wire:key="row-{{ $r['key'] }}">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">{{ $r['description'] }}</div>
                                    <div class="text-xs text-slate-500">
                                        {{ $money($r['unit_price']) }}
                                        @if ($r['list_price'] > $r['unit_price']) <s class="text-slate-400">{{ $money($r['list_price']) }}</s> @endif
                                    </div>
                                </div>
                                <div class="flex items-center rounded-lg border border-slate-200 dark:border-slate-700">
                                    <button type="button" wire:click="inc('{{ $r['key'] }}', -1)" class="px-2 py-1 font-bold">−</button>
                                    <input type="number" min="0" step="1" value="{{ $r['qty'] + 0 }}" wire:change="setQty('{{ $r['key'] }}', $event.target.value)" class="w-12 border-0 bg-transparent p-0 text-center text-sm font-bold">
                                    <button type="button" wire:click="inc('{{ $r['key'] }}', 1)" class="px-2 py-1 font-bold">+</button>
                                </div>
                                <div class="w-20 text-end text-sm font-bold">{{ $money($r['qty'] * $r['unit_price']) }}</div>
                                <button type="button" wire:click="remove('{{ $r['key'] }}')" class="text-slate-300 hover:text-rose-600">🗑</button>
                            </div>
                        @empty
                            <div class="p-10 text-center text-sm text-slate-400">🛒 {{ __('سەبەتە بەتاڵە. کاڵایەک هەڵبژێرە یان بارکۆد سکان بکە.') }}</div>
                        @endforelse
                    </div>

                    {{-- کۆی گشتی --}}
                    <div class="space-y-1.5 border-t border-slate-100 p-4 text-sm dark:border-slate-800">
                        <div class="flex justify-between"><span class="text-slate-500">{{ __('کۆی سەرەتایی') }}</span><span>{{ $money($totals['subtotal']) }}</span></div>
                        @if ($canDiscount)
                            <div class="flex items-center justify-between gap-2"><span class="text-slate-500">{{ __('داشکاندن') }}</span><input type="number" min="0" wire:model.live.debounce.400ms="discount" placeholder="0" class="w-28 rounded-lg border border-slate-300 px-2 py-1 text-end text-sm dark:border-slate-700 dark:bg-slate-800"></div>
                        @endif
                        @if ($totals['tax'] > 0)
                            <div class="flex justify-between"><span class="text-slate-500">{{ __('باج') }}</span><span>{{ $money($totals['tax']) }}</span></div>
                        @endif
                        @if ($totals['savings'] > 0)
                            <div class="flex justify-between text-emerald-600"><span>🎁 {{ __('سوودی کڕیار') }}</span><span>{{ $money($totals['savings']) }}</span></div>
                        @endif
                        <div class="flex items-end justify-between pt-2"><span class="font-bold">{{ __('کۆی گشتی') }}</span><span class="text-3xl font-black text-blue-600">{{ $money($totals['total']) }} <span class="text-sm">{{ __('د.ع') }}</span></span></div>
                        <div class="grid grid-cols-3 gap-2 pt-2">
                            <button type="button" wire:click="clearCart" wire:confirm="{{ __('سەبەتە بەتاڵ بکرێتەوە؟') }}" class="rounded-xl border border-slate-300 py-3 text-sm font-semibold dark:border-slate-700">✕ {{ __('بەتاڵکردن') }}</button>
                            <button type="button" wire:click="openPay" @disabled(! $rows->count()) class="col-span-2 rounded-xl bg-emerald-600 py-3 text-lg font-black text-white shadow hover:bg-emerald-700 disabled:opacity-40">💳 {{ __('پارەدان') }} (F9)</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        {{-- 💳 پەنجەرەی پارەدان --}}
        @if ($showPay)
            <div class="fixed inset-0 z-50 flex items-end justify-center bg-slate-900/60 p-4 sm:items-center" wire:click.self="$set('showPay', false)">
                <div class="max-h-[92vh] w-full max-w-2xl overflow-y-auto rounded-3xl bg-white p-6 shadow-2xl dark:bg-slate-900">
                    <div class="flex items-center justify-between">
                        <h2 class="text-xl font-black">💳 {{ __('پارەدان') }}</h2>
                        <button type="button" wire:click="$set('showPay', false)" class="text-2xl text-slate-400">✕</button>
                    </div>

                    <div class="mt-4 grid grid-cols-3 gap-3 text-center">
                        <div class="rounded-2xl bg-slate-100 p-3 dark:bg-slate-800"><div class="text-xs text-slate-500">{{ __('کۆی گشتی') }}</div><div class="text-xl font-black">{{ $money($totals['total']) }}</div></div>
                        <div class="rounded-2xl bg-emerald-50 p-3 dark:bg-emerald-950/40"><div class="text-xs text-slate-500">{{ __('دراو') }}</div><div class="text-xl font-black text-emerald-600">{{ $money($paid) }}</div></div>
                        <div @class(['rounded-2xl p-3', 'bg-rose-50 dark:bg-rose-950/40' => $remaining > 0, 'bg-slate-100 dark:bg-slate-800' => $remaining <= 0])><div class="text-xs text-slate-500">{{ $remaining > 0 ? __('ماوە') : __('تەواو') }}</div><div class="text-xl font-black {{ $remaining > 0 ? 'text-rose-600' : '' }}">{{ $money(max(0, $remaining)) }}</div></div>
                    </div>

                    {{-- 💵 کاش --}}
                    <div class="mt-5 rounded-2xl border border-slate-200 p-4 dark:border-slate-700">
                        <div class="flex items-center justify-between"><div class="font-bold">💵 {{ __('کاش') }}</div><button type="button" wire:click="payAll('cash')" class="text-xs font-bold text-blue-600">💯 {{ __('هەمووی') }}</button></div>
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach ([5000, 10000, 25000, 50000, 100000] as $note)
                                <button type="button" wire:click="tender({{ $note }})" class="rounded-lg bg-slate-100 px-3 py-1.5 text-sm font-bold hover:bg-emerald-100 dark:bg-slate-800">{{ $money($note) }}</button>
                            @endforeach
                        </div>
                        <div class="mt-3 grid grid-cols-2 gap-3">
                            <div><label class="text-xs text-slate-500">{{ __('بڕی پارەدان') }}</label><input type="number" min="0" wire:model.live.debounce.300ms="pay.cash.amount" dir="ltr" class="{{ $input }} text-lg font-bold"></div>
                            <div><label class="text-xs text-slate-500">{{ __('پارەی وەرگیراو لە کڕیار') }}</label><input type="number" min="0" wire:model.live.debounce.300ms="pay.cash.tendered" dir="ltr" class="{{ $input }} text-lg font-bold"></div>
                        </div>
                        @if ($change > 0)
                            <div class="mt-3 rounded-xl bg-emerald-600 p-3 text-center text-white"><div class="text-xs">{{ __('گەڕاندنەوەی پارە بۆ کڕیار') }}</div><div class="text-3xl font-black">{{ $money($change) }} {{ __('د.ع') }}</div></div>
                        @endif
                    </div>

                    {{-- 💳 کارت و ئەلیکترۆنی --}}
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        @foreach (\App\Models\Payment::METHODS as $key => $m)
                            @continue($key === 'cash')
                            <div class="rounded-2xl border border-slate-200 p-3 dark:border-slate-700">
                                <div class="flex items-center justify-between"><div class="text-sm font-bold">{{ $m['icon'] }} {{ __($m['label']) }}</div><button type="button" wire:click="payAll('{{ $key }}')" class="text-xs font-bold text-blue-600">💯</button></div>
                                <div class="mt-2 flex gap-2">
                                    <input type="number" min="0" wire:model.live.debounce.300ms="pay.{{ $key }}.amount" placeholder="{{ __('بڕ') }}" dir="ltr" class="{{ $input }}">
                                    <input type="text" wire:model="pay.{{ $key }}.ref" placeholder="{{ __('ژمارەی مامەڵە') }}" dir="ltr" class="{{ $input }}">
                                </div>
                            </div>
                        @endforeach
                    </div>

                    @if ($remaining > 0)
                        <div @class(['mt-4 rounded-xl p-3 text-sm', 'bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300' => $customer, 'bg-rose-50 text-rose-700 dark:bg-rose-950/40' => ! $customer])>
                            @if ($customer)
                                💳 {{ __('ماوەی :amount د.ع وەک قەرز لەسەر :name تۆمار دەکرێت.', ['amount' => $money($remaining), 'name' => $customer->full_name]) }}
                                ({{ __('ماوەی ڕێگەپێدراو') }}: {{ $money($customerCredit) }})
                            @else
                                ⚠️ {{ __('کڕیاری ڕێبوار دەبێت هەمووی بدات. بۆ قەرز، کڕیار هەڵبژێرە.') }}
                            @endif
                        </div>
                    @endif

                    <input type="text" wire:model="notes" placeholder="📝 {{ __('تێبینی (ئارەزوومەندانە)') }}" class="{{ $input }} mt-4">

                    <button type="button" wire:click="checkout" wire:loading.attr="disabled" class="mt-4 w-full rounded-2xl bg-emerald-600 py-4 text-xl font-black text-white shadow-lg hover:bg-emerald-700 disabled:opacity-50">
                        <span wire:loading.remove wire:target="checkout">✅ {{ __('تەواوکردنی فرۆشتن') }}</span>
                        <span wire:loading wire:target="checkout">⏳ ...</span>
                    </button>
                </div>
            </div>
        @endif

        {{-- 🔒 داخستنی سندوق --}}
        @if ($showClose)
            <div class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4" wire:click.self="$set('showClose', false)">
                <form wire:submit="closeSession" class="w-full max-w-md space-y-4 rounded-3xl bg-white p-6 shadow-2xl dark:bg-slate-900">
                    <h2 class="text-xl font-black">🔒 {{ __('داخستنی سندوق (Z-Report)') }}</h2>
                    <p class="text-sm text-slate-500">{{ __('پارەی ناو سندوق بژمێرە. سیستەم بەراوردی دەکات بەوەی کە دەبێت هەبێت.') }}</p>
                    <div><label class="text-xs text-slate-500">{{ __('پارەی ژمێردراو (د.ع)') }}</label><input type="number" min="0" wire:model="counted" dir="ltr" class="{{ $input }} text-center text-2xl font-black">@error('counted') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                    <div><label class="text-xs text-slate-500">{{ __('تێبینی (پێویستە ئەگەر جیاوازی هەبێت)') }}</label><textarea wire:model="closeNotes" rows="2" class="{{ $input }}"></textarea></div>
                    <div class="flex gap-2">
                        <button type="submit" class="flex-1 rounded-xl bg-slate-900 py-3 font-bold text-white dark:bg-white dark:text-slate-900">🔒 {{ __('داخستن') }}</button>
                        <button type="button" wire:click="$set('showClose', false)" class="rounded-xl border border-slate-300 px-4 dark:border-slate-700">{{ __('پاشگەزبوونەوە') }}</button>
                    </div>
                </form>
            </div>
        @endif
    @endif
</div>
