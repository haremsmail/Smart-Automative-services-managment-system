@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $statusTone = ['operational' => 'bg-emerald-100 text-emerald-800', 'maintenance' => 'bg-amber-100 text-amber-800', 'broken' => 'bg-rose-100 text-rose-800', 'retired' => 'bg-slate-200 text-slate-600'];
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🏗️ {{ __('ئامێرەکانی وۆرکشۆپ') }}</h1>
            <p class="text-sm text-slate-500">{{ __('خشتەی خزمەت و کالیبریشنی لیفت، تەرازوو و ئامێرەکان') }}</p>
        </div>
        <button type="button" wire:click="create" class="rounded-xl bg-blue-600 px-4 py-2 font-bold text-white">➕ {{ __('ئامێری نوێ') }}</button>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">🏗️ {{ __('ئامێر') }}</div><div class="text-2xl font-black">{{ $stats['total'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">⛔ {{ __('کاتی خزمەت تێپەڕیوە') }}</div><div class="text-2xl font-black text-rose-600">{{ $stats['overdue'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">⚠️ {{ __('لە ٧ ڕۆژدا') }}</div><div class="text-2xl font-black text-amber-600">{{ $stats['soon'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">🔧 {{ __('کار ناکات') }}</div><div class="text-2xl font-black">{{ $stats['down'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💸 {{ __('تێچووی ئەمساڵ') }}</div><div class="text-2xl font-black">{{ number_format($stats['cost']) }}</div></div>
    </div>

    @if ($showForm)
        <form wire:submit="save" class="{{ $card }} grid gap-3 border-blue-300 sm:grid-cols-2 lg:grid-cols-4">
            <div class="font-bold sm:col-span-2 lg:col-span-4">{{ $editingId ? '✏️ '.__('دەستکاریکردنی ئامێر') : '➕ '.__('ئامێری نوێ') }}</div>
            <label class="text-sm sm:col-span-2">{{ __('ناو') }}<input type="text" wire:model="form.name" placeholder="{{ __('لیفتی ژمارە ١') }}" class="{{ $input }}"></label>
            <label class="text-sm">{{ __('جۆر') }}<select wire:model="form.equipment_type" class="{{ $input }}">@foreach (\App\Models\Equipment::TYPES as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select></label>
            <label class="text-sm">{{ __('ژمارەی زنجیرە') }}<input type="text" wire:model="form.serial_number" dir="ltr" class="{{ $input }}"></label>
            <label class="text-sm">{{ __('لق') }}<select wire:model="form.branch_id" class="{{ $input }}"><option value="">—</option>@foreach ($branches as $b)<option value="{{ $b->id }}">{{ $b->name }}</option>@endforeach</select></label>
            <label class="text-sm">{{ __('ڕێکەوتی کڕین') }}<input type="date" wire:model="form.purchase_date" class="{{ $input }}"></label>
            <label class="text-sm">{{ __('هەر چەند ڕۆژ جارێک خزمەت') }}<input type="number" min="1" wire:model="form.service_interval_days" class="{{ $input }}"></label>
            <label class="text-sm">{{ __('خزمەتی داهاتوو') }}<input type="date" wire:model="form.next_service_due" class="{{ $input }}"></label>
            <label class="text-sm sm:col-span-2 lg:col-span-4">{{ __('تێبینی') }}<input type="text" wire:model="form.notes" class="{{ $input }}"></label>
            @foreach (['form.name', 'form.serial_number', 'form.service_interval_days', 'form.purchase_date'] as $f) @error($f) <div class="text-xs text-rose-600 sm:col-span-2 lg:col-span-4">{{ $message }}</div> @enderror @endforeach
            <div class="flex gap-2 sm:col-span-2 lg:col-span-4">
                <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 font-bold text-white">💾 {{ __('پاشەکەوت') }}</button>
                <button type="button" wire:click="cancel" class="px-3 py-2 text-sm text-slate-500">{{ __('پاشگەزبوونەوە') }}</button>
            </div>
        </form>
    @endif

    <div class="space-y-3">
        @forelse ($items as $eq)
            <div class="{{ $card }} {{ $eq->isOverdue() ? 'border-rose-300' : ($eq->isDueSoon() ? 'border-amber-300' : '') }}" wire:key="eq-{{ $eq->id }}">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="font-bold">{{ $eq->name }} <span class="rounded-full px-2 py-0.5 text-xs {{ $statusTone[$eq->status] ?? '' }}">{{ $eq->statusLabel() }}</span></div>
                        <div class="text-xs text-slate-500">{{ $eq->typeLabel() }}@if ($eq->serial_number) · <span dir="ltr">{{ $eq->serial_number }}</span>@endif @if ($eq->branch) · {{ $eq->branch->name }} @endif · {{ __('هەر :d ڕۆژ', ['d' => $eq->service_interval_days]) }}</div>
                        <div class="text-sm {{ $eq->isOverdue() ? 'font-bold text-rose-600' : ($eq->isDueSoon() ? 'font-bold text-amber-600' : '') }}">
                            🔧 {{ __('خزمەتی داهاتوو') }}: {{ $eq->next_service_due?->format('Y-m-d') ?? '—' }}
                            @if ($eq->isOverdue()) ⛔ {{ __('تێپەڕیوە') }} @elseif ($eq->isDueSoon()) ⚠️ {{ __('نزیکە') }} @endif
                            @if ($eq->last_service_at) <span class="text-xs font-normal text-slate-500">· {{ __('دوایین') }}: {{ $eq->last_service_at->format('Y-m-d') }}</span> @endif
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <select wire:change="setStatus({{ $eq->id }}, $event.target.value)" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800">
                            @foreach (\App\Models\Equipment::STATUSES as $k => $v)<option value="{{ $k }}" @selected($eq->status === $k)>{{ __($v) }}</option>@endforeach
                        </select>
                        <button type="button" wire:click="toggle({{ $eq->id }})" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white">🔧 {{ __('تۆمارکردنی خزمەت') }}</button>
                        <button type="button" wire:click="edit({{ $eq->id }})" class="rounded-lg px-2 py-1.5 text-xs text-slate-500">✏️</button>
                    </div>
                </div>

                @if ($openId === $eq->id)
                    <form wire:submit="saveLog" class="mt-3 grid gap-2 border-t border-slate-100 pt-3 sm:grid-cols-3 dark:border-slate-800">
                        <select wire:model="log.kind" class="{{ $input }}">@foreach (\App\Models\EquipmentMaintenance::KINDS as $k => $v)<option value="{{ $k }}">{{ __($v) }}</option>@endforeach</select>
                        <input type="text" wire:model="log.service_type" placeholder="{{ __('چی کرا؟ (زەیتی هایدرۆلیک، کالیبریشن...)') }}" class="{{ $input }}">
                        <input type="date" wire:model="log.date" class="{{ $input }}">
                        <input type="number" min="0" wire:model="log.cost" placeholder="{{ __('تێچوو (د.ع)') }}" class="{{ $input }}">
                        <input type="text" wire:model="log.performed_by" placeholder="{{ __('کێ کردی؟ (کۆمپانیا/وەستا)') }}" class="{{ $input }}">
                        <input type="text" wire:model="log.notes" placeholder="{{ __('تێبینی') }}" class="{{ $input }}">
                        @error('log.service_type') <div class="text-xs text-rose-600 sm:col-span-3">{{ $message }}</div> @enderror
                        @error('log.date') <div class="text-xs text-rose-600 sm:col-span-3">{{ $message }}</div> @enderror
                        <button type="submit" class="rounded-xl bg-emerald-600 py-2 font-bold text-white sm:col-span-3">💾 {{ __('تۆمارکردن') }} <span class="text-xs font-normal">({{ __('تێچوو وەک خەرجی تۆمار دەکرێت') }})</span></button>
                    </form>
                    @if ($history->isNotEmpty())
                        <table class="mt-3 w-full text-sm">
                            @foreach ($history as $h)
                                <tr class="border-t border-slate-100 dark:border-slate-800">
                                    <td class="p-2 text-xs text-slate-500">{{ $h->service_date->format('Y-m-d') }}</td>
                                    <td class="p-2">{{ $h->kindLabel() }} · {{ $h->service_type }} @if ($h->notes)<span class="text-xs text-slate-400">· {{ $h->notes }}</span>@endif</td>
                                    <td class="p-2 text-xs">{{ $h->performed_by }}</td>
                                    <td class="p-2 text-end">{{ number_format((float) $h->cost) }}</td>
                                </tr>
                            @endforeach
                        </table>
                    @endif
                @endif
            </div>
        @empty
            <div class="{{ $card }} text-center text-slate-400">{{ __('هیچ ئامێرێک تۆمار نەکراوە.') }}</div>
        @endforelse
    </div>
</div>
