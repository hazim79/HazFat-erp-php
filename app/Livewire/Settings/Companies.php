<?php

namespace App\Livewire\Settings;

use App\Models\Company;
use App\Models\CompanyYear;
use App\Support\CompanyDatabase;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * دليل الشركات (يحاكي "ادخال وتعديل بطاقة شركة" في النظام المرجعي). لمدير النظام فقط.
 * السنة الجديدة هنا تُنشأ فارغة من القالب؛ نقل الأرصدة من سنة سابقة يتم بتدوير الميزانية (المرحلة 8).
 */
#[Title('ادخال وتعديل بطاقة شركة')]
class Companies extends Component
{
    public ?int $selectedId = null;

    public ?int $companyId = null;

    public string $companyName = '';

    public string $notes = '';

    public ?int $newYear = null;

    public ?string $message = null;

    public function mount(): void
    {
        abort_unless(auth()->user()->is_system_admin, 403, 'هذه الشاشة لمدير النظام.');
        $this->select(Company::orderBy('id')->value('id'));
    }

    public function select(?int $id): void
    {
        $company = $id ? Company::find($id) : null;
        $this->selectedId = $company?->id;
        $this->companyId = $company?->id ?? Company::nextId();
        $this->companyName = $company?->name ?? '';
        $this->notes = $company?->notes ?? '';
        $this->newYear = $company ? ((int) $company->years()->max('fiscal_year') + 1) : (int) now()->year;
        $this->resetErrorBag();
    }

    public function newCompany(): void
    {
        $this->select(null);
        $this->message = null;
    }

    public function save(CompanyDatabase $databases): void
    {
        $this->validate([
            'companyId' => ['required', 'integer', 'min:1', 'max:99',
                Rule::unique('companies', 'id')->ignore($this->selectedId)],
            'companyName' => 'required|string|max:100',
            'notes' => 'nullable|string|max:255',
            'newYear' => 'required|integer|min:2000|max:2999',
        ], [], ['companyId' => 'رقم الشركة', 'companyName' => 'اسم الشركة', 'newYear' => 'السنة']);

        if ($this->selectedId) {
            Company::whereKey($this->selectedId)->update(['name' => $this->companyName, 'notes' => $this->notes ?: null]);
            $this->message = 'تم حفظ بطاقة الشركة.';

            return;
        }

        $company = Company::create(['id' => $this->companyId, 'name' => $this->companyName, 'notes' => $this->notes ?: null]);
        $this->createYear($databases, $company, $this->newYear);
        $this->select($company->id);
    }

    public function addYear(CompanyDatabase $databases): void
    {
        $company = Company::findOrFail($this->selectedId);
        $this->validate(['newYear' => [
            'required', 'integer', 'min:2000', 'max:2999',
            Rule::unique('company_years', 'fiscal_year')->where('company_id', $company->id),
        ]], [], ['newYear' => 'السنة']);

        $this->createYear($databases, $company, $this->newYear);
        $this->select($company->id);
    }

    private function createYear(CompanyDatabase $databases, Company $company, int $fiscalYear): void
    {
        $year = CompanyYear::create(['company_id' => $company->id, 'fiscal_year' => $fiscalYear]);

        try {
            $databases->create($year);
        } catch (\Throwable $e) {
            $databases->drop($year->db_name);
            $year->delete();
            throw $e;
        } finally {
            // إعادة فتح قاعدة السنة الحالية للمستخدم
            $databases->connect(CompanyYear::find(session('company_year_id'))->db_name);
        }

        $this->message = "أُنشئت قاعدة {$year->db_name} بدليل الحسابات الافتراضي.";
    }

    public function render()
    {
        return view('livewire.settings.companies', [
            'companies' => Company::with('years')->orderBy('id')->get(),
        ]);
    }
}
