<?php

namespace App\Livewire\Entries;

use App\Livewire\Cards\CardComponent;
use App\Models\Company\Account;
use App\Models\Company\CompanyModel;
use App\Models\Company\CostCenter;
use App\Models\Company\Currency;
use App\Models\Company\Journal;
use App\Models\Company\UserSetting;
use App\Support\Accounting\Ledger;
use App\Support\CurrentCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * أساس شاشات الحركات المحاسبية: كل شاشة نوع قيد (Journal::kind) بمسلسل خاص،
 * وتتنقل بين قيود نوعها بـ PgUp/PgDn، وتحفظ بـ F5 عبر محرك القيود.
 * تبني كل شاشة أسطر القيد من حقولها في ledgerLines().
 */
abstract class JournalScreen extends CardComponent
{
    /** آخر سند محفوظ (تطبعه F3 بعد الانتقال لسند جديد). */
    public ?int $lastSavedId = null;

    /** أسطر الشبكة (للشاشات متعددة الأسطر). */
    public array $lines = [];

    abstract protected function kind(): int;

    /** @return array<int, array<string, mixed>> أسطر القيد بالإشارة (+ مدين / − دائن) */
    abstract protected function ledgerLines(array $data, array $rows): array;

    /** سطر فارغ في الشبكة. */
    protected function blankRow(): array
    {
        return [];
    }

    /** يعيد الشبكة من أسطر قيد محفوظ. */
    protected function rowsFrom(Journal $journal): array
    {
        return [];
    }

    /** عدد الأسطر الفارغة الظاهرة دائماً في آخر الشبكة. */
    protected function minRows(): int
    {
        return 5;
    }

    protected function model(): string
    {
        return Journal::class;
    }

    protected function query(): Builder
    {
        return Journal::query()->where('kind', $this->kind());
    }

    protected function orderColumn(): string
    {
        return 'serial_no';
    }

    protected function searchColumns(): array
    {
        return ['doc_no', 'notes', 'person_name'];
    }

    /** الحقول المشتركة لرأس القيد. */
    protected function headerDefaults(): array
    {
        $local = Currency::where('is_local', true)->first();

        return [
            'serial_no' => null, 'doc_no' => null, 'date' => self::defaultDate(),
            'currency_id' => $local?->id ?? 1, 'rate' => 1, 'cost_center_id' => $this->userDefault('default_cost_center_id'),
            'notes' => null,
        ];
    }

    protected function defaults(): array
    {
        return $this->headerDefaults();
    }

    protected function headerRules(): array
    {
        return [
            'form.doc_no' => 'nullable|string|max:30',
            'form.date' => 'required|date',
            'form.currency_id' => 'required|integer|exists:company.currencies,id',
            'form.rate' => 'required|numeric|gt:0',
            'form.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
            'form.notes' => 'nullable|string|max:255',
        ];
    }

    protected function rules(): array
    {
        return $this->headerRules();
    }

    protected function attributes(): array
    {
        return [
            'form.date' => 'التاريخ', 'form.currency_id' => 'العملة', 'form.rate' => 'سعر التعادل',
            'form.cost_center_id' => 'المشروع', 'form.notes' => 'البيان', 'form.doc_no' => 'رقم الوثيقة',
            'form.account_id' => 'الحساب', 'form.cash_account_id' => 'الصندوق', 'form.amount' => 'المبلغ',
            'form.debit_account_id' => 'الحساب المدين', 'form.credit_account_id' => 'الحساب الدائن',
        ];
    }

    public static function defaultDate(): string
    {
        $today = now();
        if (! app()->bound(CurrentCompany::class)) {
            return $today->toDateString();
        }
        $year = app(CurrentCompany::class)->fiscalYear();

        return $today->year === $year ? $today->toDateString() : ($today->year > $year ? "{$year}-12-31" : "{$year}-01-01");
    }

    protected function userDefault(string $field): mixed
    {
        return Auth::id() ? UserSetting::find(Auth::id())?->{$field} : null;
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
        /** @var Journal $record */
        $data = parent::toForm($record);
        $data['date'] = $record->date?->toDateString();
        $data['rate'] = (float) $record->rate;

        return $data;
    }

