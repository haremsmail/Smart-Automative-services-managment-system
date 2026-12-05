<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * 💾 پاشەکەوت (Backup) و گەڕاندنەوە (Restore)
 *
 * هەر پاشەکەوتێک فۆڵدەرێکە لە storage/app/backups/2026-12-01_0200/ :
 *   database.sql.gz  ← هەموو خشتەکانی داتابەیس (پەستێنراو)
 *   files/           ← وێنە و ڤیدیۆکانی پشکنین (storage/app/private)
 *   manifest.json    ← کات، ژمارەی دێڕی هەر خشتەیەک، و SHA-256 بۆ پشکنینی تەندروستی
 *
 * ✅ بێ پێویستی بە mysqldump یان zip: تەنها PHP.
 * ✅ کۆنەکان خۆکار دەسڕێنەوە (BACKUP_KEEP، بنەڕەت ١٤).
 * ✅ کۆپییەک دەچێتە شوێنێکی تر (BACKUP_COPY_TO، وەک D:\AutoMaster-Backups) بۆ ئەوەی ئەگەر C تێکچوو، داتا بمێنێت.
 */
class BackupService
{
    /** جیاکەرەوەی ڕستەکانی SQL (هەرگیز لە داتادا نییە، بۆیە تێکست کە ; و هێڵی نوێی تێدایە تێکی نادات) */
    private const END = "\n-- @@AUTOMASTER-END@@\n";

    public function root(): string
    {
        return config('backup.path') ?: storage_path('app/backups');
    }

    public function keep(): int
    {
        return max(1, (int) config('backup.keep', 14));
    }

