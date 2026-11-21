<?php

namespace Tests\Feature;

use App\Models\Company\Account;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class AccountTreeTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    public function test_tree_code_orders_children_under_their_parent(): void
    {
        $customers = Account::find(161);
        $child = Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'شركة الشمس']);

        $this->assertStringStartsWith($customers->tree_code.'.', $child->tree_code);
        $this->assertSame(
            [1, 11, 111],
            Account::whereIn('id', [111, 1, 11])->orderBy('tree_code')->pluck('id')->all()
        );
    }

    public function test_suggests_the_next_number_under_a_parent(): void
    {
        $this->assertSame(1611, Account::suggestNextId(161));
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'شركة الشمس']);
        $this->assertSame(1612, Account::suggestNextId(161));
        $this->assertSame(5, Account::suggestNextId(null));
    }

    public function test_warns_but_allows_numbers_without_the_parent_prefix(): void
    {
        $account = Account::create(['id' => 9001, 'parent_id' => 161, 'name' => 'زبون']);
        $this->assertNotNull($account->prefixWarning());
        $this->assertNull(Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون 2'])->prefixWarning());
    }

    public function test_update_and_delete_are_kept_in_the_bak_table(): void
    {
        $account = Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'شركة الشمس']);
        $account->update(['name' => 'شركة الشمس للتجارة']);
        $account->update(['phone' => '07700000000']);
        $account->delete();

        $rows = DB::connection('company')->table('accounts_bak')->where('id', 1611)->orderBy('bak_version')->get();
        $this->assertCount(3, $rows);
        $this->assertSame(['شركة الشمس', 'شركة الشمس للتجارة', 'شركة الشمس للتجارة'], $rows->pluck('name')->all());
        $this->assertSame([1, 1, 2], $rows->pluck('bak_kind')->map(fn ($k) => (int) $k)->all());
        $this->assertSame([1, 2, 3], $rows->pluck('bak_version')->map(fn ($k) => (int) $k)->all());
        $this->assertNull(Account::find(1611));
    }

    public function test_saving_without_changes_writes_no_bak_row(): void
    {
        $account = Account::find(161);
        $account->save();
        $this->assertSame(0, DB::connection('company')->table('accounts_bak')->count());
    }
}
