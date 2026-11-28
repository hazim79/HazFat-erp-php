<?php

namespace App\Livewire\Entries;

use App\Models\Company\CompanyModel;
use App\Models\Company\Currency;
use App\Models\Company\Journal;
use App\Support\Tafqeet;
use Livewire\Attributes\Title;

/** إيصال القبض: يُقبض مبلغ من حساب إلى الصندوق، مع التفقيط واسم الدافع. */
#[Title('ادخال وتعديل إيصال قبض')]
class ReceiptVoucher extends JournalScreen
{
    protected function kind(): int
    {
        return Journal::RECEIPT;
    }

    /** إيصال القبض: الصندوق مدين. إيصال الدفع: الحساب مدين. */
    protected function cashIsDebit(): bool
    {
        return true;
    }

    protected function defaults(): array
    {
        return $this->headerDefaults() + [
            'cash_account_id' => $this->userDefault('default_cash_account_id'), 'account_id' => null, 'amount' => null,
            'person_name' => null, 'cheque_no' => null,
        ];
    }

    protected function rules(): array
    {
        return $this->headerRules() + [
            'form.cash_account_id' => 'required|integer',
            'form.account_id' => 'required|integer|different:form.cash_account_id',
            'form.amount' => 'required|numeric|gt:0',
            'form.person_name' => 'nullable|string|max:100',
            'form.cheque_no' => 'nullable|string|max:30',
        ];
    }

    protected function toForm(CompanyModel $record): array
    {
        /** @var Journal $record */
        $data = parent::toForm($record);
        $data['amount'] = (float) $record->amount;

        return $data;
    }

    protected function ledgerLines(array $data, array $rows): array
    {
        $cash = (int) $data['cash_account_id'];
        $account = (int) $data['account_id'];

        return $this->cashIsDebit()
            ? self::pair($cash, $account, (float) $data['amount'])
            : self::pair($account, $cash, (float) $data['amount']);
    }

    public function render()
    {
        $currency = Currency::find((int) ($this->form['currency_id'] ?? 0));
        $amount = (float) ($this->form['amount'] ?: 0);

        return view('livewire.entries.voucher', $this->viewData() + [
            'isReceipt' => $this->cashIsDebit(),
            'words' => $amount > 0 ? Tafqeet::words($amount, $currency) : '',
            'accountBalance' => $this->balanceOf($this->form['account_id'] ?? null),
            'cashBalance' => $this->balanceOf($this->form['cash_account_id'] ?? null),
        ]);
    }
}
