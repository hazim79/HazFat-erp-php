<?php

namespace Tests\Feature;

use App\Livewire\Restaurant\Kitchen;
use App\Livewire\Restaurant\OrderScreen;
use App\Livewire\Restaurant\TablesMap;
use App\Models\Company\Account;
use App\Models\Company\DiningTable;
use App\Models\Company\Driver;
use App\Models\Company\Hall;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemComponent;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\KitchenStation;
use App\Models\Company\Modifier;
use App\Models\Company\PosTerminal;
use App\Models\Company\RestaurantOrder;
use App\Models\Company\Setting;
use App\Models\User;
use App\Reports\Registry;
use App\Support\Inventory\InvoiceService;
use App\Support\Pos\PosService;
use App\Support\Restaurant\RestaurantService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class RestaurantTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->admin = $this->admin();
        $this->actingInCompany($this->admin);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Hall::create(['id' => 1, 'name' => 'الصالة الرئيسية']);
        DiningTable::create(['id' => 1, 'hall_id' => 1, 'name' => '1']);
        DiningTable::create(['id' => 2, 'hall_id' => 1, 'name' => '2']);
        KitchenStation::create(['id' => 1, 'name' => 'المشويات', 'output' => 'both']);
        Modifier::create(['id' => 1, 'name' => 'جبن إضافي', 'price' => 500]);
        Driver::create(['id' => 1, 'name' => 'علي']);
        // مكوّنات: لحم (كغ) وخبز (قطعة)، والوجبة: 0.2 كغ لحم + 2 خبز
        foreach ([[1, 'لحم', 1, 'كغ'], [2, 'خبز', 1, 'قطعة'], [3, 'وجبة كباب', 4, 'وجبة'], [4, 'شاي', 2, 'كوب']] as [$id, $name, $type, $unit]) {
            Item::create(['id' => $id, 'name' => $name, 'item_type_id' => $type, 'kitchen_station_id' => $id === 3 ? 1 : null]);
            ItemUnit::create(['item_id' => $id, 'unit_no' => 1, 'name' => $unit, 'factor' => 1]);
        }
        ItemPrice::create(['item_id' => 3, 'unit_no' => 1, 'level' => 3, 'price' => 9000]);
        ItemPrice::create(['item_id' => 4, 'unit_no' => 1, 'level' => 3, 'price' => 1000]);
        ItemComponent::create(['item_id' => 3, 'line_no' => 1, 'component_item_id' => 1, 'unit_no' => 1, 'qty' => 0.2]);
        ItemComponent::create(['item_id' => 3, 'line_no' => 2, 'component_item_id' => 2, 'unit_no' => 1, 'qty' => 2]);
        DB::connection('company')->table('item_modifiers')->insert(['item_id' => 3, 'modifier_id' => 1]);
        InvoiceService::save(new Invoice, InvoiceType::find(1), ['kind' => 1, 'date' => '2099-01-01', 'account_id' => 2611, 'pay_type' => 1,
            'cash_account_id' => 181], [['item_id' => 1, 'qty' => 10, 'price' => 20000], ['item_id' => 2, 'qty' => 100, 'price' => 250]]);
    }

    private function stock(int $item): float
    {
        return (float) DB::connection('company')->table('item_stock')->where('item_id', $item)->value('qty');
    }

    public function test_dine_in_order_kitchen_and_payment_breaks_meals_into_components(): void
    {
        $order = RestaurantService::openOrder('dine_in', 1, $this->admin->id, ['guests' => 2]);
        $this->assertSame($order->id, RestaurantService::openOrder('dine_in', 1, $this->admin->id)->id);   // الطاولة المشغولة تفتح طلبها

        RestaurantService::addLine($order, 3, 2, [1], 'بدون بصل');
        RestaurantService::addLine($order, 4);
        RestaurantService::addLine($order, 4);
        $this->assertSame(2, $order->lines()->count());              // الشاي جُمع في سطر واحد
        $this->assertSame(2.0, (float) $order->lines()->where('item_id', 4)->value('qty'));

        $tickets = RestaurantService::send($order);
        $this->assertSame([1, 0], array_keys($tickets));             // المشويات، وبلا قسم
        $kebab = $order->lines()->where('item_id', 3)->first();
        RestaurantService::advance($kebab, 'preparing');
        RestaurantService::advance($kebab->fresh(), 'ready');
        $this->assertNotNull($kebab->fresh()->ready_at);

        $shift = PosService::openShift(PosTerminal::find(1), $this->admin->id, 0);
        // 2 × (9000 + 500) + 2 × 1000 = 21000
        $this->assertSame(21000.0, $order->total());
        $invoice = RestaurantService::pay($order->fresh(), $shift, [1 => 21000]);

        $this->assertSame(Invoice::SALE, $invoice->kind);
        $this->assertSame($order->id, $invoice->restaurant_order_id);
        $this->assertSame('paid', $order->fresh()->status);
        $this->assertNull(RestaurantService::openOrderOn(1));
        // المكوّنات خرجت: 2 وجبة × 0.2 لحم و × 2 خبز
        $this->assertSame(9.6, $this->stock(1));
        $this->assertSame(96.0, $this->stock(2));
        // كلفة الوجبة الحقيقية = 0.2 × 20000 + 2 × 250 = 4500
        $this->assertSame(4500.0, (float) $invoice->lines()->where('item_id', 3)->value('cost_price'));
        $this->assertSame(21000.0, (float) Account::find(181)->balance);

        $this->expectExceptionMessage('مدفوع');
        RestaurantService::addLine($order->fresh(), 4);
    }

    public function test_voiding_sent_items_needs_permission_and_reason(): void
    {
        $order = RestaurantService::openOrder('takeaway', null, $this->admin->id);
        $line = RestaurantService::addLine($order, 4);
        RestaurantService::send($order);

        $waiter = User::create(['name' => 'نادل', 'username' => 'waiter', 'password' => 'Secret123!']);
        try {
            RestaurantService::voidLine($line->fresh(), $waiter, 'خطأ');
            $this->fail('voided without permission');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('لا تملك صلاحية', $e->getMessage());
        }
        try {
            RestaurantService::voidLine($line->fresh(), $this->admin, ' ');
            $this->fail('voided without reason');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('اذكر سبب الإلغاء.', $e->getMessage());
        }
        RestaurantService::voidLine($line->fresh(), $this->admin, 'الزبون غيّر رأيه');
        $this->assertSame('void', $line->fresh()->status);
        $this->assertSame(0.0, $order->total());

        $rows = Registry::make('restaurant_voids')->run(['from' => '2099-01-01', 'to' => '2099-12-31'])['tables'][0]['rows'];
        $this->assertSame('الزبون غيّر رأيه', $rows[0]['reason']);
    }

    public function test_delivery_with_fee_driver_and_transfer(): void
    {
        $order = RestaurantService::openOrder('delivery', null, $this->admin->id, ['customer_name' => 'سعد', 'phone' => '0770', 'address' => 'الكرادة', 'delivery_fee' => 2000]);
        RestaurantService::addLine($order, 4, 3);
        $shift = PosService::openShift(PosTerminal::find(1), $this->admin->id, 0);
        try {
            RestaurantService::pay($order, $shift, [1 => 5000]);
            $this->fail('paid without fee item');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('حدد مادة أجور التوصيل في تعريفات المطعم.', $e->getMessage());
        }

        Item::create(['id' => 9, 'name' => 'أجور التوصيل', 'item_type_id' => 2]);
        ItemUnit::create(['item_id' => 9, 'unit_no' => 1, 'name' => 'خدمة', 'factor' => 1]);
        Setting::put('restaurant', ['price_level' => 3, 'delivery_fee' => 2000, 'delivery_fee_item_id' => 9]);
        $invoice = RestaurantService::pay($order->fresh(), $shift, [1 => 5000]);
        $this->assertSame(5000.0, (float) $invoice->net);

        RestaurantService::setDelivery($order->fresh(), 'out', 1);
        RestaurantService::setDelivery($order->fresh(), 'delivered');
        $this->assertSame('delivered', $order->fresh()->delivery_status);
        $report = Registry::make('restaurant_delivery')->run(['from' => '2099-01-01', 'to' => '2099-12-31'])['tables'][0]['rows'][0];
        $this->assertSame('علي', $report['name']);
        $this->assertSame(2000.0, $report['fees']);

        $dine = RestaurantService::openOrder('dine_in', 1, $this->admin->id);
        RestaurantService::transfer($dine, 2);
        $this->assertSame(2, $dine->fresh()->table_id);
        $this->assertNull(RestaurantService::openOrderOn(1));
    }

    public function test_order_screen_flow_and_reports(): void
    {
        Livewire::actingAs($this->admin)->test(TablesMap::class)->call('openTable', 1)
            ->assertRedirect(route('restaurant.order', ['id' => RestaurantOrder::first()->id]));
        $order = RestaurantOrder::first();

        $screen = Livewire::actingAs($this->admin)->test(OrderScreen::class, ['id' => $order->id])
            ->call('tapItem', 3)->assertSet('pickItem', 3)        // للوجبة إضافات: تُفتح نافذتها
            ->set('pickMods', ['1'])->set('pickNotes', 'حار')->call('addPicked')
            ->call('tapItem', 4)
            ->call('send')->assertSet('error', null)->assertDispatched('rs-print')
            ->call('startPayment')->assertSet('error', 'الدفع يحتاج وردية كاشير مفتوحة لك (من الورديات).');

        Livewire::actingAs($this->admin)->test(Kitchen::class)->assertSee('وجبة كباب')->assertSee('جبن إضافي')->assertSee('حار')
            ->call('orderReady', $order->id);
        $this->assertSame(2, $order->lines()->where('status', 'ready')->count());

        PosService::openShift(PosTerminal::find(1), $this->admin->id, 0);
        $screen->call('startPayment')->assertSet('payments.1', '10500')->call('finish')->assertRedirect(route('restaurant.tables'));
        $this->assertSame('paid', $order->fresh()->status);

        foreach (['/restaurant', '/restaurant/kitchen', '/restaurant/delivery', '/restaurant/setup', '/restaurant/order/'.$order->id] as $url) {
            $this->actingInCompany($this->admin)->get($url)->assertOk();
        }
        $this->actingInCompany($this->admin)->get(route('print.kitchen', ['id' => $order->id, 'preview' => 1]))->assertOk()->assertSee('وجبة كباب');
        $this->actingInCompany($this->admin)->get(route('print.bill', ['id' => $order->id, 'preview' => 1]))->assertOk()->assertSee("10'500");

        foreach (['restaurant_sales', 'restaurant_items', 'restaurant_delivery', 'restaurant_voids', 'restaurant_times'] as $key) {
            $report = Registry::make($key);
            $f = [];
            foreach ($report->filters() as $name => $def) {
                $f[$name] = ['from' => '2099-01-01', 'to' => '2099-12-31'][$name] ?? ($def['default'] ?? ($def['type'] === 'check' ? false : ''));
            }
            $this->assertNotEmpty($report->run($f)['tables'], $key);
        }
        $sales = Registry::make('restaurant_sales')->run(['group' => 'type', 'from' => '2099-01-01', 'to' => '2099-12-31'])['tables'][0]['totals'];
        $this->assertSame(10500.0, $sales['total']);
    }
}
