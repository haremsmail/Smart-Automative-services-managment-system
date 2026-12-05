@php $input = 'w-full rounded-lg border border-slate-300 px-2.5 py-2 text-sm dark:border-slate-700 dark:bg-slate-800'; @endphp

<div class="mx-auto max-w-4xl space-y-6">
    <div>
        <h1 class="text-2xl font-bold">🚚 {{ __('دابینکەران') }}</h1>
        <p class="text-sm text-slate-500">{{ __('ماوەی گەیاندن (چەند ڕۆژ دەخایەنێت تا کاڵا دەگات) بۆ پێشبینی داواکردن بەکاردێت.') }}</p>
    </div>

    @can('purchasing.manage')
        <form wire:submit="save" @class(['grid gap-3 rounded-2xl border bg-white p-5 shadow-sm sm:grid-cols-5 dark:bg-slate-900', 'border-amber-400 ring-2 ring-amber-200 dark:ring-amber-900' => $editingId, 'border-slate-200 dark:border-slate-800' => ! $editingId])>
            @if ($editingId)
                <div class="text-sm font-bold text-amber-700 sm:col-span-5 dark:text-amber-300">✏️ {{ __('دەستکاریکردنی دابینکەر') }}</div>
            @endif
            <div class="sm:col-span-2"><label class="text-xs text-slate-500">{{ __('ناو *') }}</label><input type="text" wire:model="form.name" class="{{ $input }}">@error('form.name') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
            <div><label class="text-xs text-slate-500">{{ __('کەسی پەیوەندی') }}</label><input type="text" wire:model="form.contact_person" class="{{ $input }}"></div>
            <div><label class="text-xs text-slate-500">{{ __('تەلەفۆن') }}</label><input type="text" wire:model="form.phone" dir="ltr" class="{{ $input }}"></div>
            <div><label class="text-xs text-slate-500">{{ __('ماوەی گەیاندن (ڕۆژ)') }}</label><input type="number" wire:model="form.lead_time_days" class="{{ $input }}"></div>
            <div class="flex gap-2 sm:col-span-5">
                <button type="submit" class="flex-1 rounded-xl bg-blue-600 py-2 text-sm font-bold text-white">@if ($editingId) 💾 {{ __('پاشەکەوتکردن') }} @else ➕ {{ __('زیادکردن') }} @endif</button>
                @if ($editingId)
                    <button type="button" wire:click="cancel" class="rounded-xl border border-slate-300 px-4 py-2 text-sm dark:border-slate-700">{{ __('پاشگەزبوونەوە') }}</button>
                @endif
            </div>
        </form>
    @endcan

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        @forelse ($suppliers as $s)
            <div class="flex items-center justify-between gap-3 border-b border-slate-100 px-5 py-3 text-sm last:border-0 dark:border-slate-800">
                <div><a href="{{ route('procurement.suppliers.show', $s) }}" class="font-bold hover:text-blue-600">{{ $s->name }} ⭐</a> <span class="text-xs text-slate-500">{{ $s->contact_person }} @if ($s->phone) · <span dir="ltr">{{ $s->phone }}</span> @endif</span></div>
                <div class="flex gap-2 text-xs">
                    <span class="rounded-full bg-blue-100 px-2.5 py-1 font-bold text-blue-700 dark:bg-blue-900/40 dark:text-blue-300">🚚 {{ $s->lead_time_days }} {{ __('ڕۆژ') }}</span>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 dark:bg-slate-800">{{ $s->purchase_orders_count }} {{ __('فەرمان') }}</span>
                    @can('purchasing.manage')
                        <button type="button" wire:click="edit({{ $s->id }})" class="rounded-full bg-amber-100 px-2.5 py-1 font-bold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">✏️ {{ __('دەستکاری') }}</button>
                    @endcan
                </div>
            </div>
        @empty
            <div class="p-10 text-center text-slate-500">{{ __('هێشتا هیچ دابینکەرێک نییە.') }}</div>
        @endforelse
    </div>
</div>
