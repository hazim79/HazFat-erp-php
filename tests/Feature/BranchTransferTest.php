<?php

namespace Tests\Feature;

use App\Livewire\Tools\Transfer;
use App\Models\Company;
use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\CompanyYear;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use App\Support\Inventory\InvoiceService;
use App\Support\Transfer\BranchTransfer;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class BranchTransferTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private CompanyYear $branch;

    protected function setUp(): void
    {
        parent::setUp();
        $databases = app(CompanyDatabase::class);
        $databases->drop('HazFatErp_98_2099');
        $this->setUpCompany();
        $this->actingInCompany($this->admin());

        // الفرع الثاني: قاعدة مستقلة من القالب
        Company::create(['id' => 98, 'name' => 'فرع البصرة']);
        $this->branch = CompanyYear::create(['company_id' => 98, 'fiscal_year' => 2099]);
        $databases->create($this->branch);
        $this->beforeApplicationDestroyed(fn () => app(CompanyDatabase::class)->drop('HazFatErp_98_2099'));
        $this->use($this->year);

        // حركة الفرع الأول
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Item::create(['id' => 1, 'name' => 'دفتر', 'item_type_id' => 1]);
        ItemUnit::create(['item_id' => 1, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);
        $type = InvoiceType::find(1);
        InvoiceService::save(new Invoice, $type, ['kind' => 1, 'date' => '2099-02-01', 'account_id' => 2611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 10, 'price' => 1000]]);
        InvoiceService::save(new Invoice, $type, ['kind' => 0, 'date' => '2099-02-05', 'account_id' => 1611, 'pay_type' => 0, 'cash_account_id' => 181, 'paid_amount' => 10000],
            [['item_id' => 1, 'qty' => 4, 'price' => 2500]]);
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-02-06', 'notes' => 'كهرباء']), Ledger::pair(331, 181, 3000));
    }

    private function use(CompanyYear $year): void
    {
        app(CompanyDatabase::class)->connect($year->db_name);
        app()->instance(CurrentCompany::class, new CurrentCompany($year));
    }

    private function exportFile(): string
    {
        $r = BranchTransfer::export(['from' => '2099-01-01', 'to' => '2099-12-31']);
        $this->assertSame(2, $r['invoices']);
        $this->assertSame(1, $r['journals']);

        return BranchTransfer::directory('out').'/'.$r['file'];
    }

    public function test_export_then_import_in_other_branch_without_duplicates(): void
    {
        $file = $this->exportFile();
        $this->beforeApplicationDestroyed(fn () => @unlink($file));

        // التصدير التالي بلا جديد
        try {
            BranchTransfer::export(['from' => '2099-01-01', 'to' => '2099-12-31']);
            $this->fail('كان يجب ألا توجد حركات جديدة');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('لا توجد حركات', $e->getMessage());
        }

        $this->use($this->branch);
        $data = BranchTransfer::read($file);
        $preview = BranchTransfer::preview($data);
        $this->assertSame(2, $preview['invoices']);
        $this->assertSame(0, $preview['already']);
        $this->assertNotEmpty(array_filter($preview['missing'], fn ($m) => str_contains($m, '1611')));
        $this->assertNotEmpty(array_filter($preview['missing'], fn ($m) => str_contains($m, 'دفتر')));

        $r = BranchTransfer::import($data, 'branch.zip', true);
        $this->assertSame([], $r['errors']);
        $this->assertSame(2, $r['invoices']);
        $this->assertSame(1, $r['journals']);

        // الأرصدة والمخزون في الفرع الثاني كما في الأول
        $this->assertEqualsWithDelta(7000, (float) Account::find(181)->balance, 0.001);
        $this->assertEqualsWithDelta(-10000, (float) Account::find(2611)->balance, 0.001);
        $this->assertEqualsWithDelta(6, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->sum('qty'), 0.001);
        $this->assertEqualsWithDelta(1000, (float) Item::find(1)->avg_cost, 0.001);
        $sale = Invoice::where('kind', 0)->sole();
        $this->assertNotNull($sale->journal_id);
        $this->assertStringContainsString('شركة الاختبار', $sale->notes);

        // الملف نفسه ثانية: لا يتكرر شيء
        $again = BranchTransfer::import($data, 'branch.zip', true);
        $this->assertSame(0, $again['invoices'] + $again['journals']);
        $this->assertSame(3, $again['skipped']);
        $this->assertSame(2, Invoice::count());

        // ما استُورد من فرع لا يُعاد تصديره منه
        $this->expectExceptionMessage('لا توجد حركات');
        BranchTransfer::export(['from' => '2099-01-01', 'to' => '2099-12-31', 'only_new' => false]);
    }

    public function test_papers_settlements_and_composite_items_transfer(): void
    {
        // ورقة قبض من الزبون بمبلغين، وتسديد الأولى بعمولة
        $paper = \App\Models\Company\Paper::create(['kind' => 0, 'serial_no' => 1, 'date' => '2099-03-01', 'account_id' => 1611,
            'papers_account_id' => 182, 'currency_id' => 1, 'rate' => 1, 'total' => 3000]);
        $l1 = $paper->lines()->create(['line_no' => 1, 'number' => 'A1', 'amount' => 1000, 'due_date' => '2099-04-01']);
        $paper->lines()->create(['line_no' => 2, 'number' => 'A2', 'amount' => 2000, 'due_date' => '2099-05-01']);
        $j = new Journal(['kind' => Journal::PAPERS, 'date' => '2099-03-01', 'source_type' => 'paper', 'source_id' => $paper->id]);
        Ledger::post($j, Ledger::pair(182, 1611, 3000));
        $paper->update(['journal_id' => $j->id]);
        $s = new Journal(['kind' => Journal::PAPERS_SETTLE, 'date' => '2099-04-01', 'source_type' => 'paper_line', 'source_id' => $l1->id]);
        Ledger::post($s, array_merge(Ledger::pair(181, 182, 1000), Ledger::pair(331, 181, 50)));
        $l1->update(['status' => 1, 'settled_at' => '2099-04-01', 'settle_journal_id' => $s->id, 'settle_cash_account_id' => 181, 'commission' => 50, 'commission_account_id' => 331]);

        // وجبة مكوّنة من نصف دفتر، بيعت مرتين
        Item::create(['id' => 3, 'name' => 'وجبة', 'item_type_id' => 4]);
        ItemUnit::create(['item_id' => 3, 'unit_no' => 1, 'name' => 'وجبة', 'factor' => 1]);
        \App\Models\Company\ItemComponent::create(['item_id' => 3, 'line_no' => 1, 'component_item_id' => 1, 'unit_no' => 1, 'qty' => 0.5]);
        InvoiceService::save(new Invoice, InvoiceType::find(1), ['kind' => 0, 'date' => '2099-03-02', 'pay_type' => 0, 'cash_account_id' => 181, 'paid_amount' => 6000],
            [['item_id' => 3, 'qty' => 2, 'price' => 3000]]);

        $r = BranchTransfer::export(['from' => '2099-01-01', 'to' => '2099-12-31']);
        $this->assertSame(1, $r['papers']);
        $this->assertSame(1, $r['settles']);
        $file = BranchTransfer::directory('out').'/'.$r['file'];
        $this->beforeApplicationDestroyed(fn () => @unlink($file));
        $source = Account::whereIn('id', [181, 182, 1611, 331, 4511])->pluck('balance', 'id')->map(fn ($v) => (float) $v)->all();

        $this->use($this->branch);
        $result = BranchTransfer::import(BranchTransfer::read($file), 'b.zip', true);
        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['papers']);
        $this->assertSame(1, $result['settles']);

        $this->assertEquals($source, Account::whereIn('id', [181, 182, 1611, 331, 4511])->pluck('balance', 'id')->map(fn ($v) => (float) $v)->all());
        $paper = \App\Models\Company\Paper::sole();
        $this->assertSame([1, 0], $paper->lines()->orderBy('line_no')->pluck('status')->map(fn ($v) => (int) $v)->all());
        $this->assertEqualsWithDelta(50, (float) $paper->lines()->where('line_no', 1)->value('commission'), 0.001);
        $this->assertSame([], \App\Support\Tools\Maintenance::check());
        // الوجبة أُنشئت بمكوّنها وأخرجت دفتراً كاملاً: 10 − 4 − 1 = 5
        $this->assertSame(1, \App\Models\Company\ItemComponent::where('item_id', 3)->count());
        $this->assertEqualsWithDelta(5, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->sum('qty'), 0.001);
    }

    public function test_import_without_creating_cards_reports_errors_and_resumes_later(): void
    {
        $file = $this->exportFile();
        $this->beforeApplicationDestroyed(fn () => @unlink($file));
        $this->use($this->branch);
        $data = BranchTransfer::read($file);

        $r = BranchTransfer::import($data, 'branch.zip', false);
        $this->assertSame(1, $r['journals']);                // قيد الكهرباء على حسابات موجودة
        $this->assertSame(0, $r['invoices']);
        $this->assertCount(2, $r['errors']);

        $r = BranchTransfer::import($data, 'branch.zip', true);
        $this->assertSame(2, $r['invoices']);
        $this->assertSame(1, $r['skipped']);
        $this->assertSame([], $r['errors']);
    }

    public function test_rejects_file_from_same_database_and_invalid_files(): void
    {
        $file = $this->exportFile();
        $this->beforeApplicationDestroyed(fn () => @unlink($file));
        $this->assertTrue(BranchTransfer::preview(BranchTransfer::read($file))['same_db']);
        try {
            BranchTransfer::import(BranchTransfer::read($file), 'x.zip');
            $this->fail('يجب رفض ملف القاعدة نفسها');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('نفسها', $e->getMessage());
        }

        $bad = sys_get_temp_dir().'/hz_bad_'.getmypid().'.zip';
        file_put_contents($bad, 'not a zip');
        $this->beforeApplicationDestroyed(fn () => @unlink($bad));
        $this->expectExceptionMessage('ليس ملف نقل');
        BranchTransfer::read($bad);
    }

    public function test_screen_exports_and_lists_download(): void
    {
        Livewire::test(Transfer::class)
            ->set('out.from', '2099-01-01')->set('out.to', '2099-12-31')
            ->call('export')->assertSet('error', null);
        $log = DB::connection('company')->table('transfer_log')->sole();
        $this->beforeApplicationDestroyed(fn () => @unlink(BranchTransfer::directory('out').'/'.$log->file_name));
        $this->get(route('tools.transfer'))->assertOk()->assertSee($log->file_name);
        $this->get(route('tools.transfer.download', ['file' => $log->file_name]))->assertOk();
        $this->get(route('tools.transfer.download', ['file' => '../.env']))->assertNotFound();
    }
}
