<?php

namespace App\Console\Commands;

use App\Support\Backup;
use Illuminate\Console\Command;

/** تصدير كامل (القاعدة المركزية وكل الشركات والسنوات) في ملف واحد، للنقل إلى خادم آخر. */
class ExportAll extends Command
{
    protected $signature = 'hazfat:export-all';

    protected $description = 'تصدير كل قواعد HazFat في ملف واحد للنقل إلى خادم آخر';

    public function handle(Backup $backup): int
    {
        $file = $backup->exportAll();
        $this->info("تم التصدير: backups/full/{$file}");

        return self::SUCCESS;
    }
}
