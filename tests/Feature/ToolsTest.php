<?php

namespace Tests\Feature;

use App\Livewire\Settings\ProfitDistribution;
use App\Livewire\Tools\SqlConsole;
use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceLine;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Reports\Accounts\FinalAccounts;
use App\Support\Accounting\Ledger;
use App\Support\Inventory\InvoiceService;
use App\Support\Tools\Maintenance;
use App\Support\Tools\Services;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->actingInCompany($this->admin());
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);
        Account::create(['id' => 1612, 'parent_id' => 161, 'name' => 'زبون مكرر']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Item::create(['id' => 1, 'name' => 'دفتر', 'item_type_id' => 1, 'rounding' => 0]);
        ItemUnit::create(['item_id' => 1, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);
        ItemUnit::create(['item_id' => 1, 'unit_no' => 2, 'name' => 'علبة', 'factor' => 10]);
        Item::create(['id' => 2, 'name' => 'دفتر مكرر', 'item_type_id' => 1]);
        ItemUnit::create(['item_id' => 2, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);

        Ledger::post(new Journal(['kind' => Journal::OPENING, 'date' => '2099-01-01']), Ledger::pair(181, 21, 1000000));
        $type = InvoiceType::find(1);
        InvoiceService::save(new Invoice, $type, ['kind' => 1, 'date' => '2099-02-01', 'account_id' => 2611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 10, 'price' => 1000]]);
        InvoiceService::save(new Invoice, $type, ['kind' => 0, 'date' => '2099-02-05', 'account_id' => 1612, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 2, 'qty' => 0.5, 'price' => 2000, 'unit_no' => 1]], );
    }

    public function test_move_account_movement_rebuilds_balances(): void
    {
        $this->assertEqualsWithDelta(1000, (float) Account::find(1612)->balance, 0.001);
        $n = Services::moveAccount(1612, 1611);

        $this->assertGreaterThan(0, $n);
        $this->assertEqualsWithDelta(0, (float) Account::find(1612)->balance, 0.001);
        $this->assertEqualsWithDelta(1000, (float) Account::find(1611)->balance, 0.001);
        $this->assertSame(1611, Invoice::where('kind', 0)->sole()->account_id);
        $this->assertSame([], Maintenance::check());
    }

    public function test_move_account_rejects_group_account(): void
    {
        $this->expectExceptionMessage('فرعياً');
        Services::moveAccount(1612, 161);
    }

    public function test_move_item_converts_units_and_recalculates_stock(): void
    {
        // بيع علبتين من المادة 2؟ المادة 2 لا وحدة ثانية لها: نبيع علبة من المادة 1 ثم ننقلها إلى المادة 2
        InvoiceService::save(new Invoice, InvoiceType::find(1), ['kind' => 0, 'date' => '2099-03-01', 'account_id' => 1611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 0.2, 'unit_no' => 2, 'price' => 15000]]);
        $this->assertEqualsWithDelta(8, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->sum('qty'), 0.001);

        $n = Services::moveItem(1, 2, '2099-03-01', '2099-03-31');
        $this->assertSame(1, $n);
        $line = InvoiceLine::whereHas('invoice', fn ($q) => $q->where('date', '2099-03-01'))->sole();
        $this->assertSame(2, $line->item_id);
        $this->assertSame(1, (int) $line->unit_no);
        $this->assertEqualsWithDelta(2, (float) $line->qty, 0.001);
        $this->assertEqualsWithDelta(1500, (float) $line->price, 0.001);
        $this->assertEqualsWithDelta(3000, (float) $line->value, 0.001);
        $this->assertEqualsWithDelta(10, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->sum('qty'), 0.001);
    }

    public function test_bulk_repricing_proposes_then_applies(): void
    {
        ItemPrice::create(['item_id' => 1, 'unit_no' => 1, 'level' => 3, 'price' => 1500]);
        $rows = Services::repricing([], [1 => ['mode' => 'avg_cost', 'value' => 20], 3 => ['mode' => 'percent', 'value' => 10]]);
        $byKey = collect($rows)->keyBy('key');

        $this->assertEqualsWithDelta(1200, $byKey['1-1-1']['new_price'], 0.001);     // وسطي 1000 + 20%
        $this->assertEqualsWithDelta(12000, $byKey['1-2-1']['new_price'], 0.001);    // العلبة × 10
        $this->assertEqualsWithDelta(1650, $byKey['1-1-3']['new_price'], 0.001);     // 1500 + 10%
        $this->assertSame(0.0, Item::find(1)->price(1, 1));                          // لا تغيير قبل الاعتماد

        \App\Support\Inventory\PriceProposals::apply($rows);
        $this->assertEqualsWithDelta(1200, Item::find(1)->price(1, 1), 0.001);
    }

    public function test_maintenance_detects_and_fixes_wrong_balance(): void
    {
        Account::whereKey(181)->update(['balance' => 5]);
        $problems = Maintenance::check();
        $this->assertStringContainsString('رصيد حساب لا يطابق', $problems[0][0]);

        Maintenance::balances();
        Maintenance::trees();
        Maintenance::costs();
        Maintenance::repost();
        $this->assertSame([], Maintenance::check());
    }

    public function test_profit_distribution_by_capital_creates_journal(): void
    {
        Account::create(['id' => 211, 'parent_id' => 2, 'name' => 'رأس مال الشريك ب']);
        Account::create(['id' => 2612, 'parent_id' => 261, 'name' => 'جاري الشريك أ']);
        Account::create(['id' => 2613, 'parent_id' => 261, 'name' => 'جاري الشريك ب']);
        Account::whereKey(22)->update(['name' => 'توزيع الأرباح']);
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-01-02']), Ledger::pair(181, 211, 500000));

        // المادة 2 بيعت قبل شرائها فكلفتها سعر بيعها (كما في UpdateBill) وربحها صفر؛ وبيع دفترين بـ 1500 كلفتهما 1000 = ربح 1000
        InvoiceService::save(new Invoice, InvoiceType::find(1), ['kind' => 0, 'date' => '2099-02-10', 'account_id' => 1611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 2, 'price' => 1500]]);
        $net = FinalAccounts::netProfit('2099-01-01', '2099-12-31');
        $this->assertEqualsWithDelta(1000, $net, 0.001);

        $c = Livewire::test(ProfitDistribution::class)
            ->set('to', '2099-12-31')->set('date', '2099-12-31')->set('distributionAccount', 22)
            ->set('lines.0.capital_account_id', 21)->set('lines.0.current_account_id', 2612)
            ->set('lines.1.capital_account_id', 211)->set('lines.1.current_account_id', 2613)
            ->call('compute')->call('byCapital')
            ->assertSet('net', 1000.0)
            ->call('save')->assertHasNoErrors();

        $this->assertNull($c->get('error'));
        $this->assertEqualsWithDelta(1000, (float) Account::find(22)->balance, 0.001);
        $this->assertEqualsWithDelta(-667, (float) Account::find(2612)->balance, 0.001);   // ثلثان
        $this->assertEqualsWithDelta(-333, (float) Account::find(2613)->balance, 0.001);
        $this->assertSame(1, Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->count());

        // إعادة فتح القيد وتعديله يحفظ القيد نفسه
        $id = Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->value('id');
        Livewire::test(ProfitDistribution::class, ['id' => $id])->assertSet('net', 1000.0)->assertSet('journalId', $id)->call('save');
        $this->assertSame(1, Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->count());
    }

    public function test_sql_console_reads_and_blocks_writes_by_default(): void
    {
        Livewire::test(SqlConsole::class)
            ->set('sql', 'SELECT id, name FROM accounts WHERE id = 181')->call('execute')
            ->assertSet('columns', ['id', 'name'])->assertSet('rows', [['181', Account::find(181)->name]])
            ->set('sql', 'DELETE FROM accounts WHERE id = 1612')->call('execute')
            ->assertSet('error', fn ($e) => str_contains($e, 'للقراءة فقط'));
        $this->assertNotNull(Account::find(1612));
    }

    public function test_phase8_screens_open(): void
    {
        foreach (['settings.rotate', 'settings.profit_distribution', 'tools.services', 'tools.maintenance', 'tools.sql'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }
}