    protected function afterLoad(CompanyModel $record): void
    {
        /** @var Journal $record */
        $this->lines = $this->rowsFrom($record->load('lines'));
        $this->padRows();
    }

    public function addRow(): void
    {
        $this->lines[] = $this->blankRow();
    }

    public function removeRow(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
        $this->padRows();
    }

    protected function padRows(): void
    {
        if ($this->blankRow() === []) {
            return;
        }
        $filled = count(array_filter($this->lines, fn ($row) => ! $this->isBlank($row)));
        while (count($this->lines) < max($this->minRows(), $filled + 1)) {
            $this->lines[] = $this->blankRow();
        }
    }

    protected function isBlank(array $row): bool
    {
        foreach ($row as $value) {
            if ($value !== null && $value !== '' && $value !== 0 && $value !== '0') {
                return false;
            }
        }

        return true;
    }

    /** الأسطر المعبأة فقط، والفارغ منها null. */
    protected function filledRows(): array
    {
        $rows = array_values(array_filter($this->lines, fn ($row) => ! $this->isBlank($row)));

        return self::emptyToNull($rows);
    }

    /** عند تغيير العملة يُقترح سعرها من بطاقتها. */
    public function updatedFormCurrencyId($value): void
    {
        $rate = Currency::whereKey((int) $value)->value('rate');
        if ($rate) {
            $this->form['rate'] = (float) $rate;
        }
    }

    public function updatedLines(): void
    {
        $this->padRows();
    }

    protected function persist(CompanyModel $record, array $data): void
    {
        /** @var Journal $record */
        $rows = $this->filledRows();
        $lines = $this->ledgerLines($data, $rows);

        $header = array_intersect_key($data, array_flip(['doc_no', 'date', 'currency_id', 'rate', 'cost_center_id', 'notes',
            'account_id', 'cash_account_id', 'person_name', 'cheque_no']));
        $record->fill($header);
        $record->kind = $this->kind();
        $record->amount = $this->headerAmount($data, $lines);

        Ledger::post($record, $lines);
    }

    /** مبلغ السند المعروض في الكشوفات: مجموع الجانب المدين. */
    protected function headerAmount(array $data, array $lines): float
    {
        return array_sum(array_map(fn ($l) => max(0, (float) $l['amount']), $lines));
    }

    protected function afterSave(CompanyModel $record): void
    {
        $this->lastSavedId = $record->getKey();
        $this->message .= ' — F3 للطباعة';
    }

    protected function destroy(CompanyModel $record): void
    {
        /** @var Journal $record */
        Ledger::delete($record);
    }

    protected function savedLabel(CompanyModel $record): string
    {
        /** @var Journal $record */
        return Journal::kindName((int) $record->kind).' رقم '.$record->serial_no;
    }

    public function find(): void
    {
        $term = trim($this->search);
        if ($term !== '' && ctype_digit($term)) {
            $id = $this->query()->where('serial_no', (int) $term)->value('id');
            $id ? $this->load((int) $id) : ($this->error = "لا يوجد سند بالرقم {$term}");

            return;
        }
        parent::find();
    }

    protected static function pair(int $debit, int $credit, float $amount, ?string $notes = null, mixed $costCenter = null): array
    {
        return Ledger::pair($debit, $credit, $amount, $notes, $costCenter);
    }

    /** بيانات مشتركة للعرض: الحسابات الفرعية للاختيار، والعملات، والمشاريع. */
    protected function viewData(): array
    {
        $leafs = Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id');

        return [
            'kindName' => Journal::kindName($this->kind()),
            'printUrl' => ($id = $this->recordId ?: $this->lastSavedId) ? route('print.journal', ['id' => $id]) : '',
            'accountNames' => $leafs,
            'currencies' => Currency::orderBy('id')->get(['id', 'name']),
            'costCenters' => CostCenter::orderBy('id')->get(['id', 'name']),
        ];
    }

    protected function balanceOf(mixed $accountId): ?float
    {
        return $accountId ? (float) Account::whereKey((int) $accountId)->value('balance') : null;
    }
}
