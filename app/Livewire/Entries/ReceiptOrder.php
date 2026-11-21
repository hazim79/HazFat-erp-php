<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use Livewire\Attributes\Title;

#[Title('ادخال وتعديل أمر قبض')]
class ReceiptOrder extends OrderScreen
{
    protected function kind(): int
    {
        return Journal::ORDER_RECEIPT;
    }

    protected function cashIsDebit(): bool
    {
        return true;
    }
}
