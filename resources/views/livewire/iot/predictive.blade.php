@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $sev = ['critical' => 'bg-rose-600 text-white', 'high' => 'bg-rose-100 text-rose-800', 'medium' => 'bg-amber-100 text-amber-800', 'low' => 'bg-slate-100 text-slate-700'];
    $filters = $tab === 'codes'
        ? ['active' => 'چالاک', 'urgent' => '🚨 گرنگ', 'cleared' => 'چاککراو', 'all' => 'هەموو']
        : ['active' => 'چالاک', 'urgent' => '⏰ کاتی هاتووە', 'cleared' => 'داخراو', 'all' => 'هەموو'];
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">📡 {{ __('چاککردنەوەی پێشبینیکراو') }}</h1>
            <p class="text-sm text-slate-500">{{ __('کۆدی کێشە (OBD-II) و بیرخستنەوەی چاککردنەوە پێش ئەوەی ئۆتۆمبێل تێکبچێت') }}</p>
        </div>
        <div class="flex rounded-xl border border-slate-300 p-1 dark:border-slate-700">
            <button type="button" wire:click="$set('tab', 'codes')" @class(['rounded-lg px-3 py-1.5 text-sm font-bold', 'bg-blue-600 text-white' => $tab === 'codes'])>📡 {{ __('کۆدی کێشە') }}</button>
            <button type="button" wire:click="$set('tab', 'reminders')" @class(['rounded-lg px-3 py-1.5 text-sm font-bold', 'bg-blue-600 text-white' => $tab === 'reminders'])>⏰ {{ __('بیرخستنەوە') }}</button>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">📡 {{ __('کۆدی چالاک') }}</div><div class="text-2xl font-black">{{ $counts['active'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">🚨 {{ __('گرنگ / مەترسیدار') }}</div><div class="text-2xl font-black text-rose-600">{{ $counts['urgent'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">🚗 {{ __('ئۆتۆمبێلی کێشەدار') }}</div><div class="text-2xl font-black">{{ $counts['vehicles'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">⏰ {{ __('بیرخستنەوەی کاتی هاتوو') }}</div><div class="text-2xl font-black text-amber-600">{{ $counts['due'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">📲 {{ __('نێردراو، چاوەڕێی کڕیار') }}</div><div class="text-2xl font-black text-blue-600">{{ $counts['sent'] }}</div></div>
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-3 lg:col-span-2">
            <div class="flex flex-wrap items-center gap-1">
                @foreach ($filters as $k => $v)
                    <button type="button" wire:click="$set('filter', '{{ $k }}')" @class(['rounded-full border px-3 py-1 text-xs font-bold', 'border-blue-600 bg-blue-600 text-white' => $filter === $k, 'border-slate-300 dark:border-slate-700' => $filter !== $k])>{{ __($v) }}</button>
                @endforeach
                @if ($tab === 'reminders')
                    @can('iot.manage')
                        <span class="ms-auto flex gap-2">
                            <button type="button" wire:click="generate" class="rounded-lg border border-blue-300 px-3 py-1.5 text-xs font-bold text-blue-700">🔮 {{ __('پێشبینی نوێ') }}</button>
                            <button type="button" wire:click="sendDue" wire:confirm="{{ __('هەموو بیرخستنەوەی کاتی هاتوو بنێردرێت بۆ کڕیاران؟') }}" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white">📲 {{ __('ناردنی کاتی هاتووەکان') }}</button>
                        </span>
                    @endcan
                @endif
            </div>

            @if ($tab === 'codes')
                @forelse ($codes as $d)
                    <div class="{{ $card }} flex flex-wrap items-center justify-between gap-3" wire:key="d-{{ $d->id }}">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-lg bg-slate-900 px-2 py-0.5 font-mono text-sm font-bold text-white dark:bg-slate-700">{{ $d->dtc_code }}</span>
                                <span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $sev[$d->severity] ?? '' }}">{{ $d->severityLabel() }}</span>
                                <span class="font-semibold">{{ __($d->description) }}</span>
                            </div>
                            <div class="mt-1 text-xs text-slate-500">
                                <a href="{{ route('vehicles.show', $d->vehicle_id) }}" class="font-bold text-blue-600">🚗 {{ $d->vehicle?->plate_number }}</a>
                                · {{ $d->vehicle?->customer?->full_name }} · {{ $d->source === 'obd' ? '📡 IoT' : '🧰 '.__('وەستا') }}
                                · {{ $d->scanned_at->diffForHumans() }}
                                @if ($d->mileage) · {{ number_format($d->mileage) }} {{ __('کم') }} @endif
                                @if ($d->notified_at) · 📲 {{ __('کڕیار ئاگادارکرایەوە') }} @endif
                            </div>
                        </div>
                        @if ($d->status === 'active')
                            @can('iot.manage')
                                <button type="button" wire:click="clear({{ $d->id }})" wire:confirm="{{ __('کێشەکە چاککرا؟') }}" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">✅ {{ __('چاککرا') }}</button>
                            @endcan
                        @else
                            <span class="text-xs text-emerald-600">✅ {{ $d->cleared_at?->format('Y-m-d') }}</span>
                        @endif
                    </div>
                @empty
                    <div class="{{ $card }} text-center text-slate-400">{{ __('هیچ کۆدێک نییە.') }} 👍</div>
                @endforelse
                {{ $codes->links() }}
            @else
                @forelse ($reminders as $r)
                    @php $late = $r->status === 'pending' && $r->due_date?->isPast(); @endphp
                    <div class="{{ $card }} flex flex-wrap items-center justify-between gap-3" wire:key="r-{{ $r->id }}">
                        <div>
                            <div class="font-bold">🔧 {{ __($r->service_type) }} <span class="text-xs font-normal text-slate-500">· {{ $r->statusLabel() }}</span></div>
                            <div class="text-xs text-slate-500">
                                <a href="{{ route('vehicles.show', $r->vehicle_id) }}" class="font-bold text-blue-600">🚗 {{ $r->vehicle?->plate_number }}</a> · {{ $r->customer?->full_name }}
                                @if ($r->last_service_date) · {{ __('دوایین جار') }}: {{ $r->last_service_date->format('Y-m-d') }}@if ($r->last_service_mileage) ({{ number_format($r->last_service_mileage) }} {{ __('کم') }})@endif @endif
                            </div>
                            <div class="text-sm {{ $late ? 'font-bold text-rose-600' : '' }}">⏰ {{ $r->due_date?->format('Y-m-d') }}@if ($r->due_mileage) · {{ __('یان') }} {{ number_format($r->due_mileage) }} {{ __('کم') }}@endif @if ($r->sent_at) · 📲 {{ $r->sent_at->diffForHumans() }} @endif</div>
                        </div>
                        @can('iot.manage')
                            @if (in_array($r->status, ['pending', 'sent'], true))
                                <div class="flex gap-2">
                                    <button type="button" wire:click="sendOne({{ $r->id }})" class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white">📲 {{ $r->status === 'sent' ? __('دووبارە') : __('ناردن') }}</button>
                                    <button type="button" wire:click="close({{ $r->id }}, true)" class="rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">✅</button>
                                    <button type="button" wire:click="close({{ $r->id }}, false)" class="rounded-lg px-2 py-1.5 text-xs text-rose-600">✕</button>
                                </div>
                            @endif
                        @endcan
                    </div>
                @empty
                    <div class="{{ $card }} text-center text-slate-400">{{ __('هیچ بیرخستنەوەیەک نییە. «پێشبینی نوێ» دابگرە.') }}</div>
                @endforelse
                {{ $reminders->links() }}
            @endif
        </div>

        <div class="space-y-5">
            @can('iot.manage')
                <form wire:submit="record" class="{{ $card }} space-y-2">
                    <div class="font-bold">🧰 {{ __('تۆمارکردنی کۆد (سکانەر)') }}</div>
                    <input type="text" wire:model="scan.plate" placeholder="{{ __('تابلۆ یان VIN') }}" class="{{ $input }}">
                    @error('scan.plate') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                    <input type="text" wire:model="scan.codes" dir="ltr" placeholder="P0300, P0171" class="{{ $input }} font-mono uppercase">
                    @error('scan.codes') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                    <input type="number" wire:model="scan.mileage" placeholder="{{ __('کیلۆمەتر (ئارەزوومەندانە)') }}" class="{{ $input }}">
                    <button type="submit" class="w-full rounded-xl bg-blue-600 py-2 font-bold text-white">📥 {{ __('تۆمارکردن') }}</button>
                    <p class="text-xs text-slate-500">🚨 {{ __('کۆدی گرنگ خۆکار ئاگادارکردنەوە دەنێرێت بۆ مۆبایلی کڕیار.') }}</p>
                </form>
            @endcan

            @can('iot.devices')
                <div class="{{ $card }} space-y-2">
                    <div class="font-bold">🔌 {{ __('ئامێری IoT / OBD-II') }}</div>
                    <p class="text-xs text-slate-500">{{ __('ئامێری ناو ئۆتۆمبێل بەم ناونیشانە کۆدەکان دەنێرێت:') }}</p>
                    <code dir="ltr" class="block rounded-lg bg-slate-100 p-2 text-xs dark:bg-slate-800">POST {{ url('/api/v1/iot/diagnostics') }}<br>X-Device-Key: ••••<br>{"vin": "...", "mileage": 85200, "codes": ["P0300"]}</code>
                    <div class="text-sm">{{ __('کلیل') }}: {!! $hasKey ? '✅ '.e(__('دروستکراوە')) : '⛔ '.e(__('نییە')) !!}</div>
                    @if ($newKey)
                        <div class="rounded-lg border border-amber-300 bg-amber-50 p-2 text-xs dark:bg-amber-950/30">⚠️ {{ __('ئەم کلیلە تەنها ئێستا پیشان دەدرێت، کۆپی بکە:') }}<code dir="ltr" class="mt-1 block select-all break-all font-bold">{{ $newKey }}</code></div>
                    @endif
                    <button type="button" wire:click="makeKey" @if ($hasKey) wire:confirm="{{ __('کلیلی کۆن کار ناکات. دڵنیای؟') }}" @endif class="w-full rounded-xl border border-slate-300 py-2 text-sm font-bold dark:border-slate-700">🔑 {{ $hasKey ? __('کلیلی نوێ') : __('دروستکردنی کلیل') }}</button>
                </div>
            @endcan
        </div>
    </div>
</div>
