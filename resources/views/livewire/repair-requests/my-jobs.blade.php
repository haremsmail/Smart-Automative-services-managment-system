@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
@endphp

{{--
    🧰 کاری من (وەستا)
    ئەم پەڕەیە لەسەر تەلەفۆنی وەستا کراوە دەبێت. JavaScript هەر ١٠ چرکە شوێنی GPS دەنێرێت بۆ سێرڤەر.
    ⚠️ وێبگەڕ تەنها لە «شوێنی پارێزراو» GPS دەدات: https:// یان http://localhost
--}}
<div class="mx-auto max-w-3xl space-y-5" wire:poll.15s
     x-data="{
        status: 'starting',   // starting | sharing | denied | unsupported
        lastSent: null,
        watchId: null,
        lastPush: 0,
        init() {
            if (! window.isSecureContext || ! navigator.geolocation) { this.status = 'unsupported'; return; }
            this.watchId = navigator.geolocation.watchPosition(
                (pos) => this.push(pos.coords.latitude, pos.coords.longitude),
                (err) => { this.status = err.code === 1 ? 'denied' : 'starting'; },
                { enableHighAccuracy: true, maximumAge: 5000, timeout: 20000 }
            );
        },
        push(lat, lng) {
            this.status = 'sharing';
            const now = Date.now();
            if (now - this.lastPush < 10000) return;       // 🔋 هەر ١٠ چرکە جارێک
            this.lastPush = now;
            document.querySelectorAll('[data-job-id]').forEach((el) => {
                $wire.shareLocation(parseInt(el.dataset.jobId), lat, lng);
            });
            this.lastSent = new Date().toLocaleTimeString();
        },
        destroy() { if (this.watchId !== null) navigator.geolocation.clearWatch(this.watchId); }
     }">

    <div class="{{ $card }}">
        <h1 class="text-2xl font-black">🧰 کاری من</h1>
        <p class="mt-1 text-sm text-slate-500">ئەو داواکارییانەی بۆت نێردراون. ئەم پەڕەیە کراوە بهێڵە تا کڕیار بزانێت لە کوێیت.</p>

        {{-- دۆخی ناردنی شوێن --}}
        <div class="mt-4 rounded-xl p-3 text-sm font-semibold"
             :class="{
                'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300': status === 'sharing',
                'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300': status === 'starting',
                'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300': status === 'denied' || status === 'unsupported',
             }">
            <span x-show="status === 'sharing'">📡 شوێنەکەت ڕاستەوخۆ دەنێردرێت بۆ کڕیار <span class="font-mono text-xs" x-text="lastSent ? '(' + lastSent + ')' : ''"></span></span>
            <span x-show="status === 'starting'">⏳ چاوەڕێی GPS... (ئەگەر پرسیاری کرد، Allow دابگرە)</span>
            <span x-show="status === 'denied'">❌ ڕێگەت بە GPS نەداوە. لە ڕێکخستنی وێبگەڕ ڕێگەی Location بدە.</span>
            <span x-show="status === 'unsupported'">⚠️ ئەم وێبگەڕە GPS نادات. پەڕەکە بە https:// یان http://localhost بکەرەوە.</span>
        </div>
    </div>

    @forelse ($jobs as $job)
        <div class="{{ $card }} space-y-4" wire:key="job-{{ $job->id }}" data-job-id="{{ $job->id }}">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <div class="font-mono text-lg font-black">{{ $job->reference }}</div>
                    <div class="font-bold text-rose-600">🚨 {{ $job->issueLabel() }}</div>
                </div>
                <span class="rounded-full bg-violet-100 px-3 py-1 text-xs font-bold text-violet-700 dark:bg-violet-900/40 dark:text-violet-300">{{ $job->statusLabel() }}</span>
            </div>

            {{-- 📍 شوێنی کڕیار (wire:ignore: نەخشەکە لە هەر poll ێکدا دووبارە بار نابێتەوە) --}}
            <div wire:ignore class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-800">
                <iframe class="h-64 w-full border-0" loading="lazy" src="https://maps.google.com/maps?q={{ $job->latitude }},{{ $job->longitude }}&z=15&output=embed"></iframe>
            </div>

            <div class="grid gap-3 text-sm sm:grid-cols-2">
                <div>
                    <div class="text-[11px] text-slate-400">کڕیار</div>
                    <div class="font-bold">{{ $job->customer?->full_name }}</div>
                    @if ($job->customer?->phone)
                        <a href="tel:{{ $job->customer->phone }}" class="font-mono text-xs text-blue-600" dir="ltr">📞 {{ $job->customer->phone }}</a>
                    @endif
                </div>
                <div>
                    <div class="text-[11px] text-slate-400">ئۆتۆمبێل</div>
                    <div class="font-mono font-bold">{{ $job->vehicle?->plate_number }}</div>
                    <div class="text-xs text-slate-500">{{ $job->vehicle?->title() }}</div>
                </div>
                @if ($job->location_note)
                    <div class="sm:col-span-2 text-xs">📍 {{ $job->location_note }}</div>
                @endif
                @if ($job->description)
                    <div class="sm:col-span-2 rounded-xl bg-blue-50 p-3 text-xs dark:bg-blue-950/30">💬 {{ $job->description }}</div>
                @endif
                @if ($job->technicianDistanceKm() !== null)
                    <div class="sm:col-span-2 text-xs text-slate-500">🚗 دووریت لە کڕیار: <b>{{ number_format($job->technicianDistanceKm(), 1) }} کم</b></div>
                @endif
            </div>

            <div class="grid gap-2 sm:grid-cols-2">
                <a href="{{ $job->navigationUrl() }}" target="_blank" rel="noopener"
                   class="rounded-xl bg-blue-600 py-3 text-center text-sm font-bold text-white hover:bg-blue-700">🧭 ڕێنمایی بۆ لای کڕیار (Google Maps)</a>
                @if ($job->status === 'dispatched')
                    <button type="button" wire:click="arrived({{ $job->id }})" wire:confirm="دڵنیایت گەیشتیتە لای کڕیار؟"
                            class="rounded-xl bg-violet-600 py-3 text-sm font-bold text-white hover:bg-violet-700">📍 گەیشتم</button>
                @else
                    <div class="rounded-xl bg-emerald-50 py-3 text-center text-sm font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300">✅ گەیشتوویت. ڕاوێژکار داواکارییەکە دادەخات.</div>
                @endif
            </div>
        </div>
    @empty
        <div class="{{ $card }} py-12 text-center text-slate-500">
            <div class="text-4xl">☕</div>
            <div class="mt-2 font-semibold">ئێستا هیچ کارێکت نییە.</div>
            <div class="text-xs">کاتێک ڕاوێژکار داواکارییەکت بۆ دەنێرێت، لێرە دەردەکەوێت.</div>
        </div>
    @endforelse
</div>
