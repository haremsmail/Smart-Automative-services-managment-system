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

/*
| 💾 پاشەکەوت (Backup)
|   php artisan backup:run            ← پاشەکەوتی نوێ ئێستا
|   php artisan backup:run --daily    ← تەنها ئەگەر لە ٢٤ کاتژمێری ڕابردوودا نەکرابێت
|   php artisan backup:list           ← لیستی پاشەکەوتەکان
|   php artisan backup:restore NAME   ← گەڕاندنەوە (پێشتر پاشەکەوتی سەلامەتی دەکات)
*/
Artisan::command('backup:run {--daily : Skip if a backup from the last 24 hours exists}', function (App\Services\BackupService $backup) {
    $m = $this->option('daily') ? $backup->runIfDue(24) : $backup->run('manual');
    if (! $m) {
        $this->info('پاشەکەوتی ئەمڕۆ هەیە ✅');

        return;
    }
    $this->info('✅ پاشەکەوت: '.$m['name'].' · '.count($m['tables']).' خشتە · '.$m['rows'].' دێڕ · '.$m['files'].' فایل · '.round($m['size'] / 1024).' KB');
    foreach ($m['copied_to'] as $copy) {
        $this->line('📁 کۆپی: '.$copy);
    }
    if (! $m['copied_to']) {
        $this->warn('⚠️ هیچ کۆپییەکی دووەم نییە (BACKUP_COPY_TO): تەنها لەسەر ئەم دیسکە پاشەکەوت کرا.');
    }
})->purpose('Back up the database and uploaded files');

Artisan::command('backup:list', function (App\Services\BackupService $backup) {
    $this->table(['Name', 'Date', 'Rows', 'Files', 'KB', 'Healthy'], $backup->list()->map(fn ($b) => [
        $b['name'], $b['created_at']->format('Y-m-d H:i'), $b['rows'], $b['files'], round($b['size'] / 1024), $b['healthy'] ? '✅' : '❌',
    ])->all());
})->purpose('List backups');

Artisan::command('backup:restore {name} {--force}', function (App\Services\BackupService $backup) {
    $name = $this->argument('name');
    if (! $this->option('force') && ! $this->confirm("هەموو داتای ئێستا دەگۆڕدرێت بە پاشەکەوتی {$name}. دڵنیایت؟")) {
        return;
    }
    $r = $backup->restore($name);
    $this->info("♻️ گەڕێنرایەوە بۆ {$r['restored']}. پاشەکەوتی سەلامەتی پێش گەڕاندنەوە: {$r['safety_backup']}");
})->purpose('Restore a backup (makes a safety backup first)');

Illuminate\Support\Facades\Schedule::command('backup:run --daily')->dailyAt('02:00');
