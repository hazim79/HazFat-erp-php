<?php

namespace Tests\Feature;

use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Invoice;
use App\Models\Company\Item;
use App\Models\Company\ItemCategory;
use App\Models\Company\Journal;
use App\Models\Company\Setting;
use App\Support\Accounting\Ledger;
use App\Support\Import\MdfReader;
use App\Support\Import\ReferenceImport;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithCompany;
use Tests\Support\MdfBuilder;
use Tests\TestCase;

class ReferenceImportTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->actingInCompany($this->admin());
        $this->file = sys_get_temp_dir().'/hazfat_ref_'.getmypid().'.mdf';
        $this->beforeApplicationDestroyed(fn () => @unlink($this->file));
        $this->buildReference();
    }

    /** قاعدة مرجعية مصغرة: دليل وأصناف ومادة بوحدتين وباركود ورصيد مستودع وقيود. */
    private function buildReference(): void
    {
        $acc = fn ($num, $name, $owner, $kind, $ownerM, $cur = 1) => ['Num' => $num, 'Name' => $name, 'Owner' => $owner, 'Kind' => $kind, 'OwnerM' => $ownerM,
            'Currency' => $cur, 'Security' => 0, 'BillPrice' => 9, 'RasBegin' => 0, 'Ras' => 0];
        $accounts = [
            $acc(1, 'الموجودات', 0, 1, 3), $acc(13, 'المخزون', 1, 1, 3), $acc(1313, 'مواد جاهزة للبيع', 13, 0, 3),
            $acc(16, 'مدينون', 1, 1, 3), $acc(161, 'زبائن', 16, 1, 3), $acc(1611, 'شركة الشمس', 161, 0, 3), $acc(1612, 'زبون بالدولار', 161, 0, 3, 2),
            $acc(18, 'أموال جاهزة', 1, 1, 3), $acc(181, 'صندوق', 18, 0, 3), $acc(182, 'مصرف', 18, 0, 3),
            $acc(2, 'المطاليب', 0, 1, 3), $acc(21, 'رأس المال', 2, 0, 3), $acc(22, 'أرباح مدورة', 2, 0, 3),
            $acc(3, 'الاستخدامات', 0, 1, 4), $acc(34, 'صافي مشتريات', 3, 1, 1), $acc(341, 'اجمالي مشتريات', 34, 0, 1), $acc(342, 'مردود مشتريات', 34, 0, 1), $acc(343, 'حسم مشتريات', 34, 0, 1),
            $acc(4, 'الموارد', 0, 1, 4), $acc(451, 'صافي مبيعات', 4, 1, 1), $acc(4511, 'اجمالي مبيعات', 451, 0, 1), $acc(4512, 'مردود مبيعات', 451, 0, 1), $acc(4513, 'حسم مبيعات', 451, 0, 1),
        ];
        $accounts[6]['RasBegin'] = 100;   // رصيد بداية بالدولار
        $accounts[5]['Phone'] = '07701234567';

        (new MdfBuilder)
            ->table('CURRENCY', [['Num', 'int'], ['Name', 'varchar', 30], ['Name2', 'varchar', 30], ['Part', 'varchar', 30], ['Part2', 'varchar', 30], ['Ramz', 'varchar', 10], ['LastPrice', 'float']], [
                ['Num' => 1, 'Name' => 'دينار عراقي', 'Name2' => 'دنانير', 'Part' => 'فلس', 'Part2' => 'فلوس', 'Ramz' => 'د.ع', 'LastPrice' => 1],
                ['Num' => 2, 'Name' => 'دولار', 'Name2' => 'دولارات', 'Part' => 'سنت', 'Part2' => 'سنتات', 'Ramz' => '$', 'LastPrice' => 1300],
            ])
            ->table('StoreCard', [['Num', 'int'], ['Name', 'varchar', 30], ['GuardName', 'varchar', 30], ['Remark', 'varchar', 30]], [
                ['Num' => 1, 'Name' => 'المستودع الرئيسي', 'GuardName' => 'علي'], ['Num' => 2, 'Name' => 'مستودع الفرع'],
            ])
            ->table('CUSTOMER', [['Num', 'int'], ['Name', 'varchar', 75], ['Ras', 'float'], ['Currency', 'int'], ['Kind', 'smallint'], ['Owner', 'int'],
                ['OwnerM', 'tinyint'], ['Security', 'tinyint'], ['RasBegin', 'float'], ['BillPrice', 'smallint'], ['Phone', 'varchar', 20]], $accounts)
            ->table('MATCARD', [['Num', 'int'], ['Name', 'varchar', 75], ['Kind', 'tinyint'], ['Class', 'int'], ['Coin', 'varchar', 10], ['Coin2', 'varchar', 10],
                ['Coin2Conv', 'real'], ['Price1', 'real'], ['Price3', 'real'], ['Price21', 'real'], ['MPrice', 'float'], ['LastPrice', 'real'], ['LastPriceDate', 'smalldatetime'], ['Tree1', 'int']], [
                ['Num' => 100, 'Name' => 'قرطاسية', 'Kind' => 1, 'Class' => 0],
                ['Num' => 101, 'Name' => 'دفاتر', 'Kind' => 1, 'Class' => 100],
                ['Num' => 1, 'Name' => 'دفتر 100 ورقة', 'Kind' => 0, 'Class' => 101, 'Coin' => 'قطعة', 'Coin2' => 'كرتونة', 'Coin2Conv' => 12,
                    'Price1' => 1500, 'Price3' => 1750, 'Price21' => 17000, 'MPrice' => 1000, 'LastPrice' => 1100, 'LastPriceDate' => '2025-06-01 00:00:00'],
                ['Num' => 2, 'Name' => 'خدمة تجليد', 'Kind' => 4, 'Class' => 0, 'Tree1' => 100, 'Price1' => 500],
            ])
            ->table('Barcode', [['Num', 'int'], ['Barcode', 'varchar', 25], ['Coin', 'tinyint']], [
                ['Num' => 1, 'Barcode' => '6260000000017', 'Coin' => 1], ['Num' => 1, 'Barcode' => '6260000000024', 'Coin' => 2],
            ])
            ->table('MatSto', [['MatNum', 'int'], ['StoNum', 'smallint'], ['Quantity', 'float']], [
                ['MatNum' => 1, 'StoNum' => 1, 'Quantity' => 24], ['MatNum' => 1, 'StoNum' => 2, 'Quantity' => 6], ['MatNum' => 2, 'StoNum' => 1, 'Quantity' => 5],
            ])
            ->table('Day', [['Num', 'int'], ['Item', 'smallint'], ['AccNum', 'int'], ['Cash', 'float'], ['CurrencyP', 'float'], ['Currency', 'int']], [
                ['Num' => 1, 'Item' => 0, 'AccNum' => 181, 'Cash' => 500000, 'CurrencyP' => 1, 'Currency' => 1],
                ['Num' => 1, 'Item' => 1, 'AccNum' => 21, 'Cash' => -500000, 'CurrencyP' => 1, 'Currency' => 1],
                ['Num' => 2, 'Item' => 0, 'AccNum' => 1611, 'Cash' => 20000, 'CurrencyP' => 1, 'Currency' => 1],
                ['Num' => 2, 'Item' => 1, 'AccNum' => 4511, 'Cash' => -20000, 'CurrencyP' => 1, 'Currency' => 1],
            ])
            ->table('Configure', [['Num', 'int'], ['AllCashAcc', 'int'], ['CashAccD', 'int'], ['MatAcc1', 'int'], ['Prices1', 'varchar', 15], ['Prices3', 'varchar', 15]], [
                ['Num' => 1, 'AllCashAcc' => 18, 'CashAccD' => 181, 'MatAcc1' => 1313, 'Prices1' => 'جملة', 'Prices3' => 'مفرق'],
            ])
            ->table('ConfigBill', [['Num', 'int'], ['SelAcc', 'int'], ['ReSelAcc', 'int'], ['BuyAcc', 'int'], ['CashAccD', 'int']], [
                ['Num' => 1, 'SelAcc' => 4511, 'ReSelAcc' => 4512, 'BuyAcc' => 341, 'CashAccD' => 182],
            ])
            ->save($this->file);
    }

    public function test_reader_decodes_tables_and_types(): void
    {
        $reader = new MdfReader($this->file);
        $this->assertContains('CUSTOMER', $reader->tableNames());
        $mat = collect($reader->rows('MATCARD'))->keyBy('Num');
        $this->assertSame('دفتر 100 ورقة', $mat[1]['Name']);
        $this->assertSame(12.0, $mat[1]['Coin2Conv']);
        $this->assertSame('2025-06-01 00:00:00', $mat[1]['LastPriceDate']);
        $this->assertNull($mat[2]['Coin']);
        $this->assertSame(-500000.0, collect($reader->rows('Day'))->firstWhere('AccNum', 21)['Cash']);
    }

    public function test_import_chart_items_balances_and_stock(): void
    {
        $import = ReferenceImport::fromFile($this->file);
        $this->assertSame(2, $import->summary()['المواد']);

        $r = $import->run(['retained_account_id' => 22]);

        // الدليل
        $this->assertSame(23, Account::count());
        $this->assertSame(161, Account::find(1611)->parent_id);
        $this->assertSame('07701234567', Account::find(1611)->phone);
        $this->assertSame(1, Account::find(341)->final_account);
        $this->assertTrue(Account::find(161)->is_group);
        $this->assertSame(2, Account::find(1612)->currency_id);
        $this->assertEqualsWithDelta(1300, (float) Currency::find(2)->rate, 0.001);
        $this->assertSame('المستودع الرئيسي', DB::connection('company')->table('stores')->where('id', 1)->value('name'));

        // المواد
        $this->assertSame(101, Item::find(1)->category_id);
        $this->assertSame(100, ItemCategory::find(101)->parent_id);
        $this->assertSame(100, Item::find(2)->category_id);           // من Tree1
        $this->assertSame(2, Item::find(2)->item_type_id);            // خدمي
        $this->assertSame(12.0, (float) Item::find(1)->units()->where('unit_no', 2)->value('factor'));
        $this->assertEqualsWithDelta(17000, Item::find(1)->price(2, 1), 0.001);
        $this->assertEqualsWithDelta(1750, Item::find(1)->price(1, 3), 0.001);
        $this->assertSame(['item_id' => 1, 'unit_no' => 2], Item::findByBarcode('6260000000024') ? ['item_id' => Item::findByBarcode('6260000000024')['item']->id, 'unit_no' => Item::findByBarcode('6260000000024')['unit_no']] : null);
        $this->assertSame('جملة', Setting::get('price_names')[0]);
        $this->assertSame(182, \App\Models\Company\InvoiceType::find(1)->cash_account_id);

        // أرصدة المستودعات بوسطي الكلفة: 24 + 6 قطع × 1000 (الخدمة لا رصيد لها)
        $this->assertSame(2, $r['counts']['مستندات أرصدة بداية']);
        $this->assertEqualsWithDelta(30000, $r['stock_value'], 0.001);
        $this->assertEqualsWithDelta(24, (float) DB::connection('company')->table('item_stock')->where(['item_id' => 1, 'store_id' => 1])->value('qty'), 0.001);

        // قيد البداية: الميزانية فقط، والمواد بقيمة المستودعات، والفرق إلى الأرباح المدورة
        $b = Account::whereIn('id', [181, 1611, 1612, 21, 1313, 22, 4511])->pluck('balance', 'id')->map(fn ($v) => (float) $v);
        $this->assertEqualsWithDelta(500000, $b[181], 0.001);
        $this->assertEqualsWithDelta(20000, $b[1611], 0.001);
        $this->assertEqualsWithDelta(130000, $b[1612], 0.001);       // 100$ × 1300
        $this->assertEqualsWithDelta(-500000, $b[21], 0.001);
        $this->assertEqualsWithDelta(30000, $b[1313], 0.001);
        $this->assertEqualsWithDelta(-180000, $b[22], 0.001);
        $this->assertEqualsWithDelta(0, $b[4511], 0.001);
        $this->assertSame(1, Journal::where('kind', Journal::OPENING)->count());
        $this->assertSame([], $r['warnings']);
    }

    public function test_import_refuses_year_with_movements(): void
    {
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-01-05']), Ledger::pair(181, 21, 10));
        $this->expectExceptionMessage('بلا حركات');
        ReferenceImport::fromFile($this->file)->run([]);
    }

    public function test_unbalanced_import_needs_retained_account(): void
    {
        $this->expectExceptionMessage('الأرباح المدورة');
        ReferenceImport::fromFile($this->file)->run(['retained_account_id' => null]);
    }

    public function test_import_screen_reads_server_file_and_imports(): void
    {
        $dir = \App\Livewire\Tools\ImportReference::folder();
        @mkdir($dir, 0777, true);
        copy($this->file, $dir.'/test_ref.mdf');
        $this->beforeApplicationDestroyed(fn () => @unlink($dir.'/test_ref.mdf'));

        \Livewire\Livewire::test(\App\Livewire\Tools\ImportReference::class)
            ->set('serverFile', 'test_ref.mdf')
            ->assertSet('summary', fn ($s) => $s['المواد'] === 2)
            ->set('o.retained_account_id', 22)
            ->call('run')->assertSet('error', fn ($e) => str_contains((string) $e, 'للتأكيد'))
            ->set('confirm', 'HazFatErp_99_2099')->call('run')
            ->assertSet('error', null)->assertSet('result', fn ($r) => $r['counts']['المواد'] === 2);
        $this->get(route('tools.import'))->assertOk()->assertSee('test_ref.mdf');
    }

    public function test_reader_rejects_non_mdf_file(): void
    {
        file_put_contents($this->file, 'not a database');
        $this->expectExceptionMessage('ليس ملف قاعدة');
        new MdfReader($this->file);
    }
}
