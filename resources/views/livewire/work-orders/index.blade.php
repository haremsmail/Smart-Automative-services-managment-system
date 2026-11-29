@php
    $col = [
        'open' => ['title' => __('کراوە'), 'dot' => 'bg-slate-400', 'ring' => 'border-t-slate-400'],
        'in_progress' => ['title' => __('لە چاککردندایە'), 'dot' => 'bg-blue-500', 'ring' => 'border-t-blue-500'],
        'qc' => ['title' => __('چاوەڕێی QC'), 'dot' => 'bg-amber-500', 'ring' => 'border-t-amber-500'],
        'ready' => ['title' => __('ئامادەیە'), 'dot' => 'bg-emerald-500', 'ring' => 'border-t-emerald-500'],
    ];
@endphp

<div class="space-y-6" wire:poll.20s>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">🔧 {{ __('فەرمانی کار') }}</h1>
            <p class="text-sm text-slate-500">{{ __('لە خەمڵاندنی پەسەندکراوەوە دروست دەبێت. هەر ٢٠ چرکە نوێ دەبێتەوە.') }}</p>
        </div>
        <div class="flex gap-2">
            <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('ژمارە یان تابلۆ...') }}" class="w-56 rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
            @can('workorders.view')
                <a href="{{ route('workshop.efficiency') }}" class="rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">🏆 {{ __('کارایی وەستاکان') }}</a>
            @endcan
        </div>
    </div>

    {{-- 📺 ئێستا لە کاردایە --}}
    <div class="rounded-2xl border border-blue-200 bg-blue-50/60 p-4 dark:border-blue-900 dark:bg-blue-950/30">
        <div class="mb-2 flex items-center gap-2 text-sm font-bold"><span class="relative flex h-2.5 w-2.5"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-blue-400 opacity-75"></span><span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-blue-600"></span></span>{{ __('ئێستا لە کاردایە') }} ({{ $live->count() }})</div>
        @if ($live->isEmpty())
            <p class="text-xs text-slate-500">{{ __('ئێستا هیچ وەستایەک کار ناکات.') }}</p>
        @else
            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($live as $job)
                    <a href="{{ route('work-orders.show', $job->work_order_id) }}" class="rounded-xl bg-white p-3 text-xs shadow-sm hover:ring-2 hover:ring-blue-400 dark:bg-slate-900">
                        <div class="font-bold">👨‍🔧 {{ $job->technician?->name }}</div>
                        <div class="truncate">{{ $job->title }}</div>
                        <div class="mt-1 flex justify-between text-slate-500"><span class="font-mono">{{ $job->workOrder?->vehicle?->plate_number }}</span><span>⏱️ {{ $job->liveMinutes() }} / {{ (int) round((float) $job->flat_rate_hours * 60) }} {{ __('خولەک') }}</span></div>
                    </a>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Kanban --}}
    <div class="grid gap-4 lg:grid-cols-4">
        @foreach ($columns as $status => $orders)
            <div class="rounded-2xl border border-t-4 border-slate-200 bg-slate-50 p-3 {{ $col[$status]['ring'] }} dark:border-slate-800 dark:bg-slate-900/60">
                <div class="mb-3 flex items-center justify-between px-1">
                    <span class="flex items-center gap-2 text-sm font-bold"><span class="h-2 w-2 rounded-full {{ $col[$status]['dot'] }}"></span>{{ $col[$status]['title'] }}</span>
                    <span class="rounded-full bg-white px-2 text-xs font-bold dark:bg-slate-800">{{ $orders->count() }}</span>
                </div>
                <div class="space-y-2">
                    @forelse ($orders as $wo)
                        @php [$done, $total] = $wo->progress(); @endphp
                        <a href="{{ route('work-orders.show', $wo) }}" wire:key="wo-{{ $wo->id }}" class="block rounded-xl border border-slate-200 bg-white p-3 shadow-sm transition hover:-translate-y-0.5 hover:shadow-md dark:border-slate-700 dark:bg-slate-800">
                            <div class="flex items-center justify-between">
                                <span class="font-mono text-sm font-black text-blue-600">{{ $wo->wo_number }}</span>
                                <span class="font-mono text-xs font-bold">{{ $wo->vehicle?->plate_number }}</span>
                            </div>
                            <div class="mt-0.5 truncate text-xs text-slate-500">{{ $wo->vehicle?->title() }} · {{ $wo->customer?->full_name }}</div>
                            <div class="mt-2 h-1.5 rounded-full bg-slate-100 dark:bg-slate-700"><div class="h-1.5 rounded-full bg-emerald-500" style="width: {{ $total ? round($done / $total * 100) : 0 }}%"></div></div>
                            <div class="mt-1 flex justify-between text-[11px] text-slate-500">
                                <span>{{ $done }}/{{ $total }} {{ __('کار') }}</span>
                                <span>{{ $wo->jobCards->pluck('technician.name')->filter()->unique()->implode('، ') ?: __('وەستا دیاری نەکراوە') }}</span>
                            </div>
                        </a>
                    @empty
                        <div class="rounded-xl border border-dashed border-slate-300 p-4 text-center text-xs text-slate-400 dark:border-slate-700">—</div>
                    @endforelse
                </div>
            </div>
        @endforeach
    </div>

    @if ($delivered->isNotEmpty())
        <div class="text-xs text-slate-500">🚗 {{ __('دوایین ڕادەستکراوەکان') }}:
            @foreach ($delivered as $wo)
                <a href="{{ route('work-orders.show', $wo) }}" class="font-mono text-blue-600 hover:underline">{{ $wo->wo_number }}</a>@if (! $loop->last) · @endif
            @endforeach
        </div>
    @endif
</div>
