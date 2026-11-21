<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use Livewire\Attributes\Title;

/** إيصال الدفع: يُدفع مبلغ من الصندوق إلى حساب. */
#[Title('ادخال وتعديل إيصال دفع')]
class PaymentVoucher extends ReceiptVoucher
{
    protected function kind(): int
    {
        return Journal::PAYMENT;
    }

    protected function cashIsDebit(): bool
    {
        return false;
    }
}
