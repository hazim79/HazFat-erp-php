<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use Livewire\Attributes\Title;

/** سند القيد المركب: أسطر مدينة ودائنة، ولا يُحفظ إلا متوازناً. */
#[Title('ادخال وتعديل سند قيد مركب')]
class CompoundEntry extends JournalScreen
{
    protected function kind(): int
    {
        return Journal::COMPOUND;
    }

    protected function blankRow(): array
    {
        return ['account_id' => '', 'debit' => '', 'credit' => '', 'notes' => '', 'cost_center_id' => ''];
    }

    protected function rowsFrom(Journal $journal): array
    {
        return $journal->lines->map(fn ($l) => [
            'account_id' => $l->account_id,
            'debit' => (float) $l->amount > 0 ? (float) $l->amount : '',
            'credit' => (float) $l->amount < 0 ? -(float) $l->amount : '',
            'notes' => $l->notes === $journal->notes ? '' : (string) $l->notes,
            'cost_center_id' => $l->cost_center_id === $journal->cost_center_id ? '' : (string) $l->cost_center_id,
        ])->all();
    }

    protected function rules(): array
    {
        return $this->headerRules() + [
            'lines.*.account_id' => 'nullable|integer',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:255',
            'lines.*.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
        ];
    }

    protected function ledgerLines(array $data, array $rows): array
    {
        $out = [];
        foreach ($rows as $i => $row) {
            $amount = (float) ($row['debit'] ?? 0) - (float) ($row['credit'] ?? 0);
            if (! $row['account_id']) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب مطلوب.');
            }
            if ((float) ($row['debit'] ?? 0) > 0 && (float) ($row['credit'] ?? 0) > 0) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': يكون السطر مديناً أو دائناً لا الاثنين معاً.');
            }
            $out[] = ['account_id' => (int) $row['account_id'], 'amount' => $amount, 'notes' => $row['notes'] ?? null,
                'cost_center_id' => $row['cost_center_id'] ?? null];
        }

        return $out;
    }

    public function render()
    {
        $debit = array_sum(array_map(fn ($r) => (float) ($r['debit'] ?: 0), $this->lines));
        $credit = array_sum(array_map(fn ($r) => (float) ($r['credit'] ?: 0), $this->lines));

        return view('livewire.entries.compound', $this->viewData() + [
            'totalDebit' => $debit, 'totalCredit' => $credit, 'difference' => $debit - $credit,
        ]);
    }
}
