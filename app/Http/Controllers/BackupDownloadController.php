<?php

namespace App\Http\Controllers;

use App\Services\AuditService;
use App\Services\BackupService;
use RuntimeException;

/** ⬇️ داگرتنی فایلی داتابەیسی پاشەکەوتێک (تەنها بەڕێوەبەر، و تۆمار دەکرێت) */
class BackupDownloadController extends Controller
{
    public function __invoke(string $name, BackupService $backup, AuditService $audit)
    {
        abort_unless(auth()->user()?->can('backups.manage'), 403);
        try {
            $b = $backup->find($name);
        } catch (RuntimeException) {
            abort(404);
        }
        $audit->record(auth()->user(), 'backup.downloaded', null, [], ['name' => $name]);

        return response()->download($b['path'].DIRECTORY_SEPARATOR.'database.sql.gz', "automaster-{$name}.sql.gz");
    }
}
