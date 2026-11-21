<?php

namespace App\Console\Commands;

use App\Models\Company\Permission;
use App\Models\CompanyYear;
use App\Support\CompanyDatabase;
use Illuminate\Console\Command;

/** يحدّث بنية كل قواعد الشركات والسنوات إلى آخر إصدار (يقابل "تحديث قاعدة البيانات" في المرجع). */
class MigrateCompanies extends Command
{
    protected $signature = 'hazfat:migrate-companies';

    protected $description = 'تطبيق آخر تحديثات البنية على كل قواعد الشركات والسنوات';

    public function handle(CompanyDatabase $databases): int
    {
        foreach (CompanyYear::orderBy('company_id')->orderBy('fiscal_year')->get() as $year) {
            if (! $databases->exists($year->db_name)) {
                $this->warn("{$year->db_name}: القاعدة غير موجودة، تم تخطيها.");

                continue;
            }
            $databases->connect($year->db_name);
            $databases->migrate();
            Permission::syncFromConfig();
            $this->info("{$year->db_name}: محدّثة.");
        }

        return self::SUCCESS;
    }
}
