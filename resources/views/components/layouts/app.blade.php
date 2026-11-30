<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ \App\Http\Middleware\SetLocale::dir() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __((string) ($title ?? 'AutoMaster DMS')) }} | {{ __('سیستەمی بەڕێوەبردنی وۆرکشۆپ') }}</title>

    {{-- Dark Mode Early Initializer --}}
    <script>
        if (localStorage.theme === 'dark' || (!('theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        } else {
            document.documentElement.classList.remove('dark');
        }
    </script>

    {{-- Fonts: Vazirmatn (کوردی/عەرەبی) + Inter (English) --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Vazirmatn:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            darkMode: 'class',
        }
    </script>
    <style>
        body { font-family: {!! app()->getLocale() === 'en' ? "'Inter', 'Vazirmatn'" : "'Vazirmatn'" !!}, system-ui, -apple-system, sans-serif; }
        [x-cloak] { display: none !important; }
    </style>
    @livewireStyles

    {{-- Alpine: هەڵبژاردن/لابردنی هەموو دەسەڵاتەکانی یەک گرووپ --}}
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('permissionGroup', () => ({
                boxes() {
                    return [...this.$el.querySelectorAll('input[type=checkbox]')];
                },
                toggleAll() {
                    const boxes = this.boxes();
                    const turnOn = !boxes.every((box) => box.checked);
                    boxes.forEach((box) => {
                        if (box.checked !== turnOn) {
                            box.checked = turnOn;
                            box.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                    });
                },
            }));
        });
    </script>
</head>
@php
    /** @var \App\Models\User $me */
    $me = auth()->user();
    $nav = \App\Support\Navigation::groups($me);
    $alerts = \App\Support\Navigation::alerts($me);
    $alertCount = array_sum(array_column($alerts, 'count'));
    $isRtl = \App\Http\Middleware\SetLocale::dir() === 'rtl';
    $tone = [
        'rose' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300',
        'blue' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300',
        'amber' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300',
        'emerald' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
    ];
    $iconBtn = 'relative flex h-9 w-9 items-center justify-center rounded-xl text-slate-500 transition hover:bg-slate-100 hover:text-slate-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-white';
    $panel = 'absolute top-full z-50 mt-2 overflow-hidden rounded-2xl border border-slate-200 bg-white p-1.5 shadow-xl shadow-slate-900/10 dark:border-slate-700 dark:bg-slate-900 dark:shadow-black/40';
@endphp
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased transition-colors duration-200 dark:bg-slate-950 dark:text-slate-100"
      x-data="{
          mobileNav: false,
          dark: document.documentElement.classList.contains('dark'),
          toggleTheme() {
              this.dark = !this.dark;
              if (this.dark) {
                  document.documentElement.classList.add('dark');
                  localStorage.theme = 'dark';
              } else {
                  document.documentElement.classList.remove('dark');
                  localStorage.theme = 'light';
              }
          }
      }"
      @keydown.escape.window="mobileNav = false">

    {{-- ===================================================================== 🧭 مینیوی سەرەوە --}}
    <header class="sticky top-0 z-40 border-b border-slate-200 bg-white/90 backdrop-blur-md dark:border-slate-800 dark:bg-slate-900/90">
        <div class="mx-auto flex h-16 max-w-screen-2xl items-center gap-2 px-3 sm:px-5">

            {{-- ☰ مۆبایل --}}
            <button type="button" @click="mobileNav = true" class="{{ $iconBtn }} lg:hidden" aria-label="{{ __('مینیو') }}">
                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>

            {{-- لۆگۆ --}}
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-2.5 rounded-xl pe-2 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-tr from-blue-700 to-indigo-600 text-sm font-black text-white shadow-md shadow-blue-500/25">AM</span>
                <span class="hidden leading-tight sm:block">
                    <span class="block text-base font-black tracking-tight text-slate-900 dark:text-white">Auto<span class="text-blue-600 dark:text-blue-400">Master</span></span>
                    <span class="block text-[10px] font-semibold text-slate-400">{{ __('DMS • وۆرکشۆپی زیرەک') }}</span>
                </span>
            </a>

            {{-- گرووپەکان (کۆمپیوتەر) --}}
            <nav class="ms-3 hidden items-center gap-0.5 lg:flex" aria-label="{{ __('مینیوی سەرەکی') }}">
                @foreach ($nav as $group)
                    <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                        <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
                                class="flex items-center gap-1.5 rounded-xl px-3 py-2 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 {{ $group['is_active'] ? 'bg-blue-50 text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}"
                                :class="open && '{{ $group['is_active'] ? '' : 'bg-slate-100 text-slate-900 dark:bg-slate-800 dark:text-white' }}'">
                            <svg class="h-4 w-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $group['icon'] }}"/></svg>
                            <span>{{ __($group['label']) }}</span>
                            <svg class="h-3.5 w-3.5 opacity-50 transition-transform" :class="open && 'rotate-180'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>

                        <div x-show="open" x-cloak role="menu"
                             x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1" x-transition:enter-end="opacity-100 translate-y-0"
                             x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                             class="{{ $panel }} start-0 w-80">
                            <div class="px-3 pb-1 pt-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">{{ __($group['label']) }}</div>
                            @foreach ($group['items'] as $item)
                                <a href="{{ $item['url'] }}" role="menuitem" @if ($item['external']) target="_blank" rel="noopener" @endif
                                   class="group flex items-start gap-3 rounded-xl px-3 py-2.5 transition {{ $item['is_active'] ? 'bg-blue-50 dark:bg-blue-900/30' : 'hover:bg-slate-50 dark:hover:bg-slate-800' }}">
                                    <span class="mt-0.5 flex h-9 w-9 shrink-0 items-center justify-center rounded-lg {{ $item['is_active'] ? 'bg-blue-600 text-white' : 'bg-slate-100 text-slate-500 group-hover:bg-blue-100 group-hover:text-blue-600 dark:bg-slate-800 dark:text-slate-400 dark:group-hover:bg-blue-900/50 dark:group-hover:text-blue-300' }}">
                                        <svg class="h-[18px] w-[18px]" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/></svg>
                                    </span>
                                    <span class="min-w-0">
                                        <span class="flex items-center gap-1 text-sm font-semibold {{ $item['is_active'] ? 'text-blue-700 dark:text-blue-300' : 'text-slate-800 dark:text-slate-100' }}">
                                            {{ __($item['label']) }}
                                            @if ($item['external']) <svg class="h-3 w-3 opacity-50" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg> @endif
                                        </span>
                                        <span class="block text-xs leading-5 text-slate-500 dark:text-slate-400">{{ __($item['desc']) }}</span>
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </nav>

            {{-- لای کۆتایی: 🔔 · 🌐 · 🌙 · 👤 --}}
            <div class="ms-auto flex items-center gap-1">

                {{-- 🔔 ئاگادارییەکان --}}
                <div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" @click="open = !open" class="{{ $iconBtn }}" aria-label="{{ __('ئاگادارییەکان') }}" :aria-expanded="open">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        @if ($alertCount > 0)
                            <span class="absolute -top-0.5 end-0 flex h-[18px] min-w-[18px] items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-bold text-white ring-2 ring-white dark:ring-slate-900">{{ $alertCount > 99 ? '99+' : $alertCount }}</span>
                        @endif
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity class="{{ $panel }} end-0 w-80">
                        <div class="flex items-center justify-between px-3 pb-2 pt-2">
                            <span class="text-sm font-bold">{{ __('ئاگادارییەکان') }}</span>
                            @if ($alertCount > 0) <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-bold text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">{{ $alertCount }}</span> @endif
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

                {{-- 🌐 زمان --}}
                <x-language-switcher />

                {{-- 🌙 ڕووکار --}}
                <button type="button" @click="toggleTheme()" class="{{ $iconBtn }}" :aria-label="dark ? @js(__('دۆخی ڕووناک (Light)')) : @js(__('دۆخی تاریک (Dark)'))">
                    <svg x-show="dark" class="h-5 w-5 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    <svg x-show="!dark" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                </button>

                {{-- 👤 بەکارهێنەر --}}
                <div class="relative ms-1" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false">
                    <button type="button" @click="open = !open" :aria-expanded="open" aria-haspopup="true"
                            class="flex items-center gap-2 rounded-xl p-1 pe-2 transition hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-blue-500 dark:hover:bg-slate-800">
                        <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-tr from-blue-600 to-indigo-500 text-sm font-bold text-white">{{ mb_substr($me->name, 0, 1) }}</span>
                        <span class="hidden text-start leading-tight xl:block">
                            <span class="block max-w-[9rem] truncate text-xs font-bold text-slate-800 dark:text-slate-100">{{ $me->name }}</span>
                            <span class="block max-w-[9rem] truncate text-[10px] text-slate-400">{{ $me->role?->display_name ? __($me->role->display_name) : __('بێ ڕۆڵ') }}</span>
                        </span>
                        <svg class="hidden h-3.5 w-3.5 text-slate-400 xl:block" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div x-show="open" x-cloak x-transition.opacity class="{{ $panel }} end-0 w-64" role="menu">
                        <div class="flex items-center gap-3 border-b border-slate-100 px-3 pb-3 pt-2 dark:border-slate-800">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-tr from-blue-600 to-indigo-500 font-bold text-white">{{ mb_substr($me->name, 0, 1) }}</span>
                            <span class="min-w-0">
                                <span class="block truncate text-sm font-bold">{{ $me->name }}</span>
                                <span class="block truncate text-xs text-slate-500" dir="ltr">{{ $me->email }}</span>
                            </span>
                        </div>
                        <div class="space-y-1 px-3 py-2 text-xs text-slate-500">
                            <div class="flex justify-between"><span>{{ __('ڕۆڵ') }}</span><b class="text-slate-700 dark:text-slate-200">{{ $me->role?->display_name ? __($me->role->display_name) : __('بێ ڕۆڵ') }}</b></div>
                            @if ($me->branch) <div class="flex justify-between"><span>{{ __('لق') }}</span><b class="text-slate-700 dark:text-slate-200">{{ $me->branch->name }}</b></div> @endif
                        </div>
                        @can('users.view')
                            <a href="{{ route('users.show', $me) }}" class="flex items-center gap-2 rounded-xl px-3 py-2 text-sm hover:bg-slate-50 dark:hover:bg-slate-800">
                                <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                {{ __('پرۆفایلەکەم') }}
                            </a>
                        @endcan
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="flex w-full items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold text-rose-600 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-950/40">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                                {{ __('چوونەدەرەوە') }}
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </header>

    {{-- ===================================================================== 📱 مینیوی مۆبایل --}}
    <div x-show="mobileNav" x-cloak class="fixed inset-0 z-50 lg:hidden" role="dialog" aria-modal="true">
        <div x-show="mobileNav" x-transition.opacity @click="mobileNav = false" class="absolute inset-0 bg-slate-900/60 backdrop-blur-sm"></div>
        <aside x-show="mobileNav"
               x-transition:enter="transition ease-out duration-200" x-transition:enter-start="{{ $isRtl ? 'translate-x-full' : '-translate-x-full' }}" x-transition:enter-end="translate-x-0"
               x-transition:leave="transition ease-in duration-150" x-transition:leave-start="translate-x-0" x-transition:leave-end="{{ $isRtl ? 'translate-x-full' : '-translate-x-full' }}"
               class="absolute inset-y-0 start-0 flex w-80 max-w-[85vw] flex-col bg-white shadow-2xl dark:bg-slate-900">
            <div class="flex h-16 items-center justify-between border-b border-slate-200 px-4 dark:border-slate-800">
                <span class="flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-tr from-blue-700 to-indigo-600 text-sm font-black text-white">AM</span>
                    <span class="text-base font-black">Auto<span class="text-blue-600 dark:text-blue-400">Master</span></span>
                </span>
                <button type="button" @click="mobileNav = false" class="{{ $iconBtn }}" aria-label="{{ __('داخستن') }}">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <nav class="flex-1 space-y-5 overflow-y-auto p-3">
                @foreach ($nav as $group)
                    <div>
                        <div class="mb-1.5 flex items-center gap-2 px-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                            <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $group['icon'] }}"/></svg>
                            {{ __($group['label']) }}
                        </div>
                        @foreach ($group['items'] as $item)
                            <a href="{{ $item['url'] }}" @if ($item['external']) target="_blank" rel="noopener" @endif
                               class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium transition {{ $item['is_active'] ? 'bg-blue-50 font-semibold text-blue-700 dark:bg-blue-900/40 dark:text-blue-300' : 'text-slate-700 hover:bg-slate-100 dark:text-slate-200 dark:hover:bg-slate-800' }}">
                                <svg class="h-[18px] w-[18px] shrink-0 {{ $item['is_active'] ? 'text-blue-600 dark:text-blue-400' : 'text-slate-400' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $item['icon'] }}"/></svg>
                                {{ __($item['label']) }}
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>
            <div class="border-t border-slate-200 p-3 dark:border-slate-800">
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="flex w-full items-center justify-center gap-2 rounded-xl border border-slate-200 py-2.5 text-sm font-semibold text-rose-600 dark:border-slate-700 dark:text-rose-400">{{ __('چوونەدەرەوە') }}</button>
                </form>
            </div>
        </aside>
    </div>

    {{-- ===================================================================== 📄 ناوەڕۆک --}}
    <main class="mx-auto max-w-screen-2xl p-4 sm:p-6 lg:p-8">
        {{-- Flash message toast --}}
        <div x-data="{ show: false, msg: '', ok: true, timer: null }"
             x-on:flash.window="
                msg = $event.detail.message;
                ok = $event.detail.type !== 'error';
                show = true;
                clearTimeout(timer);
                timer = setTimeout(() => show = false, 3500);
             "
             x-show="show" x-cloak
             x-transition:enter="transition ease-out duration-300"
             x-transition:enter-start="opacity-0 -translate-y-2"
             x-transition:enter-end="opacity-100 translate-y-0"
             x-transition:leave="transition ease-in duration-200"
             x-transition:leave-start="opacity-100 translate-y-0"
             x-transition:leave-end="opacity-0 -translate-y-2"
             class="mb-5 flex items-center gap-2 rounded-xl border px-4 py-3 text-xs font-medium shadow-sm sm:text-sm"
             :class="ok ? 'bg-emerald-50 text-emerald-800 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800' : 'bg-rose-50 text-rose-800 border-rose-200 dark:bg-rose-950/50 dark:text-rose-300 dark:border-rose-800'">
            <span x-text="msg"></span>
        </div>

        @if (session('success'))
            <div x-data x-init="$dispatch('flash', { message: @js(session('success')), type: 'ok' })"></div>
        @endif

        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
