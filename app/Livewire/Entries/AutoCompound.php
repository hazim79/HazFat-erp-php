<?php

namespace App\Livewire\Entries;

use App\Models\Company\Account;
use App\Models\Company\Journal;
use App\Support\Accounting\Ledger;
use InvalidArgumentException;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * توليد قيد مركب آلي: يُنقل رصيد كل الحسابات الفرعية تحت حساب رئيسي إلى حساب واحد
 * (مثل إقفال المصاريف في حساب الأرباح والخسائر). يُحفظ سند قيد مركب ثم يُفتح للمراجعة.
 */
#[Title('توليد قيد مركب آلي')]
class AutoCompound extends Component
{
    public string $groupId = '';

    public string $targetId = '';

    public string $date = '';

    public string $notes = '';

    public ?string $error = null;

    public function mount(): void
    {
        $this->date = JournalScreen::defaultDate();
    }

    /** @return array<int, array{id:int, name:string, balance:float}> */
    private function sources(): array
    {
        $group = $this->groupId !== '' ? Account::find((int) $this->groupId) : null;
        if (! $group) {
            return [];
        }

        return Account::where('is_group', false)
            ->where('tree_code', 'like', $group->tree_code.'.%')
            ->where('id', '!=', (int) $this->targetId)
            ->where('balance', '!=', 0)
            ->orderBy('tree_code')
            ->get(['id', 'name', 'balance'])
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'balance' => (float) $a->balance])
            ->all();
    }

    public function generate(): void
    {
        $this->error = null;
        $this->validate([
            'groupId' => 'required|integer|exists:company.accounts,id',
            'targetId' => 'required|integer|exists:company.accounts,id',
            'date' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ], [], ['groupId' => 'الحساب الرئيسي', 'targetId' => 'الحساب المقابل', 'date' => 'التاريخ']);

        $sources = $this->sources();
        if (! $sources) {
            $this->error = 'لا توجد حسابات فرعية ذات رصيد تحت هذا الحساب.';

            return;
        }

        $target = (int) $this->targetId;
        $notes = $this->notes ?: 'نقل أرصدة '.Account::find((int) $this->groupId)->name;
        $lines = [];
        $total = 0.0;
        foreach ($sources as $s) {
            $lines[] = ['account_id' => $s['id'], 'contra_account_id' => $target, 'amount' => -$s['balance'], 'notes' => $notes];
            $total += $s['balance'];
        }
        if (round($total, 4) != 0.0) {
            $lines[] = ['account_id' => $target, 'amount' => $total, 'notes' => $notes];
        }

        try {
            $journal = Ledger::post(new Journal([
                'kind' => Journal::COMPOUND, 'date' => $this->date, 'notes' => $notes,
                'amount' => array_sum(array_map(fn ($l) => max(0, $l['amount']), $lines)),
                'source_type' => 'auto',
            ]), $lines);
        } catch (InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $this->redirectRoute('entries.compound', ['id' => $journal->id], navigate: false);
    }

    public function render()
    {
        $accounts = Account::orderBy('tree_code')->get(['id', 'name', 'is_group']);

        return view('livewire.entries.auto-compound', [
            'groups' => $accounts->where('is_group', true),
            'accountNames' => $accounts->where('is_group', false)->pluck('name', 'id'),
            'sources' => $this->sources(),
        ]);
    }
}
