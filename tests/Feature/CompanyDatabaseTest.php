<?php

namespace Tests\Feature;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\InvoiceType;
use App\Models\Company\Permission;
use App\Models\Company\Setting;
use App\Support\CompanyDatabase;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class CompanyDatabaseTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    public function test_database_name_follows_the_company_year_pattern(): void
    {
        $this->assertSame('HazFatErp_06_2026', CompanyDatabase::nameFor(6, 2026));
        $this->assertSame('HazFatErp_99_2099', $this->year->db_name);
    }

    public function test_rejects_unsafe_database_names(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        app(CompanyDatabase::class)->connect('HazFatErp_06_2026`; DROP DATABASE x; --');
    }

    public function test_template_loads_chart_of_accounts_currencies_and_designs(): void
    {
        $this->assertSame(43, Account::count());
        $this->assertSame('الموجودات', Account::find(1)->name);
        $this->assertSame('زبائن', Account::find(161)->name);
        $this->assertSame(16, Account::find(161)->parent_id);

        $iqd = Currency::find(1);
        $this->assertTrue($iqd->is_local);
        $this->assertSame(0, $iqd->decimals);
        $this->assertSame(2, Currency::find(2)->decimals);

        $this->assertSame([0, 1, 2, 3, 4], InvoiceType::find(1)->allowed_kinds);
        $this->assertSame([9, 10], InvoiceType::find(2)->allowed_kinds);
        $this->assertTrue(InvoiceType::find(1)->hasOption('instant_stock'));

        $this->assertTrue(Permission::where('key', 'invoice.design.4')->exists());
        $this->assertSame(181, Setting::get('default_cash_account_id'));
    }

    public function test_creating_the_same_year_twice_fails(): void
    {
        $this->expectException(\RuntimeException::class);
        app(CompanyDatabase::class)->create($this->year);
    }
}
