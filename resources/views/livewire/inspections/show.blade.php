@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $btn = [
        'good' => ['on' => 'bg-emerald-600 text-white ring-emerald-600', 'off' => 'text-emerald-700 ring-emerald-300 dark:text-emerald-300 dark:ring-emerald-800', 'label' => '🟢 باش'],
        'fair' => ['on' => 'bg-amber-500 text-white ring-amber-500', 'off' => 'text-amber-700 ring-amber-300 dark:text-amber-300 dark:ring-amber-800', 'label' => '🟡 ئاگاداربە'],
        'poor' => ['on' => 'bg-rose-600 text-white ring-rose-600', 'off' => 'text-rose-700 ring-rose-300 dark:text-rose-300 dark:ring-rose-800', 'label' => '🔴 چاککردن'],
    ];
    $editable = $i->isEditable();
    $checked = $i->items->where('condition', '!=', 'pending')->count();
    $total = $i->items->count();
@endphp

<div class="mx-auto max-w-5xl space-y-5" x-data x-on:open-link.window="window.open($event.detail.url, '_blank')">
    {{-- سەرەوە --}}
    <div class="{{ $card }}">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="font-mono text-2xl font-black">{{ $i->reference }}</h1>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $i->statusLabel() }}</span>
                </div>
                <div class="mt-1 text-sm"><span class="font-mono font-bold">{{ $i->vehicle?->plate_number }}</span> · {{ $i->vehicle?->title() }} · {{ $i->customer?->full_name }}</div>
                <div class="text-xs text-slate-500">👨‍🔧 {{ $i->inspector?->name }} @if ($i->odometer_reading) · {{ number_format($i->odometer_reading) }} کم @endif · {{ $i->created_at->format('Y-m-d H:i') }}</div>
            </div>
            <div class="flex gap-2 text-center text-xs">
                <div class="rounded-xl bg-emerald-50 px-3 py-2 dark:bg-emerald-950/40"><div class="text-lg font-black text-emerald-600">{{ $counts['good'] }}</div>🟢</div>
                <div class="rounded-xl bg-amber-50 px-3 py-2 dark:bg-amber-950/40"><div class="text-lg font-black text-amber-600">{{ $counts['fair'] }}</div>🟡</div>
                <div class="rounded-xl bg-rose-50 px-3 py-2 dark:bg-rose-950/40"><div class="text-lg font-black text-rose-600">{{ $counts['poor'] }}</div>🔴</div>
                @if ($i->health_score !== null)
                    <div class="rounded-xl bg-blue-50 px-3 py-2 dark:bg-blue-950/40"><div class="text-lg font-black text-blue-600">{{ $i->health_score }}</div>نمرە</div>
                @endif
            </div>
        </div>
        @if ($editable)
            <div class="mt-4">
                <div class="flex justify-between text-xs text-slate-500"><span>پێشکەوتن</span><span>{{ $checked }} / {{ $total }}</span></div>
                <div class="mt-1 h-2 rounded-full bg-slate-100 dark:bg-slate-800"><div class="h-2 rounded-full bg-blue-600 transition-all" style="width: {{ $total ? round($checked / $total * 100) : 0 }}%"></div></div>
            </div>
        @endif
        @if ($editable && ! $aiReady)
            <p class="mt-3 rounded-xl bg-slate-50 p-2 text-[11px] text-slate-500 dark:bg-slate-800/60">🤖 AI ڕێکنەخراوە: بۆ دۆزینەوەی خۆکاری ڕووشان و لێدان، <code>ANTHROPIC_API_KEY</code> لە فایلی <code>.env</code> دابنێ. بەبێ ئەو، پشکنین وەک ئاسایی کار دەکات.</p>
        @endif
    </div>

    {{-- خاڵەکان بە پێی بەش --}}
    @foreach ($groups as $category => $items)
        <div class="{{ $card }} p-0">
            <h2 class="border-b border-slate-100 px-5 py-3 font-bold dark:border-slate-800">{{ $category ?: 'گشتی' }}</h2>
            <div class="divide-y divide-slate-100 dark:divide-slate-800">
                @foreach ($items as $item)
                    <div class="space-y-3 px-5 py-4" wire:key="item-{{ $item->id }}">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div class="font-semibold">{{ $item->emoji() }} {{ $item->name }}</div>
                            @if ($editable)
                                <div class="grid grid-cols-3 gap-2 sm:flex">
                                    @foreach ($btn as $cond => $b)
                                        <button type="button" wire:click="setCondition({{ $item->id }}, '{{ $cond }}')"
                                                class="rounded-xl px-3 py-2.5 text-sm font-bold ring-2 transition {{ $item->condition === $cond ? $b['on'] : $b['off'] }}">{{ $b['label'] }}</button>
                                    @endforeach
                                </div>
                            @else
                                <span class="text-sm font-semibold">{{ $item->conditionLabel() }}</span>
                            @endif
                        </div>

                        @if ($editable)
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input type="text" wire:model="notes.{{ $item->id }}" wire:blur="saveNote({{ $item->id }})" placeholder="تێبینی (وەک: ٣ ملم ماوە)"
                                       class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                <label class="flex cursor-pointer items-center justify-center gap-1 rounded-xl border border-dashed border-slate-300 px-3 py-2 text-sm hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                                    📸 وێنە / 🎥 ڤیدیۆ
                                    <input type="file" class="hidden" accept="image/*,video/*" capture="environment" wire:model="uploads.{{ $item->id }}">
                                </label>
                            </div>
                            <div wire:loading wire:target="uploads.{{ $item->id }}" class="text-xs text-blue-600">⏳ بارکردن...</div>
                            @error('uploads.'.$item->id) <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                        @elseif ($item->notes)
                            <div class="text-sm text-slate-500">💬 {{ $item->notes }}</div>
                        @endif

                        @if ($item->media->isNotEmpty())
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                @foreach ($item->media as $m)
                                    <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700" wire:key="media-{{ $m->id }}">
                                        @if ($m->isVideo())
                                            <video src="{{ route('inspections.media', $m) }}" controls class="h-36 w-full bg-black object-contain"></video>
                                        @else
                                            <a href="{{ route('inspections.media', $m) }}" target="_blank"><img src="{{ route('inspections.media', $m) }}" alt="{{ $item->name }}" class="h-36 w-full object-cover"></a>
                                        @endif
                                        <div class="space-y-1 p-2 text-[11px]">
                                            @if ($m->ai_status === 'done')
                                                <div class="font-bold">🤖 {{ $m->ai_result['summary'] ?? '' }}</div>
                                                @foreach ($m->damages() as $d)
                                                    <div class="text-slate-500">• {{ $d['description'] ?? '' }} <span class="text-slate-400">({{ $d['location'] ?? '' }})</span></div>
                                                @endforeach
                                            @elseif ($m->ai_status)
                                                <div class="text-slate-500">🤖 {{ $m->ai_result['summary'] ?? '' }}</div>
                                            @endif
                                            @if ($editable)
                                                <div class="flex gap-1 pt-1">
                                                    @if (! $m->isVideo())
                                                        <button type="button" wire:click="analyze({{ $m->id }})" wire:loading.attr="disabled" wire:target="analyze({{ $m->id }})"
                                                                class="flex-1 rounded-lg bg-violet-600 px-2 py-1 font-semibold text-white disabled:opacity-50">
                                                            <span wire:loading.remove wire:target="analyze({{ $m->id }})">🤖 پشکنین بە AI</span>
                                                            <span wire:loading wire:target="analyze({{ $m->id }})">⏳ AI دەپشکنێت...</span>
                                                        </button>
                                                    @endif
                                                    <button type="button" wire:click="deleteMedia({{ $m->id }})" wire:confirm="دڵنیایت؟" class="rounded-lg border border-slate-200 px-2 py-1 dark:border-slate-700">🗑️</button>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    @endforeach

    {{-- کۆتایی --}}
    <div class="{{ $card }} space-y-4">
        @if ($editable)
            <h2 class="font-bold">✅ تەواوکردنی پشکنین</h2>
            <textarea wire:model="summary" rows="3" placeholder="کورتەی پشکنین بۆ کڕیار (وەک: بریکی پێشەوە پێویستی بە گۆڕینە، باقی باشە)"
                      class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"></textarea>
            @can('inspections.perform')
                <button type="button" wire:click="complete" class="rounded-xl bg-emerald-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">تەواوکردن و حسابکردنی نمرە</button>
            @endcan
        @else
            @if ($i->summary) <div class="rounded-xl bg-blue-50 p-3 text-sm dark:bg-blue-950/30">📝 {{ $i->summary }}</div> @endif

            <div class="flex flex-wrap gap-2">
                @can('inspections.send')
                    <button type="button" wire:click="send('app')" class="rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-blue-700">
                        📱 {{ $i->status === 'sent' ? 'دووبارە ناردن بۆ ئەپی کڕیار' : 'ناردن بۆ ئەپی کڕیار' }}
                    </button>
                    <button type="button" wire:click="send('whatsapp')" class="flex items-center gap-1.5 rounded-xl bg-green-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-green-700">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8s-.4-.1-.6.1-.7.8-.8 1-.3.2-.5.1a6.7 6.7 0 01-3.3-2.9c-.3-.4.2-.4.7-1.4a.5.5 0 000-.4l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.3 3 3 0 00-.9 2.2 5.2 5.2 0 001.1 2.7 11.8 11.8 0 004.5 4c1.7.7 2.3.8 3.1.6a2.7 2.7 0 001.8-1.2 2.2 2.2 0 00.2-1.2c-.1-.1-.3-.2-.5-.3z"/></svg>
                        {{ $i->status === 'sent' ? 'دووبارە ناردن بە WhatsApp' : 'ناردن بە WhatsApp' }}
                    </button>
                @endcan
                @can('estimates.manage')
                    <button type="button" wire:click="createEstimate" class="rounded-xl bg-amber-500 px-4 py-2.5 text-sm font-bold text-white hover:bg-amber-600">💬 دروستکردنی خەمڵاندنی تێچوو (M5)</button>
                @endcan
            </div>

            @if ($reportUrl)
                <div class="space-y-2 rounded-xl bg-emerald-50 p-3 text-sm dark:bg-emerald-950/30">
                    <div class="font-semibold">🔗 لینکی ڕاپۆرت (کڕیار لە ئەپ و بە لینک دەیبینێت):</div>
                    <input type="text" readonly value="{{ $reportUrl }}" onclick="this.select()" class="w-full rounded-lg border border-emerald-200 bg-white px-2 py-1 font-mono text-xs dark:border-emerald-900 dark:bg-slate-900" dir="ltr">
                    <div class="flex flex-wrap gap-2">
                        @if ($whatsapp) <a href="{{ $whatsapp }}" target="_blank" rel="noopener" class="rounded-lg bg-green-600 px-3 py-1.5 text-xs font-bold text-white">ناردن بە WhatsApp</a> @endif
                        <a href="{{ $reportUrl }}" target="_blank" class="rounded-lg border border-emerald-300 px-3 py-1.5 text-xs font-bold">بینینی ڕاپۆرت ↗</a>
                    </div>
                    @if ($i->viewed_at) <div class="text-xs text-emerald-700">👁️ کڕیار بینی: {{ $i->viewed_at->diffForHumans() }}</div> @endif
                </div>
            @endif

            {{-- 📱 کڕیار ئەپی هەیە؟ --}}
            @can('inspections.send')
                @if ($hasApp)
                    <p class="text-xs text-emerald-600">📱 ئەم کڕیارە ئەپی AutoMasterی هەیە: ڕاپۆرتەکە لە سەرەکیی ئەپەکەیدا وەک «ڕاپۆرتی نوێ» دەردەکەوێت.</p>
                @else
                    <p class="rounded-xl bg-amber-50 p-2 text-xs text-amber-800 dark:bg-amber-950/40 dark:text-amber-200">⚠️ ئەم کڕیارە هێشتا ئەپی دانەبەزاندووە. بە <b>WhatsApp</b> بینێرە. کاتێک ئەپەکە دادەبەزێنێت و بە هەمان ژمارە تۆمار دەبێت، هەموو ڕاپۆرتەکانی دەبینێت.</p>
                @endif
            @endcan

            @if ($i->estimates->isNotEmpty())
                <div class="text-sm">💬 خەمڵاندنەکان:
                    @foreach ($i->estimates as $e)
                        <a href="{{ route('estimates.show', $e) }}" class="font-mono font-bold text-blue-600 hover:underline">{{ $e->estimate_number }}</a> ({{ $e->statusLabel() }})
                    @endforeach
                </div>
            @endif
        @endif
    </div>
</div>