    /** 💾 پاشەکەوتی نوێ ⬅️ زانیاری manifest */
    public function run(string $reason = 'manual'): array
    {
        $name = now()->format('Y-m-d_His');
        $dir = $this->root().DIRECTORY_SEPARATOR.$name;
        File::ensureDirectoryExists($dir);

        try {
            $tables = $this->dumpDatabase($dir.DIRECTORY_SEPARATOR.'database.sql.gz');
            $files = $this->copyFiles(storage_path('app/private'), $dir.DIRECTORY_SEPARATOR.'files');

            $manifest = [
                'name' => $name,
                'created_at' => now()->toIso8601String(),
                'reason' => $reason,
                'app' => config('app.name'),
                'database' => DB::connection()->getDatabaseName(),
                'driver' => DB::connection()->getDriverName(),
                'tables' => $tables,
                'rows' => array_sum($tables),
                'files' => $files,
                'sql_sha256' => hash_file('sha256', $dir.DIRECTORY_SEPARATOR.'database.sql.gz'),
                'size' => $this->size($dir),
            ];
            File::put($dir.DIRECTORY_SEPARATOR.'manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } catch (\Throwable $e) {
            File::deleteDirectory($dir); // پاشەکەوتی نیوەچڵ نامێنێتەوە
            throw $e;
        }

        $manifest['copied_to'] = $this->copyOffsite($dir, $name);
        $this->prune();

        return $manifest;
    }

    /** ئەگەر لە ماوەی X کاتژمێردا پاشەکەوت کرابێت، دووبارە ناکرێتەوە (بۆ کاتی کردنەوەی سیستەم) */
    public function runIfDue(int $hours = 24): ?array
    {
        $last = $this->list()->first();
        if ($last && now()->diffInHours($last['created_at'], true) < $hours) {
            return null;
        }

        return $this->run('daily');
    }

    /** 📋 هەموو پاشەکەوتەکان، نوێترین یەکەم */
    public function list(): Collection
    {
        if (! is_dir($this->root())) {
            return collect();
        }

        return collect(File::directories($this->root()))
            ->map(function ($dir) {
                $m = json_decode((string) @file_get_contents($dir.DIRECTORY_SEPARATOR.'manifest.json'), true);
                if (! is_array($m)) {
                    return null;
                }
                $m['created_at'] = Carbon::parse($m['created_at']);
                $m['path'] = $dir;
                $m['healthy'] = is_file($dir.DIRECTORY_SEPARATOR.'database.sql.gz')
                    && hash_file('sha256', $dir.DIRECTORY_SEPARATOR.'database.sql.gz') === ($m['sql_sha256'] ?? '');

                return $m;
            })
            ->filter()
            ->sortByDesc('created_at')
            ->values();
    }

    public function find(string $name): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}_\d{6}$/', $name)) {
            throw new RuntimeException('ناوی پاشەکەوت دروست نییە.');
        }
        $backup = $this->list()->firstWhere('name', $name);
        if (! $backup) {
            throw new RuntimeException('ئەم پاشەکەوتە نەدۆزرایەوە.');
        }

        return $backup;
    }

    /**
     * ♻️ گەڕاندنەوە: داتابەیس و وێنەکان دەگەڕێنەوە بۆ کاتی پاشەکەوتەکە.
     * پێش گەڕاندنەوە، پاشەکەوتێکی سەلامەتی لە دۆخی ئێستا دروست دەکرێت.
     */
    public function restore(string $name): array
    {
        $backup = $this->find($name);
        if (! $backup['healthy']) {
            throw new RuntimeException('ئەم پاشەکەوتە تێکچووە (SHA-256 یەک ناگرێتەوە). گەڕاندنەوە ڕاگیرا.');
        }

        $safety = $this->run('before-restore');

        $sql = gzdecode((string) file_get_contents($backup['path'].DIRECTORY_SEPARATOR.'database.sql.gz'));
        if ($sql === false) {
            throw new RuntimeException('ناتوانرێت فایلی داتابەیس بکرێتەوە.');
        }
        $this->foreignKeys(false);
        try {
            foreach (explode(self::END, $sql) as $statement) {
                $statement = trim($statement);
                if ($statement !== '' && ! str_starts_with($statement, '-- AutoMaster')) {
                    DB::unprepared($statement);
                }
            }
        } finally {
            $this->foreignKeys(true);
        }

        $files = $backup['path'].DIRECTORY_SEPARATOR.'files';
        if (is_dir($files)) {
            File::copyDirectory($files, storage_path('app/private'));
        }

        return ['restored' => $name, 'safety_backup' => $safety['name']];
    }

    // ------------------------------------------------------------------ ناوەکی

    /** هەموو خشتەکان ⬅️ [table => rows] */
    private function dumpDatabase(string $target): array
    {
        $driver = DB::connection()->getDriverName();
        $gz = gzopen($target, 'wb6');
        if (! $gz) {
            throw new RuntimeException('ناتوانرێت فایلی پاشەکەوت بنووسرێت.');
        }
        $pdo = DB::connection()->getPdo();
        $counts = [];

        gzwrite($gz, '-- AutoMaster backup '.now()->toIso8601String().self::END);
        foreach ($this->tables() as $table) {
            $q = $driver === 'mysql' ? "`{$table}`" : "\"{$table}\"";
            $create = $driver === 'mysql'
                ? (array) DB::selectOne("SHOW CREATE TABLE {$q}")
                : ['sql' => DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql')];
            $createSql = $driver === 'mysql' ? $create['Create Table'] : $create['sql'];

            gzwrite($gz, "DROP TABLE IF EXISTS {$q}".self::END.$createSql.self::END);

            $count = 0;
            $orderBy = $this->hasColumn($table, 'id') ? 'id' : null;
            $query = DB::table($table);
            $orderBy ? $query->orderBy($orderBy) : $query->orderByRaw('1');
            foreach ($query->cursor() as $row) {
                $values = array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), (array) $row);
                $cols = implode(',', array_map(fn ($c) => $driver === 'mysql' ? "`{$c}`" : "\"{$c}\"", array_keys((array) $row)));
                gzwrite($gz, "INSERT INTO {$q} ({$cols}) VALUES (".implode(',', $values).')'.self::END);
                $count++;
            }
            $counts[$table] = $count;
        }
        gzclose($gz);

        return $counts;
    }

    private function tables(): array
    {
        $driver = DB::connection()->getDriverName();

        return $driver === 'mysql'
            ? collect(DB::select('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"'))->map(fn ($r) => array_values((array) $r)[0])->all()
            : DB::table('sqlite_master')->where('type', 'table')->where('name', 'not like', 'sqlite_%')->pluck('name')->all();
    }

    private function hasColumn(string $table, string $column): bool
    {
        return Schema::hasColumn($table, $column);
    }

    private function foreignKeys(bool $on): void
    {
        DB::connection()->getDriverName() === 'mysql'
            ? DB::statement('SET FOREIGN_KEY_CHECKS='.($on ? 1 : 0))
            : DB::statement('PRAGMA foreign_keys = '.($on ? 'ON' : 'OFF'));
    }

    private function copyFiles(string $from, string $to): int
    {
        if (! is_dir($from)) {
            return 0;
        }
        File::copyDirectory($from, $to);

        return count(File::allFiles($to));
    }

    /** 📁 شوێنەکانی کۆپی: BACKUP_COPY_TO دەتوانێت چەند شوێنێک بێت بە ; جیاکراوە (وەک D:/... ; OneDrive) */
    public function copyTargets(): array
    {
        return collect(explode(';', (string) config('backup.copy_to')))
            ->map(fn ($t) => trim($t))->filter()->values()->all();
    }

    /** 🚚 کۆپی بۆ هەموو شوێنەکانی تر (دیسکێکی تر، OneDrive، Google Drive، فلاش) ⬅️ ئەو شوێنانەی سەرکەوتن */
    private function copyOffsite(string $dir, string $name): array
    {
        $done = [];
        foreach ($this->copyTargets() as $target) {
            try {
                $dest = rtrim($target, '\\/').DIRECTORY_SEPARATOR.$name;
                File::ensureDirectoryExists($dest);
                File::copyDirectory($dir, $dest);
                // هەمان یاسای سڕینەوەی کۆنەکان لەوێش
                collect(File::directories($target))->sortDesc()->slice($this->keep())->each(fn ($d) => File::deleteDirectory($d));
                $done[] = $dest;
            } catch (\Throwable $e) {
                report($e); // شوێنێک کار نەکرد (وەک فلاش لابراوە): شوێنەکانی تر و پاشەکەوتی سەرەکی هەر سەلامەتن
            }
        }

        return $done;
    }

    private function prune(): void
    {
        $this->list()->slice($this->keep())->each(fn ($b) => File::deleteDirectory($b['path']));
    }

    private function size(string $dir): int
    {
        return (int) collect(File::allFiles($dir))->sum(fn ($f) => $f->getSize());
    }
}
