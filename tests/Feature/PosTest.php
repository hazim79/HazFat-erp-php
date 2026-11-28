<?php

namespace Tests\Feature;

use App\Livewire\Pos\Cashier;
use App\Livewire\Pos\Shifts;
use App\Models\Company\Account;
use App\Models\Company\HeldInvoice;
use App\Models\Company\Invoice;
use App\Models\Company\InvoicePayment;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\LoyaltyCard;
use App\Models\Company\PosShift;
use App\Models\Company\PosTerminal;
use App\Models\Company\Setting;
use App\Reports\Registry;
use App\Support\Inventory\InvoiceService;
use App\Support\Pos\PosService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class PosTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private $admin;

    private PosTerminal $terminal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->admin = $this->admin();
        $this->actingInCompany($this->admin);
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Account::create(['id' => 339, 'parent_id' => 33, 'name' => 'عجز وزيادة الصندوق']);
        Account::create(['id' => 338, 'parent_id' => 33, 'name' => 'خصم نقاط الولاء']);
        foreach ([[1, 'حليب', 1500, '6260000000017', '101'], [2, 'جبن', 8000, null, '102']] as [$id, $name, $price, $barcode, $code]) {
            Item::create(['id' => $id, 'name' => $name, 'item_type_id' => 1, 'code' => $code]);
            ItemUnit::create(['item_id' => $id, 'unit_no' => 1, 'name' => $id === 2 ? 'كغ' : 'قطعة', 'factor' => 1]);
            ItemPrice::create(['item_id' => $id, 'unit_no' => 1, 'level' => 3, 'price' => $price]);
            if ($barcode) {
                ItemBarcode::create(['barcode' => $barcode, 'item_id' => $id, 'unit_no' => 1]);
            }
        }
        InvoiceService::save(new Invoice, InvoiceType::find(1), ['kind' => 1, 'date' => '2099-01-01', 'account_id' => 2611, 'pay_type' => 1,
            'cash_account_id' => 181], [['item_id' => 1, 'qty' => 100, 'price' => 1000], ['item_id' => 2, 'qty' => 20, 'price' => 6000]]);
        $this->terminal = PosTerminal::find(1);
        $this->terminal->update(['scale_prefix' => '2', 'favorites' => [1, 2]]);
        Setting::put('pos_difference_account_id', 339);
        Setting::put('loyalty_account_id', 338);
    }

    private function balance(int $id): float
    {
        return (float) Account::find($id)->balance;
    }

    private function shift(float $opening = 50000): PosShift
    {
        return PosService::openShift($this->terminal, $this->admin->id, $opening);
    }

    public function test_split_payment_cash_and_card_posts_each_to_its_account(): void
    {
        $shift = $this->shift();
        $invoice = PosService::checkout($this->terminal, $shift, [
            ['item_id' => 1, 'unit_no' => 1, 'qty' => 4, 'price' => 1500], ['item_id' => 2, 'unit_no' => 1, 'qty' => 1, 'price' => 8000],
        ], [1 => 10000, 2 => 4000]);

        $this->assertSame(Invoice::SALE, $invoice->kind);
        $this->assertSame(14000.0, (float) $invoice->net);
        $this->assertSame($shift->id, $invoice->pos_shift_id);
        $this->assertSame(10000.0, $this->balance(181));      // الصندوق
        $this->assertSame(4000.0, $this->balance(182));       // المصرف (البطاقة)
        $this->assertSame(-14000.0, $this->balance(4511));
        $this->assertSame(2, InvoicePayment::where('invoice_id', $invoice->id)->count());
        $this->assertSame(96.0, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->value('qty'));
    }

    public function test_payments_must_cover_the_net_and_credit_needs_a_customer(): void
    {
        $shift = $this->shift();
        try {
            PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 1, 'price' => 1500]], [1 => 1000]);
            $this->fail('accepted short payment');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('مجموع الدفعات لا يساوي صافي الفاتورة.', $e->getMessage());
        }

        try {
            PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 1, 'price' => 1500]], [1 => 500, 3 => 1000]);
            $this->fail('credit without customer');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('الدفع الآجل يحتاج اختيار الزبون.', $e->getMessage());
        }

        $invoice = PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 1, 'price' => 1500]],
            [1 => 500, 3 => 1000], ['account_id' => 1611]);
        $this->assertSame(1, $invoice->pay_type);
        $this->assertSame(1000.0, $this->balance(1611));
        $this->assertSame(500.0, $this->balance(181));
    }

    public function test_return_refunds_cash_and_restores_stock(): void
    {
        $shift = $this->shift();
        PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 3, 'price' => 1500]], [1 => 4500]);
        $return = PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 1, 'price' => 1500]], [1 => 1500], ['return' => true]);

        $this->assertSame(Invoice::SALE_RETURN, $return->kind);
        $this->assertSame(3000.0, $this->balance(181));
        $this->assertSame(98.0, (float) DB::connection('company')->table('item_stock')->where('item_id', 1)->value('qty'));
        $summary = PosService::summary($shift->fresh());
        $this->assertSame(53000.0, $summary['expected_cash']);
        $this->assertSame(1, $summary['returns_count']);
    }

    public function test_closing_a_shift_posts_the_cash_shortage(): void
    {
        $shift = $this->shift(20000);
        PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 2, 'price' => 1500]], [1 => 3000]);

        $closed = PosService::closeShift($shift->fresh(), 22500);
        $this->assertSame(23000.0, (float) $closed->expected_cash);
        $this->assertSame(-500.0, (float) $closed->difference);
        $this->assertSame(Journal::SHIFT_DIFFERENCE, Journal::find($closed->difference_journal_id)->kind);
        $this->assertSame(500.0, $this->balance(339));
        $this->assertSame(2500.0, $this->balance(181));

        $this->expectExceptionMessage('مغلقة مسبقاً');
        PosService::closeShift($closed, 1);
    }

    public function test_scale_barcode_by_weight_and_by_price(): void
    {
        // 2 + رمز المادة 00102 + الوزن 01250 غرام
        $hit = PosService::scan($this->terminal, '20010201250');
        $this->assertSame(2, $hit['item']->id);
        $this->assertSame(1.25, $hit['qty']);

        $this->terminal->update(['scale_value_type' => 'price']);
        $hit = PosService::scan($this->terminal->fresh(), '20010204000');
        $this->assertSame(4000.0, $hit['amount']);

        $this->assertSame(1, PosService::scan($this->terminal, '6260000000017')['item']->id);
        $this->assertSame(1, PosService::scan($this->terminal, '101')['item']->id);
        $this->assertNull(PosService::scan($this->terminal, 'xyz'));
    }

    public function test_loyalty_points_earned_redeemed_and_reversed(): void
    {
        $card = LoyaltyCard::create(['card_no' => 'L-1', 'name' => 'سارة', 'phone' => '0770']);
        $shift = $this->shift();
        // 16'000 بنقطة لكل 1'000 = 16 نقطة
        $sale = PosService::checkout($this->terminal, $shift, [['item_id' => 2, 'unit_no' => 1, 'qty' => 2, 'price' => 8000]], [1 => 16000],
            ['loyalty_card_id' => $card->id]);
        $this->assertSame(16.0, (float) $card->fresh()->points);

        // استبدال 10 نقاط بقيمة 100 (النقطة = 10)
        PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 1, 'price' => 1500]], [1 => 1400, 4 => 100],
            ['loyalty_card_id' => $card->id]);
        $this->assertSame(7.0, (float) $card->fresh()->points);   // 16 − 10 + 1
        $this->assertSame(100.0, $this->balance(338));

        InvoiceService::delete($sale->fresh());
        $this->assertSame(0.0, (float) $card->fresh()->points);
    }

    public function test_cashier_screen_scan_hold_recall_and_pay(): void
    {
        Livewire::actingAs($this->admin)->test(Cashier::class)->assertRedirect(route('pos.shifts'));

        Livewire::actingAs($this->admin)->test(Shifts::class)
            ->set('openingCash', '10000')->call('open')->assertRedirect(route('pos.cashier'));

        $screen = Livewire::actingAs($this->admin)->test(Cashier::class)
            ->set('scan', '6260000000017')->call('scanCode')
            ->set('scan', '3*101')->call('scanCode')
            ->assertSet('cart.0.qty', 4.0)
            ->set('scan', '20010200500')->call('scanCode')
            ->assertSet('cart.1.qty', 0.5)
            ->call('hold')
            ->assertSet('cart', []);
        $held = HeldInvoice::first();
        $this->assertNotNull($held);

        $screen->call('recall', $held->id)
            ->assertCount('cart', 2)
            ->call('startPayment')
            ->assertSet('payments.1', '10000')
            ->set('tendered', '20000')
            ->call('finish')
            ->assertSet('error', null)
            ->assertSee('الباقي للزبون')
            ->assertDispatched('pos-print');

        $this->assertSame(10000.0, (float) Invoice::where('kind', 0)->latest('id')->first()->net);
        $this->assertSame(0, HeldInvoice::count());
        $this->actingInCompany($this->admin)->get('/pos')->assertOk()->assertSee('pos-scan', false);
        $this->actingInCompany($this->admin)->get('/pos/display/1')->assertOk();
        $this->actingInCompany($this->admin)->get('/pos/setup')->assertOk();
        $this->actingInCompany($this->admin)->get('/pos/loyalty')->assertOk();
    }

    public function test_pos_reports_run(): void
    {
        $shift = $this->shift();
        PosService::checkout($this->terminal, $shift, [['item_id' => 1, 'unit_no' => 1, 'qty' => 2, 'price' => 1500]], [1 => 2000, 2 => 1000]);
        PosService::closeShift($shift->fresh(), 52000);

        foreach (['pos_cashiers', 'pos_payments', 'pos_shifts', 'pos_loyalty'] as $key) {
            $report = Registry::make($key);
            $f = [];
            foreach ($report->filters() as $name => $def) {
                $f[$name] = ['from' => '2099-01-01', 'to' => '2099-12-31'][$name] ?? ($def['default'] ?? '');
            }
            $result = $report->run($f);
            $this->assertNotEmpty($result['tables'], $key);
        }
        $payments = Registry::make('pos_payments')->run(['from' => '2099-01-01', 'to' => '2099-12-31', 'terminal' => '']);
        $this->assertSame(3000.0, $payments['tables'][0]['totals']['total']);
        $this->actingInCompany($this->admin)->get(route('print.shift', ['id' => $shift->id, 'preview' => 1]))->assertOk()->assertSee('(Z)');

        // تصميم A4 فعّال لا يُستخدم لإيصال الكاشير الحراري
        \App\Models\Company\PrintTemplate::create(['doc_type' => 'invoice', 'name' => 'A4', 'width_mm' => 210, 'height_mm' => 297,
            'is_active' => true, 'elements' => \App\Support\Printing\TemplateDefaults::make('invoice')['elements']]);
        $invoice = Invoice::where('kind', 0)->first();
        $this->actingInCompany($this->admin)->get(route('print.invoice', ['id' => $invoice->id, 'paper' => '80mm', 'preview' => 1]))
            ->assertOk()->assertDontSee('class="page"', false)->assertSee('80mm auto', false);
        $this->actingInCompany($this->admin)->get(route('print.invoice', ['id' => $invoice->id, 'preview' => 1]))
            ->assertOk()->assertSee('class="page"', false);
    }
}
