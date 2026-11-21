<?php

namespace App\Livewire\Auth;

use App\Models\Company;
use App\Models\CompanyYear;
use App\Models\User;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** التشغيل الأول: مدير النظام والشركة الأولى. لا تعمل إلا إذا لم يوجد أي مستخدم. */
#[Layout('layouts.guest')]
#[Title('التشغيل الأول')]
class Setup extends Component
{
    public string $name = 'مدير النظام';

    public string $username = 'admin';

    public string $password = '';

    public string $password_confirmation = '';

    public int $companyId = 1;

    public string $companyName = '';

    public int $fiscalYear;

    public function mount()
    {
        if (User::query()->exists()) {
            return $this->redirectRoute('login');
        }
        $this->fiscalYear = (int) now()->year;
    }

    public function save(CompanyDatabase $databases)
    {
        abort_if(User::query()->exists(), 403);

        $this->validate([
            'name' => 'required|string|max:100',
            'username' => 'required|string|max:60|alpha_dash',
            'password' => 'required|string|min:8|confirmed',
            'companyId' => 'required|integer|min:1|max:99',
            'companyName' => 'required|string|max:100',
            'fiscalYear' => 'required|integer|min:2000|max:2999',
        ], [], [
            'name' => 'الاسم', 'username' => 'اسم المستخدم', 'password' => 'كلمة السر',
            'companyId' => 'رقم الشركة', 'companyName' => 'اسم الشركة', 'fiscalYear' => 'السنة المالية',
        ]);

        $year = DB::transaction(function () {
            $user = User::create([
                'name' => $this->name, 'username' => $this->username,
                'password' => $this->password, 'is_system_admin' => true,
            ]);
            $company = Company::create(['id' => $this->companyId, 'name' => $this->companyName]);
            $company->users()->attach($user);

            return CompanyYear::create(['company_id' => $company->id, 'fiscal_year' => $this->fiscalYear]);
        });

        try {
            $databases->create($year);
        } catch (\Throwable $e) {
            $databases->drop($year->db_name);
            $year->company->delete();
            User::where('username', $this->username)->delete();
            throw $e;
        }

        Auth::loginUsingId(User::where('username', $this->username)->value('id'));
        session()->regenerate();
        session(['company_year_id' => $year->id]);

        return $this->redirectRoute('home');
    }

    public function render()
    {
        return view('livewire.auth.setup');
    }
}
