<?php

namespace App\Livewire;

use App\Support\Navigation;
use Livewire\Component;

/**
 * 🔔 زەنگی ئاگادارییەکان: هەر ١٥ چرکە خۆی نوێ دەکاتەوە (بەبێ Refresh).
 * کاتێک شتێکی نوێ دێت (وەک «کڕیار وەڵامی خەمڵاندنی دایەوە») پەیامێکی بچووک دەردەکەوێت.
 *
 * 🔒 ئاسایش: تەنها بۆ کارمەندی چووەژوورەوە. ژمارەکان هەمیشە لە سێرڤەر و بە پێی دەسەڵاتی
 * بەکارهێنەر حیساب دەکرێن، بۆیە کەس ئاگاداری بەشێک نابینێت کە مۆڵەتی نییە.
 */
class NotificationBell extends Component
{
    /** @var array<string, int> دوایین ژمارەی بینراو بۆ هەر ئاگادارییەک (بۆ زانینی شتی نوێ) */
    public array $seen = [];

    public function mount(): void
    {
        $this->seen = $this->counts($this->alerts());
    }

    private function alerts(): array
    {
        $user = auth()->user();

        return $user ? Navigation::alerts($user) : [];
    }

    private function counts(array $alerts): array
    {
        return collect($alerts)->mapWithKeys(fn ($a) => [$a['label'] => (int) $a['count']])->all();
    }

    /** ⏱️ بانگ دەکرێت لە wire:poll */
    public function refresh(): void
    {
        $alerts = $this->alerts();
        foreach ($alerts as $a) {
            $before = (int) ($this->seen[$a['label']] ?? 0);
            if ((int) $a['count'] > $before) {
                $this->dispatch('flash', message: $a['emoji'].' '.__($a['label']), type: 'ok');
            }
        }
        $this->seen = $this->counts($alerts);
    }

    public function render()
    {
        $alerts = $this->alerts();

        return view('livewire.notification-bell', [
            'alerts' => $alerts,
            'total' => array_sum(array_column($alerts, 'count')),
        ]);
    }
}
