<?php

namespace App\Console\Commands;

use App\Models\CompanyYear;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use Illuminate\Console\Command;

/** يعيد احتساب أرصدة الحسابات من القيود (يقابل "إعادة بناء الأرصدة" RebCust في المرجع). */
class RebuildBalances extends Command
{
    protected $signature = 'hazfat:rebuild-balances {database? : اسم قاعدة واحدة مثل HazFatErp_06_2026}';

    protected $description = 'إعادة بناء أرصدة الحسابات من أسطر القيود';

    public function handle(CompanyDatabase $databases): int
    {
        $only = $this->argument('database');
        foreach (CompanyYear::orderBy('company_id')->orderBy('fiscal_year')->get() as $year) {
            if (($only && $year->db_name !== $only) || ! $databases->exists($year->db_name)) {
                continue;
            }
            $databases->connect($year->db_name);
            $count = Ledger::rebuildBalances();
            $this->info("{$year->db_name}: أعيد بناء أرصدة {$count} حساب.");
        }

        return self::SUCCESS;
    }
}
