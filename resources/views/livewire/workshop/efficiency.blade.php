<div class="mx-auto max-w-4xl space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🏆 {{ __('کارایی وەستاکان') }}</h1>
            <p class="text-sm text-slate-500">{{ __('کارایی = کاتی خەمڵێنراو (Flat Rate) ÷ کاتی ڕاستەقینە. 100% واتە ڕێک لە کاتی خۆیدا.') }}</p>
        </div>
        <div class="flex gap-1 rounded-xl bg-slate-100 p-1 text-sm dark:bg-slate-800">
            @foreach (['today' => __('ئەمڕۆ'), 'week' => __('ئەم هەفتەیە'), 'month' => __('ئەم مانگە')] as $key => $label)
                <button type="button" wire:click="$set('period', '{{ $key }}')" class="rounded-lg px-3 py-1.5 font-semibold {{ $period === $key ? 'bg-white shadow dark:bg-slate-900' : 'text-slate-500' }}">{{ $label }}</button>
            @endforeach
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($rows as $i => $r)
            @php $eff = $r['efficiency']; $bar = min(150, (int) $eff); @endphp
            <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center gap-4">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl text-lg font-black {{ $i === 0 ? 'bg-amber-400 text-white' : 'bg-slate-100 dark:bg-slate-800' }}">{{ $i === 0 ? '🏆' : $i + 1 }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="flex justify-between">
                            <span class="font-bold">{{ $r['technician']?->name }}</span>
                            <span class="text-lg font-black {{ $eff >= 100 ? 'text-emerald-600' : ($eff >= 80 ? 'text-amber-500' : 'text-rose-600') }}">{{ $eff !== null ? $eff.'%' : '—' }}</span>
                        </div>
                        <div class="mt-1.5 h-2.5 rounded-full bg-slate-100 dark:bg-slate-800">
                            <div class="h-2.5 rounded-full {{ $eff >= 100 ? 'bg-emerald-500' : ($eff >= 80 ? 'bg-amber-500' : 'bg-rose-500') }}" style="width: {{ round($bar / 150 * 100) }}%"></div>
                        </div>
                        <div class="mt-1 text-xs text-slate-500">{{ $r['jobs'] }} {{ __('کار') }} · {{ __('خەمڵێنراو') }} {{ $r['flat_hours'] }} {{ __('کاتژمێر') }} · {{ __('ڕاستەقینە') }} {{ $r['actual_hours'] }} {{ __('کاتژمێر') }}</div>
                    </div>
                </div>
            </div>
        @empty
            <div class="rounded-2xl border border-dashed border-slate-300 p-12 text-center text-slate-500 dark:border-slate-700">{{ __('لەم ماوەیەدا هیچ کارێک تەواو نەبووە.') }}</div>
        @endforelse
    </div>
</div>
