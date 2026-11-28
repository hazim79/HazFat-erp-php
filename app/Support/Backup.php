<?php

namespace App\Support;

use App\Models\CompanyYear;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * النسخ الاحتياطي والاسترجاع (يحاكي CopyForm في النظام المرجعي: مجلد Back وملف مضغوط باسم التاريخ).
 * الملف: storage/app/backups/{قاعدة السنة}/{YYYYMMDD_HHMMSS}.zip ويحوي ملف SQL واحداً.
 */
class Backup
{
    public function directory(CompanyYear $year): string
    {
        CompanyDatabase::assertName($year->db_name);

        return storage_path('app/backups/'.$year->db_name);
    }

    /** @return list<array{name:string,size:int,time:int}> */
    public function list(CompanyYear $year): array
    {
        $dir = $this->directory($year);
        if (! is_dir($dir)) {
            return [];
        }

        return collect(File::files($dir))
            ->filter(fn ($f) => $f->getExtension() === 'zip')
            ->map(fn ($f) => ['name' => $f->getFilename(), 'size' => $f->getSize(), 'time' => $f->getMTime()])
            ->sortByDesc('time')->values()->all();
    }

    public function create(CompanyYear $year): string
    {
        $dir = $this->directory($year);
        File::ensureDirectoryExists($dir);
        $base = now()->format('Ymd_His');
        $sql = "{$dir}/{$base}.sql";

        $this->run(['mysqldump', '--single-transaction', '--routines', '--triggers', '--no-tablespaces',
            '--default-character-set=utf8mb4', '--result-file='.$sql, $year->db_name]);

        $zipPath = "{$dir}/{$base}.zip";
        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::CREATE) !== true) {
            throw new RuntimeException('تعذّر إنشاء الملف المضغوط.');
        }
        $zip->addFile($sql, $year->db_name.'.sql');
        $zip->close();
        File::delete($sql);

        if ($year->external_backup_path) {
            $external = rtrim($year->external_backup_path, '/\\');
            if (! is_dir($external) || ! is_writable($external)) {
                throw new RuntimeException("تم الحفظ محلياً، لكن موقع النسخ الخارجي غير متاح: {$external}");
            }
            File::copy($zipPath, $external.'/'.$year->db_name.'_'.$base.'.zip');
        }

        return basename($zipPath);
    }

    /** يستبدل بيانات السنة كلها بمحتوى النسخة. عملية خطيرة: تُحذف كل البيانات المدخلة بعد النسخة. */
    public function restore(CompanyYear $year, string $file): void
    {
        if (! preg_match('/^\d{8}_\d{6}\.zip$/', $file)) {
            throw new RuntimeException('اسم ملف النسخة غير صالح.');
        }
        $zipPath = $this->directory($year).'/'.$file;
        if (! is_file($zipPath)) {
            throw new RuntimeException('ملف النسخة غير موجود.');
        }

        $tmp = storage_path('app/backups/tmp_'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($tmp);

        try {
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true || $zip->numFiles !== 1 || $zip->getNameIndex(0) !== $year->db_name.'.sql') {
                throw new RuntimeException('ملف النسخة لا يخص هذه الشركة والسنة.');
            }
            $zip->extractTo($tmp);
            $zip->close();

            DB::purge(CompanyDatabase::CONNECTION);
            DB::statement("DROP DATABASE `{$year->db_name}`");
            DB::statement("CREATE DATABASE `{$year->db_name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            $this->run(['mysql', '--default-character-set=utf8mb4', $year->db_name], $tmp.'/'.$year->db_name.'.sql');
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /** مجلد ملفات التصدير الكامل (للنقل إلى خادم آخر). */
    public function fullDirectory(): string
    {
        return storage_path('app/backups/full');
    }

    /** يصدّر القاعدة المركزية وكل قواعد الشركات والسنوات في ملف واحد. */
    public function exportAll(): string
    {
        $databases = collect(DB::select("SHOW DATABASES LIKE 'HazFatErp\\_%'"))
            ->map(fn ($row) => array_values((array) $row)[0])
            ->filter(fn ($name) => preg_match('/^HazFatErp_(main|\d{2}_\d{4})$/', $name) && $name !== 'HazFatErp_99_2099')
            ->sort()->values()->all();

        $dir = $this->fullDirectory();
        File::ensureDirectoryExists($dir);
        $base = 'full_'.now()->format('Ymd_His');
        $sql = "{$dir}/{$base}.sql";

        $this->run(['mysqldump', '--single-transaction', '--routines', '--triggers', '--no-tablespaces',
            '--add-drop-database', '--default-character-set=utf8mb4', '--result-file='.$sql, '--databases', ...$databases]);

        $zip = new ZipArchive;
        if ($zip->open("{$dir}/{$base}.zip", ZipArchive::CREATE) !== true) {
            throw new RuntimeException('تعذّر إنشاء الملف المضغوط.');
        }
        $zip->addFile($sql, 'hazfat_full.sql');
        $zip->close();
        File::delete($sql);

        return "{$base}.zip";
    }

    /** يستورد ملف تصدير كامل، فيستبدل كل القواعد الموجودة فيه. */
    public function importAll(string $file): void
    {
        if (! preg_match('/^full_\d{8}_\d{6}\.zip$/', $file)) {
            throw new RuntimeException('اسم ملف التصدير غير صالح.');
        }
        $zipPath = $this->fullDirectory().'/'.$file;
        if (! is_file($zipPath)) {
            throw new RuntimeException('ملف التصدير غير موجود في backups/full.');
        }

        $tmp = storage_path('app/backups/tmp_'.bin2hex(random_bytes(6)));
        File::ensureDirectoryExists($tmp);

        try {
            $zip = new ZipArchive;
            if ($zip->open($zipPath) !== true || $zip->numFiles !== 1 || $zip->getNameIndex(0) !== 'hazfat_full.sql') {
                throw new RuntimeException('الملف ليس ملف تصدير كامل من HazFat.');
            }
            $zip->extractTo($tmp);
            $zip->close();

            DB::purge(CompanyDatabase::CONNECTION);
            $this->run(['mysql', '--default-character-set=utf8mb4'], $tmp.'/hazfat_full.sql');
        } finally {
            File::deleteDirectory($tmp);
        }
    }

    /** @param list<string> $command */
    private function run(array $command, ?string $stdinFile = null): void
    {
        $config = config('database.connections.mysql');
        // بيانات الدخول في ملف مؤقت لا في سطر الأوامر
        $defaults = tempnam(sys_get_temp_dir(), 'hzf');
        file_put_contents($defaults, sprintf(
            "[client]\nuser=%s\npassword=\"%s\"\nhost=%s\nport=%s\n",
            $config['username'], addcslashes((string) $config['password'], '"\\'), $config['host'], $config['port']
        ));
        chmod($defaults, 0600);

        try {
            $bin = rtrim((string) config('hazfat.mysql_bin'), '/\\');
            if ($bin !== '') {
                // MariaDB الحديثة على الويندوز تسمي الأداتين mariadb-dump و mariadb
                $ext = PHP_OS_FAMILY === 'Windows' ? '.exe' : '';
                $names = [$command[0], ['mysqldump' => 'mariadb-dump', 'mysql' => 'mariadb'][$command[0]] ?? $command[0]];
                $found = array_values(array_filter($names, fn ($n) => is_file($bin.DIRECTORY_SEPARATOR.$n.$ext)));
                $command[0] = $bin.DIRECTORY_SEPARATOR.($found[0] ?? $command[0]).$ext;
            }
            array_splice($command, 1, 0, ['--defaults-extra-file='.$defaults]);
            $process = new Process($command, null, null, $stdinFile ? fopen($stdinFile, 'r') : null, 600);
            $process->run();
            if (! $process->isSuccessful()) {
                throw new RuntimeException('فشلت العملية: '.trim($process->getErrorOutput()));
            }
        } finally {
            @unlink($defaults);
        }
    }
}
