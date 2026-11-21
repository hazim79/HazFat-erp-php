<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;

/**
 * أوامر القبض والدفع والصرف: صندوق في الرأس واسم المستلم/الدافع،
 * وأسطر حسابات بمبالغ (أمر القبض: الحسابات دائنة، الدفع والصرف: مدينة).
 */
abstract class OrderScreen extends JournalScreen
{
    abstract protected function cashIsDebit(): bool;

    protected function defaults(): array
    {
        return $this->headerDefaults() + ['cash_account_id' => $this->userDefault('default_cash_account_id'), 'person_name' => null];
    }

    protected function blankRow(): array
    {
        return ['account_id' => '', 'amount' => '', 'notes' => '', 'cost_center_id' => ''];
    }

    protected function rules(): array
    {
        return $this->headerRules() + [
            'form.cash_account_id' => 'required|integer',
            'form.person_name' => 'nullable|string|max:100',
            'lines.*.account_id' => 'nullable|integer',
            'lines.*.amount' => 'nullable|numeric|min:0',
            'lines.*.notes' => 'nullable|string|max:255',
            'lines.*.cost_center_id' => 'nullable|integer|exists:company.cost_centers,id',
        ];
    }

    protected function rowsFrom(Journal $journal): array
    {
        return $journal->lines->where('account_id', '!=', $journal->cash_account_id)->values()->map(fn ($l) => [
            'account_id' => $l->account_id,
            'amount' => abs((float) $l->amount),
            'notes' => (string) $l->notes,
            'cost_center_id' => $l->cost_center_id === $journal->cost_center_id ? '' : (string) $l->cost_center_id,
        ])->all();
    }

    protected function ledgerLines(array $data, array $rows): array
    {
        $cash = (int) $data['cash_account_id'];
        $out = [];
        foreach ($rows as $i => $row) {
            if (! $row['account_id'] || ! (float) $row['amount']) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب والمبلغ مطلوبان.');
            }
            if ((int) $row['account_id'] === $cash) {
                throw new \InvalidArgumentException('السطر '.($i + 1).': الحساب هو الصندوق نفسه.');
            }
            $account = (int) $row['account_id'];
            $amount = (float) $row['amount'];
            $cc = $row['cost_center_id'] ?? null;
            $out = array_merge($out, $this->cashIsDebit()
                ? self::pair($cash, $account, $amount, $row['notes'] ?? null, $cc)
                : self::pair($account, $cash, $amount, $row['notes'] ?? null, $cc));
        }

        return $out;
    }

    public function render()
    {
        return view('livewire.entries.order', $this->viewData() + [
            'isReceipt' => $this->cashIsDebit(),
            'total' => array_sum(array_map(fn ($r) => (float) ($r['amount'] ?: 0), $this->lines)),
            'cashBalance' => $this->balanceOf($this->form['cash_account_id'] ?? null),
        ]);
    }
}
