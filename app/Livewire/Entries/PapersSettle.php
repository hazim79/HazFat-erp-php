<?php

namespace App\Livewire\Entries;

use App\Models\Company\Account;
use App\Models\Company\Journal;
use App\Models\Company\Paper;
use App\Models\Company\PaperLine;
use App\Models\Company\Setting;
use App\Models\Company\UserSetting;
use App\Support\Accounting\Ledger;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * تسديد سندات الديون: اختيار الأوراق المستحقة وتسديدها بالصندوق (مع عمولة التحصيل)،
 * أو تسجيلها مرتجعة، أو إلغاء التسديد. لكل ورقة قيد تسديد مستقل (النوع 12).
 */
#[Title('تسديد سندات الديون')]
class PapersSettle extends Component
{
    public int $kind = 0;

    public string $accountId = '';

    public string $dueTo = '';

    public bool $showClosed = false;

    /** @var array<int, int|string> أرقام الأوراق المختارة */
    public array $selected = [];

    public string $date = '';

    public string $cashAccountId = '';

    public string $commission = '';

    public string $commissionAccountId = '';

    public ?string $message = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->date = JournalScreen::defaultDate();
        $this->dueTo = $this->date;
        $this->cashAccountId = (string) (UserSetting::find(Auth::id())?->default_cash_account_id ?? '');
        $this->commissionAccountId = (string) (Setting::get('papers_commission_account') ?? '');
    }

    public function updated($property): void
    {
        if (in_array($property, ['kind', 'accountId', 'dueTo', 'showClosed'], true)) {
            $this->selected = [];
        }
    }

    public function settle(): void
    {
        $this->apply(function (PaperLine $line, Paper $paper, float $commission) {
            if (! $this->cashAccountId) {
                throw new InvalidArgumentException('اختر الصندوق أو المصرف الذي يتم التسديد فيه.');
            }
            $cash = (int) $this->cashAccountId;
            $amount = (float) $line->amount;
            $note = 'تسديد '.Paper::KINDS[$paper->kind].' رقم '.$paper->serial_no.($line->number ? ' ورقة '.$line->number : '');
            $lines = Paper::isReceivable((int) $paper->kind)
                ? Ledger::pair($cash, $paper->papers_account_id, $amount, $note)
                : Ledger::pair($paper->papers_account_id, $cash, $amount, $note);
            if ($commission > 0) {
                if (! $this->commissionAccountId) {
                    throw new InvalidArgumentException('اختر حساب عمولة التحصيل.');
                }
                $lines = array_merge($lines, Ledger::pair((int) $this->commissionAccountId, $cash, $commission, 'عمولة '.$note));
            }

            return [PaperLine::SETTLED, $lines, $note];
        });
    }

    /** الورقة المرتجعة يعود مبلغها على الحساب. */
    public function markReturned(): void
    {
        $this->apply(function (PaperLine $line, Paper $paper) {
            $amount = (float) $line->amount;
            $note = 'إرجاع '.Paper::KINDS[$paper->kind].' رقم '.$paper->serial_no.($line->number ? ' ورقة '.$line->number : '');
            $lines = Paper::isReceivable((int) $paper->kind)
                ? Ledger::pair($paper->account_id, $paper->papers_account_id, $amount, $note)
                : Ledger::pair($paper->papers_account_id, $paper->account_id, $amount, $note);

            return [PaperLine::RETURNED, $lines, $note];
        });
    }

    public function undo(int $lineId): void
    {
        $this->message = $this->error = null;
        try {
            DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($lineId) {
                $line = PaperLine::lockForUpdate()->findOrFail($lineId);
                if ($line->settle_journal_id && ($journal = Journal::find($line->settle_journal_id))) {
                    Ledger::delete($journal);
                }
                $line->fill(['status' => PaperLine::OPEN, 'settled_at' => null, 'settle_cash_account_id' => null,
                    'commission' => 0, 'commission_account_id' => null, 'settle_journal_id' => null])->save();
            });
            $this->message = 'تم إلغاء التسديد.';
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** @param  callable(PaperLine, Paper, float): array{0:int, 1:array, 2:string}  $build */
    private function apply(callable $build): void
    {
        $this->message = $this->error = null;
        $ids = array_map('intval', array_filter($this->selected));
        if (! $ids) {
            $this->error = 'اختر ورقة واحدة على الأقل.';

            return;
        }
        $commission = (float) ($this->commission ?: 0);

        try {
            DB::connection(CompanyDatabase::CONNECTION)->transaction(function () use ($ids, $build, $commission) {
                foreach (PaperLine::whereIn('id', $ids)->lockForUpdate()->get() as $line) {
                    if ($line->status !== PaperLine::OPEN) {
                        throw new InvalidArgumentException('الورقة '.($line->number ?: $line->id).' ليست قائمة.');
                    }
                    $paper = Paper::findOrFail($line->paper_id);
                    [$status, $lines, $note] = $build($line, $paper, $commission);

                    $journal = new Journal([
                        'kind' => Journal::PAPERS_SETTLE, 'date' => $this->date, 'currency_id' => $paper->currency_id,
                        'rate' => $paper->rate, 'amount' => $line->amount, 'account_id' => $paper->account_id,
                        'cash_account_id' => $status === PaperLine::SETTLED ? (int) $this->cashAccountId : null,
                        'cost_center_id' => $paper->cost_center_id, 'notes' => $note,
                        'source_type' => 'paper_line', 'source_id' => $line->id,
                    ]);
                    Ledger::post($journal, $lines);

                    $line->fill([
                        'status' => $status, 'settled_at' => $this->date, 'settle_journal_id' => $journal->id,
                        'settle_cash_account_id' => $status === PaperLine::SETTLED ? (int) $this->cashAccountId : null,
                        'commission' => $status === PaperLine::SETTLED ? $commission : 0,
                        'commission_account_id' => $status === PaperLine::SETTLED && $commission > 0 ? (int) $this->commissionAccountId : null,
                    ])->save();
                }
            });
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        if ($commission > 0 && $this->commissionAccountId) {
            Setting::put('papers_commission_account', (int) $this->commissionAccountId);
        }
        $this->message = 'تمت معالجة '.count($ids).' ورقة.';
        $this->selected = [];
    }

    public function render()
    {
        $query = PaperLine::query()
            ->join('papers', 'papers.id', '=', 'paper_lines.paper_id')
            ->leftJoin('accounts', 'accounts.id', '=', 'papers.account_id')
            ->where('papers.kind', $this->kind)
            ->select('paper_lines.*', 'papers.serial_no', 'papers.account_id', 'accounts.name as account_name')
            ->orderBy('paper_lines.due_date')->orderBy('paper_lines.id');
        if (! $this->showClosed) {
            $query->where('paper_lines.status', PaperLine::OPEN);
        }
        if ($this->accountId !== '') {
            $query->where('papers.account_id', (int) $this->accountId);
        }
        if ($this->dueTo !== '') {
            $query->where('paper_lines.due_date', '<=', $this->dueTo);
        }
        $rows = $query->limit(500)->get();

        return view('livewire.entries.papers-settle', [
            'kinds' => Paper::KINDS,
            'rows' => $rows,
            'statuses' => PaperLine::STATUSES,
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'selectedTotal' => (float) $rows->whereIn('id', array_map('intval', $this->selected))->sum('amount'),
        ]);
    }
}
