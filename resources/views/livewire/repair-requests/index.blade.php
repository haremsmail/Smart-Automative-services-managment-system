@php
    $badge = [
        'pending' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-200',
        'accepted' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200',
        'dispatched' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200',
        'arrived' => 'bg-violet-100 text-violet-800 dark:bg-violet-900/50 dark:text-violet-200',
        'resolved' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
        'towed' => 'bg-teal-100 text-teal-800 dark:bg-teal-900/50 dark:text-teal-200',
        'rejected' => 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
        'cancelled' => 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
    ];
@endphp

<div class="space-y-6" wire:poll.30s>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">🚨 داواکاری چاککردنەوە</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">ئۆتۆمبێلی کڕیار لە شوێنێک تێکچووە (لە ئەپی مۆبایلەوە). ئەم پەڕەیە هەر ٣٠ چرکە نوێ دەبێتەوە.</p>
        </div>
        @if ($pendingCount)
            <span class="animate-pulse rounded-xl bg-rose-600 px-4 py-2 text-sm font-bold text-white">{{ $pendingCount }} داواکاری نوێ</span>
        @endif
    </div>

    <div class="flex flex-wrap gap-2">
        @foreach (['open' => 'کراوەکان', 'all' => 'هەموو'] + \App\Models\RepairRequest::STATUSES as $key => $label)
            <button type="button" wire:click="$set('status', '{{ $key }}')" class="rounded-xl px-3 py-1.5 text-xs font-semibold {{ $status === $key ? 'bg-blue-600 text-white' : 'border border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">{{ $label }}</button>
        @endforeach
    </div>

    <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="overflow-x-auto">
            <table class="w-full text-right text-xs">
                <thead class="border-b border-slate-200 bg-slate-50 text-slate-600 dark:border-slate-800 dark:bg-slate-800/60 dark:text-slate-300">
                    <tr>
                        <th class="px-4 py-3 font-semibold">ژمارە</th>
                        <th class="px-4 py-3 font-semibold">کڕیار / ئۆتۆمبێل</th>
                        <th class="px-4 py-3 font-semibold">کێشە</th>
                        <th class="px-4 py-3 font-semibold">📍 شوێن</th>
                        <th class="px-4 py-3 font-semibold">وەستا</th>
                        <th class="px-4 py-3 font-semibold">دۆخ</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($requests as $r)
                        <tr wire:key="rr-{{ $r->id }}" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/50">
                            <td class="whitespace-nowrap px-4 py-3">
                                <a href="{{ route('repair-requests.show', $r) }}" class="font-mono font-bold text-blue-600 hover:underline">{{ $r->reference }}</a>
                                <div class="text-[11px] text-slate-400">{{ $r->created_at->diffForHumans() }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold">{{ $r->customer?->full_name }}</div>
                                <div class="font-mono text-[11px] text-slate-500">{{ $r->vehicle?->plate_number }} · {{ $r->vehicle?->title() }}</div>
                            </td>
                            <td class="px-4 py-3">{{ $r->issueLabel() }}</td>
                            <td class="whitespace-nowrap px-4 py-3">
                                <a href="{{ $r->mapUrl() }}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">نەخشە ↗</a>
                                <div class="text-[11px] text-slate-400">{{ $r->branch?->name }}{{ $r->distance_km !== null ? ' · '.$r->distance_km.' کم' : '' }}</div>
                            </td>
                            <td class="px-4 py-3">{{ $r->technician?->name ?? '—' }}</td>
                            <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $badge[$r->status] ?? '' }}">{{ $r->statusLabel() }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-10 text-center text-slate-400">هیچ داواکارییەک نییە. 👍</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div>{{ $requests->links() }}</div>
</div>
