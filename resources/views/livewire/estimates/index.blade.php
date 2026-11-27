@php
    $badge = [
        'draft' => 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
        'sent' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200',
        'approved' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
        'partially_approved' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200',
        'declined' => 'bg-rose-100 text-rose-800 dark:bg-rose-900/50 dark:text-rose-200',
        'expired' => 'bg-slate-200 text-slate-500 dark:bg-slate-800 dark:text-slate-400',
    ];
@endphp

<div class="space-y-6" wire:poll.30s>
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
        <div>
            <h1 class="text-2xl font-bold text-slate-900 dark:text-white">💬 خەمڵاندن و پەسەندکردن</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">ڕاوێژکار تێچوو و کات دەخەمڵێنێت، بە WhatsApp/SMS/ئەپ دەینێرێت، کڕیار هەر پارچەیەک جیا پەسەند دەکات.</p>
        </div>
        @if ($waiting) <span class="rounded-xl bg-amber-500 px-4 py-2 text-sm font-bold text-white">⏳ {{ $waiting }} چاوەڕێی کڕیار</span> @endif
    </div>

    @can('estimates.manage')
        <form wire:submit="create" class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-end dark:border-slate-800 dark:bg-slate-900">
            <div class="relative flex-1">
                <label class="text-xs text-slate-500">خەمڵاندنی نوێ بۆ ئۆتۆمبێل (یان لە پەڕەی پشکنینەوە دروستی بکە)</label>
                <input type="text" wire:model.live.debounce.300ms="plate" placeholder="ژمارەی تابلۆ" autocomplete="off" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono dark:border-slate-700 dark:bg-slate-800">
                @if ($matches->isNotEmpty())
                    <div class="absolute z-10 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-800">
                        @foreach ($matches as $v)
                            <button type="button" wire:click="pickVehicle({{ $v->id }})" class="flex w-full justify-between px-3 py-2 text-start text-sm hover:bg-blue-50 dark:hover:bg-slate-700">
                                <span class="font-mono font-bold">{{ $v->plate_number }}</span><span class="text-xs text-slate-500">{{ $v->customer?->full_name }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
                @error('vehicle_id') <div class="mt-1 text-xs text-rose-600">{{ $message }}</div> @enderror
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">➕ دروستکردن</button>
        </form>
    @endcan

    <div class="flex flex-wrap gap-2">
        @foreach (['' => 'هەموو'] + \App\Models\Estimate::STATUSES as $key => $label)
            <button type="button" wire:click="$set('status', '{{ $key }}')" class="rounded-xl px-3 py-1.5 text-xs font-semibold {{ $status === $key ? 'bg-blue-600 text-white' : 'border border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">{{ $label }}</button>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                <tr>
                    <th class="px-4 py-3 text-start">ژمارە</th>
                    <th class="px-4 py-3 text-start">ئۆتۆمبێل / کڕیار</th>
                    <th class="px-4 py-3 text-start">کۆ</th>
                    <th class="px-4 py-3 text-start">ناردن</th>
                    <th class="px-4 py-3 text-start">دۆخ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($estimates as $e)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('estimates.show', $e) }}" class="font-mono font-bold text-blue-600 hover:underline">{{ $e->estimate_number }}</a>
                            <div class="text-xs text-slate-400">{{ $e->lines_count }} دێڕ · {{ $e->created_at->diffForHumans() }}</div>
                        </td>
                        <td class="px-4 py-3"><div class="font-mono font-bold">{{ $e->vehicle?->plate_number }}</div><div class="text-xs text-slate-500">{{ $e->customer?->full_name }}</div></td>
                        <td class="px-4 py-3 font-bold">{{ number_format((float) $e->grand_total) }} د.ع</td>
                        <td class="px-4 py-3 text-xs">
                            @if ($e->sent_at) {{ ['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'app' => 'ئەپ'][$e->sent_via] ?? $e->sent_via }} · {{ $e->sent_at->diffForHumans() }} @else — @endif
                            @if ($e->viewed_at) <div class="text-emerald-600">👁️ بینرا</div> @endif
                        </td>
                        <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $badge[$e->effectiveStatus()] ?? '' }}">{{ $e->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-slate-500">هێشتا هیچ خەمڵاندنێک نییە.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $estimates->links() }}</div>
</div>
