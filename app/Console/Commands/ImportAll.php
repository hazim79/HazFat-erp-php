<?php

namespace App\Console\Commands;

use App\Support\Backup;
use Illuminate\Console\Command;

/** استيراد ملف تصدير كامل على خادم جديد. يستبدل كل قواعد HazFat الموجودة. */
class ImportAll extends Command
{
    protected $signature = 'hazfat:import-all {file : اسم الملف داخل backups/full} {--force : بلا سؤال تأكيد}';

    protected $description = 'استيراد ملف تصدير كامل (يستبدل كل البيانات الحالية)';

    public function handle(Backup $backup): int
    {
        if (! $this->option('force') && ! $this->confirm('سيُستبدل كل محتوى قواعد HazFat على هذا الخادم. متابعة؟')) {
            return self::FAILURE;
        }

        $backup->importAll($this->argument('file'));
        $this->info('تم الاستيراد.');

        return self::SUCCESS;
    }
}
