<?php

namespace App\Livewire\Settings;

use App\Livewire\Entries\JournalScreen;
use App\Models\Company\Account;
use App\Models\Company\Currency;
use App\Models\Company\Journal;
use App\Models\Company\Setting;
use App\Reports\Accounts\FinalAccounts;
use App\Support\Accounting\Ledger;
use App\Support\CurrentCompany;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * توزيع الأرباح على الشركاء (Allotment في النظام المرجعي): صافي ربح الفترة يوزَّع بالنسب على حسابات جاري الشركاء،
 * بقيد (نوع 16): من ح توزيع الربح إلى ح جاري كل شريك. وفي الخسارة يُعكس القيد.
 */
#[Title('توزيع الأرباح')]
class ProfitDistribution extends Component
{
    #[\Livewire\Attributes\Locked]
    public ?int $journalId = null;

    public ?string $from = null;

    public ?string $to = null;

    public ?string $date = null;

    public ?float $net = null;

    public mixed $distributionAccount = null;

    /** @var list<array{capital_account_id:mixed, current_account_id:mixed, percent:mixed, value:mixed}> */
    public array $lines = [];

    public ?string $message = null;

    public ?string $error = null;

    public function mount(?int $id = null): void
    {
        $year = app(CurrentCompany::class)->year;
        $cfg = Setting::get('profit_distribution', []);
        $this->from = $year->start_date->toDateString();
        $this->to = JournalScreen::defaultDate();
        $this->date = $this->to;
        $this->distributionAccount = $cfg['distribution_account_id'] ?? Setting::get('retained_earnings_account_id');
        $this->lines = array_map(fn ($l) => $l + ['value' => null], $cfg['lines'] ?? []);

        if ($id && ($journal = Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->with('lines')->find($id))) {
            $this->journalId = $journal->id;
            $this->date = $journal->date->toDateString();
            [$this->from, $this->to] = array_pad(explode('|', (string) $journal->doc_no), 2, null);
            $debit = $journal->lines->firstWhere(fn ($l) => (float) $l->amount_local > 0) ?? $journal->lines->first();
            $sign = (float) $debit->amount_local >= 0 ? 1 : -1;
            $this->distributionAccount = $debit->account_id;
            $this->net = round($journal->lines->where('account_id', $debit->account_id)->sum('amount_local') * $sign, 4);
            $byCurrent = collect($this->lines)->keyBy(fn ($l) => (int) $l['current_account_id']);
            $this->lines = $journal->lines->where('account_id', '!=', $debit->account_id)->values()->map(fn ($l) => [
                'capital_account_id' => $byCurrent[$l->account_id]['capital_account_id'] ?? null,
                'current_account_id' => $l->account_id,
                'percent' => $byCurrent[$l->account_id]['percent'] ?? null,
                'value' => round(-(float) $l->amount_local * $sign, 4),
            ])->all();
        }
        $this->pad();
    }

    private function pad(): void
    {
        $filled = count(array_filter($this->lines, fn ($l) => $l['capital_account_id'] || $l['current_account_id']));
        while (count($this->lines) < max(4, $filled + 1)) {
            $this->lines[] = ['capital_account_id' => null, 'current_account_id' => null, 'percent' => null, 'value' => null];
        }
    }

    public function updatedLines(): void
    {
        $this->pad();
    }

    public function compute(): void
    {
        $this->reset('message', 'error');
        if (! $this->to || ($this->from && $this->from > $this->to)) {
            $this->error = 'حدد الفترة.';

            return;
        }
        $this->net = FinalAccounts::netProfit($this->from ?: null, $this->to);
        $this->spread();
    }

    /** النسب حسب أرصدة رؤوس أموال الشركاء. */
    public function byCapital(): void
    {
        $balances = [];
        foreach ($this->lines as $i => $l) {
            if ($l['capital_account_id']) {
                $balances[$i] = abs((float) Account::whereKey((int) $l['capital_account_id'])->value('balance'));
            }
        }
        $total = array_sum($balances);
        if ($total <= 0) {
            $this->error = 'لا توجد أرصدة لرؤوس الأموال.';

            return;
        }
        foreach ($balances as $i => $b) {
            $this->lines[$i]['percent'] = round($b * 100 / $total, 4);
        }
        $this->spread();
    }

