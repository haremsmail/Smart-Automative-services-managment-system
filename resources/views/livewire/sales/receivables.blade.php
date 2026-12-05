@php
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold">🏢 {{ __('کڕیارانی کۆمەڵ و قەرز') }}</h1>
        <p class="text-sm text-slate-500">{{ __('مامەڵە لەگەڵ وۆرکشۆپ و دوکانەکانی تر: نرخی کۆمەڵ، سنووری قەرز و قەرزی ماوە.') }}</p>
    </div>

    {{-- 📊 کۆنی قەرز --}}
    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="{{ $card }} col-span-2 md:col-span-1"><div class="text-xs text-slate-500">💳 {{ __('کۆی قەرز') }}</div><div class="text-2xl font-black text-rose-600">{{ $money($totals['balance']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">٠-٣٠ {{ __('ڕۆژ') }}</div><div class="text-lg font-black text-emerald-600">{{ $money($totals['0_30']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">٣١-٦٠ {{ __('ڕۆژ') }}</div><div class="text-lg font-black text-amber-600">{{ $money($totals['31_60']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">٦١-٩٠ {{ __('ڕۆژ') }}</div><div class="text-lg font-black text-orange-600">{{ $money($totals['61_90']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">+٩٠ {{ __('ڕۆژ') }}</div><div class="text-lg font-black text-rose-700">{{ $money($totals['90_plus']) }}</div></div>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full min-w-[760px] text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60"><tr><th class="p-3 text-start">{{ __('کڕیار') }}</th><th class="p-3 text-end">{{ __('قەرز') }}</th><th class="p-3 text-end">{{ __('سنوور') }}</th><th class="p-3">٠-٣٠</th><th class="p-3">٣١-٦٠</th><th class="p-3">٦١-٩٠</th><th class="p-3">+٩٠</th><th class="p-3"></th></tr></thead>
            <tbody>
                @forelse ($rows as $r)
                    @php $pct = (float) $r['customer']->credit_limit > 0 ? min(100, $r['balance'] / (float) $r['customer']->credit_limit * 100) : 100; @endphp
                    <tr class="border-t border-slate-100 dark:border-slate-800">
                        <td class="p-3">
                            <a href="{{ route('customers.show', $r['customer']) }}" class="font-bold hover:text-blue-600">{{ $r['customer']->isCompany() ? '🏢' : '👤' }} {{ $r['customer']->full_name }}</a>
                            <div class="text-xs text-slate-500">{{ $r['invoices'] }} {{ __('پسوولە') }} @if ($r['overdue']) · <span class="font-bold text-rose-600">⏰ {{ $r['overdue'] }} {{ __('دواکەوتوو') }}</span> @endif</div>
                        </td>
                        <td class="p-3 text-end">
                            <div class="font-black text-rose-600">{{ $money($r['balance']) }}</div>
                            <div class="ms-auto mt-1 h-1.5 w-24 overflow-hidden rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-full {{ $pct >= 90 ? 'bg-rose-500' : ($pct >= 60 ? 'bg-amber-500' : 'bg-emerald-500') }}" style="width: {{ $pct }}%"></div></div>
                        </td>
                        <td class="p-3 text-end text-xs text-slate-500">{{ $money($r['customer']->credit_limit) }}</td>
                        @foreach (['0_30', '31_60', '61_90', '90_plus'] as $b)
                            <td class="p-3 text-center text-xs {{ $r['buckets'][$b] > 0 ? 'font-bold' : 'text-slate-300' }}">{{ $money($r['buckets'][$b]) }}</td>
                        @endforeach
                        <td class="p-3 text-end">
                            <div class="flex justify-end gap-1">
                                <a href="{{ route('sales.invoices', ['q' => $r['customer']->phone, 'status' => '']) }}" class="rounded-lg bg-slate-100 px-2 py-1 text-xs dark:bg-slate-800">🧾</a>
                                @if ($r['customer']->phone)
                                    <a href="https://wa.me/{{ \App\Services\EstimateService::internationalPhone($r['customer']->whatsapp ?: $r['customer']->phone) }}?text={{ rawurlencode(__('سڵاو :name، قەرزی ماوەتان :amount د.ع یە. سوپاس بۆ هاوکاریتان.', ['name' => $r['customer']->full_name, 'amount' => $money($r['balance'])])) }}" target="_blank" rel="noopener" class="rounded-lg bg-green-600 px-2 py-1 text-xs font-bold text-white">💬</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-10 text-center text-slate-500">🎉 {{ __('هیچ قەرزێکی ماوە نییە.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- 🏢 مەرجەکانی کۆمەڵ --}}
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="{{ $card }} space-y-3">
            <div class="font-bold">🏢 {{ __('هەژمارە کۆمەڵەکان') }}</div>
            @forelse ($accounts as $c)
                <div class="flex items-center justify-between gap-2 border-t border-slate-100 pt-2 text-sm dark:border-slate-800">
                    <div><b>{{ $c->full_name }}</b> <div class="text-xs text-slate-500">💳 {{ $money($c->credit_limit) }} · 🎁 {{ (float) $c->discount_percent }}% · 📅 {{ $c->payment_terms_days }} {{ __('ڕۆژ') }}</div></div>
                    @can('customers.update') <button type="button" wire:click="edit({{ $c->id }})" class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">✏️ {{ __('دەستکاری') }}</button> @endcan
                </div>
            @empty
                <div class="text-sm text-slate-500">{{ __('هێشتا هیچ کڕیارێکی کۆمەڵ نییە.') }}</div>
            @endforelse
        </div>

        @can('customers.update')
            <div class="{{ $card }} space-y-3">
                @if ($editing)
                    <div class="font-bold">✏️ {{ $editing->full_name }}</div>
                    <form wire:submit="save" class="grid gap-3 sm:grid-cols-2">
                        <div><label class="text-xs text-slate-500">{{ __('جۆر') }}</label><select wire:model="terms.customer_type" class="{{ $input }}">@foreach (\App\Models\Customer::TYPES as $k => $v) <option value="{{ $k }}">{{ __($v) }}</option> @endforeach</select></div>
                        <div><label class="text-xs text-slate-500">{{ __('سنووری قەرز (د.ع)') }}</label><input type="number" min="0" wire:model="terms.credit_limit" class="{{ $input }}">@error('terms.credit_limit') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                        <div><label class="text-xs text-slate-500">{{ __('داشکاندن %') }}</label><input type="number" min="0" max="50" step="0.5" wire:model="terms.discount_percent" class="{{ $input }}">@error('terms.discount_percent') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                        <div><label class="text-xs text-slate-500">{{ __('ماوەی پارەدان (ڕۆژ)') }}</label><input type="number" min="0" max="180" wire:model="terms.payment_terms_days" class="{{ $input }}"></div>
                        <div class="flex gap-2 sm:col-span-2">
                            <button type="submit" class="flex-1 rounded-xl bg-blue-600 py-2 font-bold text-white">💾 {{ __('پاشەکەوتکردن') }}</button>
                            <button type="button" wire:click="cancel" class="rounded-xl border border-slate-300 px-4 dark:border-slate-700">{{ __('پاشگەزبوونەوە') }}</button>
                        </div>
                    </form>
                @else
                    <div class="font-bold">➕ {{ __('کردنی کڕیارێک بە کۆمەڵ') }}</div>
                    <input type="text" wire:model.live.debounce.300ms="find" placeholder="🔎 {{ __('ناو یان مۆبایل') }}" class="{{ $input }}">
                    @foreach ($found as $c)
                        <button type="button" wire:click="edit({{ $c->id }})" class="flex w-full justify-between rounded-lg px-3 py-2 text-start text-sm hover:bg-blue-50 dark:hover:bg-slate-800"><span>{{ $c->full_name }}</span><span class="text-xs text-slate-500" dir="ltr">{{ $c->phone }}</span></button>
                    @endforeach
                @endif
            </div>
        @endcan
    </div>
</div>
