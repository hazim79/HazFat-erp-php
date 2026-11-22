<?php

namespace App\Livewire\Settings;

use App\Models\Company\Account;
use App\Models\CompanyYear;
use App\Support\CurrentCompany;
use App\Support\Format;
use App\Support\Year\YearRotation;
use Livewire\Attributes\Title;
use Livewire\Component;

/** تدوير الميزانية (RotateForm): نقل البطاقات والأرصدة وبضاعة آخر المدة إلى السنة التالية. */
#[Title('تدوير الميزانية')]
class Rotate extends Component
{
    public array $o = [];

    public string $confirm = '';

    public ?array $result = null;

    public ?string $error = null;

    public function mount(): void
    {
        $this->o = YearRotation::defaults($this->year());
    }

    private function year(): CompanyYear
    {
        return app(CurrentCompany::class)->year;
    }

    private function target(): ?CompanyYear
    {
        $y = $this->year();

        return CompanyYear::where('company_id', $y->company_id)->where('fiscal_year', $y->fiscal_year + 1)->first();
    }

    public function run(YearRotation $rotation): void
    {
        abort_unless(auth()->user()->hasPermission('settings.rotate'), 403);
        $this->reset('result', 'error');
        $next = $this->year()->fiscal_year + 1;
        if (trim($this->confirm) !== (string) $next) {
            $this->error = "اكتب السنة الجديدة {$next} للتأكيد.";

            return;
        }
        $o = $this->o;
        foreach (['exclude_empty_accounts', 'exclude_empty_items', 'carry_papers', 'close_previous'] as $k) {
            $o[$k] = (bool) ($o[$k] ?? false);
        }
        try {
            $r = $rotation->run($this->year(), $o);
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $this->confirm = '';
        $this->result = [
            'year_id' => $r['year']->id, 'db' => $r['year']->db_name, 'created' => $r['created'],
            'rows' => array_filter([
                ['قاعدة السنة الجديدة', $r['year']->db_name.($r['created'] ? ' (أُنشئت ونُقلت إليها البطاقات)' : ' (موجودة: أُعيد توليد أرصدة البداية فقط)')],
                ['حسابات نُقلت أرصدتها', (string) $r['accounts']],
                ['بضاعة آخر المدة', Format::money($r['stock_value']).' في '.$r['invoices'].' مستند أرصدة بداية'],
                [$r['profit'] >= 0 ? 'ربح الدورة إلى الأرباح المدورة' : 'خسارة الدورة إلى الأرباح المدورة', Format::money(abs($r['profit']))],
                $r['papers'] ? ['أوراق قبض ودفع غير مسددة نُقلت', (string) $r['papers']] : null,
                $r['excluded_accounts'] ? ['حسابات فارغة استُبعدت', (string) $r['excluded_accounts']] : null,
                $r['excluded_items'] ? ['مواد بلا رصيد استُبعدت', (string) $r['excluded_items']] : null,
                $r['skipped_negative'] ? ['مواد رصيدها سالب لم تدخل أول المدة (راجعها)', (string) $r['skipped_negative']] : null,
            ]),
        ];
    }

    public function render(YearRotation $rotation)
    {
        $year = $this->year();

        return view('livewire.settings.rotate', [
            'year' => $year,
            'target' => $this->target(),
            'stale' => $rotation->staleSince($year),
            'bases' => YearRotation::PRICE_BASES,
            'accountNames' => Account::where('is_group', false)->orderBy('tree_code')->pluck('name', 'id'),
        ]);
    }
}
