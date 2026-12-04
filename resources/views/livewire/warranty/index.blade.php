@php
    $money = fn ($v) => number_format((float) $v);
    $card = 'rounded-2xl border border-slate-200 bg-white p-4 dark:border-slate-800 dark:bg-slate-900';
    $input = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800';
    $tone = ['pending' => 'bg-amber-100 text-amber-800', 'submitted' => 'bg-blue-100 text-blue-800', 'approved' => 'bg-emerald-100 text-emerald-800', 'rejected' => 'bg-rose-100 text-rose-800', 'paid' => 'bg-emerald-600 text-white'];
@endphp

<div class="mx-auto max-w-6xl space-y-6">
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">🛡️ {{ __('گەرەنتی و داواکارییەکان') }}</h1>
            <p class="text-sm text-slate-500">{{ __('گەرەنتی ناوخۆیی لەسەر پارچە و دەستحەق، و داواکاری لە کۆمپانیای دایک') }}</p>
        </div>
        <div class="flex rounded-xl border border-slate-300 p-1 dark:border-slate-700">
            <button type="button" wire:click="$set('tab', 'warranties')" @class(['rounded-lg px-3 py-1.5 text-sm font-bold', 'bg-blue-600 text-white' => $tab === 'warranties'])>🛡️ {{ __('گەرەنتییەکان') }}</button>
            <button type="button" wire:click="$set('tab', 'claims')" @class(['rounded-lg px-3 py-1.5 text-sm font-bold', 'bg-blue-600 text-white' => $tab === 'claims'])>📝 {{ __('داواکارییەکان') }} @if ($stats['open_claims']) <span class="rounded-full bg-rose-600 px-1.5 text-xs text-white">{{ $stats['open_claims'] }}</span> @endif</button>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 md:grid-cols-5">
        <div class="{{ $card }}"><div class="text-xs text-slate-500">🛡️ {{ __('گەرەنتی چالاک') }}</div><div class="text-2xl font-black">{{ $stats['active'] }}</div><div class="text-xs text-amber-600">⏳ {{ $stats['expiring'] }} {{ __('لە ٣٠ ڕۆژدا تەواو دەبن') }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">📝 {{ __('داواکاری کراوە') }}</div><div class="text-2xl font-black text-amber-600">{{ $stats['open_claims'] }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">⏳ {{ __('چاوەڕێی پارەی کۆمپانیا') }}</div><div class="text-2xl font-black text-blue-600">{{ $money($stats['awaiting_money']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">💵 {{ __('پارەی وەرگیراو لە کۆمپانیا') }}</div><div class="text-2xl font-black text-emerald-600">{{ $money($stats['received']) }}</div></div>
        <div class="{{ $card }}"><div class="text-xs text-slate-500">🔧 {{ __('تێچووی گەرەنتی ناوخۆیی') }}</div><div class="text-2xl font-black text-rose-600">{{ $money($stats['internal_cost']) }}</div>@if ($stats['approval_rate'] !== null)<div class="text-xs text-slate-500">✅ {{ $stats['approval_rate'] }}% {{ __('پەسەندکراو') }}</div>@endif</div>
    </div>

    @if ($tab === 'warranties')
        <div class="{{ $card }}">
            <div class="mb-2 font-bold">🔍 {{ __('پشکنینی گەرەنتی') }}</div>
            <input type="search" wire:model.live.debounce.400ms="q" placeholder="{{ __('ژمارەی تابلۆ، VIN یان مۆبایلی کڕیار...') }}" class="{{ $input }}">
        </div>

        @if ($claimWarranty)
            <form wire:submit="saveInternalClaim" class="{{ $card }} space-y-3 border-amber-300">
                <div class="font-bold">📝 {{ __('داواکاری گەرەنتی') }}: {{ $claimWarranty->warranty_number }} · {{ $claimWarranty->description }} · {{ $claimWarranty->vehicle?->plate_number }}</div>
                <textarea wire:model="internal.defect" rows="3" placeholder="{{ __('کێشەکە چییە؟ (کڕیار چی دەڵێت، وەستا چی بینی)') }}" class="{{ $input }}"></textarea>
                @error('internal.defect') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                <div class="flex flex-wrap items-center gap-2">
                    <input type="number" wire:model="internal.mileage" placeholder="{{ __('کیلۆمەتری ئێستا') }}" class="{{ $input }} max-w-48">
                    <button type="submit" class="rounded-xl bg-amber-600 px-4 py-2 font-bold text-white">📝 {{ __('کردنەوەی داواکاری') }}</button>
                    <button type="button" wire:click="$set('claimWarrantyId', null)" class="px-3 py-2 text-sm text-slate-500">{{ __('پاشگەزبوونەوە') }}</button>
                </div>
            </form>
        @endif

        @if ($manualVehicle)
            <form wire:submit="saveManual" class="{{ $card }} grid gap-3 border-blue-300 sm:grid-cols-2">
                <div class="font-bold sm:col-span-2">➕ {{ __('گەرەنتی دەستی') }} · {{ $manualVehicle->plate_number }} · {{ $manualVehicle->title() }}</div>
                <input type="text" wire:model="manual.description" placeholder="{{ __('چی گەرەنتی هەیە؟ (بۆ نموونە: گۆڕینی گێڕبۆکس)') }}" class="{{ $input }} sm:col-span-2">
                <label class="text-sm">{{ __('ماوە (مانگ)') }}<input type="number" min="1" max="120" wire:model="manual.months" class="{{ $input }}"></label>
                <label class="text-sm">{{ __('سنووری کیلۆمەتر (ئارەزوومەندانە)') }}<input type="number" wire:model="manual.km" placeholder="10000" class="{{ $input }}"></label>
                <textarea wire:model="manual.terms" rows="2" placeholder="{{ __('مەرجەکان') }}" class="{{ $input }} sm:col-span-2"></textarea>
                @error('manual.description') <div class="text-xs text-rose-600 sm:col-span-2">{{ $message }}</div> @enderror
                <div class="flex gap-2 sm:col-span-2">
                    <button type="submit" class="rounded-xl bg-blue-600 px-4 py-2 font-bold text-white">💾 {{ __('پاشەکەوت') }}</button>
                    <button type="button" wire:click="$set('manualVehicleId', null)" class="px-3 py-2 text-sm text-slate-500">{{ __('پاشگەزبوونەوە') }}</button>
                </div>
            </form>
        @endif

        @foreach ($found as $vehicle)
            <div class="{{ $card }}" wire:key="v-{{ $vehicle->id }}">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <a href="{{ route('vehicles.show', $vehicle->id) }}" class="text-lg font-black hover:underline">🚗 {{ $vehicle->plate_number }}</a>
                        <span class="text-sm text-slate-500">· {{ $vehicle->title() }} · {{ $vehicle->customer?->full_name }} · {{ number_format($vehicle->current_mileage) }} {{ __('کم') }}</span>
                    </div>
                    @can('warranty.manage')
                        <button type="button" wire:click="startManual({{ $vehicle->id }})" class="rounded-xl border border-blue-300 px-3 py-1.5 text-sm font-bold text-blue-700">➕ {{ __('گەرەنتی دەستی') }}</button>
                    @endcan
                </div>
                @forelse ($vehicle->warranties as $w)
                    @php [$ok, $why] = $w->check(); @endphp
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2 rounded-xl border p-3 {{ $ok ? 'border-emerald-200 bg-emerald-50/50 dark:border-emerald-900 dark:bg-emerald-950/30' : 'border-slate-200 bg-slate-50 dark:border-slate-800 dark:bg-slate-800/40' }}">
                        <div>
                            <div class="font-bold">{{ $ok ? '✅' : '⛔' }} {{ $w->description }} <span class="text-xs text-slate-400">{{ $w->warranty_number }}</span></div>
                            <div class="text-xs text-slate-500">{{ $w->start_date->format('Y-m-d') }} → {{ $w->end_date->format('Y-m-d') }}@if ($w->endMileage()) · {{ __('تا') }} {{ number_format($w->endMileage()) }} {{ __('کم') }}@endif · {{ $why }}</div>
                        </div>
                        @can('warranty.manage')
                            @if ($ok)
                                <div class="flex gap-2">
                                    <button type="button" wire:click="startClaim({{ $w->id }})" class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-white">📝 {{ __('داواکاری') }}</button>
                                    <button type="button" x-data x-on:click="let r = prompt(@js(__('هۆکاری هەڵوەشاندنەوە؟'))); if (r) $wire.voidWarranty({{ $w->id }}, r)" class="rounded-lg px-2 py-1.5 text-xs text-rose-600">✕</button>
                                </div>
                            @endif
                        @endcan
                    </div>
                @empty
                    <div class="text-sm text-slate-400">{{ __('هیچ گەرەنتییەک بۆ ئەم ئۆتۆمبێلە نییە.') }}</div>
                @endforelse
            </div>
        @endforeach
        @if (mb_strlen(trim($q)) >= 3 && $found->isEmpty())
            <div class="{{ $card }} text-center text-slate-400">{{ __('هیچ ئۆتۆمبێلێک نەدۆزرایەوە.') }}</div>
        @endif

        @if ($recent->isNotEmpty())
            <div class="{{ $card }} overflow-x-auto">
                <div class="mb-3 font-bold">🕘 {{ __('دوایین گەرەنتییەکان') }}</div>
                <table class="w-full min-w-[640px] text-sm">
                    <thead class="text-xs text-slate-500"><tr><th class="p-2 text-start">#</th><th class="p-2 text-start">{{ __('ئۆتۆمبێل') }}</th><th class="p-2 text-start">{{ __('گەرەنتی') }}</th><th class="p-2 text-start">{{ __('کۆتایی') }}</th><th class="p-2 text-start">{{ __('دۆخ') }}</th></tr></thead>
                    <tbody>
                        @foreach ($recent as $w)
                            @php [$ok, $why] = $w->check(); @endphp
                            <tr class="border-t border-slate-100 dark:border-slate-800">
                                <td class="p-2 text-xs text-slate-400">{{ $w->warranty_number }}</td>
                                <td class="p-2"><button type="button" wire:click="$set('q', @js($w->vehicle?->plate_number))" class="font-bold text-blue-600">{{ $w->vehicle?->plate_number }}</button> <span class="text-xs text-slate-500">{{ $w->customer?->full_name }}</span></td>
                                <td class="p-2">{{ $w->description }} <span class="text-xs text-slate-400">{{ $w->source === 'manual' ? '✍️' : '🧾' }}</span></td>
                                <td class="p-2 text-xs">{{ $w->end_date->format('Y-m-d') }}@if ($w->endMileage()) · {{ number_format($w->endMileage()) }} {{ __('کم') }}@endif</td>
                                <td class="p-2 text-xs">{{ $ok ? '✅ '.__('کاردەکات') : '⛔ '.$why }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @else
        <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-3 lg:col-span-2">
                <div class="flex flex-wrap gap-1">
                    @foreach (['open' => 'کراوە', 'internal' => 'ناوخۆیی', 'manufacturer' => 'کۆمپانیای دایک', 'closed' => 'داخراو', 'all' => 'هەموو'] as $k => $v)
                        <button type="button" wire:click="$set('status', '{{ $k }}')" @class(['rounded-full border px-3 py-1 text-xs font-bold', 'border-blue-600 bg-blue-600 text-white' => $status === $k, 'border-slate-300 dark:border-slate-700' => $status !== $k])>{{ __($v) }}</button>
                    @endforeach
                </div>

                @forelse ($claims as $c)
                    <div class="{{ $card }}" wire:key="c-{{ $c->id }}">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <div class="font-bold">{{ $c->claim_type === 'internal' ? '🛡️' : '🏭' }} {{ $c->claim_number }} · {{ $c->typeLabel() }}
                                    <span class="rounded-full px-2 py-0.5 text-xs {{ $tone[$c->status] ?? '' }}">{{ $c->statusLabel() }}</span></div>
                                <div class="text-xs text-slate-500">
                                    {{ $c->claim_date->format('Y-m-d') }}
                                    @if ($c->vehicle) · 🚗 {{ $c->vehicle->plate_number }} ({{ $c->vehicle->customer?->full_name }}) @endif
                                    @if ($c->supplier) · 🏭 {{ $c->supplier->name }} @endif
                                    @if ($c->part) · 📦 {{ $c->part->name }} @endif
                                    @if ($c->warranty) · {{ $c->warranty->warranty_number }} @endif
                                    @if ($c->mileage) · {{ number_format($c->mileage) }} {{ __('کم') }} @endif
                                </div>
                            </div>
                            <div class="text-end text-sm">
                                @if ($c->claim_type === 'manufacturer')
                                    <div>{{ __('داواکراو') }}: <b>{{ $money($c->claimed_amount) }}</b></div>
                                    @if ((float) $c->reimbursement_amount > 0)<div class="text-emerald-600">{{ __('پەسەندکراو') }}: <b>{{ $money($c->reimbursement_amount) }}</b></div>@endif
                                @elseif ((float) $c->cost_amount > 0)
                                    <div class="text-rose-600">{{ __('تێچووی گەراج') }}: <b>{{ $money($c->cost_amount) }}</b></div>
                                @endif
                            </div>
                        </div>
                        <p class="mt-2 text-sm">{{ $c->defect_description }}</p>
                        @if ($c->notes) <p class="mt-1 text-xs text-slate-500">💬 {{ $c->notes }}</p> @endif

                        @can('warranty.manage')
                            @php $needsDecision = ($c->claim_type === 'internal' && $c->status === 'pending') || ($c->claim_type === 'manufacturer' && $c->status === 'submitted'); @endphp
                            @if ($needsDecision)
                                <div class="mt-3 flex flex-wrap items-center gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                                    <input type="number" min="0" wire:model="decision.{{ $c->id }}.amount" placeholder="{{ $c->claim_type === 'internal' ? __('تێچووی گەراج (ئارەزوومەندانە)') : __('بڕی پەسەندکراو') }}" class="{{ $input }} max-w-52">
                                    <input type="text" wire:model="decision.{{ $c->id }}.notes" placeholder="{{ __('تێبینی') }}" class="{{ $input }} max-w-64">
                                    <button type="button" wire:click="decide({{ $c->id }}, true)" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white">✅ {{ __('پەسەند') }}</button>
                                    <button type="button" wire:click="decide({{ $c->id }}, false)" wire:confirm="{{ __('دڵنیای لە ڕەتکردنەوە؟') }}" class="rounded-lg bg-rose-600 px-3 py-2 text-xs font-bold text-white">❌ {{ __('ڕەت') }}</button>
                                </div>
                            @elseif ($c->claim_type === 'manufacturer' && $c->status === 'pending')
                                <button type="button" wire:click="submit({{ $c->id }})" class="mt-3 rounded-lg bg-blue-600 px-3 py-2 text-xs font-bold text-white">📤 {{ __('ناردن بۆ کۆمپانیا') }}</button>
                            @elseif ($c->claim_type === 'manufacturer' && $c->status === 'approved')
                                <button type="button" wire:click="markPaid({{ $c->id }})" class="mt-3 rounded-lg bg-emerald-600 px-3 py-2 text-xs font-bold text-white">💵 {{ __('پارەکە وەرگیرا') }}</button>
                            @endif
                        @endcan
                    </div>
                @empty
                    <div class="{{ $card }} text-center text-slate-400">{{ __('هیچ داواکارییەک نییە.') }}</div>
                @endforelse
                {{ $claims?->links() }}
            </div>

            @can('warranty.manage')
                <form wire:submit="saveManufacturerClaim" class="{{ $card }} h-fit space-y-2">
                    <div class="font-bold">🏭 {{ __('داواکاری نوێ لە کۆمپانیای دایک') }}</div>
                    <p class="text-xs text-slate-500">{{ __('پارچەیەکی تێکچوو لە ماوەی گەرەنتی کۆمپانیادا؟ داوای پارەکەی لە کۆمپانیا/بریکار بکە.') }}</p>
                    <select wire:model="mfr.supplier_id" class="{{ $input }}"><option value="">— {{ __('کۆمپانیا / بریکار') }} —</option>@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
                    @error('mfr.supplier_id') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                    <select wire:model="mfr.part_id" class="{{ $input }}"><option value="">— {{ __('پارچە (ئارەزوومەندانە)') }} —</option>@foreach ($parts as $p)<option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>@endforeach</select>
                    <input type="text" wire:model="mfr.plate" placeholder="{{ __('تابلۆ یان VIN (ئارەزوومەندانە)') }}" class="{{ $input }}">
                    @error('mfr.plate') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                    <textarea wire:model="mfr.defect" rows="3" placeholder="{{ __('کێشەکە') }}" class="{{ $input }}"></textarea>
                    @error('mfr.defect') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                    <div class="grid grid-cols-2 gap-2">
                        <input type="number" min="1" wire:model="mfr.amount" placeholder="{{ __('بڕی داواکراو') }}" class="{{ $input }}">
                        <input type="number" min="0" wire:model="mfr.mileage" placeholder="{{ __('کیلۆمەتر') }}" class="{{ $input }}">
                    </div>
                    @error('mfr.amount') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                    <button type="submit" class="w-full rounded-xl bg-blue-600 py-2 font-bold text-white">💾 {{ __('تۆمارکردن') }}</button>
                </form>
            @endcan
        </div>
    @endif
</div>
