<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Settings\Permissions;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Livewire\Livewire;
use Tests\Concerns\WithCompany;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use DatabaseMigrations, WithCompany;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCompany();
    }

    public function test_first_run_redirects_to_setup_and_guests_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/login')->assertRedirect(route('setup'));
    }

    public function test_setup_is_closed_once_a_user_exists(): void
    {
        $this->admin();
        $this->get('/setup')->assertRedirect(route('login'));
    }

    public function test_login_opens_the_chosen_company_year(): void
    {
        $this->admin();

        Livewire::test(Login::class)
            ->set('username', 'admin')->set('password', 'Secret123!')->set('companyYearId', $this->year->id)
            ->call('login')
            ->assertRedirect(route('home'));

        $this->assertSame($this->year->id, session('company_year_id'));
    }

    public function test_wrong_password_is_rejected(): void
    {
        $this->admin();

        Livewire::test(Login::class)
            ->set('username', 'admin')->set('password', 'nope')->set('companyYearId', $this->year->id)
            ->call('login')
            ->assertHasErrors('username');

        $this->assertGuest();
    }

    public function test_user_without_company_access_cannot_log_into_it(): void
    {
        $this->admin();
        User::create(['name' => 'كاشير', 'username' => 'cashier', 'password' => 'Secret123!']);

        Livewire::test(Login::class)
            ->set('username', 'cashier')->set('password', 'Secret123!')->set('companyYearId', $this->year->id)
            ->call('login')
            ->assertHasErrors('companyYearId');

        $this->assertGuest();
    }

    public function test_screens_require_their_permission(): void
    {
        $this->admin();
        $user = User::create(['name' => 'محاسب', 'username' => 'acc', 'password' => 'Secret123!']);
        $user->companies()->attach(99);

        $this->actingInCompany($user)->get('/')->assertOk();
        $this->actingInCompany($user)->get('/settings/general')->assertForbidden();
        $this->actingInCompany($user)->get('/companies')->assertForbidden();

        $user->syncPermissions(['settings.general']);
        $this->actingInCompany($user->fresh())->get('/settings/general')->assertOk();
    }

    public function test_system_admin_opens_every_settings_screen(): void
    {
        $admin = $this->admin();
        foreach (['/', '/settings/general', '/settings/permissions', '/settings/backup', '/companies'] as $url) {
            $this->actingInCompany($admin)->get($url)->assertOk();
        }
    }

    public function test_non_admin_cannot_promote_anyone_to_system_admin(): void
    {
        $this->admin();
        $manager = User::create(['name' => 'مدير فرع', 'username' => 'mgr', 'password' => 'Secret123!']);
        $manager->companies()->attach(99);
        $manager->syncPermissions(['settings.permissions']);

        $this->actingInCompany($manager);
        Livewire::actingAs($manager)->test(Permissions::class)
            ->call('load', $manager->id)
            ->set('isSystemAdmin', true)
            ->call('save')
            ->assertHasErrors('isSystemAdmin');

        $this->assertFalse($manager->fresh()->is_system_admin);
    }

    public function test_admin_creates_user_with_permissions(): void
    {
        $admin = $this->admin();
        $this->actingInCompany($admin);

        Livewire::actingAs($admin)->test(Permissions::class)
            ->call('newUser')
            ->set('name', 'أمين المستودع')->set('username', 'store')
            ->set('password', 'Secret123!')->set('password_confirmation', 'Secret123!')
            ->set('companyIds', [99])
            ->set('granted', ['report.stock', 'card.item'])
            ->call('save')
            ->assertHasNoErrors();

        $user = User::where('username', 'store')->first();
        $this->assertTrue($user->hasPermission('report.stock'));
        $this->assertFalse($user->hasPermission('settings.general'));
    }
}
