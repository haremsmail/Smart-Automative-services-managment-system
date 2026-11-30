@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $input = 'w-full rounded-lg border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800';
    $draft = $e->isDraft();
    $canManage = auth()->user()->can('estimates.manage');
    $decisionBadge = ['pending' => 'bg-slate-100 text-slate-600 dark:bg-slate-800', 'approved' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300', 'declined' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'];
@endphp

<div class="mx-auto max-w-5xl space-y-5" x-data x-on:open-link.window="window.open($event.detail.url, '_blank')" @if (! $draft) wire:poll.15s @endif>
    <div class="{{ $card }}">
        <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
            <div>
                <div class="flex items-center gap-2">
                    <h1 class="font-mono text-2xl font-black">{{ $e->estimate_number }}</h1>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold dark:bg-slate-800">{{ $e->statusLabel() }}</span>
                </div>
                <div class="mt-1 text-sm"><span class="font-mono font-bold">{{ $e->vehicle?->plate_number }}</span> · {{ $e->vehicle?->title() }} · {{ $e->customer?->full_name }} <span class="font-mono text-xs" dir="ltr">{{ $e->customer?->phone }}</span></div>
                <div class="text-xs text-slate-500">👨‍💼 {{ $e->creator?->name }} · {{ $e->created_at->format('Y-m-d H:i') }}
                    @if ($e->inspection) · 🔍 <a href="{{ route('inspections.show', $e->inspection) }}" class="text-blue-600 hover:underline">{{ $e->inspection->reference }}</a> @endif
                </div>
            </div>
            <div class="flex gap-2 text-center">
                <div class="rounded-xl bg-blue-50 px-4 py-2 dark:bg-blue-950/40"><div class="text-lg font-black text-blue-600">{{ number_format((float) $e->grand_total) }}</div><div class="text-[11px]">د.ع کۆ</div></div>
                <div class="rounded-xl bg-violet-50 px-4 py-2 dark:bg-violet-950/40"><div class="text-lg font-black text-violet-600">{{ rtrim(rtrim(number_format($e->totalHours(), 1), '0'), '.') ?: 0 }}</div><div class="text-[11px]">کاتژمێر</div></div>
                @unless ($draft)
                    <div class="rounded-xl bg-emerald-50 px-4 py-2 dark:bg-emerald-950/40"><div class="text-lg font-black text-emerald-600">{{ number_format($e->approvedTotal()) }}</div><div class="text-[11px]">پەسەندکراو</div></div>
                @endunless
            </div>
        </div>
    </div>

    {{-- دێڕەکان --}}
    <div class="{{ $card }} space-y-3 overflow-x-auto">
        <h2 class="font-bold">🔧 کار و پارچەکان</h2>
        <table class="w-full min-w-[720px] text-sm">
            <thead class="text-xs text-slate-500">
                <tr>
                    <th class="p-2 text-start">وەسف</th>
                    <th class="p-2 text-start">جۆر</th>
                    <th class="w-20 p-2 text-start">ژمارە</th>
                    <th class="w-28 p-2 text-start">نرخی یەکە (د.ع)</th>
                    <th class="w-20 p-2 text-start">⏱️ کاتژمێر</th>
                    <th class="w-32 p-2 text-start">گرنگی</th>
                    <th class="w-28 p-2 text-start">کۆ</th>
                    <th class="p-2"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($e->lines as $line)
                    <tr wire:key="row-{{ $line->id }}" class="align-top">
                        @if ($draft && $canManage)
                            <td class="p-2">
                                <input type="text" wire:model.blur="rows.{{ $line->id }}.description" class="{{ $input }}">
                                @if ($line->inspectionItem) <div class="mt-0.5 text-[11px] text-slate-400">{{ $line->inspectionItem->emoji() }} لە پشکنینەوە</div> @endif
                                @error("rows.{$line->id}.description") <div class="text-xs text-rose-600">{{ $message }}</div> @enderror
                            </td>
                            <td class="p-2"><select wire:model.blur="rows.{{ $line->id }}.line_type" class="{{ $input }}">@foreach (\App\Models\EstimateLine::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></td>
                            <td class="p-2"><input type="number" step="0.01" wire:model.blur="rows.{{ $line->id }}.quantity" class="{{ $input }}"></td>
                            <td class="p-2"><input type="number" step="250" wire:model.blur="rows.{{ $line->id }}.unit_price" class="{{ $input }}">@error("rows.{$line->id}.unit_price") <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</td>
                            <td class="p-2"><input type="number" step="0.25" wire:model.blur="rows.{{ $line->id }}.estimated_hours" class="{{ $input }}"></td>
                            <td class="p-2"><select wire:model.blur="rows.{{ $line->id }}.priority" class="{{ $input }}">@foreach (\App\Models\EstimateLine::PRIORITIES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></td>
                            <td class="p-2 font-bold">{{ number_format((float) $line->subtotal) }}</td>
                            <td class="whitespace-nowrap p-2">
                                <button type="button" wire:click="saveLine({{ $line->id }})" class="rounded-lg bg-blue-600 px-2 py-1 text-xs font-bold text-white">💾</button>
                                <button type="button" wire:click="removeLine({{ $line->id }})" wire:confirm="سڕینەوە؟" class="rounded-lg border border-slate-200 px-2 py-1 text-xs dark:border-slate-700">🗑️</button>
                            </td>
                        @else
                            <td class="p-2 font-semibold">{{ $line->description }}</td>
                            <td class="p-2 text-xs">{{ \App\Models\EstimateLine::TYPES[$line->line_type] ?? $line->line_type }}</td>
                            <td class="p-2">{{ (float) $line->quantity }}</td>
                            <td class="p-2">{{ number_format((float) $line->unit_price) }}</td>
                            <td class="p-2">{{ $line->estimated_hours !== null ? (float) $line->estimated_hours : '—' }}</td>
                            <td class="p-2 text-xs">{{ \App\Models\EstimateLine::PRIORITIES[$line->priority] ?? '' }}</td>
                            <td class="p-2 font-bold">{{ number_format((float) $line->subtotal) }}</td>
                            <td class="p-2"><span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $decisionBadge[$line->approval_status] ?? '' }}">{{ \App\Models\EstimateLine::DECISIONS[$line->approval_status] ?? '' }}</span></td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="8" class="p-6 text-center text-slate-500">هیچ دێڕێک نییە. لە خوارەوە زیادی بکە.</td></tr>
                @endforelse
            </tbody>
        </table>

        @if ($draft && $canManage)
            <form wire:submit="addLine" class="grid gap-2 rounded-xl bg-slate-50 p-3 sm:grid-cols-12 dark:bg-slate-800/50">
                <div class="sm:col-span-4"><input type="text" wire:model="new.description" placeholder="➕ کار یان پارچەی نوێ (وەک: گۆڕینی پاتی بریک)" class="{{ $input }}">@error('new.description') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                <div class="sm:col-span-2"><select wire:model="new.line_type" class="{{ $input }}">@foreach (\App\Models\EstimateLine::TYPES as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div>
                <div class="sm:col-span-1"><input type="number" step="0.01" wire:model="new.quantity" placeholder="ژمارە" class="{{ $input }}"></div>
                <div class="sm:col-span-2"><input type="number" step="250" wire:model="new.unit_price" placeholder="نرخ (د.ع)" class="{{ $input }}">@error('new.unit_price') <div class="text-xs text-rose-600">{{ $message }}</div> @enderror</div>
                <div class="sm:col-span-1"><input type="number" step="0.25" wire:model="new.estimated_hours" placeholder="کاتژمێر" class="{{ $input }}"></div>
                <div class="sm:col-span-2"><button type="submit" class="w-full rounded-lg bg-emerald-600 py-1.5 text-sm font-bold text-white">زیادکردن</button></div>
            </form>
        @endif
    </div>

    {{-- تێبینی ڕاوێژکار + ناردن --}}
    <div class="grid gap-5 lg:grid-cols-2">
        <div class="{{ $card }} space-y-2">
            <h2 class="font-bold">👨‍💼 تێبینی ڕاوێژکار</h2>
            @if ($draft && $canManage)
                <textarea wire:model="notes" rows="4" placeholder="ڕوونکردنەوە بۆ کڕیار: بۆچی ئەم کارانە پێویستن، کەی تەواو دەبێت..." class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"></textarea>
                <button type="button" wire:click="saveNotes" class="rounded-xl border border-slate-300 px-4 py-2 text-sm font-semibold dark:border-slate-700">💾 پاشەکەوتکردن</button>
            @else
                <p class="text-sm">{{ $e->notes ?: '—' }}</p>
            @endif
        </div>

        <div class="{{ $card }} space-y-3">
            {{-- 🔗 M6: فەرمانی کار --}}
            @php $workOrder = \App\Models\WorkOrder::where('estimate_id', $e->id)->first(); @endphp
            @if ($workOrder)
                <a href="{{ route('work-orders.show', $workOrder) }}" class="block rounded-xl bg-blue-50 p-3 text-sm font-bold text-blue-700 dark:bg-blue-950/40 dark:text-blue-300">🔧 {{ __('فەرمانی کار') }}: {{ $workOrder->wo_number }} · {{ $workOrder->statusLabel() }} ←</a>
            @elseif (in_array($e->status, ['approved', 'partially_approved'], true))
                @can('workorders.manage')
                    <button type="button" wire:click="createWorkOrder" class="w-full rounded-xl bg-blue-600 py-3 text-sm font-black text-white hover:bg-blue-700">🔧 {{ __('دروستکردنی فەرمانی کار (M6)') }}</button>
                @endcan
            @endif
            <h2 class="font-bold">📤 ناردنی داوای پەسەندکردن</h2>
            @if ($canManage && in_array($e->effectiveStatus(), ['draft', 'sent', 'expired'], true))
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" wire:click="send('whatsapp')" class="rounded-xl bg-green-600 py-2.5 text-sm font-bold text-white">WhatsApp</button>
                    <button type="button" wire:click="send('sms')" class="rounded-xl bg-sky-600 py-2.5 text-sm font-bold text-white">SMS</button>
                    <button type="button" wire:click="send('app')" class="rounded-xl bg-blue-600 py-2.5 text-sm font-bold text-white">📱 ئەپ</button>
                </div>
                <p class="text-[11px] text-slate-500">WhatsApp/SMS: نامەکە ئامادە دەکرێت و لە تابێکی نوێ دەکرێتەوە، تۆ تەنها «Send» دابگرە. ئەپ: کڕیار ڕاستەوخۆ لە ئەپەکەدا دەیبینێت.</p>
            @endif

            @if ($approvalUrl)
                <div class="space-y-1 rounded-xl bg-emerald-50 p-3 text-sm dark:bg-emerald-950/30">
                    <div class="font-semibold">🔗 لینکی پەسەندکردن:</div>
                    <input type="text" readonly value="{{ $approvalUrl }}" onclick="this.select()" dir="ltr" class="w-full rounded-lg border border-emerald-200 bg-white px-2 py-1 font-mono text-xs dark:border-emerald-900 dark:bg-slate-900">
                    @if ($sendLink) <a href="{{ $sendLink }}" target="_blank" rel="noopener" class="inline-block text-xs font-bold text-green-700">ئەگەر نەکرایەوە، لێرە کلیک بکە ↗</a> @endif
                </div>
            @endif

            @if ($e->sent_at)
                <div class="text-xs text-slate-500">
                    نێردرا: {{ $e->sent_at->format('Y-m-d H:i') }} ({{ $e->sent_via }})
                    @if ($e->viewed_at) · 👁️ کڕیار بینی {{ $e->viewed_at->diffForHumans() }} @endif
                    @if ($e->decided_at) · ✅ بڕیار درا {{ $e->decided_at->diffForHumans() }} @endif
                    @if ($e->expires_at && ! $e->decided_at) · ⏳ تا {{ $e->expires_at->format('Y-m-d') }} @endif
                </div>
            @endif
        </div>
    </div>
</div>
