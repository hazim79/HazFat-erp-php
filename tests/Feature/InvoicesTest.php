<?php

namespace Tests\Feature;

use App\Livewire\Cards\RecipeCard;
use App\Livewire\Invoices\InvoiceScreen;
use App\Livewire\Settings\InvoiceTypes;
use App\Models\Company\Account;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceLine;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\JournalLine;
use App\Models\Company\Permission;
use App\Models\Company\Recipe;
use App\Models\Company\Store;
use App\Support\Inventory\InvoiceService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class InvoicesTest extends TestCase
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
        Store::create(['id' => 2, 'name' => 'مستودع الفرع']);
        $this->item(1, 'دفتر', [['قطعة', 1], ['كارتون', 10]], [1 => 1500, 3 => 1800]);
        $this->item(2, 'قلم', [['قطعة', 1]], [1 => 500]);
        $this->item(3, 'علبة أقلام', [['علبة', 1]], [1 => 6000]);
    }

    private function item(int $id, string $name, array $units, array $prices = []): Item
    {
        $item = Item::create(['id' => $id, 'name' => $name, 'item_type_id' => 1]);
        foreach ($units as $i => [$unit, $factor]) {
            ItemUnit::create(['item_id' => $id, 'unit_no' => $i + 1, 'name' => $unit, 'factor' => $factor]);
        }
        foreach ($prices as $level => $price) {
            ItemPrice::create(['item_id' => $id, 'unit_no' => 1, 'level' => $level, 'price' => $price]);
        }

        return $item;
    }

    private function invoice(int $kind, string $date, array $lines, array $header = [], int $type = 1): Invoice
    {
        $account = in_array($kind, [1, 3], true) ? 2611 : (in_array($kind, [0, 2], true) ? 1611 : null);

        return InvoiceService::save(new Invoice, InvoiceType::find($type), $header + [
            'kind' => $kind, 'date' => $date, 'account_id' => $account, 'pay_type' => 1, 'cash_account_id' => 181, 'store_id' => 1,
        ], $lines);
    }

    private function stock(int $item, int $store = 1): float
    {
        return (float) DB::connection('company')->table('item_stock')->where('item_id', $item)->where('store_id', $store)->value('qty');
    }

    private function balance(int $id): float
    {
        return (float) Account::find($id)->balance;
    }

    public function test_invoice_screens_open(): void
    {
        foreach (['/invoices/1', '/invoices/2', '/invoices/3', '/invoices/4', '/manufacturing/recipes', '/shipments', '/settings/invoice-types'] as $url) {
            $this->actingInCompany($this->admin)->get($url)->assertOk();
        }
        $this->actingInCompany($this->admin)->get('/invoices/transfer')->assertRedirect('/invoices/3');
    }

    public function test_weighted_average_cost_stock_and_posting(): void
    {
        $this->invoice(1, '2099-01-05', [['item_id' => 1, 'unit_no' => 1, 'qty' => 10, 'price' => 1000]]);
        $this->assertSame(1000.0, (float) Item::find(1)->avg_cost);

        // كارتون = 10 قطع بسعر 13'000 ← الوسطي (10×1000 + 13000) ÷ 20 = 1150
        $this->invoice(1, '2099-01-06', [['item_id' => 1, 'unit_no' => 2, 'qty' => 1, 'price' => 13000]]);
        $item = Item::find(1);
        $this->assertSame(1150.0, (float) $item->avg_cost);
        $this->assertSame(1300.0, (float) $item->last_cost);
        $this->assertSame(1300.0, (float) $item->max_cost);
        $this->assertSame(20.0, $this->stock(1));

        $sale = $this->invoice(0, '2099-01-07', [['item_id' => 1, 'unit_no' => 1, 'qty' => 5, 'price' => 1500]]);
        $line = InvoiceLine::where('invoice_id', $sale->id)->first();
        $this->assertSame(1150.0, (float) $line->cost_price);
        $this->assertSame(15.0, (float) $line->stock_after);
        $this->assertSame(15.0, $this->stock(1));

        // الترحيل: الزبون مدين بالصافي، والمبيعات دائنة؛ والمورد دائن بالمشتريات
        $this->assertSame(Journal::INVOICE_BASE + 0, Journal::find($sale->journal_id)->kind);
        $this->assertSame(7500.0, $this->balance(1611));
        $this->assertSame(-7500.0, $this->balance(4511));
        $this->assertSame(-23000.0, $this->balance(2611));
        $this->assertSame(23000.0, $this->balance(341));
    }

    public function test_editing_an_old_purchase_recalculates_later_costs(): void
    {
        $p = $this->invoice(1, '2099-02-01', [['item_id' => 2, 'qty' => 10, 'price' => 100]]);
        $s = $this->invoice(0, '2099-02-10', [['item_id' => 2, 'qty' => 4, 'price' => 500]]);
        $this->assertSame(100.0, (float) InvoiceLine::where('invoice_id', $s->id)->value('cost_price'));

        InvoiceService::save($p->fresh(), InvoiceType::find(1), ['kind' => 1, 'date' => '2099-02-01', 'account_id' => 2611,
            'pay_type' => 1, 'cash_account_id' => 181, 'store_id' => 1], [['item_id' => 2, 'qty' => 10, 'price' => 200]]);

        $this->assertSame(200.0, (float) InvoiceLine::where('invoice_id', $s->id)->value('cost_price'));
        $this->assertSame(200.0, (float) Item::find(2)->avg_cost);
        $this->assertSame(-2000.0, $this->balance(2611));
        $this->assertSame(1, Journal::where('source_type', 'invoice')->where('source_id', $p->id)->count());
    }

    public function test_purchase_discount_is_spread_into_cost_and_sale_with_discount_tax_and_payment(): void
    {
        InvoiceType::find(1)->update(['tax_mode' => 'invoice', 'tax_account_id' => 21]);
        // حسم 10% على فاتورة شراء: كلفة القطعة 900
        $this->invoice(1, '2099-03-01', [['item_id' => 2, 'qty' => 10, 'price' => 1000]], ['discount_type' => 2, 'discount_value' => 10]);
        $this->assertSame(900.0, (float) Item::find(2)->avg_cost);
        $this->assertSame(1000.0, $this->balance(343) * -1);

        // بيع آجل 100'000 − حسم 10'000 + ضريبة 10% = 99'000، دفع منها 40'000
        $sale = $this->invoice(0, '2099-03-02', [['item_id' => 2, 'qty' => 1, 'price' => 100000]],
            ['discount_type' => 0, 'discount_value' => 10000, 'tax_rate' => 10, 'paid_amount' => 40000]);
        $this->assertSame(99000.0, (float) $sale->net);
        $this->assertSame(9000.0, (float) $sale->tax_amount);
        $this->assertSame(59000.0, $this->balance(1611));
        $this->assertSame(40000.0, $this->balance(181));
        $this->assertSame(10000.0, $this->balance(4513));
        $this->assertSame(-9000.0, $this->balance(21));
        $this->assertEqualsWithDelta(0.0, (float) JournalLine::where('journal_id', $sale->journal_id)->sum('amount_local'), 0.001);
    }

    public function test_cash_sale_without_customer_posts_to_the_cash_account(): void
    {
        $this->invoice(1, '2099-03-01', [['item_id' => 2, 'qty' => 10, 'price' => 100]]);
        $sale = $this->invoice(0, '2099-03-03', [['item_id' => 2, 'qty' => 2, 'price' => 500]], ['account_id' => null, 'pay_type' => 0]);
        $this->assertSame(1000.0, (float) $sale->paid_amount);
        $this->assertSame(1000.0, $this->balance(181));
        $this->assertSame(-1000.0, $this->balance(4511));
    }

    public function test_returns_and_transfers(): void
    {
        $this->invoice(1, '2099-04-01', [['item_id' => 2, 'qty' => 10, 'price' => 100]]);
        $this->invoice(3, '2099-04-02', [['item_id' => 2, 'qty' => 2, 'price' => 100]]);
        $this->invoice(0, '2099-04-03', [['item_id' => 2, 'qty' => 3, 'price' => 500]]);
        $this->invoice(2, '2099-04-04', [['item_id' => 2, 'qty' => 1, 'price' => 500]]);
        $this->assertSame(6.0, $this->stock(2));
        $this->assertSame(-800.0, $this->balance(2611));   // 1000 − 200 مردود
        $this->assertSame(200.0, $this->balance(342) * -1);
        $this->assertSame(500.0, $this->balance(4512));

        $this->invoice(7, '2099-04-05', [['item_id' => 2, 'qty' => 4]], ['to_store_id' => 2], 3);
        $this->assertSame(2.0, $this->stock(2, 1));
        $this->assertSame(4.0, $this->stock(2, 2));
        $this->assertSame(100.0, (float) Item::find(2)->avg_cost);
    }

    public function test_manufacturing_from_a_recipe_costs_the_product(): void
    {
        $this->invoice(1, '2099-05-01', [['item_id' => 2, 'qty' => 20, 'price' => 300]]);
        Livewire::actingAs($this->admin)->test(RecipeCard::class)
            ->set('form.name', 'تعبئة علبة أقلام')
            ->set('lines.0.item_id', '2')->set('lines.0.direction', 0)->set('lines.0.qty', 10)
            ->set('lines.1.item_id', '3')->set('lines.1.direction', 1)->set('lines.1.qty', 1)
            ->set('costs.0.account_id', '331')->set('costs.0.amount', 1000)
            ->call('save')
            ->assertSet('error', null)
            ->assertHasNoErrors();

        Livewire::actingAs($this->admin)->test(InvoiceScreen::class, ['type' => 4])
            ->set('form.date', '2099-05-02')
            ->set('recipeId', (string) Recipe::first()->id)
            ->set('recipeMultiplier', '2')
            ->call('loadRecipe')
            ->assertSet('lines.0.qty', 20.0)
            ->assertSet('form.expense_amount', 2000.0)
            ->call('save')
            ->assertSet('error', null);

        // كلفة العلبة = (10 أقلام × 300 + 1000) = 4000
        $this->assertSame(0.0, $this->stock(2));
        $this->assertSame(2.0, $this->stock(3));
        $this->assertSame(4000.0, (float) Item::find(3)->avg_cost);
    }

    public function test_block_sale_without_stock_and_profit_percent_options(): void
    {
        InvoiceType::find(1)->update(['options' => ['block_sale_without_stock', 'enforce_profit_percent'], 'min_profit_percent' => 10]);
        $this->invoice(1, '2099-06-01', [['item_id' => 2, 'qty' => 2, 'price' => 1000]]);

        try {
            $this->invoice(0, '2099-06-02', [['item_id' => 2, 'qty' => 3, 'price' => 2000]]);
            $this->fail('sold without stock');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('لا يوجد رصيد كافٍ', $e->getMessage());
        }
        $this->assertSame(2.0, $this->stock(2));

        $this->expectExceptionMessage('أقل من الكلفة مع نسبة الربح الدنيا');
        $this->invoice(0, '2099-06-02', [['item_id' => 2, 'qty' => 1, 'price' => 1050]]);
    }

    public function test_deleting_an_invoice_reverses_stock_cost_and_journal(): void
    {
        $this->invoice(1, '2099-07-01', [['item_id' => 2, 'qty' => 10, 'price' => 100]]);
        $p2 = $this->invoice(1, '2099-07-02', [['item_id' => 2, 'qty' => 10, 'price' => 300]]);
        $this->assertSame(200.0, (float) Item::find(2)->avg_cost);

        InvoiceService::delete($p2->fresh());
        $this->assertSame(100.0, (float) Item::find(2)->avg_cost);
        $this->assertSame(10.0, $this->stock(2));
        $this->assertSame(-1000.0, $this->balance(2611));
        $this->assertNull(Journal::find($p2->journal_id));
        $this->assertSame(1, DB::connection('company')->table('invoices_bak')->where('bak_kind', 2)->count());
    }

    public function test_serial_numbers_per_kind_and_book(): void
    {
        $a = $this->invoice(1, '2099-08-01', [['item_id' => 2, 'qty' => 1, 'price' => 100]]);
        $b = $this->invoice(0, '2099-08-01', [['item_id' => 2, 'qty' => 1, 'price' => 100]]);
        $c = $this->invoice(0, '2099-08-01', [['item_id' => 2, 'qty' => 1, 'price' => 100]]);
        $this->assertSame([1, 1, 2], [$a->serial_no, $b->serial_no, $c->serial_no]);

        InvoiceType::find(1)->update(['options' => ['unified_serial']]);
        $d = $this->invoice(1, '2099-08-01', [['item_id' => 2, 'qty' => 1, 'price' => 100]]);
        $this->assertSame(3, $d->serial_no);
    }

    public function test_screen_finds_items_by_barcode_and_prices_by_customer_level(): void
    {
        ItemBarcode::create(['barcode' => '6281000000017', 'item_id' => 1, 'unit_no' => 1]);
        Account::find(1611)->update(['default_price_level' => 3]);

        Livewire::actingAs($this->admin)->test(InvoiceScreen::class, ['type' => 1])
            ->set('form.date', '2099-09-01')
            ->set('form.account_id', 1611)
            ->assertSet('form.price_level', 3)
            ->set('lines.0.item', '6281000000017')
            ->assertSet('lines.0.item_id', 1)
            ->assertSet('lines.0.price', 1800.0)
            ->assertSet('lines.0.qty', 1.0)
            ->set('lines.0.qty', 2)
            ->set('form.pay_type', 1)
            ->call('save')
            ->assertSet('error', null)
            ->assertSet('message', 'تم الحفظ: فاتورة بيع رقم 1 — الصافي '.\App\Support\Format::money(3600).' — F3 للطباعة');

        $this->assertSame(3600.0, $this->balance(1611));
        $this->assertSame(-2.0, $this->stock(1));
    }

    public function test_new_invoice_design_gets_menu_permission(): void
    {
        Livewire::actingAs($this->admin)->test(InvoiceTypes::class)
            ->call('newRecord')
            ->set('form.name', 'مبيعات الفرع')
            ->set('form.allowed_kinds', [0, 2])
            ->set('form.default_kind', 0)
            ->set('form.sales_account_id', 4511)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('error', null);

        $this->assertTrue(Permission::where('key', 'invoice.design.5')->exists());
        $this->actingInCompany($this->admin)->get('/invoices/5')->assertOk();
    }

    public function test_purchase_return_leaves_at_the_return_price(): void
    {
        $this->invoice(1, '2099-10-01', [['item_id' => 2, 'qty' => 10, 'price' => 100]]);
        $this->invoice(1, '2099-10-02', [['item_id' => 2, 'qty' => 10, 'price' => 200]]);
        $this->assertSame(150.0, (float) Item::find(2)->avg_cost);

        // مردود 5 بسعر 200: (20 × 150 − 5 × 200) ÷ 15 = 133.3333
        $return = $this->invoice(3, '2099-10-03', [['item_id' => 2, 'qty' => 5, 'price' => 200]]);
        $this->assertEqualsWithDelta(133.3333, (float) Item::find(2)->avg_cost, 0.0001);
        $this->assertSame(200.0, (float) InvoiceLine::where('invoice_id', $return->id)->value('cost_price'));
        $this->assertSame(15.0, $this->stock(2));
    }

    public function test_meal_is_broken_into_its_components_on_sale(): void
    {
        $meal = $this->item(4, 'وجبة قرطاسية', [['وجبة', 1]], [1 => 10000]);
        $meal->update(['item_type_id' => 4]);
        \App\Models\Company\ItemComponent::create(['item_id' => 4, 'line_no' => 1, 'component_item_id' => 2, 'unit_no' => 1, 'qty' => 2]);
        \App\Models\Company\ItemComponent::create(['item_id' => 4, 'line_no' => 2, 'component_item_id' => 1, 'unit_no' => 1, 'qty' => 1]);

        $this->invoice(1, '2099-11-01', [['item_id' => 2, 'qty' => 20, 'price' => 300], ['item_id' => 1, 'qty' => 10, 'price' => 1000]]);
        // كلفة الوجبة الحقيقية = 2 × 300 + 1 × 1000
        $this->assertSame(1600.0, (float) Item::find(4)->avg_cost);

        $sale = $this->invoice(0, '2099-11-02', [['item_id' => 4, 'qty' => 3, 'price' => 10000]]);
        $this->assertSame(14.0, $this->stock(2));
        $this->assertSame(7.0, $this->stock(1));
        $this->assertSame(0.0, $this->stock(4));
        $parent = InvoiceLine::where('invoice_id', $sale->id)->whereNull('parent_line_id')->first();
        $this->assertSame(1600.0, (float) $parent->cost_price);
        $this->assertSame(2, InvoiceLine::where('parent_line_id', $parent->id)->count());
        $this->assertSame(30000.0, $this->balance(1611));
        $this->assertSame(-30000.0, $this->balance(4511));

        // تغيّر كلفة مكوّن يغيّر كلفة الوجبة وكلفة سطرها
        InvoiceService::save(Invoice::where('kind', 1)->first(), InvoiceType::find(1), ['kind' => 1, 'date' => '2099-11-01',
            'account_id' => 2611, 'pay_type' => 1, 'cash_account_id' => 181, 'store_id' => 1],
            [['item_id' => 2, 'qty' => 20, 'price' => 500], ['item_id' => 1, 'qty' => 10, 'price' => 1000]]);
        $this->assertSame(2000.0, (float) Item::find(4)->avg_cost);
        $this->assertSame(2000.0, (float) $parent->fresh()->cost_price);

        $this->expectExceptionMessage('لا تُشترى');
        $this->invoice(1, '2099-11-03', [['item_id' => 4, 'qty' => 1, 'price' => 100]]);
    }

    public function test_selling_prices_change_only_after_the_user_approves(): void
    {
        \App\Models\Company\ItemPricingRule::create(['item_id' => 2, 'level' => 2, 'base' => 'avg_cost', 'percent' => 50]);
        $this->invoice(1, '2099-12-01', [['item_id' => 2, 'qty' => 10, 'price' => 100]]);

        $screen = Livewire::actingAs($this->admin)->test(InvoiceScreen::class, ['type' => 1])
            ->set('form.kind', 1)
            ->set('form.date', '2099-12-02')
            ->set('form.account_id', 2611)
            ->set('form.pay_type', 1)
            ->set('lines.0.item', '2')
            ->set('lines.0.qty', 10)
            ->set('lines.0.price', 300)
            ->call('save')
            ->assertSet('error', null);

        // الوسطي من 100 إلى 200: السعر الثابت 500 يُقترح 1000، وسعر القاعدة (الوسطي + 50%) 300
        $proposals = collect($screen->get('priceProposals'))->keyBy('key');
        $this->assertSame(1000.0, $proposals['2-1-1']['new_price']);
        $this->assertSame(300.0, $proposals['2-1-2']['new_price']);
        $this->assertSame(500.0, Item::with('prices')->find(2)->price(1, 1));

        // يوافق على سعر الجملة فقط
        $screen->set('approvedPrices', ['2-1-1'])->call('approvePrices')->assertSet('message', 'تم اعتماد 1 سعر بيع جديد.');
        $item = Item::with('prices')->find(2);
        $this->assertSame(1000.0, $item->price(1, 1));
        $this->assertSame(0.0, $item->price(1, 2));
    }

    public function test_item_card_saves_meal_components_and_their_cost(): void
    {
        $this->invoice(1, '2099-12-10', [['item_id' => 2, 'qty' => 10, 'price' => 250]]);

        Livewire::actingAs($this->admin)->test(\App\Livewire\Cards\ItemCard::class)
            ->call('newRecord')
            ->set('form.name', 'وجبة اختبار')
            ->set('form.item_type_id', 4)
            ->call('addComponent')
            ->set('components.0.component_item_id', '2')
            ->set('components.0.qty', 4)
            ->assertSee('1\'000.00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('error', null);

        $meal = Item::where('name', 'وجبة اختبار')->first();
        $this->assertSame(1, $meal->components()->count());
        $this->assertSame(1000.0, (float) $meal->avg_cost);
    }
}
