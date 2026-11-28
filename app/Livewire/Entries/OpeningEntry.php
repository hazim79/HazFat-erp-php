<?php

namespace App\Livewire\Entries;

use App\Models\Company\Journal;
use App\Support\CurrentCompany;
use Livewire\Attributes\Title;

/** قيد أرصدة بداية المدة: قيد مركب بتاريخ أول السنة تُدخل به الأرصدة الافتتاحية. */
#[Title('ادخال وتعديل قيد أرصدة بداية المدة')]
class OpeningEntry extends CompoundEntry
{
    protected function kind(): int
    {
        return Journal::OPENING;
    }

    protected function defaults(): array
    {
        $data = parent::defaults();
        if (app()->bound(CurrentCompany::class)) {
            $data['date'] = app(CurrentCompany::class)->fiscalYear().'-01-01';
        }
        $data['notes'] = 'أرصدة بداية المدة';

        return $data;
    }
}
