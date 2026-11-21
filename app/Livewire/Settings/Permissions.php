<?php

namespace App\Livewire\Settings;

use App\Models\Company;
use App\Models\Company\Account;
use App\Models\Company\InvoiceBook;
use App\Models\Company\Permission;
use App\Models\Company\Setting;
use App\Models\Company\Store;
use App\Models\Company\UserSetting;
use App\Models\User;
use App\Support\CurrentCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * تصميم الصلاحيات الأمنية (Management في النظام المرجعي):
 * المستخدم، الشركات المسموحة، القيود والقيم الافتراضية والصلاحيات داخل الشركة المفتوحة.
 */
#[Title('تصميم الصلاحيات الأمنية')]
class Permissions extends Component
{
    public ?int $userId = null;

    public string $name = '';

    public string $username = '';

    public string $password = '';

    public string $password_confirmation = '';

    public bool $isActive = true;

    public bool $isSystemAdmin = false;

    /** @var list<int> */
    public array $companyIds = [];

    /** @var list<string> */
    public array $granted = [];

    /** @var array<string, mixed> */
    public array $settings = [];

    public ?string $message = null;

    public function mount(): void
    {
        $this->load(User::orderBy('id')->value('id'));
    }

    public function load(?int $id): void
    {
        $user = $id ? User::find($id) : null;
        $this->userId = $user?->id;
        $this->name = $user?->name ?? '';
        $this->username = $user?->username ?? '';
        $this->password = $this->password_confirmation = '';
        $this->isActive = $user?->is_active ?? true;
        $this->isSystemAdmin = $user?->is_system_admin ?? false;
        $this->companyIds = $user ? $user->companies()->pluck('companies.id')->all() : [app(CurrentCompany::class)->year->company_id];
        $this->granted = $user ? DB::connection('company')->table('user_permissions')
            ->join('permissions', 'permissions.id', '=', 'permission_id')
            ->where('user_id', $user->id)->pluck('key')->all() : [];

        $s = $user ? UserSetting::find($user->id) : null;
        $this->settings = [
            'security_level' => $s?->security_level ?? 16,
            'restrict_to_period' => $s?->restrict_to_period ?? false,
            'period_from' => $s?->period_from?->toDateString(),
            'period_to' => $s?->period_to?->toDateString(),
            'allow_backdate' => $s?->allow_backdate ?? true,
            'enforce_credit_limit' => $s?->enforce_credit_limit ?? false,
            'default_cash_account_id' => $s?->default_cash_account_id,
            'default_store_id' => $s?->default_store_id,
            'default_book_id' => $s?->default_book_id,
            'default_price_level' => $s?->default_price_level,
        ];
        $this->resetErrorBag();
    }

    public function newUser(): void
    {
        $this->load(null);
        $this->message = null;
    }

    public function toggleGroup(string $group): void
    {
        $keys = Permission::where('group', $group)->pluck('key')->all();
        $all = array_diff($keys, $this->granted) === [];
        $this->granted = $all ? array_values(array_diff($this->granted, $keys)) : array_values(array_unique([...$this->granted, ...$keys]));
    }

    public function save(): void
    {
        $data = $this->validate([
            'name' => 'required|string|max:100',
            'username' => ['required', 'string', 'max:60', 'alpha_dash', Rule::unique('users', 'username')->ignore($this->userId)],
            'password' => [$this->userId ? 'nullable' : 'required', 'string', 'min:8', 'confirmed'],
            'companyIds' => 'array',
            'companyIds.*' => 'integer|exists:companies,id',
            'granted' => 'array',
            'granted.*' => 'string|exists:company.permissions,key',
            'settings.security_level' => 'required|integer|min:0|max:16',
            'settings.restrict_to_period' => 'boolean',
            'settings.period_from' => 'nullable|date|required_if_accepted:settings.restrict_to_period',
            'settings.period_to' => 'nullable|date|after_or_equal:settings.period_from|required_if_accepted:settings.restrict_to_period',
            'settings.allow_backdate' => 'boolean',
            'settings.enforce_credit_limit' => 'boolean',
            'settings.default_cash_account_id' => 'nullable|integer|exists:company.accounts,id',
            'settings.default_store_id' => 'nullable|integer|exists:company.stores,id',
            'settings.default_book_id' => 'nullable|integer|exists:company.invoice_books,id',
            'settings.default_price_level' => 'nullable|integer|min:1|max:5',
        ], [], [
            'name' => 'الاسم', 'username' => 'اسم المستخدم', 'password' => 'كلمة السر',
            'settings.period_from' => 'بداية الفترة', 'settings.period_to' => 'نهاية الفترة',
        ]);

        // من ليس مدير نظام لا يمنح صفة المدير، ولا يعدّل مستخدماً مديراً، ولا يمنح شركات لا يملكها
        $editor = auth()->user();
        if (! $editor->is_system_admin) {
            $editingAdmin = $this->userId && User::whereKey($this->userId)->value('is_system_admin');
            $foreign = array_diff($this->companyIds, $editor->companies()->pluck('companies.id')->all());
            if ($this->isSystemAdmin || $editingAdmin || $foreign !== []) {
                $this->addError('isSystemAdmin', 'هذا التعديل لمدير النظام فقط.');

                return;
            }
        }

        // لا يُزال مدير النظام الوحيد
        if ($this->userId && ! $this->isSystemAdmin && User::whereKey($this->userId)->value('is_system_admin')
            && User::where('is_system_admin', true)->count() === 1) {
            $this->addError('isSystemAdmin', 'لا يمكن إزالة صفة مدير النظام عن المدير الوحيد.');

            return;
        }

        $user = $this->userId ? User::findOrFail($this->userId) : new User;
        $user->fill([
            'name' => $data['name'], 'username' => $data['username'],
            'is_active' => $this->isActive, 'is_system_admin' => $this->isSystemAdmin,
        ]);
        if ($this->password !== '') {
            $user->password = $this->password;
        }
        $user->save();
        $user->companies()->sync($this->companyIds);
        $user->syncPermissions($this->granted);
        UserSetting::updateOrCreate(['user_id' => $user->id], $data['settings']);

        $this->load($user->id);
        $this->message = 'تم حفظ المستخدم وصلاحياته.';
    }

    public function render()
    {
        return view('livewire.settings.permissions', [
            'users' => User::orderBy('id')->get(['id', 'name', 'username', 'is_system_admin', 'is_active']),
            'companies' => Company::orderBy('id')->get(['id', 'name']),
            'groups' => Permission::orderBy('sort')->get()->groupBy('group'),
            'cashAccounts' => Account::where('is_group', false)->orderBy('tree_code')->get(['id', 'name']),
            'stores' => Store::orderBy('id')->get(['id', 'name']),
            'books' => InvoiceBook::orderBy('id')->get(['id', 'name']),
            'priceNames' => Setting::get('price_names', []),
        ]);
    }
}
