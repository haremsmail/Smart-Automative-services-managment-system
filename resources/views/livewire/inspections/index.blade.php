@php
    $card = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm dark:border-slate-800 dark:bg-slate-900';
    $badge = [
        'in_progress' => 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200',
        'completed' => 'bg-blue-100 text-blue-800 dark:bg-blue-900/50 dark:text-blue-200',
        'sent' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-900/50 dark:text-emerald-200',
    ];
@endphp

<div class="space-y-6">
    <div>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-white">🔍 پشکنینی دیجیتاڵی (MPI)</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">وەستا لەسەر تابلێت هەر خاڵێک دەپشکنێت 🟢🟡🔴، وێنە دەگرێت، AI ڕووشان و لێدان دەدۆزێتەوە، و ڕاپۆرت دەنێردرێت بۆ کڕیار.</p>
    </div>

    @can('inspections.perform')
        <form wire:submit="start" class="{{ $card }} space-y-3">
            <h2 class="font-bold">➕ پشکنینی نوێ</h2>
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="relative sm:col-span-2">
                    <label class="text-xs text-slate-500">ژمارەی تابلۆی ئۆتۆمبێل</label>
                    <input type="text" wire:model.live.debounce.300ms="plate" placeholder="بۆ نموونە 22 A 12345" autocomplete="off"
                           class="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono dark:border-slate-700 dark:bg-slate-800">
                    @if ($matches->isNotEmpty())
                        <div class="absolute z-10 mt-1 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-lg dark:border-slate-700 dark:bg-slate-800">
                            @foreach ($matches as $v)
                                <button type="button" wire:click="pickVehicle({{ $v->id }})" class="flex w-full justify-between px-3 py-2 text-right text-sm hover:bg-blue-50 dark:hover:bg-slate-700">
                                    <span class="font-mono font-bold">{{ $v->plate_number }}</span>
                                    <span class="text-xs text-slate-500">{{ $v->title() }} · {{ $v->customer?->full_name }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif
                    @if ($vehicle_id) <div class="mt-1 text-xs font-semibold text-emerald-600">✓ ئۆتۆمبێل هەڵبژێردرا</div> @endif
                    @error('vehicle_id') <div class="mt-1 text-xs text-rose-600">{{ $message }}</div> @enderror
                </div>
                <div>
                    <label class="text-xs text-slate-500">کیلۆمەتر (ئێستا)</label>
                    <input type="number" wire:model="odometer" class="w-full rounded-xl border border-slate-300 px-3 py-2.5 dark:border-slate-700 dark:bg-slate-800">
                    @error('odometer') <div class="mt-1 text-xs text-rose-600">{{ $message }}</div> @enderror
                </div>
            </div>
            <button type="submit" class="rounded-xl bg-blue-600 px-5 py-2.5 text-sm font-bold text-white hover:bg-blue-700">دەستپێکردنی پشکنین (٢٢ خاڵ) ←</button>
        </form>
    @endcan

    <div class="flex flex-wrap gap-2">
        @foreach (['' => 'هەموو'] + \App\Models\Inspection::STATUSES as $key => $label)
            <button type="button" wire:click="$set('status', '{{ $key }}')" class="rounded-xl px-3 py-1.5 text-xs font-semibold {{ $status === $key ? 'bg-blue-600 text-white' : 'border border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">{{ $label }}</button>
        @endforeach
    </div>

    <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900">
        <table class="w-full text-sm">
            <thead class="bg-slate-50 text-xs text-slate-500 dark:bg-slate-800/60">
                <tr>
                    <th class="px-4 py-3 text-right">ژمارە</th>
                    <th class="px-4 py-3 text-right">ئۆتۆمبێل / کڕیار</th>
                    <th class="px-4 py-3 text-right">ئەنجام</th>
                    <th class="px-4 py-3 text-right">وەستا</th>
                    <th class="px-4 py-3 text-right">دۆخ</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                @forelse ($inspections as $i)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('inspections.show', $i) }}" class="font-mono font-bold text-blue-600 hover:underline">{{ $i->reference }}</a>
                            <div class="text-xs text-slate-400">{{ $i->created_at->diffForHumans() }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-mono font-bold">{{ $i->vehicle?->plate_number }}</div>
                            <div class="text-xs text-slate-500">{{ $i->customer?->full_name }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs">
                            @if ($i->health_score !== null) <b class="text-base">{{ $i->health_score }}</b>/100 · @endif
                            🔴 {{ $i->poor_count }} · 🟡 {{ $i->fair_count }}
                        </td>
                        <td class="px-4 py-3 text-xs">{{ $i->inspector?->name }}</td>
                        <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-xs font-bold {{ $badge[$i->status] ?? '' }}">{{ $i->statusLabel() }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-12 text-center text-slate-500">هێشتا هیچ پشکنینێک نییە.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div>{{ $inspections->links() }}</div>
</div>
