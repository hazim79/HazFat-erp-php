<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\Journal;
use App\Models\CompanyYear;
use App\Reports\Registry;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Demo\DemoCompany;
use App\Support\Tools\Maintenance;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class DemoDataTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    public function test_demo_company_is_consistent_and_every_report_runs_on_it(): void
    {
        app(CompanyDatabase::class)->drop('HazFatErp_50_2099');
        $this->setUpCompany();
        $admin = $this->admin();
        $this->actingInCompany($admin);
        $this->beforeApplicationDestroyed(fn () => app(CompanyDatabase::class)->drop('HazFatErp_50_2099'));

        $r = app(DemoCompany::class)->create(50, $admin->id, 2099);
        $this->assertSame('HazFatErp_50_2099', $r['year']->db_name);
        $this->assertSame('HazFatErp_99_2099', DB::connection('company')->getDatabaseName());   // عاد إلى الشركة المفتوحة

        $year = CompanyYear::where('db_name', 'HazFatErp_50_2099')->first();
        app(CompanyDatabase::class)->connect($year->db_name);
        app()->instance(CurrentCompany::class, new CurrentCompany($year));

        $this->assertGreaterThan(300, Invoice::count());
        $this->assertGreaterThan(50, Journal::where('kind', '<', 20)->count());
        $this->assertSame([], Maintenance::check());
        $this->assertEqualsWithDelta(0, (float) Account::sum('balance'), 0.01);
        $this->assertSame(0, DB::connection('company')->table('item_stock')->where('qty', '<', 0)->count());

        foreach (array_diff(array_keys(Registry::REPORTS), ['manufacturing']) as $key) {   // التصنيع يحتاج نموذجاً
            $report = Registry::make($key);
            $f = [];
            foreach ($report->filters() as $name => $def) {
                $f[$name] = ['account' => 1611, 'item' => 1, 'from' => '2099-01-01', 'to' => '2099-12-31'][$name]
                    ?? $def['default'] ?? (($def['type'] ?? null) === 'check' ? false : '');
            }
            $this->assertIsArray($report->run($f), "التقرير {$key}");
        }

        // استبدال الشركة التجريبية فقط
        $this->expectExceptionMessage('ليست الشركة التجريبية');
        app(DemoCompany::class)->create(99, $admin->id, 2099, true);
    }
}
