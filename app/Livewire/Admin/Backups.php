<?php

namespace App\Livewire\Admin;

use App\Services\AuditService;
use App\Services\BackupService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 💾 پاشەکەوتەکان (تەنها بەڕێوەبەر): لیست، «پاشەکەوت ئێستا»، و داگرتنی فایلی داتابەیس.
 * گەڕاندنەوە (Restore) بە ئەنقەست تەنها لە Terminal ـە (php artisan backup:restore) بۆ ئەوەی بە هەڵە نەکرێت.
 */
#[Layout('components.layouts.app')]
#[Title('پاشەکەوت (Backup)')]
class Backups extends Component
{
    public function mount(): void
    {
        $this->authorize('backups.manage');
    }

    public function backupNow(BackupService $backup, AuditService $audit): void
    {
        $this->authorize('backups.manage');
        try {
            $m = $backup->run('manual');
            $audit->record(auth()->user(), 'backup.created', null, [], ['name' => $m['name'], 'rows' => $m['rows']]);
            $this->dispatch('flash', message: __('💾 پاشەکەوت کرا: :name', ['name' => $m['name']]), type: 'ok');
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('flash', message: __('پاشەکەوت سەرنەکەوت: :error', ['error' => $e->getMessage()]), type: 'error');
        }
    }

    public function render(BackupService $backup)
    {
        $list = $backup->list();

        return view('livewire.admin.backups', [
            'backups' => $list,
            'copyTo' => config('backup.copy_to'),
            'keep' => $backup->keep(),
            'last' => $list->first(),
        ]);
    }
}
