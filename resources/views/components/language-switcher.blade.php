{{--
    🌍 گۆڕینی زمان: کوردی · العربية · English
    بەکارهێنان: <x-language-switcher />  یان  <x-language-switcher up />  (بۆ خوارەوەی لاپەڕە، بەرەو سەرەوە دەکرێتەوە)
--}}
@props(['up' => false])

@php
    $locales = \App\Http\Middleware\SetLocale::LOCALES;
    $current = app()->getLocale();
@endphp

<div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" @click.outside="open = false">
    <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true" aria-label="{{ __('زمان') }} / Language"
            class="flex h-8 items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-100 px-2.5 text-xs font-bold text-slate-700 transition hover:bg-slate-200 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200 dark:hover:bg-slate-700">
        <svg class="h-4 w-4 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3.055 11H5a2 2 0 012 2v1a2 2 0 002 2 2 2 0 012 2v2.945M8 3.935V5.5A2.5 2.5 0 0010.5 8h.5a2 2 0 012 2 2 2 0 104 0 2 2 0 012-2h1.064M15 20.488V18a2 2 0 012-2h3.064M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
        </svg>
        <span>{{ $locales[$current]['short'] }}</span>
        <svg class="h-3 w-3 opacity-60 transition" :class="open && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M19 9l-7 7-7-7"/></svg>
    </button>

    <div x-show="open" x-cloak
         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95" x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100 scale-100" x-transition:leave-end="opacity-0 scale-95"
         class="absolute end-0 z-50 w-48 overflow-hidden rounded-xl border border-slate-200 bg-white p-1 shadow-xl dark:border-slate-700 dark:bg-slate-800 {{ $up ? 'bottom-full mb-2 origin-bottom' : 'top-full mt-2 origin-top' }}"
         role="menu">
        @foreach ($locales as $code => $l)
            <a href="{{ route('locale.switch', $code) }}" role="menuitem" lang="{{ $code }}" dir="{{ $l['dir'] }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm transition {{ $code === $current ? 'bg-blue-50 font-bold text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-700' }}">
                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-[11px] font-black {{ $code === $current ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300' }}">{{ $l['short'] }}</span>
                <span class="flex-1">{{ $l['name'] }}</span>
                @if ($code === $current)
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                @endif
            </a>
        @endforeach
    </div>
</div>
