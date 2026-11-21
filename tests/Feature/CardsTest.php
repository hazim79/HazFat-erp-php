<?php

namespace Tests\Feature;

use App\Livewire\Cards\AccountCard;
use App\Livewire\Cards\CurrencyCard;
use App\Livewire\Cards\ItemCard;
use App\Livewire\Cards\MultiItems;
use App\Livewire\Settings\LabelNames;
use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Item;
use App\Models\Company\ItemBarcode;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class CardsTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->admin = $this->admin();
        $this->actingInCompany($this->admin);
    }

    public function test_every_card_screen_opens(): void
    {
        foreach (['/cards/accounts', '/cards/categories', '/cards/items', '/cards/items-multi', '/cards/item-types',
            '/cards/similar', '/cards/stores', '/cards/cost-centers', '/cards/currencies', '/cards/areas',
            '/cards/archive', '/settings/labels'] as $url) {
            $this->actingInCompany($this->admin)->get($url)->assertOk();
        }
    }

    public function test_new_account_gets_the_next_number_under_its_parent(): void
    {
        Livewire::actingAs($this->admin)->test(AccountCard::class)
            ->call('newRecord')
            ->set('form.parent_id', 161)
            ->assertSet('form.id', 1611)
            ->set('form.name', 'شركة الشمس')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('message', 'تم الحفظ: 1611 شركة الشمس');

        $this->assertSame(161, Account::find(1611)->parent_id);
    }

    public function test_account_cannot_move_under_its_own_branch(): void
    {
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون']);

        Livewire::actingAs($this->admin)->test(AccountCard::class, ['id' => 16])
            ->set('form.parent_id', 161)
            ->call('save')
            ->assertSet('error', 'لا يكون الحساب الأصلي فرعاً من فروع هذا الحساب.');

        $this->assertSame(1, Account::find(16)->parent_id);
    }

    public function test_account_with_children_cannot_be_deleted(): void
    {
        Livewire::actingAs($this->admin)->test(AccountCard::class, ['id' => 16])
            ->call('delete')
            ->assertSet('error', 'لا يمكن حذف حساب له حسابات فرعية.');

        $this->assertNotNull(Account::find(16));
    }

    public function test_item_with_two_units_prices_and_barcodes(): void
    {
        Livewire::actingAs($this->admin)->test(ItemCard::class)
            ->call('newRecord')
            ->set('form.name', 'تلفزيون سامسونج 55')
            ->set('units.0.barcodes', "8806094215537\n8806094215538")
            ->call('addUnit')
            ->set('units.1.name', 'كارتون')->set('units.1.factor', 2)->set('units.1.barcodes', '8806094215544')
            ->set('prices.1.1', 1150000)->set('prices.2.1', 2280000)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('error', null);

        $item = Item::where('name', 'تلفزيون سامسونج 55')->firstOrFail();
        $this->assertSame(2, $item->units()->count());
        $this->assertSame(1150000.0, $item->price(1, 1));
        $this->assertSame(2280000.0, $item->fresh()->price(2, 1));
        $this->assertSame(['item' => $item->id, 'unit' => 2], [
            'item' => Item::findByBarcode('8806094215544')['item']->id,
            'unit' => Item::findByBarcode('8806094215544')['unit_no'],
        ]);
    }

    public function test_duplicate_barcode_across_items_is_rejected(): void
    {
        Item::create(['id' => 1, 'name' => 'مادة أولى']);
        ItemBarcode::create(['barcode' => '111', 'item_id' => 1, 'unit_no' => 1]);

        Livewire::actingAs($this->admin)->test(ItemCard::class)
            ->call('newRecord')
            ->set('form.id', 2)->set('form.name', 'مادة ثانية')->set('units.0.barcodes', '111')
            ->call('save')
            ->assertSet('error', 'الباركود 111 مستخدم في المادة 1.');

        $this->assertNull(Item::find(2));
    }

    public function test_pricing_rules_fill_prices_for_every_unit(): void
    {
        Item::create(['id' => 1, 'name' => 'مادة', 'avg_cost' => 1000, 'rounding' => 50]);

        $card = Livewire::actingAs($this->admin)->test(ItemCard::class, ['id' => 1])
            ->call('addUnit')->set('units.1.name', 'كارتون')->set('units.1.factor', 12)
            ->set('rules.1.base', 'avg_cost')->set('rules.1.percent', 12)
            ->call('recalculate');

        // 1000 × 1.12 = 1120 → أقرب 50 = 1100؛ الكارتون 1100 × 12 = 13200
        $card->assertSet('prices.1.1', 1100.0)->assertSet('prices.2.1', 13200.0);
    }

    public function test_deleting_an_item_removes_its_details_and_keeps_bak_copies(): void
    {
        Livewire::actingAs($this->admin)->test(ItemCard::class)
            ->call('newRecord')->set('form.id', 5)->set('form.name', 'مادة للحذف')->set('units.0.barcodes', '555')
            ->call('save');

        Livewire::actingAs($this->admin)->test(ItemCard::class, ['id' => 5])->call('delete');

        $this->assertNull(Item::find(5));
        $this->assertFalse(ItemBarcode::where('barcode', '555')->exists());
        $this->assertSame(1, DB::connection('company')->table('items_bak')->where('id', 5)->where('bak_kind', 2)->count());
    }

    public function test_only_one_local_currency(): void
    {
        Livewire::actingAs($this->admin)->test(CurrencyCard::class, ['id' => 2])
            ->set('form.is_local', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue(Currency::find(2)->is_local);
        $this->assertFalse(Currency::find(1)->is_local);
        $this->assertSame('1.000000', (string) Currency::find(2)->rate);
    }

    public function test_bulk_item_generation(): void
    {
        Livewire::actingAs($this->admin)->test(MultiItems::class)
            ->set('rows.0.name', 'حليب 1 لتر')->set('rows.0.barcode', '6281')->set('rows.0.p1', 1750)
            ->set('rows.1.name', 'لبن 500 غ')->set('rows.1.unit2', 'كارتون')->set('rows.1.factor2', 12)->set('rows.1.p1', 1250)
            ->call('save')
            ->assertSet('message', 'تم توليد 2 مادة: من 1 إلى 2.');

        $this->assertSame(1750.0, Item::find(1)->price(1, 1));
        $this->assertSame(15000.0, Item::find(2)->price(2, 1));
        $this->assertSame(1, Item::findByBarcode('6281')['item']->id);
    }

    public function test_renamed_label_appears_in_the_cards(): void
    {
        Livewire::actingAs($this->admin)->test(LabelNames::class)
            ->set('custom.account__name', 'اسم الزبون أو المورد')
            ->call('save');

        $this->actingInCompany($this->admin)->get('/cards/accounts')->assertSee('اسم الزبون أو المورد');
    }
}
