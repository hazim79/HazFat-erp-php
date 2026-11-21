<?php

namespace App\Console\Commands;

use App\Models\CompanyYear;
use App\Support\Backup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/** النسخ الاحتياطي اليومي لكل السنوات الفعّالة، مع الإبقاء على آخر N نسخة لكل سنة. */
class BackupAll extends Command
{
    protected $signature = 'hazfat:backup-all {--keep= : عدد النسخ المحفوظة لكل سنة (الافتراضي من BACKUP_KEEP أو 30)}';

    protected $description = 'نسخ احتياطي لكل الشركات والسنوات الفعّالة';

    public function handle(Backup $backup): int
    {
        $keep = max(1, (int) ($this->option('keep') ?? config('hazfat.backup_keep', 30)));
        $failed = 0;

        foreach (CompanyYear::with('company')->where('is_active', true)->orderBy('company_id')->get() as $year) {
            try {
                $file = $backup->create($year);
                $this->info("{$year->db_name}: {$file}");
            } catch (\Throwable $e) {
                $failed++;
                $this->error("{$year->db_name}: {$e->getMessage()}");

                continue;
            }

            foreach (array_slice($backup->list($year), $keep) as $old) {
                File::delete($backup->directory($year).'/'.$old['name']);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
