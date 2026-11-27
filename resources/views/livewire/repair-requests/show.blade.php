@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-6 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $steps = ['pending' => 'نێردرا', 'accepted' => 'وەرگیرا', 'dispatched' => 'لە ڕێگادایە', 'arrived' => 'گەیشت', 'closed' => 'داخرا'];
    $order = ['pending' => 0, 'accepted' => 1, 'dispatched' => 2, 'arrived' => 3, 'resolved' => 4, 'towed' => 4];
    $current = $order[$r->status] ?? -1;
@endphp

<div class="mx-auto max-w-5xl space-y-6" wire:poll.30s>
    {{-- Header --}}
    <div class="{{ $card }}">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="font-mono text-2xl font-black">{{ $r->reference }}</h1>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $r->statusLabel() }}</span>
                </div>
                <div class="mt-1 text-lg font-bold text-rose-600">🚨 {{ $r->issueLabel() }}</div>
                <div class="text-xs text-slate-500">{{ $r->created_at->format('Y-m-d H:i') }} · {{ $r->created_at->diffForHumans() }}</div>
            </div>
            <a href="{{ route('repair-requests.index') }}" class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs dark:border-slate-700">گەڕانەوە</a>
        </div>

        {{-- Progress --}}
        @if ($current >= 0)
            <div class="mt-5 flex items-center gap-1">
                @foreach (array_values($steps) as $i => $label)
                    <div class="flex-1 text-center">
                        <div class="h-2 rounded-full {{ $i <= $current ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-slate-700' }}"></div>
                        <div class="mt-1 text-[10px] {{ $i <= $current ? 'font-bold text-emerald-700 dark:text-emerald-400' : 'text-slate-400' }}">{{ $label }}</div>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($r->cancel_reason) <div class="mt-4 rounded-xl bg-slate-100 p-3 text-xs dark:bg-slate-800">هۆکار: {{ $r->cancel_reason }}</div> @endif
        @if ($r->resolution_notes) <div class="mt-4 rounded-xl bg-emerald-50 p-3 text-xs dark:bg-emerald-950/40">✅ {{ $r->resolution_notes }}</div> @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-5">
        <div class="space-y-6 lg:col-span-3">
            {{-- Map --}}
            <div class="{{ $card }} p-0 overflow-hidden">
                <iframe class="h-72 w-full border-0" loading="lazy" src="https://maps.google.com/maps?q={{ $r->latitude }},{{ $r->longitude }}&z=15&output=embed"></iframe>
                <div class="flex flex-wrap items-center justify-between gap-2 p-4 text-xs">
                    <span>📍 {{ $r->location_note ?? 'شوێنی GPS ی کڕیار' }} @if ($r->distance_km !== null) · <b>{{ $r->distance_km }} کم</b> لە {{ $r->branch?->name }} @endif</span>
                    <a href="{{ $r->mapUrl() }}" target="_blank" rel="noopener" class="rounded-lg bg-blue-600 px-3 py-1.5 font-semibold text-white">کردنەوە لە Google Maps ↗</a>
                </div>
            </div>

            {{-- 📡 شوێنی ڕاستەوخۆی وەستا --}}
            @if ($r->isTracking())
                <div class="{{ $card }} flex flex-wrap items-center justify-between gap-3 text-sm">
                    @if ($r->hasTechnicianLocation())
                        <div>
                            <div class="font-bold">📡 {{ $r->technician?->name }}: <span class="text-violet-600">{{ number_format($r->technicianDistanceKm(), 1) }} کم</span> دوورە لە کڕیار</div>
                            <div class="text-xs text-slate-500">دوایین نوێکردنەوە: {{ $r->technician_location_at?->diffForHumans() }}</div>
                        </div>
                        <a href="https://www.google.com/maps?q={{ $r->technician_latitude }},{{ $r->technician_longitude }}" target="_blank" rel="noopener"
                           class="rounded-lg bg-violet-600 px-3 py-1.5 text-xs font-semibold text-white">شوێنی وەستا ↗</a>
                    @else
                        <div class="text-xs text-slate-500">📡 هێشتا شوێنی وەستا نەگەیشتووە. وەستا دەبێت پەڕەی <b>«🧰 کاری من»</b> لەسەر تەلەفۆنەکەی بکاتەوە.</div>
                    @endif
                </div>
            @endif

            {{-- Customer & vehicle --}}
            <div class="{{ $card }} grid gap-4 sm:grid-cols-2">
                <div>
                    <div class="text-[11px] text-slate-400">کڕیار</div>
                    <a href="{{ route('customers.show', $r->customer_id) }}" class="font-bold text-blue-600 hover:underline">{{ $r->customer?->full_name }}</a>
                    <div class="font-mono text-xs" dir="ltr"><a href="tel:{{ $r->customer?->phone }}">📞 {{ $r->customer?->phone }}</a></div>
                </div>
                <div>
                    <div class="text-[11px] text-slate-400">ئۆتۆمبێل</div>
                    <a href="{{ route('vehicles.show', $r->vehicle_id) }}" class="font-mono font-bold text-blue-600 hover:underline">{{ $r->vehicle?->plate_number }}</a>
                    <div class="text-xs text-slate-500">{{ $r->vehicle?->title() }}</div>
                </div>
                @if ($r->description)
                    <div class="sm:col-span-2 rounded-xl bg-blue-50 p-3 text-xs dark:bg-blue-950/30">💬 {{ $r->description }}</div>
                @endif
            </div>
        </div>

        <div class="space-y-6 lg:col-span-2">
            {{-- Actions --}}
            @can('repair_requests.manage')
                @if ($r->isOpen())
                    <div class="{{ $card }} space-y-3">
                        <h2 class="text-sm font-bold">کردارەکان</h2>

                        @if ($r->status === 'pending')
                            <button type="button" wire:click="accept" class="w-full rounded-xl bg-amber-500 py-2.5 text-xs font-bold text-white hover:bg-amber-600">✓ وەرگرتن</button>
                        @endif

                        @if (in_array($r->status, ['pending', 'accepted']))
                            <button type="button" wire:click="dispatchTechnician('auto')" class="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-bold text-white hover:bg-blue-700">🤖 ناردنی باشترین وەستا (AI)</button>
                        @endif

                        @if ($r->status === 'dispatched')
                            <button type="button" wire:click="arrived" class="w-full rounded-xl bg-violet-600 py-2.5 text-xs font-bold text-white hover:bg-violet-700">📍 وەستا گەیشت</button>
                        @endif

                        @if ($r->status === 'arrived')
                            <textarea wire:model="notes" rows="2" placeholder="چی کرا؟ (باتری گۆڕدرا...)" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800"></textarea>
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" wire:click="close('resolved')" class="rounded-xl bg-emerald-600 py-2.5 text-xs font-bold text-white">✅ لە شوێنی خۆی چاککرا</button>
                                <button type="button" wire:click="close('towed')" class="rounded-xl bg-teal-600 py-2.5 text-xs font-bold text-white">🚛 ڕاکێشرا بۆ گەراج</button>
                            </div>
                        @endif

                        @if (in_array($r->status, ['pending', 'accepted']))
                            <div class="flex gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                                <input wire:model="reject_reason" placeholder="هۆکاری ڕەتکردنەوە" class="flex-1 rounded-xl border border-slate-300 px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                <button type="button" x-on:click="if (confirm('ڕەتبکرێتەوە؟')) $wire.reject()" class="rounded-xl border border-rose-300 px-3 text-xs font-semibold text-rose-600">ڕەتکردنەوە</button>
                            </div>
                        @endif
                    </div>
                @endif
            @endcan

            {{-- AI ranking --}}
            @if ($ranking->isNotEmpty())
                <div class="{{ $card }}">
                    <h2 class="mb-3 text-sm font-bold">🤖 AI Dispatch: وەستاکان بۆ ئێستا</h2>
                    <div class="space-y-2">
                        @foreach ($ranking as $i => $row)
                            <div wire:key="rk-{{ $row['user']->id }}" class="rounded-xl border p-2.5 text-[11px] {{ $row['available'] ? 'border-slate-200 dark:border-slate-700' : 'border-slate-100 opacity-50 dark:border-slate-800' }}">
                                <div class="flex items-center justify-between">
                                    <b>{{ $row['available'] ? (['🥇', '🥈', '🥉'][$i] ?? '👨‍🔧') : '⛔' }} {{ $row['user']->name }}</b>
                                    <span class="font-mono">{{ $row['score'] }}/100</span>
                                </div>
                                @foreach ($row['reasons'] as $reason)
                                    <div class="text-slate-500">{{ $reason['ok'] === true ? '✓' : ($reason['ok'] === 'partial' ? '◐' : '✗') }} {{ $reason['text'] }}</div>
                                @endforeach
                                @can('repair_requests.manage')
                                    @if ($row['available'])
                                        <button type="button" wire:click="dispatchTechnician('{{ $row['user']->id }}')" class="mt-1.5 rounded-lg bg-blue-600 px-3 py-1 font-semibold text-white">ناردن</button>
                                    @endif
                                @endcan
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            @if ($r->technician)
                <div class="{{ $card }}">
                    <div class="text-[11px] text-slate-400">👨‍🔧 وەستای نێردراو</div>
                    <div class="font-bold">{{ $r->technician->name }}</div>
                    @if ($r->dispatched_at) <div class="text-[11px] text-slate-500">نێردرا: {{ $r->dispatched_at->format('H:i') }}</div> @endif
                    @if ($r->arrived_at) <div class="text-[11px] text-slate-500">گەیشت: {{ $r->arrived_at->format('H:i') }} ({{ $r->dispatched_at?->diffInMinutes($r->arrived_at) }} خولەک)</div> @endif
                </div>
            @endif

            {{-- History --}}
            <div class="{{ $card }}">
                <h2 class="mb-3 text-sm font-bold">مێژوو</h2>
                <ul class="space-y-2 text-[11px]">
                    @foreach ($history as $log)
                        <li class="border-b border-slate-100 pb-1.5 dark:border-slate-800">
                            <div class="flex justify-between"><span>{{ isset($log->new_values['status']) ? (\App\Models\RepairRequest::STATUSES[$log->new_values['status']] ?? $log->action) : $log->action }}</span><span class="text-slate-400">{{ $log->created_at->format('m/d H:i') }}</span></div>
                            <div class="text-slate-400">{{ $log->user?->name ?? 'سیستەم' }}</div>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </div>
</div>
