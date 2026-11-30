@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $input = 'rounded-lg border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800';
    $canManage = auth()->user()->can('workorders.manage');
    $open = $wo->isOpen() && $wo->status !== 'ready';
    [$done, $total] = $wo->progress();
    [$flatHours, $actualHours] = $wo->hours();
    $statusTone = ['pending' => 'bg-slate-100 text-slate-600 dark:bg-slate-800 dark:text-slate-300', 'in_progress' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300', 'paused' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300', 'done' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'];
    $steps = ['open' => __('کراوە'), 'in_progress' => __('چاککردن'), 'qc' => 'QC', 'ready' => __('ئامادەیە'), 'delivered' => __('ڕادەستکرا')];
    $stepIndex = array_search($wo->status, array_keys($steps), true);
@endphp

<div class="mx-auto max-w-6xl space-y-5" wire:poll.15s>
    {{-- سەرەوە --}}
    <div class="{{ $card }}">
        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-start">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="font-mono text-2xl font-black">{{ $wo->wo_number }}</h1>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $wo->statusLabel() }}</span>
                </div>
                <div class="mt-1 text-sm"><span class="font-mono font-bold">{{ $wo->vehicle?->plate_number }}</span> · {{ $wo->vehicle?->title() }} · {{ $wo->customer?->full_name }}</div>
                <div class="text-xs text-slate-500">
                    👨‍💼 {{ $wo->advisor?->name }} · {{ $wo->created_at->format('Y-m-d H:i') }}
                    @if ($wo->estimate) · 💬 <a href="{{ route('estimates.show', $wo->estimate) }}" class="text-blue-600 hover:underline">{{ $wo->estimate->estimate_number }}</a> @endif
                    @if ($wo->inspection) · 🔍 <a href="{{ route('inspections.show', $wo->inspection) }}" class="text-blue-600 hover:underline">{{ $wo->inspection->reference }}</a> @endif
                </div>
            </div>
            <div class="grid grid-cols-3 gap-2 text-center">
                <div class="rounded-xl bg-emerald-50 px-4 py-2 dark:bg-emerald-950/40"><div class="text-lg font-black text-emerald-600">{{ $done }}/{{ $total }}</div><div class="text-[11px]">{{ __('کار') }}</div></div>
                <div class="rounded-xl bg-blue-50 px-4 py-2 dark:bg-blue-950/40"><div class="text-lg font-black text-blue-600">{{ $flatHours }}</div><div class="text-[11px]">{{ __('کاتژمێری خەمڵێنراو') }}</div></div>
                <div class="rounded-xl bg-violet-50 px-4 py-2 dark:bg-violet-950/40"><div class="text-lg font-black text-violet-600">{{ $actualHours }}</div><div class="text-[11px]">{{ __('کاتژمێری ڕاستەقینە') }}</div></div>
            </div>
        </div>
        {{-- هێڵی پێشکەوتن --}}
        <div class="mt-5 flex items-center gap-1">
            @foreach (array_values($steps) as $i => $label)
                <div class="flex-1 text-center">
                    <div class="h-2 rounded-full {{ $stepIndex !== false && $i <= $stepIndex ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-slate-700' }}"></div>
                    <div class="mt-1 text-[10px] {{ $stepIndex !== false && $i <= $stepIndex ? 'font-bold text-emerald-700 dark:text-emerald-400' : 'text-slate-400' }}">{{ $label }}</div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- 📋 Job Cardـەکان --}}
    <div class="{{ $card }} space-y-4 p-0">
        <h2 class="border-b border-slate-100 px-5 pt-5 pb-3 font-bold dark:border-slate-800">📋 {{ __('فەرمانەکانی کار (Job Cards)') }}</h2>
        @foreach ($wo->jobCards as $job)
            @php $eff = $job->efficiency(); @endphp
            <div class="space-y-3 border-b border-slate-100 px-5 pb-4 dark:border-slate-800" wire:key="job-{{ $job->id }}">
                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="font-bold">{{ $loop->iteration }}. {{ $job->title }}</span>
                            <span class="rounded-full px-2 py-0.5 text-[11px] font-bold {{ $statusTone[$job->status] ?? '' }}">{{ $job->statusLabel() }}</span>
                        </div>
                        @if ($job->instructions) <div class="mt-1 whitespace-pre-line text-xs text-slate-500">{{ $job->instructions }}</div> @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-2 text-xs">
                        @if ($canManage && $open)
                            <select wire:model.live="assign.{{ $job->id }}" class="{{ $input }}" @disabled($job->status === 'in_progress')>
                                <option value="">👨‍🔧 {{ __('وەستا هەڵبژێرە') }}</option>
                                @foreach ($technicians as $t) <option value="{{ $t->id }}">{{ $t->name }}</option> @endforeach
                            </select>
                        @else
                            <span>👨‍🔧 {{ $job->technician?->name ?? '—' }}</span>
                        @endif
                        <span class="rounded-lg bg-slate-100 px-2 py-1 dark:bg-slate-800">⏱️ {{ $job->liveMinutes() }} / {{ (int) round((float) $job->flat_rate_hours * 60) }} {{ __('خولەک') }}</span>
                        @if ($eff !== null)
                            <span class="rounded-lg px-2 py-1 font-bold {{ $eff >= 100 ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300' : ($eff >= 80 ? 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' : 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300') }}">{{ $eff }}%</span>
                        @endif
                        @if ($canManage && $job->status === 'done' && $wo->isOpen() && $wo->status !== 'ready')
                            <button type="button" wire:click="reopen({{ $job->id }})" class="rounded-lg border border-slate-300 px-2 py-1 dark:border-slate-700">🔁 {{ __('دووبارە') }}</button>
                        @endif
                    </div>
                </div>

                {{-- 📦 پارچەکان --}}
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    @foreach ($job->parts as $p)
                        <span class="rounded-lg bg-amber-50 px-2 py-1 dark:bg-amber-950/30">📦 {{ $p->part?->name }} × {{ (float) $p->quantity }}</span>
                    @endforeach
                    @if ($open && ($canManage || $job->technician_id === auth()->id()))
                        <button type="button" wire:click="openParts({{ $job->id }})" class="rounded-lg border border-dashed border-slate-300 px-2 py-1 text-slate-500 hover:text-blue-600 dark:border-slate-700">➕ {{ __('پارچە') }}</button>
                    @endif
                </div>
                @if ($partJob === $job->id)
                    <div class="space-y-2 rounded-xl bg-slate-50 p-3 dark:bg-slate-800/50">
                        <div class="flex flex-wrap gap-2">
                            <input type="search" wire:model.live.debounce.300ms="partSearch" placeholder="{{ __('ناو یان کۆدی پارچە...') }}" class="{{ $input }} flex-1">
                            <input type="number" step="1" min="1" wire:model="partQty" class="{{ $input }} w-20">
                            <button type="button" wire:click="usePart" class="rounded-lg bg-blue-600 px-3 py-1.5 text-sm font-bold text-white">{{ __('بەکارهێنان') }}</button>
                            <button type="button" wire:click="$set('partJob', null)" class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm dark:border-slate-700">✕</button>
                        </div>
                        @error('partId') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                        @foreach ($partResults as $r)
                            @php $bin = $r->stockLevels->pluck('bin_location')->filter()->first(); @endphp
                            <button type="button" wire:click="$set('partId', {{ $r->id }})" class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-start text-sm {{ $partId === $r->id ? 'bg-blue-100 dark:bg-blue-900/40' : 'bg-white hover:bg-blue-50 dark:bg-slate-900' }}">
                                <span><span class="font-mono text-xs text-slate-500">{{ $r->sku }}</span> {{ $r->name }}</span>
                                <span class="text-xs">@if ($bin) 📍 <b class="font-mono">{{ $bin }}</b> · @endif {{ __('ماوە') }}: <b>{{ (float) $r->totalStock() }}</b></span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach

        @if ($canManage && $open)
            <form wire:submit="addJob" class="flex flex-wrap gap-2 px-5 pb-5">
                <input type="text" wire:model="newTitle" placeholder="➕ {{ __('کاری زیادە (وەک: گۆڕینی گڵۆپ)') }}" class="{{ $input }} flex-1">
                <input type="number" step="0.25" wire:model="newHours" class="{{ $input }} w-24" title="{{ __('کاتژمێر') }}">
                <button type="submit" class="rounded-lg bg-emerald-600 px-4 py-1.5 text-sm font-bold text-white">{{ __('زیادکردن') }}</button>
            </form>
        @endif
    </div>

    {{-- ✅ QC --}}
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="{{ $card }} space-y-3">
            <h2 class="font-bold">✅ {{ __('پشکنینی کوالیتی (QC Checklist)') }}</h2>
            @if ($wo->status === 'qc')
                @can('qc.perform')
                    @foreach (\App\Models\QcCheck::CHECKLIST as $key => $label)
                        <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-slate-200 px-3 py-2.5 text-sm hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800">
                            <input type="checkbox" wire:model="qc.{{ $key }}" class="h-5 w-5 rounded text-emerald-600">
                            <span>{{ __($label) }}</span>
                        </label>
                    @endforeach
                    <textarea wire:model="findings" rows="2" placeholder="{{ __('ئەگەر کێشەیەک هەیە، لێرە بینووسە (پێویستە ئەگەر هەر خاڵێک ✗ بێت)') }}" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"></textarea>
                    <button type="button" wire:click="submitQc" class="w-full rounded-xl bg-emerald-600 py-2.5 text-sm font-bold text-white hover:bg-emerald-700">{{ __('تۆمارکردنی QC') }}</button>
                @else
                    <p class="text-sm text-slate-500">{{ __('چاوەڕێی پشکنەری کوالیتییە.') }}</p>
                @endcan
            @elseif (in_array($wo->status, ['open', 'in_progress'], true))
                <p class="text-sm text-slate-500">⏳ {{ __('کاتێک هەموو کارەکان تەواو بوون، QC دەکرێتەوە.') }}</p>
            @endif

            @foreach ($wo->qcChecks as $q)
                <div class="rounded-xl p-3 text-xs {{ $q->passed ? 'bg-emerald-50 dark:bg-emerald-950/30' : 'bg-rose-50 dark:bg-rose-950/30' }}">
                    <b>{{ $q->passed ? '✅ '.__('تێپەڕی') : '❌ '.__('تێنەپەڕی') }}</b> · {{ $q->inspector?->name }} · {{ $q->checked_at?->format('Y-m-d H:i') }}
                    @if ($q->findings) <div class="mt-1">💬 {{ $q->findings }}</div> @endif
                </div>
            @endforeach
        </div>

        <div class="{{ $card }} space-y-3">
            <h2 class="font-bold">🚗 {{ __('ڕادەستکردنەوە') }}</h2>
            @if ($wo->status === 'ready')
                <p class="rounded-xl bg-emerald-50 p-3 text-sm dark:bg-emerald-950/30">🔔 {{ __('کڕیار ئاگادار کرایەوە کە ئۆتۆمبێلەکەی ئامادەیە.') }} ({{ $wo->ready_at?->diffForHumans() }})</p>
                @if ($canManage)
                    <button type="button" wire:click="deliver" wire:confirm="{{ __('ئۆتۆمبێلەکە ڕادەستی کڕیار کرایەوە؟') }}" class="w-full rounded-xl bg-blue-600 py-3 text-sm font-bold text-white hover:bg-blue-700">🚗 {{ __('ڕادەستکرایەوە بە کڕیار') }}</button>
                @endif
            @elseif ($wo->status === 'delivered')
                <p class="rounded-xl bg-slate-100 p-3 text-sm dark:bg-slate-800">✅ {{ __('ڕادەستکرایەوە') }}: {{ $wo->delivered_at?->format('Y-m-d H:i') }}</p>
            @else
                <p class="text-sm text-slate-500">{{ __('دوای QC ی سەرکەوتوو ئامادە دەبێت.') }}</p>
            @endif

            {{-- 🧾 M8: پسوولە --}}
            @if (in_array($wo->status, ['ready', 'delivered'], true))
                @php $woInvoice = $wo->invoices->whereNull('voided_at')->first(); @endphp
                <div class="border-t border-slate-100 pt-3 dark:border-slate-800">
                    @if ($woInvoice)
                        <a href="{{ route('sales.invoices.show', $woInvoice) }}" class="flex items-center justify-between rounded-xl bg-slate-50 p-3 text-sm hover:bg-blue-50 dark:bg-slate-800">
                            <span>🧾 <b class="font-mono">{{ $woInvoice->invoice_number }}</b> · {{ $woInvoice->statusLabel() }}</span>
                            <b>{{ number_format((float) $woInvoice->grand_total) }} {{ __('د.ع') }}</b>
                        </a>
                    @elseif (auth()->user()->can('sales.create'))
                        <button type="button" wire:click="createInvoice" class="w-full rounded-xl bg-emerald-600 py-3 text-sm font-bold text-white hover:bg-emerald-700">🧾 {{ __('دروستکردنی پسوولە') }} (M8)</button>
                    @endif
                </div>
            @endif
        </div>
    </div>
</div>
