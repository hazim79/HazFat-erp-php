<?php

namespace App\Livewire\Entries;

use App\Livewire\Cards\CardComponent;
use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\CostCenter;
use App\Models\Company\Currency;
use App\Models\Company\Journal;
use App\Models\Company\Paper;
use App\Models\Company\PaperLine;
use App\Models\Company\Setting;
use App\Support\Accounting\Ledger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Livewire\Attributes\Title;

/**
 * سندات الديون (DeptH/Dept): أوراق وشيكات القبض والدفع بأرقامها واستحقاقاتها.
 * عند الحفظ يُولَّد قيد: أوراق القبض ← حساب السندات مدين والزبون دائن، وأوراق الدفع بالعكس.
 */
#[Title('ادخال وتعديل سندات الديون')]
class PaperCard extends CardComponent
{
    public array $lines = [];

    protected function model(): string
    {
        return Paper::class;
    }

    protected function searchColumns(): array
    {
        return ['guarantor', 'notes'];
    }

    protected function defaults(): array
    {
        return [
            'kind' => 0, 'serial_no' => null, 'date' => JournalScreen::defaultDate(), 'account_id' => null,
            'papers_account_id' => Setting::get('papers_accounts', [])[0] ?? null, 'cost_center_id' => null,
            'currency_id' => Currency::where('is_local', true)->value('id') ?? 1, 'rate' => 1, 'guarantor' => null, 'notes' => null,
        ];
    }

    protected function rules(): array
    {
        return [
            'form.kind' => 'required|integer|in:0,1,2,3',
            'form.date' => 'required|date',
            'form.account_id' => 'required|integer|exists:company.accounts,id',
            'form.papers_account_id' => 'required|integer|exists:company.accounts,id|different:form.account_id',
            'form.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
            'form.currency_id' => 'required|integer|exists:company.currencies,id',
            'form.rate' => 'required|numeric|gt:0',
            'form.guarantor' => 'nullable|string|max:100',
            'form.notes' => 'nullable|string|max:255',
            'lines.*.number' => 'nullable|string|max:30',
            'lines.*.bank' => 'nullable|string|max:100',
            'lines.*.amount' => 'nullable|numeric|min:0',
            'lines.*.due_date' => 'nullable|date',
            'lines.*.notes' => 'nullable|string|max:255',
        ];
    }

    protected function attributes(): array
    {
        return ['form.kind' => 'نوع السند', 'form.date' => 'التاريخ', 'form.account_id' => 'الحساب',
            'form.papers_account_id' => 'حساب السندات', 'form.rate' => 'سعر التعادل'];
    }

    public function mount(?int $id = null): void
    {
        $id ? $this->load($id) : $this->newRecord();
    }

    public function newRecord(): void
    {
        parent::newRecord();
        $this->lines = [];
        $this->padRows();
    }

    protected function toForm(CompanyModel $record): array
    {
        /** @var Paper $record */
        $data = parent::toForm($record);
        $data['date'] = $record->date?->toDateString();
        $data['rate'] = (float) $record->rate;

        return $data;
    }

    protected function afterLoad(CompanyModel $record): void
    {
        /** @var Paper $record */
        $this->lines = $record->lines->map(fn (PaperLine $l) => [
            'number' => (string) $l->number, 'bank' => (string) $l->bank, 'amount' => (float) $l->amount,
            'due_date' => $l->due_date?->toDateString(), 'notes' => (string) $l->notes, 'status' => $l->status,
        ])->all();
        $this->padRows();
    }

    private function blankRow(): array
    {
        return ['number' => '', 'bank' => '', 'amount' => '', 'due_date' => '', 'notes' => '', 'status' => 0];
    }

    private function padRows(): void
    {
        $filled = count(array_filter($this->lines, fn ($r) => (float) ($r['amount'] ?: 0) > 0 || ($r['number'] ?? '') !== ''));
        while (count($this->lines) < max(5, $filled + 1)) {
            $this->lines[] = $this->blankRow();
        }
    }

    public function updatedLines(): void
    {
        $this->padRows();
    }

    public function updatedFormCurrencyId($value): void
    {
        $rate = Currency::whereKey((int) $value)->value('rate');
        if ($rate) {
            $this->form['rate'] = (float) $rate;
        }
    }

