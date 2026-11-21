<?php

namespace Tests\Feature;

use App\Livewire\Reports\ReportScreen;
use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\Setting;
use App\Reports\Registry;
use App\Support\Accounting\Ledger;
use App\Support\Inventory\InvoiceService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->admin = $this->admin();
        $this->actingInCompany($this->admin);
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Item::create(['id' => 1, 'name' => 'دفتر', 'item_type_id' => 1]);
        ItemUnit::create(['item_id' => 1, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);

        // رأس المال 1'000'000 نقداً، شراء 10 بـ 1000، بيع 4 بـ 2500، مصروف 3000
        Ledger::post(new Journal(['kind' => Journal::OPENING, 'date' => '2099-01-01']), Ledger::pair(181, 21, 1000000));
        $type = InvoiceType::find(1);
        InvoiceService::save(new Invoice, $type, ['kind' => 1, 'date' => '2099-02-01', 'account_id' => 2611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 10, 'price' => 1000]]);
        InvoiceService::save(new Invoice, $type, ['kind' => 0, 'date' => '2099-02-05', 'account_id' => 1611, 'pay_type' => 1, 'cash_account_id' => 181],
            [['item_id' => 1, 'qty' => 4, 'price' => 2500]]);
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-02-06']), Ledger::pair(331, 181, 3000));
    }

    private function report(string $key, array $filters = []): array
    {
        $report = Registry::make($key);
        $f = [];
        foreach ($report->filters() as $name => $def) {
            $f[$name] = $filters[$name] ?? $def['default'] ?? ($def['type'] === 'check' ? false : '');
        }

        return $report->run($f);
    }

    public function test_every_report_opens_and_runs(): void
    {
        foreach (array_keys(Registry::REPORTS) as $key) {
            $query = match ($key) {
                'account_statement' => ['account' => 1611, 'to' => '2099-12-31'],
                'item_movement' => ['item' => 1],
                'manufacturing' => [],
                default => ['from' => '2099-01-01', 'to' => '2099-12-31'],
            };
            $this->actingInCompany($this->admin)->get(route('reports.show', ['key' => $key] + $query))->assertOk()->assertDontSee('alert');
        }
    }

    public function test_account_statement_running_balance(): void
    {
        $r = $this->report('account_statement', ['account' => 181, 'from' => '2099-02-01', 'to' => '2099-12-31']);
        $rows = $r['tables'][0]['rows'];
        $this->assertSame(1000000.0, $rows[0]['balance']);          // الرصيد السابق (أرصدة بداية المدة)
        $this->assertSame(997000.0, end($rows)['balance']);
        $this->assertStringContainsString('/entries/simple/', end($rows)['_link']);
    }

    public function test_trial_balance_balances(): void
    {
        $t = $this->report('trial_balance', ['from' => '2099-01-01', 'to' => '2099-12-31'])['tables'][0]['totals'];
        $this->assertEqualsWithDelta($t['close_d'], $t['close_c'], 0.001);
        $this->assertEqualsWithDelta($t['debit'], $t['credit'], 0.001);
    }

    public function test_stock_and_final_accounts_with_periodic_inventory(): void
    {
        $stock = $this->report('stock', ['to' => '2099-12-31']);
        $this->assertSame(6.0, $stock['tables'][0]['rows'][0]['qty']);
        $this->assertSame(6000.0, $stock['tables'][0]['totals']['value']);

        Setting::put('items_account_id', 0);
        $final = $this->report('final_accounts', ['to' => '2099-12-31']);
        $summary = collect($final['summary'])->mapWithKeys(fn ($s) => [$s[0] => \App\Support\Format::strip($s[1])]);
        // مجمل الربح = مبيعات 10'000 − مشتريات 10'000 + بضاعة آخر المدة 6'000 = 6'000، والصافي بعد المصروف 3'000
        $this->assertSame("6'000", $summary['مجمل الربح']);
        $this->assertSame("3'000", $summary['صافي الربح']);
        $this->assertSame('متوازنة', $summary['توازن الميزانية']);
    }

    public function test_sales_analysis_profit(): void
    {
        $t = $this->report('analysis', ['side' => 'sales', 'from' => '2099-01-01', 'to' => '2099-12-31'])['tables'][0]['totals'];
        $this->assertSame(10000.0, $t['value']);
        $this->assertSame(4000.0, $t['cost']);
        $this->assertSame(6000.0, $t['profit']);
    }

    public function test_drill_down_from_link_runs_the_report(): void
    {
        Livewire::withQueryParams(['account' => 1611, 'from' => '2099-01-01', 'to' => '2099-12-31'])->actingAs($this->admin)
            ->test(ReportScreen::class, ['key' => 'account_statement'])
            ->assertSet('ran', true)
            ->assertSee('فاتورة بيع 1');
    }

    public function test_export_to_excel(): void
    {
        $response = $this->actingInCompany($this->admin)->get(route('reports.export', ['key' => 'balances', 'to' => '2099-12-31']));
        $response->assertOk();
        $this->assertStringContainsString('كشف أرصدة الحسابات', $response->streamedContent());
        $this->assertStringContainsString('1611 زبون', $response->streamedContent());
    }

    public function test_print_pages_and_labels(): void
    {
        $invoice = Invoice::where('kind', 0)->first();
        $this->actingInCompany($this->admin)->get(route('print.invoice', ['id' => $invoice->id, 'preview' => 1]))
            ->assertOk()->assertSee('فاتورة بيع')->assertSee("10'000")->assertSee('فقط عشرة آلاف دينار عراقي لا غير');

        $receipt = Ledger::post(new Journal(['kind' => Journal::RECEIPT, 'date' => '2099-03-01', 'account_id' => 1611,
            'cash_account_id' => 181, 'amount' => 4000, 'person_name' => 'أحمد']), Ledger::pair(181, 1611, 4000));
        Setting::put('print', ['voucher_copies' => 2]);
        $this->actingInCompany($this->admin)->get(route('print.journal', ['id' => $receipt->id, 'preview' => 1]))
            ->assertOk()->assertSee('استلمنا من السيد')->assertSee('أحمد')->assertSee('نسخة');

        \App\Models\Company\ItemBarcode::create(['barcode' => '8806094215533', 'item_id' => 1, 'unit_no' => 1]);
        $this->actingInCompany($this->admin)->get(route('print.labels', ['items' => '1:1:3', 'preview' => 1]))
            ->assertOk()->assertSee('8806094215533')->assertSee('طباعة 3 لصاقة');

        foreach (['/settings/print', '/tools/barcode'] as $url) {
            $this->actingInCompany($this->admin)->get($url)->assertOk();
        }
    }

    public function test_salesman_visits_entry_and_report(): void
    {
        Account::create(['id' => 311001, 'parent_id' => 31, 'name' => 'المندوب سعد']);
        Account::find(1611)->update(['salesman_account_id' => 311001]);

        Livewire::actingAs($this->admin)->test(\App\Livewire\Cards\VisitCard::class)
            ->set('form.date', '2099-02-05')
            ->set('form.account_id', 1611)
            ->assertSet('form.salesman_account_id', 311001)
            ->set('form.result', 1)
            ->set('form.collected', 2500)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('error', null);
        Livewire::actingAs($this->admin)->test(\App\Livewire\Cards\VisitCard::class)
            ->set('form.date', '2099-02-06')->set('form.account_id', 1611)->set('form.result', 2)
            ->call('save')->assertSet('error', null);

        $detail = $this->report('visits', ['from' => '2099-01-01', 'to' => '2099-12-31']);
        $this->assertCount(2, $detail['tables'][0]['rows']);
        $this->assertSame(2500.0, $detail['tables'][0]['totals']['collected']);

        $summary = $this->report('visits', ['from' => '2099-01-01', 'to' => '2099-12-31', 'summary' => true])['tables'][0]['rows'][0];
        $this->assertSame(2, $summary['visits']);
        $this->assertSame(1, $summary['success']);
        $this->assertSame(10000.0, $summary['sales']);          // مبيعات زبونه في الفترة
        $this->actingInCompany($this->admin)->get('/cards/visits')->assertOk();
    }

    public function test_print_designer_moves_elements_and_prints_with_the_active_design(): void
    {
        $designer = Livewire::actingAs($this->admin)->test(\App\Livewire\Settings\PrintDesigner::class)
            ->call('newTemplate', 'invoice')
            ->set('form.name', 'فاتورة مطبوعة مسبقاً')
            ->set('form.is_active', true)
            ->call('addElement', 'field')
            ->set('elements.'.count(\App\Support\Printing\TemplateDefaults::make('invoice')['elements']).'.field', 'account_phone');
        $index = count(\App\Support\Printing\TemplateDefaults::make('invoice')['elements']);
        // سحب العنصر إلى موقع جديد (يُقرَّب لنصف ملم ويبقى داخل الورقة)
        $designer->call('moveElement', $index, 42.3, 300, 40, 6)
            ->assertSet("elements.{$index}.x", 42.5)
            ->assertSet("elements.{$index}.y", 291.0)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('error', null);

        $template = \App\Models\Company\PrintTemplate::first();
        $this->assertTrue($template->is_active);
        $this->assertSame('account_phone', $template->elements[$index]['field']);

        Account::find(1611)->update(['mobile' => '07701234567']);
        $invoice = Invoice::where('kind', 0)->first();
        $this->actingInCompany($this->admin)->get(route('print.invoice', ['id' => $invoice->id, 'preview' => 1]))
            ->assertOk()->assertSee('right:42.5mm;top:291mm', false)->assertSee('07701234567')->assertSee('دفتر');
        // التصميم القياسي ما زال متاحاً
        $this->actingInCompany($this->admin)->get(route('print.invoice', ['id' => $invoice->id, 'preview' => 1, 'layout' => 'default']))
            ->assertOk()->assertDontSee('class="page"', false);

        $this->actingInCompany($this->admin)->get('/settings/print-designer/'.$template->id)->assertOk()->assertSee('pd-canvas');
        $this->actingInCompany($this->admin)->get(route('print.preview_template', ['id' => $template->id]))->assertOk();
    }
}
