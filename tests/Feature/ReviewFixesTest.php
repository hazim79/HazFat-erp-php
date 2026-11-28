<?php

namespace Tests\Feature;

use App\Livewire\Cards\AccountCard;
use App\Livewire\Entries\SimpleEntry;
use App\Livewire\Pos\Cashier;
use App\Livewire\Restaurant\OrderScreen;
use App\Models\Company\Account;
use App\Models\Company\DiningTable;
use App\Models\Company\Hall;
use App\Models\Company\Invoice;
use App\Models\Company\InvoiceType;
use App\Models\Company\Item;
use App\Models\Company\ItemPrice;
use App\Models\Company\ItemUnit;
use App\Models\Company\Journal;
use App\Models\Company\PosShift;
use App\Models\Company\UserSetting;
use App\Models\User;
use App\Reports\Registry;
use App\Support\Accounting\Ledger;
use App\Support\CurrentCompany;
use App\Support\Import\MdfReader;
use App\Support\Inventory\InvoiceService;
use App\Support\Restaurant\RestaurantService;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

/** اختبارات ما صُحّح بعد مراجعة الشيفرة قبل الدمج. */
class ReviewFixesTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->admin = $this->admin();
        $this->actingInCompany($this->admin);
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد']);
        Item::create(['id' => 1, 'name' => 'حليب', 'item_type_id' => 1]);
        ItemUnit::create(['item_id' => 1, 'unit_no' => 1, 'name' => 'قطعة', 'factor' => 1]);
        ItemPrice::create(['item_id' => 1, 'unit_no' => 1, 'level' => 3, 'price' => 1500]);
        InvoiceService::save(new Invoice, InvoiceType::find(1), ['kind' => 1, 'date' => '2099-01-01', 'account_id' => 2611, 'pay_type' => 1,
            'cash_account_id' => 181], [['item_id' => 1, 'qty' => 50, 'price' => 1000]]);
    }

    private function user(array $permissions, array $settings = []): User
    {
        $user = User::create(['name' => 'مستخدم', 'username' => 'u'.mt_rand(1000, 9999), 'password' => 'Secret123!']);
        $user->companies()->attach(99);
        $user->syncPermissions($permissions);
        UserSetting::updateOrCreate(['user_id' => $user->id], $settings + ['security_level' => 16]);

        return $user->fresh();
    }

    public function test_journal_screen_cannot_be_pointed_at_another_kind_of_journal(): void
    {
        $invoiceJournal = Invoice::sole()->journal_id;
        $user = $this->user(['entry.simple']);

        // رقم السجل مقفل: لا يغيّره المتصفح
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($user)->test(SimpleEntry::class)->set('recordId', $invoiceJournal);
    }

    public function test_journal_screen_loads_only_its_own_kind(): void
    {
        $invoiceJournal = Invoice::sole()->journal_id;
        Livewire::test(SimpleEntry::class)->call('load', $invoiceJournal)
            ->assertSet('recordId', null)->assertSet('error', fn ($e) => str_contains((string) $e, 'لا يوجد'));
        $this->assertNotNull(Journal::find($invoiceJournal));
    }

    public function test_cashier_reprices_a_tampered_cart_without_price_permission(): void
    {
        $user = $this->user(['pos.cashier']);
        PosShift::create(['terminal_id' => 1, 'user_id' => $user->id, 'opened_at' => now(), 'opening_cash' => 0]);

        Livewire::actingAs($user)->test(Cashier::class)
            ->call('addItem', 1, 1, 2)
            ->set('cart.0.price', 1)                   // تلاعب من المتصفح
            ->set('cart.0.line_discount', 500)
            ->call('startPayment')->call('finish')
            ->assertSet('error', null);

        $invoice = Invoice::where('kind', 0)->sole();
        $this->assertEqualsWithDelta(3000, (float) $invoice->net, 0.001);   // 2 × 1500 من بطاقة المادة
    }

    public function test_cashier_shift_and_loyalty_card_are_locked(): void
    {
        $user = $this->user(['pos.cashier']);
        PosShift::create(['terminal_id' => 1, 'user_id' => $user->id, 'opened_at' => now(), 'opening_cash' => 0]);
        $this->expectException(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
        Livewire::actingAs($user)->test(Cashier::class)->set('cardId', 1);
    }

    public function test_editing_a_document_outside_the_users_period_is_refused(): void
    {
        $journal = Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-03-01']), Ledger::pair(331, 181, 100));
        $user = $this->user(['entry.simple'], ['restrict_to_period' => true, 'period_from' => '2099-07-01', 'period_to' => '2099-12-31']);
        $this->actingAs($user);

        $journal->fill(['date' => '2099-07-05']);   // نقله من فترة مقفلة إلى فترته
        $this->expectExceptionMessage('خارج الفترة');
        Ledger::post($journal, Ledger::pair(331, 181, 200));
    }

    public function test_backdate_permission_is_enforced(): void
    {
        $user = $this->user(['entry.simple'], ['allow_backdate' => false]);
        $this->actingAs($user);
        app()->forgetInstance(CurrentCompany::class);   // التاريخ هنا بالسنة الحقيقية لا بسنة الاختبار

        Ledger::assertDate(now()->toDateString());
        $this->expectExceptionMessage('بتاريخ سابق');
        Ledger::assertDate(now()->subDay()->toDateString());
    }

    public function test_security_level_hides_accounts_in_reports(): void
    {
        Account::whereKey(2611)->update(['security_level' => 10]);
        $user = $this->user(['report.account_statement', 'report.balances'], ['security_level' => 5]);
        $this->actingAs($user);

        $balances = Registry::make('balances')->run(['account' => '', 'to' => '2099-12-31'] + array_fill_keys(array_keys(Registry::make('balances')->filters()), ''));
        $text = json_encode($balances, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('مورد', $text);

        $this->expectExceptionMessage('درجة السرية');
        Registry::make('account_statement')->run(['account' => 2611, 'from' => '2099-01-01', 'to' => '2099-12-31', 'cost_center' => '']);
    }

    public function test_restaurant_payment_needs_cashier_permission_and_shift(): void
    {
        Hall::create(['id' => 1, 'name' => 'الصالة']);
        DiningTable::create(['id' => 1, 'hall_id' => 1, 'name' => '1']);
        $order = RestaurantService::openOrder('dine_in', 1, $this->admin->id);
        RestaurantService::addLine($order, 1, 1);
        $waiter = $this->user(['restaurant.order']);

        Livewire::actingAs($waiter)->test(OrderScreen::class, ['id' => $order->id])
            ->call('finish')
            ->assertSet('error', fn ($e) => str_contains((string) $e, 'صلاحية الكاشير'));
        $this->assertSame('open', $order->fresh()->status);
    }

    public function test_account_with_movements_cannot_become_group_or_change_currency(): void
    {
        Livewire::test(AccountCard::class, ['id' => 2611])
            ->set('form.is_group', true)->call('save')
            ->assertSet('error', fn ($e) => str_contains((string) $e, 'عليه حركات'));
        $this->assertFalse(Account::find(2611)->is_group);

        Livewire::test(AccountCard::class, ['id' => 2611])
            ->set('form.currency_id', 2)->call('save')
            ->assertSet('error', fn ($e) => str_contains((string) $e, 'عملة'));
    }

    public function test_mdf_reader_keeps_forwarded_records(): void
    {
        $file = sys_get_temp_dir().'/hz_fwd_'.getmypid().'.mdf';
        $this->beforeApplicationDestroyed(fn () => @unlink($file));
        (new \Tests\Support\MdfBuilder)->table('StoreCard', [['Num', 'int'], ['Name', 'varchar', 30]], [['Num' => 1, 'Name' => 'أ'], ['Num' => 2, 'Name' => 'ب']])->save($file);

        // يحوّل السجل الثاني إلى "سجل منقول" (النوع 1 في بتات الحالة) كما يفعل SQL Server بعد تكبير صف
        $data = file_get_contents($file);
        $page = strlen($data) - 8192;
        $slot = unpack('v', substr($data, $page + 8192 - 4, 2))[1];
        $data[$page + $slot] = chr(ord($data[$page + $slot]) | (1 << 1));
        file_put_contents($file, $data);

        $this->assertSame(['أ', 'ب'], array_column((new MdfReader($file))->rows('StoreCard'), 'Name'));
    }
}
