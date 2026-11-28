<?php

namespace Tests\Feature;

use App\Livewire\Entries\AutoCompound;
use App\Livewire\Entries\CashJournal;
use App\Livewire\Entries\CompoundEntry;
use App\Livewire\Entries\CompoundJournal;
use App\Livewire\Entries\PaperCard;
use App\Livewire\Entries\PapersSettle;
use App\Livewire\Entries\PaymentOrder;
use App\Livewire\Entries\ReceiptVoucher;
use App\Livewire\Entries\SimpleEntry;
use App\Models\Company\Account;
use App\Models\Company\Journal;
use App\Models\Company\JournalLine;
use App\Models\Company\PaperLine;
use App\Models\Company\UserSetting;
use App\Models\User;
use App\Support\Accounting\Ledger;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class EntriesTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    private $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
        $this->admin = $this->admin();
        $this->actingInCompany($this->admin);
        Account::create(['id' => 1611, 'parent_id' => 161, 'name' => 'زبون أول']);
        Account::create(['id' => 1612, 'parent_id' => 161, 'name' => 'زبون ثان']);
        Account::create(['id' => 2611, 'parent_id' => 261, 'name' => 'مورد أول']);
        Account::create(['id' => 17, 'parent_id' => 1, 'name' => 'أوراق قبض']);
        Account::create(['id' => 27, 'parent_id' => 2, 'name' => 'أوراق دفع']);
    }

    private function balance(int $id): float
    {
        return (float) Account::find($id)->balance;
    }

    public function test_every_entry_screen_opens(): void
    {
        foreach (['receipt', 'payment', 'order-receipt', 'order-payment', 'order-spend', 'simple', 'compound', 'opening',
            'cash-day', 'compound-day', 'papers', 'papers-settle', 'auto-compound'] as $url) {
            $this->actingInCompany($this->admin)->get('/entries/'.$url)->assertOk();
        }
    }

    public function test_simple_entry_updates_balances_and_edit_replaces_lines(): void
    {
        $c = Livewire::actingAs($this->admin)->test(SimpleEntry::class)
            ->set('form.date', '2099-03-01')
            ->set('form.debit_account_id', 1611)
            ->set('form.credit_account_id', 4511)
            ->set('form.amount', 250000)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('error', null)
            ->assertSet('message', 'تم الحفظ: قيد بسيط رقم 1 — F3 للطباعة');

        $this->assertSame(250000.0, $this->balance(1611));
        $this->assertSame(-250000.0, $this->balance(4511));
        // مجموع الشجرة: الحساب الرئيسي 16 يجمع فروعه
        $this->assertSame(250000.0, Ledger::treeBalance(16));

        $journal = Journal::where('kind', Journal::SIMPLE)->first();
        $c->call('load', $journal->id)
            ->assertSet('form.debit_account_id', 1611)
            ->set('form.amount', 100000)
            ->call('save')
            ->assertSet('message', 'تم الحفظ: قيد بسيط رقم 1 — F3 للطباعة');

        $this->assertSame(100000.0, $this->balance(1611));
        $this->assertSame(2, JournalLine::where('journal_id', $journal->id)->count());
        // الأسطر القديمة محفوظة في جدول التدقيق
        $this->assertSame(2, DB::connection('company')->table('journal_lines_bak')->count());
    }

    public function test_compound_entry_is_saved_only_when_balanced(): void
    {
        $c = Livewire::actingAs($this->admin)->test(CompoundEntry::class)
            ->set('form.date', '2099-03-02')
            ->set('lines.0.account_id', 181)->set('lines.0.debit', 1000000)
            ->set('lines.1.account_id', 21)->set('lines.1.credit', 900000)
            ->call('save')
            ->assertSet('error', 'القيد غير متوازن: الفرق بين المدين والدائن '.\App\Support\Format::money(100000, 2).'.');
        $this->assertSame(0, Journal::count());

        $c->set('lines.2.account_id', 182)->set('lines.2.credit', 100000)
            ->call('save')
            ->assertSet('error', null)
            ->assertSet('message', 'تم الحفظ: سند قيد مركب رقم 1 — F3 للطباعة');
        $this->assertSame(1000000.0, $this->balance(181));
        $this->assertSame(-900000.0, $this->balance(21));
    }

    public function test_group_accounts_and_dates_outside_the_year_are_rejected(): void
    {
        $journal = new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-01-05']);
        try {
            Ledger::post($journal, Ledger::pair(16, 181, 10));
            $this->fail('posted on a group account');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('حساب رئيسي', $e->getMessage());
        }

        $this->expectExceptionMessage('خارج السنة المالية 2099');
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2098-12-31']), Ledger::pair(1611, 181, 10));
    }

    public function test_cash_journal_receipts_and_payments(): void
    {
        Livewire::actingAs($this->admin)->test(CashJournal::class)
            ->set('form.date', '2099-04-01')
            ->set('form.cash_account_id', 181)
            ->set('lines.0.account_id', 1611)->set('lines.0.receipt', 50000)
            ->set('lines.1.account_id', 331)->set('lines.1.payment', 20000)
            ->call('save')
            ->assertSet('error', null);

        $this->assertSame(30000.0, $this->balance(181));
        $this->assertSame(-50000.0, $this->balance(1611));
        $this->assertSame(20000.0, $this->balance(331));

        $journal = Journal::where('kind', Journal::CASH_DAY)->first();
        Livewire::actingAs($this->admin)->test(CashJournal::class, ['id' => $journal->id])
            ->assertSet('lines.0.account_id', 1611)
            ->assertSet('lines.0.receipt', 50000.0)
            ->assertSet('lines.1.payment', 20000.0);
    }

    public function test_compound_journal_rows_are_independent_pairs(): void
    {
        Livewire::actingAs($this->admin)->test(CompoundJournal::class)
            ->set('form.date', '2099-04-02')
            ->set('lines.0.debit_account_id', 1611)->set('lines.0.credit_account_id', 4511)->set('lines.0.amount', 7000)
            ->set('lines.1.debit_account_id', 343)->set('lines.1.credit_account_id', 2611)->set('lines.1.amount', 3000)
            ->call('save')
            ->assertSet('error', null);

        $this->assertSame(7000.0, $this->balance(1611));
        $this->assertSame(-3000.0, $this->balance(2611));
        $this->assertSame(4, JournalLine::count());
    }

    public function test_receipt_voucher_in_dollars_converts_to_local_currency(): void
    {
        DB::connection('company')->table('currencies')->updateOrInsert(['id' => 2], ['name' => 'دولار', 'name_plural' => 'دولارات',
            'part_name' => 'سنت', 'part_plural' => 'سنتات', 'rate' => 1310, 'decimals' => 2, 'is_local' => false]);

        Livewire::actingAs($this->admin)->test(ReceiptVoucher::class)
            ->set('form.date', '2099-05-01')
            ->set('form.cash_account_id', 181)
            ->set('form.account_id', 1611)
            ->set('form.currency_id', 2)
            ->assertSet('form.rate', 1310.0)
            ->set('form.amount', 100)
            ->assertSee('فقط مئة دولار لا غير')
            ->call('save')
            ->assertSet('error', null)
            ->assertSet('message', 'تم الحفظ: إيصال قبض رقم 1 — F3 للطباعة');

        $this->assertSame(131000.0, $this->balance(181));
        $this->assertSame(-131000.0, $this->balance(1611));
        $line = JournalLine::where('account_id', 181)->first();
        $this->assertSame(100.0, (float) $line->amount);
        $this->assertSame(1611, $line->contra_account_id);
    }

    public function test_payment_order_and_delete_reverses_balances(): void
    {
        $c = Livewire::actingAs($this->admin)->test(PaymentOrder::class)
            ->set('form.date', '2099-05-02')
            ->set('form.cash_account_id', 181)
            ->set('lines.0.account_id', 331)->set('lines.0.amount', 15000)
            ->set('lines.1.account_id', 337)->set('lines.1.amount', 5000)
            ->call('save')
            ->assertSet('error', null);
        $this->assertSame(-20000.0, $this->balance(181));

        $journal = Journal::where('kind', Journal::ORDER_PAYMENT)->first();
        $c->call('load', $journal->id)->call('delete')->assertSet('message', 'تم الحذف: أمر دفع رقم 1');

        $this->assertSame(0.0, $this->balance(181));
        $this->assertSame(0.0, $this->balance(331));
        $this->assertSame(0, Journal::count());
    }

    public function test_account_with_entries_cannot_be_deleted(): void
    {
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-01-10']), Ledger::pair(1611, 4511, 10));
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-01-11']), Ledger::pair(4511, 1611, 10));

        $this->assertSame(0.0, $this->balance(1611));
        $this->assertSame('لا يمكن حذف حساب عليه حركات (قيود).', Account::find(1611)->deletionBlocker());
    }

    public function test_receivable_papers_are_settled_with_commission_and_can_be_undone(): void
    {
        Livewire::actingAs($this->admin)->test(PaperCard::class)
            ->set('form.kind', 2)
            ->set('form.date', '2099-06-01')
            ->set('form.account_id', 1611)
            ->set('form.papers_account_id', 17)
            ->set('lines.0.number', 'CH-1')->set('lines.0.amount', 400000)->set('lines.0.due_date', '2099-07-01')
            ->set('lines.1.number', 'CH-2')->set('lines.1.amount', 600000)->set('lines.1.due_date', '2099-08-01')
            ->call('save')
            ->assertSet('error', null)
            ->assertSet('message', 'تم الحفظ: شيكات قبض رقم 1');

        $this->assertSame(1000000.0, $this->balance(17));
        $this->assertSame(-1000000.0, $this->balance(1611));

        $first = PaperLine::where('number', 'CH-1')->first();
        $settle = Livewire::actingAs($this->admin)->test(PapersSettle::class)
            ->set('kind', 2)
            ->set('dueTo', '2099-12-31')
            ->assertSee('CH-1')
            ->set('selected', [(string) $first->id])
            ->set('date', '2099-07-01')
            ->set('cashAccountId', '182')
            ->set('commission', '2000')
            ->set('commissionAccountId', '331')
            ->call('settle')
            ->assertSet('error', null);

        $this->assertSame(PaperLine::SETTLED, $first->fresh()->status);
        $this->assertSame(600000.0, $this->balance(17));
        $this->assertSame(398000.0, $this->balance(182));
        $this->assertSame(2000.0, $this->balance(331));

        // لا يُعدّل السند وفيه ورقة مسددة
        Livewire::actingAs($this->admin)->test(PaperCard::class, ['id' => $first->paper_id])
            ->call('delete')
            ->assertSet('error', 'في هذا السند أوراق مسددة أو مرتجعة؛ ألغِ تسديدها أولاً.');

        $settle->call('undo', $first->id)->assertSet('message', 'تم إلغاء التسديد.');
        $this->assertSame(PaperLine::OPEN, $first->fresh()->status);
        $this->assertSame(1000000.0, $this->balance(17));
        $this->assertSame(0.0, $this->balance(182));
    }

    public function test_returned_payable_paper_goes_back_to_the_supplier(): void
    {
        Livewire::actingAs($this->admin)->test(PaperCard::class)
            ->set('form.kind', 1)
            ->set('form.date', '2099-06-01')
            ->set('form.account_id', 2611)
            ->set('form.papers_account_id', 27)
            ->set('lines.0.amount', 300000)->set('lines.0.due_date', '2099-06-15')
            ->call('save')
            ->assertSet('error', null);
        $this->assertSame(300000.0, $this->balance(2611));
        $this->assertSame(-300000.0, $this->balance(27));

        Livewire::actingAs($this->admin)->test(PapersSettle::class)
            ->set('kind', 1)
            ->set('dueTo', '2099-12-31')
            ->set('selected', [(string) PaperLine::first()->id])
            ->call('markReturned')
            ->assertSet('error', null);

        $this->assertSame(0.0, $this->balance(2611));
        $this->assertSame(0.0, $this->balance(27));
    }

    public function test_auto_compound_moves_group_balances_to_one_account(): void
    {
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-02-01']), Ledger::pair(331, 181, 12000));
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-02-02']), Ledger::pair(337, 181, 8000));
        Account::create(['id' => 39, 'parent_id' => 3, 'name' => 'أرباح وخسائر']);

        Livewire::actingAs($this->admin)->test(AutoCompound::class)
            ->set('groupId', '33')
            ->set('targetId', '39')
            ->set('date', '2099-12-31')
            ->call('generate')
            ->assertRedirect();

        $this->assertSame(0.0, $this->balance(331));
        $this->assertSame(0.0, $this->balance(337));
        $this->assertSame(20000.0, $this->balance(39));
        $this->assertSame(1, Journal::where('kind', Journal::COMPOUND)->count());
    }

    public function test_rebuild_balances_recomputes_from_lines(): void
    {
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-02-01']), Ledger::pair(1611, 4511, 5000));
        DB::connection('company')->table('accounts')->where('id', 1611)->update(['balance' => 999]);

        Ledger::rebuildBalances();

        $this->assertSame(5000.0, $this->balance(1611));
        $this->assertSame(-5000.0, $this->balance(4511));
    }

    public function test_user_period_restriction_and_credit_limit(): void
    {
        $user = User::create(['name' => 'محاسب', 'username' => 'acc', 'password' => 'Secret123!']);
        UserSetting::create(['user_id' => $user->id, 'restrict_to_period' => true, 'period_from' => '2099-03-01',
            'period_to' => '2099-03-31', 'enforce_credit_limit' => true]);
        Account::find(1611)->update(['credit_limit' => 1000]);
        $this->actingAs($user);

        try {
            Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-04-01']), Ledger::pair(1611, 4511, 10));
            $this->fail('posted outside the user period');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('التاريخ خارج الفترة المحاسبية المسموحة لك.', $e->getMessage());
        }

        $this->expectExceptionMessage('حد الإئتمان');
        Ledger::post(new Journal(['kind' => Journal::SIMPLE, 'date' => '2099-03-10']), Ledger::pair(1611, 4511, 1500));
    }
}
