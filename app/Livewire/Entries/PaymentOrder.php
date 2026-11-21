<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use Livewire\Attributes\Title;

#[Title('ادخال وتعديل أمر دفع')]
class PaymentOrder extends OrderScreen
{
    protected function kind(): int
    {
        return Journal::ORDER_PAYMENT;
    }

    protected function cashIsDebit(): bool
    {
        return false;
    }
}
