@php
    $tone = [
        'rose' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
        'blue' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
        'amber' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
        'emerald' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
    ];
    $iconBtn = 'relative flex h-9 w-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white';
    $panel = 'absolute top-full z-50 mt-2 overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900 dark:shadow-black/40';
@endphp

{{-- ⏱️ هەر ١٥ چرکە (کاتێک تابەکە کراوە نییە، Livewire خۆی خاوی دەکاتەوە) --}}
<div wire:poll.15s="refresh">
    {{-- 🏷️ ژمارەکە لە ناونیشانی تابی براوزەریش دەردەکەوێت، وەک (3) --}}
    <span hidden wire:key="bell-title-{{ $total }}" x-data x-init="document.title = (@js($total) > 0 ? '(' + @js($total > 99 ? '99+' : (string) $total) + ') ' : '') + document.title.replace(/^\(\d+\+?\) /, '')"></span>
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                        <button type="button" @click="open = !open" class="{{ $iconBtn }}" aria-label="{{ __('ئاگادارییەکان') }}" :aria-expanded="open">
                            <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                            @if ($total > 0)
                                <span class="absolute -top-0.5 end-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white ring-2 ring-white dark:ring-slate-900">{{ $total > 99 ? '99+' : $total }}</span>
                            @endif
                        </button>
                        <div x-show="open" x-cloak x-transition.opacity class="{{ $panel }} end-0 w-80">
                            <div class="flex items-center justify-between px-3 pb-2 pt-2">
                                <span class="text-sm font-bold">{{ __('ئاگادارییەکان') }}</span>
                                @if ($total > 0) <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">{{ $total }}</span> @endif
                            </div>
                            @forelse ($alerts as $a)
                                <a href="{{ $a['url'] }}" class="flex items-center gap-3 rounded-xl px-3 py-2.5 transition hover:bg-slate-50 dark:hover:bg-slate-800">
                                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-lg {{ $tone[$a['tone']] }}">{{ $a['emoji'] }}</span>
                                    <span class="flex-1 text-sm font-medium">{{ __($a['label']) }}</span>
                                    <span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $tone[$a['tone']] }}">{{ $a['count'] }}</span>
                                </a>
                            @empty
                                <div class="px-3 py-8 text-center">
                                    <div class="text-3xl">✨</div>
                                    <div class="mt-1 text-sm text-slate-500">{{ __('هیچ شتێکی نوێ نییە') }}</div>
                                </div>
                            @endforelse
                        </div>
                    </div>
</div>
