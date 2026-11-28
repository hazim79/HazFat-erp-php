<?php

namespace App\Livewire\Entries;

use App\Models\Company\CompanyModel;
use App\Models\Company\Journal;
use Livewire\Attributes\Title;

/** القيد البسيط: حساب مدين وحساب دائن بمبلغ واحد. */
#[Title('ادخال وتعديل قيد بسيط')]
class SimpleEntry extends JournalScreen
{
    protected function kind(): int
    {
        return Journal::SIMPLE;
    }

    protected function defaults(): array
    {
        return $this->headerDefaults() + ['debit_account_id' => null, 'credit_account_id' => null, 'amount' => null];
    }

    protected function rules(): array
    {
        return $this->headerRules() + [
            'form.debit_account_id' => 'required|integer',
            'form.credit_account_id' => 'required|integer|different:form.debit_account_id',
            'form.amount' => 'required|numeric|gt:0',
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        /** @var Journal $record */
        $data = parent::toForm($record);
        $debit = $record->lines->first(fn ($l) => (float) $l->amount > 0);
        $credit = $record->lines->first(fn ($l) => (float) $l->amount < 0);
        $data['debit_account_id'] = $debit?->account_id;
        $data['credit_account_id'] = $credit?->account_id;
        $data['amount'] = $debit ? (float) $debit->amount : null;

        return $data;
    }

    protected function ledgerLines(array $data, array $rows): array
    {
        return self::pair((int) $data['debit_account_id'], (int) $data['credit_account_id'], (float) $data['amount']);
    }

    public function render()
    {
        return view('livewire.entries.simple', $this->viewData() + [
            'debitBalance' => $this->balanceOf($this->form['debit_account_id'] ?? null),
            'creditBalance' => $this->balanceOf($this->form['credit_account_id'] ?? null),
        ]);
    }
}
