<?php

namespace Tests\Feature;

use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\JournalLine;
use App\Models\Company\Setting;
use App\Models\CompanyYear;
use App\Models\User;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\Inventory\InvoiceService;
use App\Support\Year\YearRotation;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class YearEndTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    protected function setUp(): void
    {
        parent::setUp();
        app(CompanyDatabase::class)->drop('HazFatErp_99_2100');
        $this->setUpCompany();
        $this->beforeApplicationDestroyed(fn () => app(CompanyDatabase::class)->drop('HazFatErp_99_2100'));
        $this->actingInCompany($this->admin());

        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);
        Account::create(['id' => 1612, 'parent_id' => 161, 'name' => 'زبون بلا حركة']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Account::create(['id' => 22, 'parent_id' => 2, 'name' => 'أرباح مدورة']);
        Item::create(['id' => 1, 'name' => 'دفتر', 'item_type_id' => 1]);
        ItemUnit::create(['item_id' => 1, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);
        Item::create(['id' => 2, 'name' => 'قلم نفد', 'item_type_id' => 1]);
        ItemUnit::create(['item_id' => 2, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);

        // رأس المال مليون نقداً، شراء 10 بـ 1000 آجلاً، بيع 4 بـ 2500 آجلاً، مصروف 3000 نقداً
        Ledger::post(new Journal(['kind' => Journal::OPENING, 'date' => '2099-01-01']), Ledger::pair(181, 21, 1000000));
        $type = InvoiceType::find(1);
        InvoiceService::save(new Invoice, $type, ['kind' => 1, 'date' => '2099-02-01', 'account_id' => 2611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 10, 'price' => 1000], ['item_id' => 2, 'qty' => 1, 'price' => 500]]);
        InvoiceService::save(new Invoice, $type, ['kind' => 0, 'date' => '2099-02-05', 'account_id' => 1611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 4, 'price' => 2500], ['item_id' => 2, 'qty' => 1, 'price' => 1000]]);
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-02-06']), Ledger::pair(331, 181, 3000));
    }

    private function rotate(array $options = []): array
    {
        return app(YearRotation::class)->run($this->year, $options + ['retained_account_id' => 22, 'items_account_id' => 1313]);
    }

    /** يقرأ من قاعدة السنة الجديدة ثم يعود. */
    private function inNewYear(\Closure $fn): mixed
    {
        $db = app(CompanyDatabase::class);
        $db->connect('HazFatErp_99_2100');
        try {
            return $fn();
        } finally {
            $db->connect($this->year->db_name);
        }
    }

    public function test_rotation_creates_next_year_with_opening_balances_and_stock(): void
    {
        $r = $this->rotate();

        // الربح: مبيعات 11'000 − (مشتريات 10'500 − بضاعة آخر المدة 6'000) − مصروف 3'000 = 3'500
        $this->assertTrue($r['created']);
        $this->assertSame(2100, $r['year']->fiscal_year);
        $this->assertEqualsWithDelta(6000, $r['stock_value'], 0.001);
        $this->assertEqualsWithDelta(3500, $r['profit'], 0.001);
        $this->assertSame(1, $r['invoices']);

        $this->inNewYear(function () {
            $balances = Account::whereIn('id', [181, 1611, 2611, 21, 1313, 22, 4511, 341, 331])->pluck('balance', 'id')->map(fn ($v) => (float) $v)->all();
            $this->assertEqualsWithDelta(997000, $balances[181], 0.001);
            $this->assertEqualsWithDelta(11000, $balances[1611], 0.001);
            $this->assertEqualsWithDelta(-10500, $balances[2611], 0.001);
            $this->assertEqualsWithDelta(-1000000, $balances[21], 0.001);
            $this->assertEqualsWithDelta(6000, $balances[1313], 0.001);
            $this->assertEqualsWithDelta(-3500, $balances[22], 0.001);
            // حسابات النتيجة تبدأ صفراً
            $this->assertEqualsWithDelta(0, $balances[4511], 0.001);
            $this->assertEqualsWithDelta(0, $balances[331], 0.001);

            $journal = Journal::where('kind', Journal::OPENING)->sole();
            $this->assertSame('2100-01-01', $journal->date->toDateString());
            $this->assertEqualsWithDelta(0, (float) JournalLine::where('journal_id', $journal->id)->sum('amount_local'), 0.001);

            $opening = Invoice::where('kind', Invoice::OPENING)->sole();
            $this->assertSame(1, $opening->lines()->count());   // القلم نفد فلا يدخل
            $item = Item::find(1);
            $this->assertEqualsWithDelta(1000, (float) $item->avg_cost, 0.001);
            $this->assertEqualsWithDelta(6, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->sum('qty'), 0.001);

            $this->assertSame('2100-01-01', Setting::get('period_start'));
            $this->assertNotNull(Account::find(1612));   // لم يُطلب الاستبعاد
        });

        // القاعدة السابقة كما هي
        $this->assertEqualsWithDelta(997000, (float) Account::find(181)->balance, 0.001);
        $this->assertSame(0, Journal::where('date', '>=', '2100-01-01')->count());
    }

    public function test_rerotation_updates_opening_without_copying_cards_again(): void
    {
        $this->rotate();
        $this->assertNull(app(YearRotation::class)->staleSince($this->year));

        // تعديل متأخر في السنة السابقة: مصروف 1000
        sleep(1);
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-12-30']), Ledger::pair(331, 181, 1000));
        $this->assertNotNull(app(YearRotation::class)->staleSince($this->year));

        $r = $this->rotate();
        $this->assertFalse($r['created']);
        $this->assertEqualsWithDelta(2500, $r['profit'], 0.001);

        $this->inNewYear(function () {
            $this->assertSame(1, Journal::where('kind', Journal::OPENING)->count());
            $this->assertSame(1, Invoice::where('kind', Invoice::OPENING)->count());
            $this->assertEqualsWithDelta(996000, (float) Account::find(181)->balance, 0.001);
            $this->assertEqualsWithDelta(-2500, (float) Account::find(22)->balance, 0.001);
            $this->assertSame(1, Account::where('id', 1611)->count());
        });
    }

    public function test_exclude_empty_accounts_and_items_and_close_previous_year(): void
    {
        $this->rotate(['exclude_empty_accounts' => true, 'exclude_empty_items' => true, 'close_previous' => true]);

        $this->inNewYear(function () {
            $this->assertNull(Account::find(1612));        // بلا رصيد ولا مرجع
            $this->assertNotNull(Account::find(1611));
            $this->assertNotNull(Account::find(181));      // مستعمل في الإعدادات
            $this->assertNull(Item::find(2));              // نفد رصيده
            $this->assertSame(0, ItemUnit::where('item_id', 2)->count());
            $this->assertNotNull(Item::find(1));
        });

        // السنة السابقة مغلقة: لا يعدّل فيها إلا مدير النظام
        $this->assertTrue($this->year->fresh()->is_closed);
        app()->instance(\App\Support\CurrentCompany::class, new \App\Support\CurrentCompany($this->year->fresh()));
        $user = User::create(['name' => 'محاسب', 'username' => 'acc', 'password' => 'Secret123!', 'is_system_admin' => false]);
        $this->actingAs($user);
        $this->expectExceptionMessage('مغلقة');
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-12-31']), Ledger::pair(331, 181, 10));
    }

    public function test_rotation_rejects_profit_and_loss_account_as_retained_earnings(): void
    {
        $this->expectExceptionMessage('الميزانية');
        $this->rotate(['retained_account_id' => 331]);
    }

    public function test_rotation_with_foreign_currency_balance_keeps_local_value(): void
    {
        Account::create(['id' => 1613, 'parent_id' => 161, 'name' => 'زبون بالدولار', 'currency_id' => 2]);
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-03-01', 'currency_id' => 2, 'rate' => 1310]), Ledger::pair(1613, 21, 100));

        $this->rotate();

        $this->inNewYear(function () {
            $line = JournalLine::where('account_id', 1613)->sole();
            $this->assertSame(2, (int) $line->currency_id);
            $this->assertEqualsWithDelta(100, (float) $line->amount, 0.001);
            $this->assertEqualsWithDelta(131000, (float) $line->amount_local, 0.001);
        });
        $this->assertTrue(CompanyYear::where('fiscal_year', 2100)->exists());
    }
}
