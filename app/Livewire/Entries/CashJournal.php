<?php

namespace App\Livewire\Entries;

use App\Models\Company\CompanyModel;
use App\Models\Company\Journal;
use Livewire\Attributes\Title;

/** يومية الصندوق: صندوق واحد في الرأس، وكل سطر حساب بمبلغ مقبوض أو مدفوع. */
#[Title('ادخال وتعديل يومية صندوق')]
class CashJournal extends JournalScreen
{
    protected function kind(): int
    {
        return Journal::CASH_DAY;
    }

    protected function defaults(): array
    {
        return $this->headerDefaults() + ['cash_account_id' => $this->userDefault('default_cash_account_id')];
    }

    protected function blankRow(): array
    {
        return ['account_id' => '', 'receipt' => '', 'payment' => '', 'notes' => ''];
    }

    protected function rules(): array
    {
        return $this->headerRules() + [
            'form.cash_account_id' => 'required|integer',
            'lines.*.account_id' => 'nullable|integer',
            'lines.*.receipt' => 'nullable|numeric|min:0',
            'lines.*.payment' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:255',
        ];
    }

    /** كل سطر في الصندوق سطران: الحساب ومقابله الصندوق. */
    protected function rowsFrom(Journal $journal): array
    {
        return $journal->lines->where('account_id', '!=', $journal->cash_account_id)->values()->map(fn ($l) => [
            'account_id' => $l->account_id,
            'receipt' => (float) $l->amount < 0 ? -(float) $l->amount : '',
            'payment' => (float) $l->amount > 0 ? (float) $l->amount : '',
            'notes' => (string) $l->notes,
        ])->all();
    }

    protected function ledgerLines(array $data, array $rows): array
    {
        $cash = (int) $data['cash_account_id'];
        $out = [];
        foreach ($rows as $i => $row) {
            if (! $row['account_id']) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب مطلوب.');
            }
            if ((int) $row['account_id'] === $cash) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب هو الصندوق نفسه.');
            }
            $receipt = (float) ($row['receipt'] ?? 0);
            $payment = (float) ($row['payment'] ?? 0);
            if ($receipt > 0 && $payment > 0) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': مقبوض أو مدفوع لا الاثنين معاً.');
            }
            $out = array_merge($out, $receipt > 0
                ? self::pair($cash, (int) $row['account_id'], $receipt, $row['notes'] ?? null)
                : self::pair((int) $row['account_id'], $cash, $payment, $row['notes'] ?? null));
        }

        return $out;
    }

    public function render()
    {
        $receipts = array_sum(array_map(fn ($r) => (float) ($r['receipt'] ?: 0), $this->lines));
        $payments = array_sum(array_map(fn ($r) => (float) ($r['payment'] ?: 0), $this->lines));

        return view('livewire.entries.cash', $this->viewData() + [
            'totalReceipts' => $receipts, 'totalPayments' => $payments,
            'cashBalance' => $this->balanceOf($this->form['cash_account_id'] ?? null),
        ]);
    }
}
