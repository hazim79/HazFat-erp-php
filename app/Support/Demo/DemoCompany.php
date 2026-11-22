<?php

namespace App\Support\Demo;

use App\Models\Company;
use App\Models\CompanyYear;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use RuntimeException;

/** ينشئ شركة تجريبية (قاعدة السنة الحالية من القالب) ويملؤها بالبيانات التجريبية. */
final class DemoCompany
{
    public const NAME = 'شركة النور التجارية (بيانات تجريبية)';

    public function __construct(private CompanyDatabase $databases) {}

    /** @return array{year: CompanyYear, counts: array<string,int>} */
    public function create(int $companyId, int $userId, ?int $fiscalYear = null, bool $replace = false): array
    {
        $fiscalYear ??= (int) now()->year;
        $existing = Company::find($companyId);
        if ($existing) {
            if (! $replace) {
                throw new RuntimeException("الشركة رقم {$companyId} موجودة. اختر رقماً آخر أو اطلب استبدالها.");
            }
            if ($existing->name !== self::NAME) {
                throw new RuntimeException("الشركة رقم {$companyId} ليست الشركة التجريبية، فلا تُستبدل.");
            }
            foreach ($existing->years as $y) {
                $this->databases->drop($y->db_name);
            }
            $existing->delete();
        }

        $previous = app()->bound(CurrentCompany::class) ? app(CurrentCompany::class) : null;
        $company = Company::create(['id' => $companyId, 'name' => self::NAME, 'notes' => 'للتجربة والتدريب، ويمكن حذفها']);
        $year = CompanyYear::create(['company_id' => $company->id, 'fiscal_year' => $fiscalYear]);
        try {
            $this->databases->create($year);
            app()->instance(CurrentCompany::class, new CurrentCompany($year));
            $counts = (new DemoData)->run($year, $userId);
        } catch (\Throwable $e) {
            $this->databases->drop($year->db_name);
            $company->delete();
            throw $e;
        } finally {
            if ($previous) {
                $this->databases->connect($previous->year->db_name);
                app()->instance(CurrentCompany::class, $previous);
            }
        }

        return ['year' => $year, 'counts' => $counts];
    }
}