    /** قيمة كل شريك = الصافي × نسبته، ويُضاف فرق التقريب إلى آخر شريك. */
    private function spread(): void
    {
        if ($this->net === null) {
            return;
        }
        $decimals = (int) (Currency::where('is_local', true)->value('decimals') ?? 0);
        $last = null;
        $sum = 0.0;
        $percent = 0.0;
        foreach ($this->lines as $i => $l) {
            if (! $l['current_account_id'] || ! (float) $l['percent']) {
                $this->lines[$i]['value'] = null;

                continue;
            }
            $this->lines[$i]['value'] = round($this->net * (float) $l['percent'] / 100, $decimals);
            $sum += $this->lines[$i]['value'];
            $percent += (float) $l['percent'];
            $last = $i;
        }
        if ($last !== null && abs($percent - 100) < 0.01) {
            $this->lines[$last]['value'] = round($this->lines[$last]['value'] + $this->net - $sum, $decimals);
        }
    }

    public function save(): void
    {
        abort_unless(auth()->user()->hasPermission('settings.profit_distribution'), 403);
        $this->reset('message', 'error');
        $rows = array_values(array_filter($this->lines, fn ($l) => $l['current_account_id'] && (float) $l['value'] != 0.0));
        if (! $this->distributionAccount || ! $rows) {
            $this->error = 'حدد ح توزيع الربح وحسابات جاري الشركاء وقيمهم.';

            return;
        }
        $percent = array_sum(array_map(fn ($l) => (float) $l['percent'], $rows));
        if ($percent > 100.01) {
            $this->error = 'مجموع النسب أكبر من 100%.';

            return;
        }
        $total = array_sum(array_map(fn ($l) => (float) $l['value'], $rows));
        $lines = [['account_id' => (int) $this->distributionAccount, 'amount' => $total, 'notes' => 'توزيع صافي الربح']];
        foreach ($rows as $l) {
            $lines[] = ['account_id' => (int) $l['current_account_id'], 'contra_account_id' => (int) $this->distributionAccount,
                'amount' => -(float) $l['value'], 'notes' => 'حصة الشريك من الأرباح ('.(float) $l['percent'].'%)'];
        }

        try {
            $journal = $this->journalId ? Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->findOrFail($this->journalId) : new Journal(['kind' => Journal::PROFIT_DISTRIBUTION]);
            $journal->fill([
                'date' => $this->date, 'doc_no' => $this->from.'|'.$this->to, 'currency_id' => Currency::local()->id, 'rate' => 1,
                'amount' => abs($total), 'notes' => 'توزيع أرباح الفترة من '.$this->from.' إلى '.$this->to,
            ]);
            Ledger::post($journal, $lines);
        } catch (\InvalidArgumentException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->journalId = $journal->id;
        Setting::put('profit_distribution', [
            'distribution_account_id' => (int) $this->distributionAccount,
            'lines' => array_values(array_map(fn ($l) => ['capital_account_id' => $l['capital_account_id'] ? (int) $l['capital_account_id'] : null,
                'current_account_id' => (int) $l['current_account_id'], 'percent' => (float) $l['percent']], $rows)),
        ]);
        $this->message = 'حُفظ '.Journal::kindName(Journal::PROFIT_DISTRIBUTION).' رقم '.$journal->serial_no.'.';
    }

    public function delete(): void
    {
        abort_unless(auth()->user()->hasPermission('settings.profit_distribution'), 403);
        if ($this->journalId && ($journal = Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->find($this->journalId))) {
            try {
                Ledger::delete($journal);
            } catch (\InvalidArgumentException $e) {
                $this->error = $e->getMessage();

                return;
            }
        }
        $this->redirectRoute('settings.profit_distribution');
    }

    public function render()
    {
        $names = Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id');
        $balances = Account::whereIn('id', collect($this->lines)->flatMap(fn ($l) => [$l['capital_account_id'], $l['current_account_id']])->filter()->map(fn ($v) => (int) $v))
            ->pluck('balance', 'id');

        return view('livewire.settings.profit-distribution', [
            'accountNames' => $names,
            'balances' => $balances,
            'previous' => Journal::where('kind', Journal::PROFIT_DISTRIBUTION)->orderByDesc('date')->orderByDesc('id')->limit(20)->get(['id', 'serial_no', 'date', 'amount', 'notes']),
            'totalPercent' => array_sum(array_map(fn ($l) => (float) $l['percent'], $this->lines)),
            'totalValue' => array_sum(array_map(fn ($l) => (float) $l['value'], $this->lines)),
        ]);
    }
}
