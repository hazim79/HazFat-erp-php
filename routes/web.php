<?php

use App\Livewire\Auth\Login;
use App\Livewire\Cards;
use App\Livewire\Auth\Setup;
use App\Livewire\Home;
use App\Livewire\Settings\BackupScreen;
use App\Livewire\Settings\Companies;
use App\Livewire\Settings\General;
use App\Livewire\Settings\LabelNames;
use App\Livewire\Settings\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::livewire('/login', Login::class)->name('login');
    Route::livewire('/setup', Setup::class)->name('setup');
});

Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect()->route('login');
})->middleware('auth')->name('logout');

Route::middleware(['auth', 'company'])->group(function () {
    Route::livewire('/', Home::class)->name('home');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::livewire('/general', General::class)->middleware('perm:settings.general')->name('general');
        Route::livewire('/permissions', Permissions::class)->middleware('perm:settings.permissions')->name('permissions');
        Route::livewire('/backup', BackupScreen::class)->middleware('perm:settings.backup')->name('backup');
        Route::livewire('/labels', LabelNames::class)->middleware('perm:settings.labels')->name('labels');
    });

    Route::livewire('/companies', Companies::class)->name('companies');

    // المرحلة 2: البطاقات
    Route::prefix('cards')->name('cards.')->group(function () {
        Route::livewire('/accounts/{id?}', Cards\AccountCard::class)->middleware('perm:card.account')->name('account');
        Route::livewire('/categories/{id?}', Cards\CategoryCard::class)->middleware('perm:card.category')->name('category');
        Route::livewire('/items/{id?}', Cards\ItemCard::class)->middleware('perm:card.item')->name('item');
        Route::livewire('/items-multi', Cards\MultiItems::class)->middleware('perm:card.item.multi')->name('multi');
        Route::livewire('/item-types', Cards\ItemTypes::class)->middleware('perm:card.item_types')->name('item_types');
        Route::livewire('/similar/{id?}', Cards\SimilarCard::class)->middleware('perm:card.similar')->name('similar');
        Route::livewire('/stores/{id?}', Cards\StoreCard::class)->middleware('perm:card.store')->name('store');
        Route::livewire('/cost-centers/{id?}', Cards\CostCenterCard::class)->middleware('perm:card.cost_center')->name('cost_center');
        Route::livewire('/currencies/{id?}', Cards\CurrencyCard::class)->middleware('perm:card.currency')->name('currency');
        Route::livewire('/areas/{id?}', Cards\AreaCard::class)->middleware('perm:card.area')->name('area');
        Route::livewire('/archive/{id?}', Cards\ContactCard::class)->middleware('perm:report.archive')->name('contact');
    });
});
