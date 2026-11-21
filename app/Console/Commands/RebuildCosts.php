<?php

namespace App\Console\Commands;

use App\Models\CompanyYear;
use App\Support\CompanyDatabase;
use App\Support\Inventory\CostEngine;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** يعيد احتساب الكلفة والأرصدة لكل حركات المواد (يقابل RebBill في المرجع). */
class RebuildCosts extends Command
{
    protected $signature = 'hazfat:rebuild-costs {database? : اسم قاعدة واحدة مثل HazFatErp_06_2026}';

    protected $description = 'إعادة احتساب كلفة المواد (المتوسط المرجح) وأرصدة المستودعات من الفواتير';

    public function handle(CompanyDatabase $databases): int
    {
        $only = $this->argument('database');
        foreach (CompanyYear::orderBy('company_id')->orderBy('fiscal_year')->get() as $year) {
            if (($only && $year->db_name !== $only) || ! $databases->exists($year->db_name)) {
                continue;
            }
            $databases->connect($year->db_name);
            DB::connection(CompanyDatabase::CONNECTION)->transaction(fn () => CostEngine::rebuildAll());
            $this->info("{$year->db_name}: أعيد احتساب الكلفة والأرصدة.");
        }

        return self::SUCCESS;
    }
}
