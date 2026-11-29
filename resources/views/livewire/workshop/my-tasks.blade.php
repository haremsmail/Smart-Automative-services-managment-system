@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $flatToday = (float) $doneToday->sum('flat_rate_hours');
    $minutesToday = (int) $doneToday->sum('actual_minutes');
    $effToday = $minutesToday > 0 ? (int) round($flatToday * 60 / $minutesToday * 100) : null;
@endphp

<div class="mx-auto max-w-4xl space-y-5" wire:poll.30s>
    <div class="{{ $card }} flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-black">🧑‍🔧 {{ __('کارەکانم') }}</h1>
            <p class="text-sm text-slate-500">{{ __('▶️ دەستپێکردن · ⏸️ وەستاندن · ✅ تەواوکردن. کات خۆکارانە دەژمێردرێت.') }}</p>
        </div>
        <div class="flex gap-2 text-center text-xs">
            <div class="rounded-xl bg-emerald-50 px-4 py-2 dark:bg-emerald-950/40"><div class="text-xl font-black text-emerald-600">{{ $doneToday->count() }}</div>{{ __('ئەمڕۆ تەواو') }}</div>
            <div class="rounded-xl bg-blue-50 px-4 py-2 dark:bg-blue-950/40"><div class="text-xl font-black text-blue-600">{{ $effToday !== null ? $effToday.'%' : '—' }}</div>{{ __('کارایی ئەمڕۆ') }}</div>
        </div>
    </div>

    @forelse ($jobs as $job)
        @php
            $running = $job->status === 'in_progress';
            $planned = (int) round((float) $job->flat_rate_hours * 60);
            $live = $job->liveMinutes();
            $pct = $planned > 0 ? min(100, (int) round($live / $planned * 100)) : 0;
        @endphp
        <div class="{{ $card }} space-y-4 {{ $running ? 'ring-2 ring-blue-500' : '' }}" wire:key="task-{{ $job->id }}">
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-lg font-black">{{ $job->title }}</div>
                    <div class="text-sm text-slate-500"><span class="font-mono font-bold">{{ $job->workOrder->vehicle?->plate_number }}</span> · {{ $job->workOrder->vehicle?->title() }} · {{ $job->workOrder->wo_number }}</div>
                </div>
                <span class="shrink-0 rounded-full px-3 py-1 text-xs font-bold {{ $running ? 'bg-blue-600 text-white' : ($job->status === 'paused' ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300') }}">{{ $job->statusLabel() }}</span>
            </div>

            @if ($job->instructions)
                <div class="whitespace-pre-line rounded-xl bg-blue-50 p-3 text-sm dark:bg-blue-950/30">📋 {{ $job->instructions }}</div>
            @endif

            {{-- ⏱️ Flat Rate لە بەرامبەر کاتی ڕاستەقینە --}}
            <div>
                <div class="flex justify-between text-xs text-slate-500">
                    <span>⏱️ {{ $live }} {{ __('خولەک') }} {{ $running ? '(⏳)' : '' }}</span>
                    <span>{{ __('خەمڵێنراو') }}: {{ $planned }} {{ __('خولەک') }}</span>
                </div>
                <div class="mt-1 h-2.5 rounded-full bg-slate-100 dark:bg-slate-800">
                    <div class="h-2.5 rounded-full transition-all {{ $live > $planned ? 'bg-rose-500' : 'bg-blue-600' }}" style="width: {{ $pct }}%"></div>
                </div>
            </div>

            {{-- 📦 پارچە (بە شوێنەکەی لە کۆگا) --}}
            @if ($job->parts->isNotEmpty())
                <div class="flex flex-wrap gap-2 text-xs">
                    @foreach ($job->parts as $p) <span class="rounded-lg bg-amber-50 px-2 py-1 dark:bg-amber-950/30">📦 {{ $p->part?->name }} × {{ (float) $p->quantity }}</span> @endforeach
                </div>
            @endif

            {{-- دوگمە گەورەکان (بۆ تابلێت) --}}
            <div class="grid grid-cols-3 gap-2">
                @if (in_array($job->status, ['pending', 'paused'], true))
                    <button type="button" wire:click="start({{ $job->id }})" class="col-span-2 rounded-2xl bg-blue-600 py-4 text-lg font-black text-white hover:bg-blue-700">▶️ {{ $job->status === 'paused' ? __('بەردەوامبوون') : __('دەستپێکردن') }}</button>
                @else
                    <button type="button" wire:click="askPause({{ $job->id }})" class="rounded-2xl bg-amber-500 py-4 text-lg font-black text-white hover:bg-amber-600">⏸️ {{ __('وەستاندن') }}</button>
                    <button type="button" wire:click="finish({{ $job->id }})" wire:confirm="{{ __('دڵنیایت کارەکە تەواو بوو؟') }}" class="rounded-2xl bg-emerald-600 py-4 text-lg font-black text-white hover:bg-emerald-700">✅ {{ __('تەواو') }}</button>
                @endif
                <button type="button" wire:click="openChat({{ $job->id }})" class="rounded-2xl border-2 border-violet-500 py-4 text-lg font-black text-violet-600 hover:bg-violet-50 dark:hover:bg-violet-950/30">🤖 AI</button>
            </div>

            {{-- ⏸️ هۆکاری وەستاندن --}}
            @if ($pausing === $job->id)
                <div class="space-y-2 rounded-xl bg-amber-50 p-3 dark:bg-amber-950/30">
                    <div class="text-sm font-bold">{{ __('بۆچی دەیوەستێنیت؟') }}</div>
                    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                        @foreach (\App\Models\JobCard::PAUSE_REASONS as $key => $label)
                            <button type="button" wire:click="$set('pauseReason', '{{ $key }}')" class="rounded-xl px-3 py-2.5 text-sm font-semibold {{ $pauseReason === $key ? 'bg-amber-500 text-white' : 'bg-white dark:bg-slate-800' }}">{{ __($label) }}</button>
                        @endforeach
                    </div>
                    <div class="flex gap-2">
                        <button type="button" wire:click="pause" class="flex-1 rounded-xl bg-amber-600 py-2.5 font-bold text-white">⏸️ {{ __('وەستاندن') }}</button>
                        <button type="button" wire:click="$set('pausing', null)" class="rounded-xl border border-slate-300 px-4 dark:border-slate-700">✕</button>
                    </div>
                </div>
            @endif

            {{-- 🤖 یاریدەدەری AI --}}
            @if ($chatJob === $job->id)
                <div class="space-y-3 rounded-2xl border border-violet-200 bg-violet-50/50 p-4 dark:border-violet-900 dark:bg-violet-950/20">
                    <div class="text-sm font-bold">🤖 {{ __('یاریدەدەری وەستا') }} <span class="font-normal text-slate-500">· {{ $job->workOrder->vehicle?->title() }}</span></div>
                    @unless ($aiReady)
                        <p class="text-xs text-slate-500">{{ __('AI ڕێکنەخراوە: ANTHROPIC_API_KEY لە .env دابنێ.') }}</p>
                    @endunless
                    <div class="max-h-96 space-y-2 overflow-y-auto">
                        @forelse ($job->copilotMessages as $m)
                            <div class="flex {{ $m->role === 'user' ? 'justify-start' : 'justify-end' }}">
                                <div class="max-w-[85%] whitespace-pre-line rounded-2xl px-3 py-2 text-sm {{ $m->role === 'user' ? 'bg-blue-600 text-white' : 'bg-white shadow-sm dark:bg-slate-800' }}">{{ $m->content }}</div>
                            </div>
                        @empty
                            <div class="text-xs text-slate-500">
                                {{ __('نموونە:') }}
                                @foreach ([__('هەنگاوەکانی ئەم کارە چین؟'), __('Torque ی بورغییەکان چەندە؟'), __('چ ئامرازێکم پێویستە؟')] as $ex)
                                    <button type="button" wire:click="$set('question', @js($ex))" class="m-0.5 rounded-full bg-white px-2 py-1 dark:bg-slate-800">{{ $ex }}</button>
                                @endforeach
                            </div>
                        @endforelse
                    </div>
                    <form wire:submit="ask" class="flex gap-2">
                        <input type="text" wire:model="question" placeholder="{{ __('پرسیارەکەت بنووسە...') }}" class="flex-1 rounded-xl border border-slate-300 px-3 py-2.5 text-sm dark:border-slate-700 dark:bg-slate-800">
                        <button type="submit" wire:loading.attr="disabled" wire:target="ask" class="rounded-xl bg-violet-600 px-4 font-bold text-white disabled:opacity-50">
                            <span wire:loading.remove wire:target="ask">{{ __('ناردن') }}</span><span wire:loading wire:target="ask">⏳</span>
                        </button>
                    </form>
                    @error('question') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                </div>
            @endif
        </div>
    @empty
        <div class="{{ $card }} py-12 text-center text-slate-500">
            <div class="text-4xl">☕</div>
            <div class="mt-2 font-semibold">{{ __('هیچ کارێکت نییە.') }}</div>
            <div class="text-xs">{{ __('کاتێک ڕاوێژکار کارێکت بۆ دیاری دەکات، لێرە دەردەکەوێت.') }}</div>
        </div>
    @endforelse
</div>
