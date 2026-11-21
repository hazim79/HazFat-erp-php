<?php

namespace App\Providers;

use App\Http\Middleware\RequirePermission;
use App\Http\Middleware\UseCompanyDatabase;
use App\Support\CompanyDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CompanyDatabase::class);
    }

    public function boot(): void
    {
        // طلبات Livewire اللاحقة تمر بنفس الحماية وتفتح نفس قاعدة الشركة
        Livewire::addPersistentMiddleware([UseCompanyDatabase::class, RequirePermission::class]);

        // @perm('card.account') ... @endperm
        Blade::if('perm', fn (string $key) => auth()->user()?->hasPermission($key) ?? false);
    }
}
