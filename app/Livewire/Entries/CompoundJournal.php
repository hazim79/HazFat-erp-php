<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use Livewire\Attributes\Title;

/** اليومية المركبة: كل سطر قيد بسيط مستقل (مدين، دائن، مبلغ). */
#[Title('ادخال وتعديل يومية مركبة')]
class CompoundJournal extends JournalScreen
{
    protected function kind(): int
    {
        return Journal::COMPOUND_DAY;
    }

    protected function blankRow(): array
    {
        return ['debit_account_id' => '', 'credit_account_id' => '', 'amount' => '', 'notes' => ''];
    }

    protected function rules(): array
    {
        return $this->headerRules() + [
            'lines.*.debit_account_id' => 'nullable|integer',
            'lines.*.credit_account_id' => 'nullable|integer',
            'lines.*.amount' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:255',
        ];
    }

    /** الأسطر محفوظة أزواجاً متتالية (مدين ثم دائن). */
    protected function rowsFrom(Journal $journal): array
    {
        $rows = [];
        foreach ($journal->lines->chunk(2) as $pair) {
            $debit = $pair->first(fn ($l) => (float) $l->amount > 0);
            $credit = $pair->first(fn ($l) => (float) $l->amount < 0);
            $rows[] = ['debit_account_id' => $debit?->account_id, 'credit_account_id' => $credit?->account_id,
                'amount' => $debit ? (float) $debit->amount : '', 'notes' => (string) $debit?->notes];
        }

        return $rows;
    }

    protected function ledgerLines(array $data, array $rows): array
    {
        $out = [];
        foreach ($rows as $i => $row) {
            if (! $row['debit_account_id'] || ! $row['credit_account_id'] || ! (float) $row['amount']) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب المدين والدائن والمبلغ مطلوبة.');
            }
            if ((int) $row['debit_account_id'] === (int) $row['credit_account_id']) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب المدين هو الدائن نفسه.');
            }
            $out = array_merge($out, self::pair((int) $row['debit_account_id'], (int) $row['credit_account_id'],
                (float) $row['amount'], $row['notes'] ?? null));
        }

        return $out;
    }

    public function render()
    {
        return view('livewire.entries.compound-day', $this->viewData() + [
            'total' => array_sum(array_map(fn ($r) => (float) ($r['amount'] ?: 0), $this->lines)),
        ]);
    }
}
