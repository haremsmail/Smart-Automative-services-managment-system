@php
    $kb = fn ($b) => $b >= 1048576 ? round($b / 1048576, 1).' MB' : round($b / 1024).' KB';
    $reasons = ['manual' => __('دەستی'), 'daily' => __('ڕۆژانە'), 'before-restore' => __('پێش گەڕاندنەوە')];
    $fresh = $last && $last['created_at']->gt(now()->subDay());
@endphp

<div class="mx-auto max-w-5xl space-y-5">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">💾 {{ __('پاشەکەوت (Backup)') }}</h1>
            <p class="text-sm text-slate-500">{{ __('هەموو داتابەیس و وێنەکانی پشکنین. هەموو ڕۆژێک خۆکار، و :keep دانەی دوایی دەمێنێتەوە.', ['keep' => $keep]) }}</p>
        </div>
        <button type="button" wire:click="backupNow" wire:loading.attr="disabled" class="rounded-xl bg-blue-600 px-5 py-2.5 font-bold text-white hover:bg-blue-700 disabled:opacity-50">
            <span wire:loading.remove wire:target="backupNow">💾 {{ __('پاشەکەوت ئێستا') }}</span>
            <span wire:loading wire:target="backupNow">⏳ ...</span>
        </button>
    </div>

    <div class="grid gap-3 sm:grid-cols-3">
        <div @class(['rounded-2xl border p-4', 'border-emerald-300 bg-emerald-50 dark:border-emerald-800 dark:bg-emerald-950/40' => $fresh, 'border-rose-300 bg-rose-50 dark:border-rose-800 dark:bg-rose-950/40' => ! $fresh])>
            <div class="text-xs text-slate-500">{{ __('دوایین پاشەکەوت') }}</div>
            <div class="text-lg font-black">{{ $last ? $last['created_at']->diffForHumans() : __('هیچ') }}</div>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
            <div class="text-xs text-slate-500">{{ __('ژمارەی پاشەکەوت') }}</div>
            <div class="text-lg font-black">{{ $backups->count() }} / {{ $keep }}</div>
        </div>
        <div @class(['rounded-2xl border p-4', 'border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900' => $copyTo, 'border-amber-300 bg-amber-50 dark:border-amber-800 dark:bg-amber-950/40' => ! $copyTo])>
            <div class="text-xs text-slate-500">📁 {{ __('کۆپی دووەم') }}</div>
            @forelse ($copyTo as $target)
                <div class="truncate font-mono text-xs font-bold" dir="ltr" title="{{ $target }}">{{ str_contains(strtolower($target), 'onedrive') ? '☁️' : '💽' }} {{ $target }}</div>
            @empty
                <div class="font-mono text-sm font-bold">{{ __('دانەنراوە (BACKUP_COPY_TO)') }}</div>
            @endforelse
        </div>
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full min-w-[640px] text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                <tr><th class="p-3 text-start">{{ __('ناو') }}</th><th class="p-3 text-start">{{ __('جۆر') }}</th><th class="p-3 text-end">{{ __('دێڕ') }}</th><th class="p-3 text-end">{{ __('فایل') }}</th><th class="p-3 text-end">{{ __('قەبارە') }}</th><th class="p-3">{{ __('دۆخ') }}</th><th class="p-3"></th></tr>
            </thead>
            <tbody>
                @forelse ($backups as $b)
                    <tr class="border-t border-slate-100 dark:border-slate-800" wire:key="bk-{{ $b['name'] }}">
                        <td class="p-3"><div class="font-mono font-bold" dir="ltr">{{ $b['name'] }}</div><div class="text-xs text-slate-500">{{ $b['created_at']->diffForHumans() }}</div></td>
                        <td class="p-3 text-xs">{{ $reasons[$b['reason']] ?? $b['reason'] }}</td>
                        <td class="p-3 text-end">{{ number_format($b['rows']) }}</td>
                        <td class="p-3 text-end">{{ $b['files'] }}</td>
                        <td class="p-3 text-end" dir="ltr">{{ $kb($b['size']) }}</td>
                        <td class="p-3 text-center">
                            @if ($b['healthy'])
                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-xs font-bold text-emerald-700">✅ {{ __('تەندروست') }}</span>
                            @else
                                <span class="rounded-full bg-rose-100 px-2 py-0.5 text-xs font-bold text-rose-700">❌ {{ __('تێکچووە') }}</span>
                            @endif
                        </td>
                        <td class="p-3 text-end"><a href="{{ route('backups.download', $b['name']) }}" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold dark:bg-slate-800">⬇️ SQL</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="p-10 text-center text-slate-500">{{ __('هێشتا هیچ پاشەکەوتێک نییە. «پاشەکەوت ئێستا» دابگرە.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="rounded-2xl border border-slate-200 bg-white p-5 text-sm dark:border-slate-800 dark:bg-slate-900">
        <div class="mb-2 font-bold">♻️ {{ __('گەڕاندنەوە (Restore)') }}</div>
        <p class="text-slate-500">{{ __('بۆ سەلامەتی، گەڕاندنەوە تەنها لە Terminal دەکرێت. پێش گەڕاندنەوە سیستەم خۆی پاشەکەوتێکی سەلامەتی دەکات.') }}</p>
        <code class="mt-2 block rounded-lg bg-slate-100 px-3 py-2 font-mono text-xs dark:bg-slate-800" dir="ltr">php artisan backup:restore {{ $last['name'] ?? '2026-12-01_020000' }}</code>
    </div>
</div>
