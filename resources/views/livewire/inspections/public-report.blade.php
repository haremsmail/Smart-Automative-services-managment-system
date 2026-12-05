@php
    $card = 'rounded-3xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $score = (int) $i->health_score;
    $scoreColor = $score >= 80 ? 'text-emerald-600' : ($score >= 50 ? 'text-amber-500' : 'text-rose-600');
    $row = ['poor' => 'bg-rose-50 dark:bg-rose-950/30', 'fair' => 'bg-amber-50 dark:bg-amber-950/30'];
@endphp

<div class="space-y-5">
    <div class="{{ $card }} text-center">
        <div class="text-xs text-slate-500">{{ __('ڕاپۆرتی تەندروستی ئۆتۆمبێل ·') }} {{ $i->reference }}</div>
        <div class="mt-2 font-mono text-2xl font-black">{{ $i->vehicle?->plate_number }}</div>
        <div class="text-sm text-slate-500">{{ $i->vehicle?->title() }} · {{ $i->completed_at?->format('Y-m-d') }}</div>
        <div class="mt-5 text-6xl font-black {{ $scoreColor }}">{{ $score }}<span class="text-xl text-slate-400">/100</span></div>
        <div class="text-sm font-semibold">{{ __('نمرەی تەندروستی') }}</div>
        <div class="mt-4 flex justify-center gap-3 text-sm">
            <span class="rounded-full bg-emerald-100 px-3 py-1 font-bold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300">🟢 {{ $counts['good'] }} {{ __('باش') }}</span>
            <span class="rounded-full bg-amber-100 px-3 py-1 font-bold text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">🟡 {{ $counts['fair'] }}</span>
            <span class="rounded-full bg-rose-100 px-3 py-1 font-bold text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">🔴 {{ $counts['poor'] }}</span>
        </div>
        @if ($i->summary) <p class="mt-4 rounded-2xl bg-blue-50 p-3 text-sm dark:bg-blue-950/30">📝 {{ $i->summary }}</p> @endif
    </div>

    @if ($estimate && $estimate->awaitingCustomer())
        <a href="{{ route('approval.show', $estimate->public_token) }}" class="block rounded-3xl bg-gradient-to-l from-amber-500 to-orange-500 p-5 text-center text-white shadow-lg">
            <div class="text-lg font-black">{{ __('💬 گەراج چاوەڕێی پەسەندکردنی تۆیە') }}</div>
            <div class="text-sm">{{ number_format((float) $estimate->grand_total) }} {{ __('د.ع · کلیک بکە بۆ پەسەندکردن یان ڕەتکردنەوە ←') }}</div>
        </a>
    @endif

    {{-- ⚠️ خاڵە 🟡🔴 ـەکان + 📸 خاڵە 🟢 ـەکان کە وێنەیان هەیە --}}
    @foreach ([['title' => __('⚠️ ئەو شتانەی پێویستیان بە سەرنجە'), 'items' => $attention], ['title' => __('📸 وێنە و ڤیدیۆکانی تر'), 'items' => $withMedia]] as $section)
        @if ($section['items']->isNotEmpty())
            <div class="{{ $card }} space-y-3">
                <h2 class="font-bold">{{ $section['title'] }}</h2>
                @foreach ($section['items'] as $item)
                    <div class="space-y-2 rounded-2xl p-3 {{ $row[$item->condition] ?? 'bg-emerald-50 dark:bg-emerald-950/30' }}">
                        <div class="flex justify-between gap-2">
                            <b>{{ $item->emoji() }} {{ $item->name }}</b>
                            <span class="text-xs">{{ $item->conditionLabel() }}</span>
                        </div>
                        @if ($item->notes) <div class="text-sm">💬 {{ $item->notes }}</div> @endif
                        @if ($item->media->isNotEmpty())
                            <div class="grid grid-cols-2 gap-2">
                                @foreach ($item->media as $m)
                                    <div class="overflow-hidden rounded-xl bg-black/5">
                                        @if ($m->isVideo())
                                            <video src="{{ route('report.media', [$i->public_token, $m]) }}" controls class="h-40 w-full bg-black object-contain"></video>
                                        @else
                                            {{-- 🔍 کلیک ← وێنەی گەورە --}}
                                            <a href="{{ route('report.media', [$i->public_token, $m]) }}" target="_blank" rel="noopener">
                                                <img src="{{ route('report.media', [$i->public_token, $m]) }}" alt="{{ $item->name }}" loading="lazy" class="h-40 w-full object-cover transition hover:opacity-90">
                                            </a>
                                        @endif
                                        @if ($m->ai_status === 'done' && ! empty($m->ai_result['summary']))
                                            <div class="p-2 text-[11px]">🤖 {{ $m->ai_result['summary'] }}</div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    @endforeach

    <details class="{{ $card }}">
        <summary class="cursor-pointer font-bold">{{ __('📋 هەموو خاڵەکان (') }}{{ $i->items->count() }})</summary>
        <div class="mt-3 space-y-4">
            @foreach ($groups as $category => $items)
                <div>
                    <div class="mb-1 text-xs font-bold text-slate-500">{{ $category }}</div>
                    @foreach ($items as $item)
                        <div class="flex justify-between border-b border-slate-100 py-1.5 text-sm dark:border-slate-800"><span>{{ $item->name }}</span><span>{{ $item->emoji() }}</span></div>
                    @endforeach
                </div>
            @endforeach
        </div>
    </details>

    <p class="text-center text-xs text-slate-400">{{ __('پشکنەر:') }} {{ $i->inspector?->name }} · {{ $i->branch?->name }} · AutoMaster</p>
</div>
