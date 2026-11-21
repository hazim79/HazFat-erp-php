<?php

namespace App\Http\Middleware;

use App\Models\CompanyYear;
use App\Support\CompanyDatabase;
use App\Support\CurrentCompany;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** يفتح قاعدة الشركة والسنة المختارتين عند الدخول (HazFatErp_NN_YYYY) لكل طلب. */
class UseCompanyDatabase
{
    public function __construct(private CompanyDatabase $databases) {}

    public function handle(Request $request, Closure $next): Response
    {
        $year = CompanyYear::with('company')->find($request->session()->get('company_year_id'));
        $user = $request->user();

        if (! $year || ! $user || ! ($user->is_system_admin || $user->companies()->whereKey($year->company_id)->exists())) {
            $request->session()->forget('company_year_id');

            return redirect()->route('login');
        }

        $this->databases->connect($year->db_name);
        app()->instance(CurrentCompany::class, new CurrentCompany($year));

        return $next($request);
    }
}
