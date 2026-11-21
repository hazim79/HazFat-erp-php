<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Models\CompanyYear;
use App\Models\User;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;

/**
 * ينشئ شركة اختبار (رقم 99، سنة 2099) بقاعدة HazFatErp_99_2099 من القالب، ويحذفها بعد الاختبار.
 * إنشاء القواعد أمر DDL لا يُلغى بالمعاملات، لذلك تُحذف القاعدة صراحة.
 */
trait WithCompany
{
    protected CompanyYear $year;

    protected function setUpCompany(): void
    {
        $databases = app(CompanyDatabase::class);
        $databases->drop('HazFatErp_99_2099');

        Company::create(['id' => 99, 'name' => 'شركة الاختبار']);
        $this->year = CompanyYear::create(['company_id' => 99, 'fiscal_year' => 2099]);
        $databases->create($this->year);
        app()->instance(CurrentCompany::class, new CurrentCompany($this->year));

        $this->beforeApplicationDestroyed(fn () => app(CompanyDatabase::class)->drop('HazFatErp_99_2099'));
    }

    protected function admin(): User
    {
        return User::create([
            'name' => 'مدير النظام', 'username' => 'admin', 'password' => 'Secret123!', 'is_system_admin' => true,
        ]);
    }

    /** يدخل بالمستخدم ويفتح شركة الاختبار في الجلسة. */
    protected function actingInCompany(User $user): static
    {
        return $this->actingAs($user)->withSession(['company_year_id' => $this->year->id]);
    }
}
