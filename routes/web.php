<?php

use App\Livewire\Auth\Login;
use App\Livewire\Auth\Setup;
use App\Livewire\Home;
use App\Livewire\Settings\BackupScreen;
use App\Livewire\Settings\Companies;
use App\Livewire\Settings\General;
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
    });

    Route::livewire('/companies', Companies::class)->name('companies');
});
