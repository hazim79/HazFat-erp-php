<?php

namespace Tests\Feature;

use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceLine;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\JournalLine;
use App\Models\Company\Store;
use App\Reports\Inventory;
use App\Support\Accounting\Ledger;
use App\Support\Inventory\CostEngine;
use App\Support\Inventory\InvoiceService;
use App\Support\Tools\Maintenance;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

/**
 * مطابقة محركات الترحيل والكلفة والأرصدة لإجراءات النظام المرجعي:
 * - UpdateBill/RebBill: الوسطي المرجّح بترتيب (التاريخ، نوع الحركة)، ومردود البيع بالوسطي، والمناقلة لا تغيّر الوسطي،
 *   وبيع مادة وسطيها صفر بكلفة آخر شراء أو بسعر البيع، والحركة بتاريخ سابق تعيد احتساب ما بعدها.
 * - PutDay: قيد كل فاتورة بيع وشراء ومردودهما.
 * - UpdateCust/RebCust: الرصيد الآني يساوي إعادة البناء من القيود.
 * (مردود الشراء يخرج بسعر المردود لا بالوسطي، بقرار صاحب النظام في المرحلة 4.)
 */
class EngineReferenceTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private InvoiceType $type;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->actingInCompany($this->admin());
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون أ']);
        Account::create(['id' => 1612, 'parent_id' => 161, 'name' => 'زبون ب']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Store::create(['id' => 2, 'name' => 'مستودع الفرع']);
        foreach ([1 => 'دفتر', 2 => 'قلم', 3 => 'ممحاة', 4 => 'مسطرة'] as $id => $name) {
            Item::create(['id' => $id, 'name' => $name, 'item_type_id' => 1]);
            ItemUnit::create(['item_id' => $id, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);
            ItemUnit::create(['item_id' => $id, 'unit_no' => 2, 'name' => 'علبة', 'factor' => 12]);
        }
        $this->type = InvoiceType::find(1);
    }

    private function doc(int $kind, string $date, array $lines, array $header = []): Invoice
    {
        $account = in_array($kind, [1, 3], true) ? 2611 : 1611;

        return InvoiceService::save(new Invoice, InvoiceType::find($kind === 7 ? 3 : 1), $header + [
            'kind' => $kind, 'date' => $date, 'account_id' => in_array($kind, [4, 7], true) ? null : $account,
            'pay_type' => 1, 'cash_account_id' => 181, 'store_id' => 1,
        ], array_map(fn ($l) => ['item_id' => $l[0], 'qty' => $l[1], 'price' => $l[2] ?? 0] + ($l[3] ?? []), $lines));
    }

    private function line(Invoice $invoice): InvoiceLine
    {
        return InvoiceLine::where('invoice_id', $invoice->id)->orderBy('line_no')->first();
    }

    private function avg(int $item): float
    {
        return (float) Item::find($item)->avg_cost;
    }

    private function stock(int $item, ?int $store = null): float
    {
        return (float) DB::connection('company')->table('item_stock')->where('item_id', $item)->when($store, fn ($q) => $q->where('store_id', $store))->sum('qty');
    }

    public function test_weighted_average_follows_update_bill_order_and_rules(): void
    {
        $this->doc(4, '2099-01-01', [[1, 10, 100]]);                       // أرصدة بداية 10 × 100
        $this->doc(1, '2099-01-05', [[1, 10, 130]]);                       // شراء: (1000 + 1300) ÷ 20 = 115
        $this->assertEqualsWithDelta(115, $this->avg(1), 0.0001);

        $sale = $this->doc(0, '2099-01-10', [[1, 5, 200]]);                // البيع بالوسطي
        $this->assertEqualsWithDelta(115, (float) $this->line($sale)->cost_price, 0.0001);

        $return = $this->doc(2, '2099-01-12', [[1, 2, 200]]);              // مردود البيع بالوسطي لا بسعر البيع
        $this->assertEqualsWithDelta(115, (float) $this->line($return)->cost_price, 0.0001);
        $this->assertEqualsWithDelta(115, $this->avg(1), 0.0001);

        $this->doc(1, '2099-01-15', [[1, 3, 200]]);                        // (17 × 115 + 600) ÷ 20 = 127.75
        $this->assertEqualsWithDelta(127.75, $this->avg(1), 0.0001);

        $this->doc(7, '2099-01-16', [[1, 4]], ['to_store_id' => 2]);       // المناقلة لا تغيّر الوسطي
        $this->assertEqualsWithDelta(127.75, $this->avg(1), 0.0001);
        $this->assertEqualsWithDelta(16, $this->stock(1, 1), 0.0001);
        $this->assertEqualsWithDelta(4, $this->stock(1, 2), 0.0001);

        // في اليوم نفسه: الشراء قبل البيع مهما كان ترتيب الإدخال (MKind: الشراء 3xx قبل البيع 6xx)
        $sameDaySale = $this->doc(0, '2099-01-20', [[1, 6, 200]]);
        $this->doc(1, '2099-01-20', [[1, 4, 100]]);                        // (20 × 127.75 + 400) ÷ 24 = 123.125
        $this->assertEqualsWithDelta(123.125, (float) $this->line($sameDaySale)->cost_price, 0.0001);
        $this->assertEqualsWithDelta(123.125, $this->avg(1), 0.0001);

        // شراء بتاريخ سابق يعيد احتساب كل ما بعده
        $late = $this->doc(1, '2099-01-02', [[1, 10, 160]]);
        $this->assertEqualsWithDelta(130, (float) $this->line($sale)->cost_price, 0.0001);   // (1000 + 1600) ÷ 20 ثم +1300 ÷ 30
        $this->assertEqualsWithDelta((30 * 137 + 400) / 34, $this->avg(1), 0.0001);
        $this->assertEqualsWithDelta(28, $this->stock(1), 0.0001);

        // حذفه يعيد القيم كما كانت
        InvoiceService::delete($late);
        $this->assertEqualsWithDelta(115, (float) $this->line($sale->fresh())->cost_price, 0.0001);
        $this->assertEqualsWithDelta(123.125, $this->avg(1), 0.0001);
    }

    public function test_sale_of_item_without_cost_uses_last_purchase_or_sale_price(): void
    {
        // بيع قبل تسجيل أي شراء: الكلفة بسعر البيع (UpdateBill: Set @MatPrice=@V/@Q)
        $sale = $this->doc(0, '2099-02-01', [[2, 2, 80]]);
        $this->assertEqualsWithDelta(80, (float) $this->line($sale)->cost_price, 0.0001);
        // الشراء بعد رصيد سالب: الوسطي = كلفة الشراء
        $this->doc(1, '2099-02-03', [[2, 5, 60]]);
        $this->assertEqualsWithDelta(60, $this->avg(2), 0.0001);
        $this->assertEqualsWithDelta(3, $this->stock(2), 0.0001);

        // مادة أدخلت بأرصدة بداية بلا سعر ثم اشتُريت ثم نفدت: الوسطي صفر بعد إدخال مجاني؟ لا؛ يبقى من آخر إدخال
        $this->doc(1, '2099-02-01', [[3, 4, 50]]);
        $this->doc(0, '2099-02-02', [[3, 4, 90]]);
        $later = $this->doc(0, '2099-02-05', [[3, 1, 90]]);               // رصيد صفر والوسطي 50 من آخر شراء
        $this->assertEqualsWithDelta(50, (float) $this->line($later)->cost_price, 0.0001);

        // مردود بيع لمادة بلا كلفة: بقيمة المردود
        $return = $this->doc(2, '2099-02-06', [[4, 1, 70]]);
        $this->assertEqualsWithDelta(70, (float) $this->line($return)->cost_price, 0.0001);
        $this->assertEqualsWithDelta(70, $this->avg(4), 0.0001);
    }

    public function test_units_and_foreign_currency_enter_cost_in_local_currency(): void
    {
        // علبتان (24 قطعة) بـ 2$ للعلبة وسعر الدولار 1310: كلفة القطعة 2 × 1310 ÷ 12
        $this->doc(1, '2099-03-01', [[1, 2, 2, ['unit_no' => 2]]], ['currency_id' => 2, 'rate' => 1310]);
        $this->assertEqualsWithDelta(2 * 1310 / 12, $this->avg(1), 0.0001);
        $this->assertEqualsWithDelta(24, $this->stock(1), 0.0001);
        $this->assertEqualsWithDelta(-5240, (float) Account::find(2611)->balance, 0.001);   // القيد بالمحلي
    }

    public function test_put_day_entries_for_each_invoice_kind(): void
    {
        $this->doc(1, '2099-04-01', [[1, 10, 100]]);
        $expected = [
            [0, [1611 => 2000, 4511 => -2000]],      // بيع آجل: الزبون مدين، المبيعات دائن
            [1, [341 => 1000, 2611 => -1000]],       // شراء آجل: المشتريات مدين، المورد دائن
            [2, [4512 => 2000, 1611 => -2000]],      // مردود بيع: مردود المبيعات مدين، الزبون دائن
            [3, [2611 => 1000, 342 => -1000]],       // مردود شراء: المورد مدين، مردود المشتريات دائن
        ];
        foreach ($expected as [$kind, $lines]) {
            $price = in_array($kind, [0, 2], true) ? 200 : 100;
            $invoice = $this->doc($kind, '2099-04-02', [[1, 10, $price]]);
            $actual = JournalLine::where('journal_id', $invoice->journal_id)->get()->groupBy('account_id')
                ->map(fn ($g) => round($g->sum(fn ($l) => (float) $l->amount_local), 4))->all();
            ksort($actual);
            ksort($lines);
            $this->assertEquals($lines, $actual, 'نوع الفاتورة '.$kind);
            $this->assertSame(20 + $kind, Journal::find($invoice->journal_id)->kind);
        }

        // بيع نقدي على زبون مدفوع بالكامل: سطرا الدفعة من الزبون إلى الصندوق
        $cash = $this->doc(0, '2099-04-03', [[1, 1, 500]], ['pay_type' => 0, 'paid_amount' => 500, 'account_id' => 1612]);
        $sums = JournalLine::where('journal_id', $cash->journal_id)->get()->groupBy('account_id')->map(fn ($g) => round($g->sum('amount_local'), 4))->all();
        $this->assertEqualsWithDelta(500, $sums[181], 0.0001);
        $this->assertEqualsWithDelta(0, $sums[1612], 0.0001);
        $this->assertEqualsWithDelta(-500, $sums[4511], 0.0001);
    }

    /**
     * اختبار اتساق: مئات الحركات العشوائية (شراء، بيع، مردودات، مناقلات، قيود، تعديل وحذف وحركات بتاريخ سابق)،
     * ثم يجب أن تطابق الأرصدةُ والكلفةُ المحسوبة آنياً إعادةَ البناء الكاملة (RebCust/RebBill).
     */
    public function test_incremental_engines_match_full_rebuild(): void
    {
        mt_srand((int) (getenv('ENGINE_SEED') ?: 20261122));
        $invoices = [];
        $failed = 0;
        for ($n = 0; $n < 160; $n++) {
            $date = sprintf('2099-%02d-%02d', mt_rand(1, 6), mt_rand(1, 28));
            $r = mt_rand(1, 100);
            try {
                if ($r <= 30) {
                    $invoices[] = $this->doc(1, $date, $this->randomLines(80, 150), ['store_id' => mt_rand(1, 2)]);
                } elseif ($r <= 60) {
                    $invoices[] = $this->doc(0, $date, $this->randomLines(150, 250), ['store_id' => mt_rand(1, 2), 'account_id' => mt_rand(0, 1) ? 1611 : 1612]);
                } elseif ($r <= 66) {
                    $invoices[] = $this->doc(2, $date, $this->randomLines(150, 250));
                } elseif ($r <= 70) {
                    $invoices[] = $this->doc(3, $date, $this->randomLines(80, 150));
                } elseif ($r <= 76) {
                    $invoices[] = $this->doc(7, $date, array_map(fn ($l) => [$l[0], $l[1]], $this->randomLines(0, 0)), ['store_id' => 1, 'to_store_id' => 2]);
                } elseif ($r <= 86) {
                    Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => $date]), Ledger::pair(mt_rand(0, 1) ? 181 : 331, mt_rand(0, 1) ? 1611 : 2611, mt_rand(1, 500) * 10));
                } elseif ($r <= 93 && $invoices) {
                    $i = $invoices[array_rand($invoices)]->fresh();
                    if ($i) {
                        InvoiceService::save($i, InvoiceType::find($i->invoice_type_id), [
                            'kind' => $i->kind, 'date' => $date, 'account_id' => $i->account_id, 'pay_type' => $i->pay_type,
                            'cash_account_id' => $i->cash_account_id, 'store_id' => $i->store_id, 'to_store_id' => $i->to_store_id,
                        ], $this->randomLines(90, 200));
                    }
                } elseif ($invoices) {
                    $k = array_rand($invoices);
                    if ($i = $invoices[$k]->fresh()) {
                        InvoiceService::delete($i);
                    }
                    unset($invoices[$k]);
                }
            } catch (\InvalidArgumentException) {
                $failed++;   // مثل تحويل كمية أكبر من الرصيد: يُرفض ويُكمل
            }
        }
        $this->assertGreaterThan(80, Invoice::count());

        $snapshot = fn () => [
            'lines' => InvoiceLine::orderBy('id')->get(['id', 'cost_price', 'stock_after', 'avg_after'])
                ->map(fn ($l) => [$l->id, round((float) $l->cost_price, 3), round((float) $l->stock_after, 3), round((float) $l->avg_after, 3)])->all(),
            'items' => Item::orderBy('id')->get()->map(fn ($i) => [$i->id, round((float) $i->avg_cost, 3), round((float) $i->last_cost, 3), round((float) $i->max_cost, 3)])->all(),
            'stock' => DB::connection('company')->table('item_stock')->orderBy('item_id')->orderBy('store_id')->get()
                ->map(fn ($s) => [$s->item_id, $s->store_id, round((float) $s->qty, 3)])->all(),
            'balances' => Account::orderBy('id')->pluck('balance', 'id')->map(fn ($v) => round((float) $v, 3))->all(),
        ];
        $incremental = $snapshot();
        CostEngine::rebuildAll();
        Ledger::rebuildBalances();
        $rebuilt = $snapshot();

        $this->assertEquals($rebuilt['balances'], $incremental['balances'], 'الأرصدة الآنية ≠ إعادة بناء الأرصدة');
        $this->assertEquals($rebuilt['stock'], $incremental['stock'], 'أرصدة المستودعات ≠ إعادة الاحتساب');
        $this->assertEquals($rebuilt['items'], $incremental['items'], 'كلفة بطاقات المواد ≠ إعادة الاحتساب');
        $this->assertEquals($rebuilt['lines'], $incremental['lines'], 'كلفة الأسطر ≠ إعادة الاحتساب');

        $this->assertSame([], Maintenance::check());
        $this->assertEqualsWithDelta(0, (float) Account::sum('balance'), 0.01);
        foreach ([1, 2] as $store) {
            $q = Inventory::quantities(null, $store);
            foreach ([1, 2, 3, 4] as $item) {
                $this->assertEqualsWithDelta($q[$item] ?? 0, $this->stock($item, $store), 0.0001);
            }
        }
    }

    private function randomLines(int $min, int $max): array
    {
        $lines = [];
        foreach ((array) array_rand([1 => 1, 2 => 1, 3 => 1, 4 => 1], mt_rand(1, 3)) as $item) {
            $lines[] = [(int) $item, mt_rand(1, 8), mt_rand($min, $max)];
        }

        return $lines;
    }
}
