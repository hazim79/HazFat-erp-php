<?php

namespace App\Livewire\Auth;

use App\Models\CompanyYear;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** الدخول للبرنامج: المستخدم وكلمة السر ثم الشركة والسنة (يحاكي شاشة البداية في النظام المرجعي). */
#[Layout('layouts.guest')]
#[Title('الدخول للبرنامج')]
class Login extends Component
{
    public string $username = '';

    public string $password = '';

    public ?int $companyYearId = null;

    public function mount()
    {
        if (! User::query()->exists()) {
            return $this->redirectRoute('setup');
        }
    }

    /** السنوات المتاحة لهذا المستخدم (كلها لمدير النظام). */
    public function years()
    {
        $user = User::where('username', $this->username)->first();

        return CompanyYear::with('company')
            ->where('is_active', true)
            ->when($user && ! $user->is_system_admin, fn ($q) => $q->whereIn('company_id', $user->companies()->pluck('companies.id')))
            ->orderBy('company_id')->orderByDesc('fiscal_year')
            ->get();
    }

    public function login()
    {
        $this->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'companyYearId' => 'required|integer',
        ], [], ['username' => 'اسم المستخدم', 'password' => 'كلمة السر', 'companyYearId' => 'الشركة']);

        $key = 'login:'.Str::lower($this->username).'|'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('username', 'محاولات كثيرة، أعد المحاولة بعد '.RateLimiter::availableIn($key).' ثانية.');

            return;
        }

        if (! Auth::attempt(['username' => $this->username, 'password' => $this->password, 'is_active' => true])) {
            RateLimiter::hit($key, 60);
            $this->addError('username', 'اسم المستخدم أو كلمة السر غير صحيحة.');

            return;
        }

        $user = Auth::user();
        $year = CompanyYear::find($this->companyYearId);
        if (! $year || ! ($user->is_system_admin || $user->companies()->whereKey($year->company_id)->exists())) {
            Auth::logout();
            $this->addError('companyYearId', 'لا تملك صلاحية الدخول لهذه الشركة.');

            return;
        }

        RateLimiter::clear($key);
        session()->regenerate();
        session(['company_year_id' => $year->id]);

        return $this->redirectRoute('home');
    }

    public function render()
    {
        return view('livewire.auth.login', ['years' => $this->years()]);
    }
}
