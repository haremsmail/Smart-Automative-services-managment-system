<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| 🤖 M9: داواکردنی خۆکار — هەموو ڕۆژێک کاتژمێر ٧ی بەیانی ڕەشنووسی فەرمانی کڕین دروست دەکات
| (تەنها ئەگەر لە ڕێکخستنەکان چالاک کرابێت). کۆگادار پێش ناردن دەیبینێت و پەسەندی دەکات.
|   php artisan procurement:auto-reorder
*/
Artisan::command('procurement:auto-reorder', function (App\Services\ProcurementService $proc) {
    if (! $proc->autoReorderEnabled()) {
        $this->info('داواکردنی خۆکار ناچالاکە.');

        return;
    }
    $orders = $proc->autoReorder();
    $this->info('✅ '.$orders->count().' فەرمانی ڕەشنووس دروستکرا: '.$orders->pluck('po_number')->implode(', '));
})->purpose('Create draft purchase orders from reorder predictions');

Illuminate\Support\Facades\Schedule::command('procurement:auto-reorder')->dailyAt('07:00');
