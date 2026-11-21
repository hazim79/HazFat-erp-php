<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use Livewire\Attributes\Title;

#[Title('ادخال وتعديل أمر صرف')]
class SpendOrder extends OrderScreen
{
    protected function kind(): int
    {
        return Journal::ORDER_SPEND;
    }

    protected function cashIsDebit(): bool
    {
        return false;
    }
}
