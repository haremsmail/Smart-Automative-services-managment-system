@php
    $card = 'rounded-3xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $open = $e->awaitingCustomer();
    $allChosen = $e->lines->every(fn ($l) => isset($decisions[$l->id]));
@endphp

<div class="space-y-5">
    <div class="{{ $card }}">
        <div class="flex items-center justify-between">
            <span class="font-mono text-xl font-black text-blue-600">{{ $e->estimate_number }}</span>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $e->statusLabel() }}</span>
        </div>
        <div class="mt-2 text-sm">{{ __('سڵاو') }} <b>{{ $e->customer?->full_name }}</b> 👋</div>
        <div class="text-sm text-slate-500">🚗 <span class="font-mono font-bold">{{ $e->vehicle?->plate_number }}</span> · {{ $e->vehicle?->title() }}</div>
        @if ($e->notes) <p class="mt-3 rounded-2xl bg-blue-50 p-3 text-sm dark:bg-blue-950/30">{{ __('👨‍💼 تێبینی ڕاوێژکار:') }} {{ $e->notes }}</p> @endif
        @if ($e->inspection?->public_token)
            <a href="{{ route('report.show', $e->inspection->public_token) }}" class="mt-3 inline-block text-sm font-semibold text-blue-600">{{ __('🔍 بینینی ڕاپۆرتی پشکنین و وێنەکان ←') }}</a>
        @endif
        @if ($open && $e->expires_at) <div class="mt-2 text-xs text-slate-400">{{ __('⏳ تا') }} {{ $e->expires_at->format('Y-m-d') }} {{ __('کارایە') }}</div> @endif
    </div>

    <div class="{{ $card }} space-y-3">
        <div class="flex items-center justify-between">
            <h2 class="font-bold">{{ __('🔧 کارە پێشنیارکراوەکان') }}</h2>
            @if ($open) <button type="button" wire:click="approveAll" class="text-xs font-bold text-emerald-600">{{ __('✅ پەسەندکردنی هەمووی') }}</button> @endif
        </div>

        @foreach ($e->lines as $line)
            @php $d = $open ? ($decisions[$line->id] ?? null) : $line->approval_status; @endphp
            <div class="rounded-2xl border p-3 {{ $d === 'approved' ? 'border-emerald-300 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/30' : ($d === 'declined' ? 'border-slate-200 bg-slate-50 opacity-70 dark:border-slate-700 dark:bg-slate-800/40' : 'border-slate-200 dark:border-slate-700') }}" wire:key="line-{{ $line->id }}">
                <div class="flex justify-between gap-3">
                    <div>
                        <div class="font-semibold">{{ $line->description }}</div>
                        <div class="text-xs text-slate-500">
                            {{ __(\App\Models\EstimateLine::PRIORITIES[$line->priority] ?? '') }}
                            @if ($line->estimated_hours) · ⏱️ {{ rtrim(rtrim(number_format((float) $line->estimated_hours, 1), '0'), '.') }} {{ __('کاتژمێر') }} @endif
                        </div>
                    </div>
                    <div class="whitespace-nowrap font-bold">{{ number_format((float) $line->subtotal) }} {{ __('د.ع') }}</div>
                </div>
                @if ($open)
                    <div class="mt-3 grid grid-cols-2 gap-2">
                        <button type="button" wire:click="choose({{ $line->id }}, 'approved')" class="rounded-xl py-2.5 text-sm font-bold {{ $d === 'approved' ? 'bg-emerald-600 text-white' : 'border border-emerald-300 text-emerald-700 dark:border-emerald-800 dark:text-emerald-300' }}">{{ __('✅ پەسەند') }}</button>
                        <button type="button" wire:click="choose({{ $line->id }}, 'declined')" class="rounded-xl py-2.5 text-sm font-bold {{ $d === 'declined' ? 'bg-slate-600 text-white' : 'border border-slate-300 text-slate-600 dark:border-slate-700 dark:text-slate-300' }}">{{ __('❌ نا، سوپاس') }}</button>
                    </div>
                @else
                    <div class="mt-2 text-xs font-bold">{{ __(\App\Models\EstimateLine::DECISIONS[$line->approval_status] ?? '') }}</div>
                @endif
            </div>
        @endforeach

        <div class="flex justify-between border-t border-slate-100 pt-3 text-sm dark:border-slate-800">
            <span>{{ __('کۆی گشتی') }}</span><b>{{ number_format((float) $e->grand_total) }} {{ __('د.ع') }}</b>
        </div>
        <div class="flex justify-between text-sm font-bold text-emerald-600">
            <span>{{ __('کۆی پەسەندکراو') }}</span><span>{{ number_format($open ? $selectedTotal : $e->approvedTotal()) }} {{ __('د.ع') }}</span>
        </div>
    </div>

    @if ($open)
        @error('decisions') <div class="rounded-2xl bg-rose-50 p-3 text-sm text-rose-700 dark:bg-rose-950/40 dark:text-rose-300">{{ $message }}</div> @enderror
        <button type="button" wire:click="submit" @disabled(! $allChosen)
                class="w-full rounded-2xl bg-blue-600 py-4 text-lg font-black text-white shadow-lg disabled:opacity-40">{{ __('ناردنی بڕیارەکەم ✓') }}</button>
        @unless ($allChosen) <p class="text-center text-xs text-slate-500">{{ __('بۆ هەموو دێڕەکان «پەسەند» یان «نا» هەڵبژێرە.') }}</p> @endunless
    @else
        <div class="rounded-3xl bg-emerald-50 p-5 text-center dark:bg-emerald-950/30">
            @if ($e->effectiveStatus() === 'expired')
                <div class="text-lg font-black">{{ __('⏳ ماوەی ئەم خەمڵاندنە بەسەرچووە') }}</div>
                <div class="text-sm">{{ __('تکایە پەیوەندی بە گەراجەوە بکە:') }} {{ $e->branch?->phone }}</div>
            @else
                <div class="text-3xl">🙏</div>
                <div class="text-lg font-black">{{ __('سوپاس! بڕیارەکەت گەیشت') }}</div>
                <div class="text-sm text-slate-600 dark:text-slate-300">{{ __('گەراج دەست بە کارە پەسەندکراوەکان دەکات.') }}</div>
            @endif
        </div>
    @endif
</div>