    public function updatedFormKind($value): void
    {
        if (! $this->recordId) {
            $this->form['papers_account_id'] = Setting::get('papers_accounts', [])[(int) $value] ?? $this->form['papers_account_id'];
        }
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        /** @var Paper $record */
        $rows = array_values(array_filter($this->lines, fn ($r) => (float) ($r['amount'] ?: 0) > 0));
        if (! $rows) {
            throw new InvalidArgumentException('أدخل ورقة واحدة على الأقل بمبلغ.');
        }
        foreach ($rows as $i => $row) {
            if (! $row['due_date']) {
                throw new InvalidArgumentException('السطر '.($i + 1).': تاريخ الاستحقاق مطلوب.');
            }
        }
        if ($record->exists) {
            $this->assertAllOpen($record);
            if ((int) $data['kind'] !== (int) $record->kind) {
                throw new InvalidArgumentException('لا يتغير نوع سند محفوظ؛ احذفه وأدخله من جديد.');
            }
        }
        Ledger::assertDate($data['date']);

        $record->fill($data);
        $record->serial_no ??= ((int) Paper::where('kind', $data['kind'])->lockForUpdate()->max('serial_no')) + 1;
        $record->total = array_sum(array_map(fn ($r) => (float) $r['amount'], $rows));
        $record->save();

        foreach ($record->lines()->get() as $old) {
            $old->delete();
        }
        foreach ($rows as $i => $row) {
            $record->lines()->create([
                'line_no' => $i + 1, 'number' => $row['number'] ?: null, 'bank' => $row['bank'] ?: null,
                'amount' => (float) $row['amount'], 'due_date' => $row['due_date'], 'notes' => $row['notes'] ?: null,
            ]);
        }

        $journal = $record->journal_id ? Journal::find($record->journal_id) : null;
        $journal ??= new Journal(['kind' => Journal::PAPERS, 'source_type' => 'paper']);
        $journal->fill([
            'date' => $record->date, 'currency_id' => $record->currency_id, 'rate' => $record->rate, 'amount' => $record->total,
            'cost_center_id' => $record->cost_center_id, 'account_id' => $record->account_id,
            'notes' => $record->notes ?: Paper::KINDS[$record->kind].' رقم '.$record->serial_no,
        ]);
        $journal->source_id = $record->id;

        $receivable = Paper::isReceivable((int) $record->kind);
        $lines = [];
        foreach ($rows as $row) {
            $note = trim(($row['number'] ? 'ورقة '.$row['number'].' ' : '').'استحقاق '.$row['due_date'].' '.($row['notes'] ?: ''));
            $lines = array_merge($lines, $receivable
                ? Ledger::pair($record->papers_account_id, $record->account_id, (float) $row['amount'], $note)
                : Ledger::pair($record->account_id, $record->papers_account_id, (float) $row['amount'], $note));
        }
        Ledger::post($journal, $lines);

        $record->journal_id = $journal->id;
        $record->saveQuietly();
    }

    /** يُحفظ حساب السندات لكل نوع ليُقترح في السند التالي. */
    protected function afterSave(CompanyModel $record): void
    {
        /** @var Paper $record */
        $accounts = Setting::get('papers_accounts', []);
        $accounts[$record->kind] = $record->papers_account_id;
        Setting::put('papers_accounts', $accounts);
        $this->form['kind'] = $record->kind;
        $this->form['papers_account_id'] = $record->papers_account_id;
    }

    private function assertAllOpen(Paper $paper): void
    {
        if ($paper->lines()->where('status', '!=', PaperLine::OPEN)->exists()) {
            throw new InvalidArgumentException('في هذا السند أوراق مسددة أو مرتجعة؛ ألغِ تسديدها أولاً.');
        }
    }

    protected function destroy(CompanyModel $record): void
    {
        /** @var Paper $record */
        $this->assertAllOpen($record);
        if ($record->journal_id && ($journal = Journal::find($record->journal_id))) {
            Ledger::delete($journal);
        }
        foreach ($record->lines()->get() as $line) {
            $line->delete();
        }
        $record->delete();
    }

    protected function savedLabel(CompanyModel $record): string
    {
        /** @var Paper $record */
        return Paper::KINDS[$record->kind].' رقم '.$record->serial_no;
    }

    public function render()
    {
        return view('livewire.entries.papers', [
            'kinds' => Paper::KINDS,
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
            'currencies' => Currency::orderBy('id')->get(['id', 'name']),
            'costCenters' => CostCenter::orderBy('id')->get(['id', 'name']),
            'total' => array_sum(array_map(fn ($r) => (float) ($r['amount'] ?: 0), $this->lines)),
            'statuses' => PaperLine::STATUSES,
        ]);
    }
}
