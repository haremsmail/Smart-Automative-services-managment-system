<div class="space-y-6">
    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
        <div>
            <h1 class="text-2xl font-bold">📈 {{ __('داواکردنی خۆکار') }}</h1>
            <p class="max-w-3xl text-sm text-slate-500">{{ __('سیستەم بەکارهێنانی ٩٠ ڕۆژی ڕابردوو و ماوەی گەیاندنی دابینکەر دەپشکنێت، و پێشبینی دەکات کام پارچە بەم زووانە تەواو دەبێت.') }}</p>
        </div>
        @can('purchasing.manage')
            @if ($suggestions->isNotEmpty())
                <button type="button" wire:click="createOrders" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">🛒 {{ __('دروستکردنی فەرمانی کڕین') }}</button>
            @endif
        @endcan
    </div>

    <div class="rounded-2xl bg-blue-50 p-4 text-xs leading-6 dark:bg-blue-950/30">
        🧠 <b>{{ __('چۆن حساب دەکرێت؟') }}</b><br>
        {{ __('خاڵی داواکردن = بەکارهێنانی ڕۆژانە × (ماوەی گەیاندن + ٧ ڕۆژی پاراستن)') }}<br>
        {{ __('بڕی پێشنیارکراو = بەشی ٣٠ ڕۆژ + خاڵی داواکردن − ژمارەی ئێستا') }}
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                <tr>
                    <th class="px-3 py-3"></th>
                    <th class="px-3 py-3 text-start">{{ __('پارچە') }}</th>
                    <th class="px-3 py-3 text-start">{{ __('ماوە') }}</th>
                    <th class="px-3 py-3 text-start">{{ __('ڕۆژانە') }}</th>
                    <th class="px-3 py-3 text-start">⏳ {{ __('تەواو دەبێت') }}</th>
                    <th class="px-3 py-3 text-start">🚚 {{ __('دابینکەر') }}</th>
                    <th class="px-3 py-3 text-start">{{ __('بڕی داواکردن') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($suggestions as $s)
                    @php $id = $s['part']->id; $urgent = $s['days_left'] !== null && $s['days_left'] <= $s['lead_time']; @endphp
                    <tr wire:key="s-{{ $id }}" class="{{ $urgent ? 'bg-rose-50/60 dark:bg-rose-950/20' : '' }}">
                        <td class="px-3 py-3"><input type="checkbox" wire:model="selected.{{ $id }}" class="h-5 w-5 rounded" @disabled(! $s['supplier'])></td>
                        <td class="px-3 py-3">
                            <a href="{{ route('inventory.parts.show', $s['part']) }}" class="font-bold text-blue-600 hover:underline">{{ $s['part']->name }}</a>
                            <div class="font-mono text-xs text-slate-500" dir="ltr">{{ $s['part']->sku }}</div>
                            <div class="text-[11px] text-slate-500">{{ $s['reason'] }}</div>
                        </td>
                        <td class="px-3 py-3 font-bold">{{ (float) $s['stock'] }}</td>
                        <td class="px-3 py-3">{{ $s['daily_usage'] }}</td>
                        <td class="px-3 py-3">
                            @if ($s['days_left'] !== null)
                                <span class="rounded-full px-2 py-0.5 text-xs font-bold {{ $urgent ? 'bg-rose-600 text-white' : 'bg-amber-100 text-amber-700 dark:bg-amber-900/40 dark:text-amber-300' }}">{{ $s['days_left'] }} {{ __('ڕۆژ') }}</span>
                            @else — @endif
                        </td>
                        <td class="px-3 py-3 text-xs">{{ $s['supplier']?->name ?? '⚠️ '.__('دابینکەری نییە') }} @if ($s['supplier']) <span class="text-slate-400">({{ $s['lead_time'] }} {{ __('ڕۆژ') }})</span> @endif</td>
                        <td class="px-3 py-3"><input type="number" min="1" step="1" wire:model="qty.{{ $id }}" class="w-24 rounded-lg border border-slate-300 px-2 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-12 text-center text-slate-500">✅ {{ __('هەموو پارچەکان بەسن. هیچ پێویست بە داواکردن نییە.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
