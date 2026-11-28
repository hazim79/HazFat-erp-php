<?php

use App\Livewire\Auth\Login;
use App\Livewire\Cards;
use App\Livewire\Entries;
use App\Http\Controllers\ReportExportController;
use App\Livewire\Invoices;
use App\Livewire\Reports\ReportScreen;
use App\Livewire\Auth\Setup;
use App\Livewire\Home;
use App\Livewire\Settings;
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
    Route::livewire('/help', \App\Livewire\Help::class)->name('help');

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::livewire('/general', General::class)->middleware('perm:settings.general')->name('general');
        Route::livewire('/permissions', Permissions::class)->middleware('perm:settings.permissions')->name('permissions');
        Route::livewire('/backup', BackupScreen::class)->middleware('perm:settings.backup')->name('backup');
        Route::livewire('/labels', LabelNames::class)->middleware('perm:settings.labels')->name('labels');
    });

    Route::livewire('/companies', Companies::class)->name('companies');

    // المرحلة 8: نهاية السنة والخدمات والصيانة
    Route::livewire('/settings/rotate', Settings\Rotate::class)->middleware('perm:settings.rotate')->name('settings.rotate');
    Route::livewire('/settings/profit-distribution/{id?}', Settings\ProfitDistribution::class)->whereNumber('id')->middleware('perm:settings.profit_distribution')->name('settings.profit_distribution');
    Route::livewire('/tools/services', \App\Livewire\Tools\Services::class)->middleware('perm:tools.services')->name('tools.services');
    Route::livewire('/tools/maintenance', \App\Livewire\Tools\Maintenance::class)->middleware('perm:tools.maintenance')->name('tools.maintenance');
    Route::livewire('/tools/sql', \App\Livewire\Tools\SqlConsole::class)->middleware('perm:tools.sql')->name('tools.sql');
    Route::livewire('/tools/transfer', \App\Livewire\Tools\Transfer::class)->middleware('perm:tools.transfer')->name('tools.transfer');
    Route::get('/tools/transfer/download/{file}', function (string $file) {
        abort_unless(preg_match('/^transfer_HazFatErp_\d{2}_\d{4}_\d{8}_\d{8}_\d{6}\.zip$/', $file), 404);
        $path = \App\Support\Transfer\BranchTransfer::directory('out').'/'.$file;
        abort_unless(is_file($path), 404);

        return response()->download($path);
    })->middleware('perm:tools.transfer')->name('tools.transfer.download');
    Route::livewire('/tools/import', \App\Livewire\Tools\ImportReference::class)->middleware('perm:tools.import')->name('tools.import');
    Route::post('/switch-year/{year}', function (\App\Models\CompanyYear $year) {
        $user = auth()->user();
        abort_unless($user->is_system_admin || $user->companies()->whereKey($year->company_id)->exists(), 403);
        session(['company_year_id' => $year->id]);

        return redirect()->route('home');
    })->whereNumber('year')->name('switch_year');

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
        Route::livewire('/visits/{id?}', Cards\VisitCard::class)->middleware('perm:card.visits')->name('visit');
    });

    // المرحلة 3: الحركات المحاسبية
    Route::prefix('entries')->name('entries.')->group(function () {
        Route::livewire('/receipt/{id?}', Entries\ReceiptVoucher::class)->middleware('perm:entry.receipt')->name('receipt');
        Route::livewire('/payment/{id?}', Entries\PaymentVoucher::class)->middleware('perm:entry.payment')->name('payment');
        Route::livewire('/order-receipt/{id?}', Entries\ReceiptOrder::class)->middleware('perm:entry.order_receipt')->name('order_receipt');
        Route::livewire('/order-payment/{id?}', Entries\PaymentOrder::class)->middleware('perm:entry.order_payment')->name('order_payment');
        Route::livewire('/order-spend/{id?}', Entries\SpendOrder::class)->middleware('perm:entry.order_spend')->name('order_spend');
        Route::livewire('/simple/{id?}', Entries\SimpleEntry::class)->middleware('perm:entry.simple')->name('simple');
        Route::livewire('/compound/{id?}', Entries\CompoundEntry::class)->middleware('perm:entry.complex')->name('compound');
        Route::livewire('/opening/{id?}', Entries\OpeningEntry::class)->middleware('perm:entry.opening')->name('opening');
        Route::livewire('/cash-day/{id?}', Entries\CashJournal::class)->middleware('perm:entry.cash_day')->name('cash_day');
        Route::livewire('/compound-day/{id?}', Entries\CompoundJournal::class)->middleware('perm:entry.pro_day')->name('compound_day');
        Route::livewire('/papers/{id?}', Entries\PaperCard::class)->middleware('perm:entry.papers')->name('papers');
        Route::livewire('/papers-settle', Entries\PapersSettle::class)->middleware('perm:entry.papers.pay')->name('papers_settle');
        Route::livewire('/auto-compound', Entries\AutoCompound::class)->middleware('perm:entry.auto_complex')->name('auto_compound');
    });

    // المرحلة 6: نقاط البيع
    Route::prefix('pos')->name('pos.')->group(function () {
        Route::livewire('/', \App\Livewire\Pos\Cashier::class)->middleware('perm:pos.cashier')->name('cashier');
        Route::livewire('/shifts', \App\Livewire\Pos\Shifts::class)->middleware('perm:pos.shift')->name('shifts');
        Route::livewire('/setup', \App\Livewire\Pos\Setup::class)->middleware('perm:pos.setup')->name('setup');
        Route::livewire('/loyalty/{id?}', \App\Livewire\Pos\LoyaltyCards::class)->middleware('perm:pos.loyalty')->name('loyalty');
        Route::livewire('/display/{terminal}', \App\Livewire\Pos\CustomerDisplay::class)->whereNumber('terminal')->middleware('perm:pos.cashier')->name('display');
    });
    // المرحلة 7: المطاعم
    Route::prefix('restaurant')->name('restaurant.')->group(function () {
        Route::livewire('/', \App\Livewire\Restaurant\TablesMap::class)->middleware('perm:restaurant.tables')->name('tables');
        Route::livewire('/order/{id}', \App\Livewire\Restaurant\OrderScreen::class)->whereNumber('id')->middleware('perm:restaurant.order')->name('order');
        Route::livewire('/kitchen', \App\Livewire\Restaurant\Kitchen::class)->middleware('perm:restaurant.kitchen')->name('kitchen');
        Route::livewire('/delivery', \App\Livewire\Restaurant\Delivery::class)->middleware('perm:restaurant.delivery')->name('delivery');
        Route::livewire('/setup', \App\Livewire\Restaurant\Setup::class)->middleware('perm:restaurant.setup')->name('setup');
    });
    Route::get('/print/kitchen/{id}', [\App\Http\Controllers\PrintController::class, 'kitchen'])->whereNumber('id')->name('print.kitchen');
    Route::get('/print/bill/{id}', [\App\Http\Controllers\PrintController::class, 'bill'])->whereNumber('id')->name('print.bill');
    Route::get('/print/shift/{id}', [\App\Http\Controllers\PrintController::class, 'shift'])->whereNumber('id')->name('print.shift');

    // المرحلة 5: الطباعة والباركود
    Route::get('/print/invoice/{id}', [\App\Http\Controllers\PrintController::class, 'invoice'])->whereNumber('id')->name('print.invoice');
    Route::get('/print/journal/{id}', [\App\Http\Controllers\PrintController::class, 'journal'])->whereNumber('id')->name('print.journal');
    Route::get('/print/template/{id}', [\App\Http\Controllers\PrintController::class, 'previewTemplate'])->whereNumber('id')->name('print.preview_template');
    Route::livewire('/settings/print-designer/{id?}', Settings\PrintDesigner::class)->middleware('perm:settings.print')->name('settings.print_designer');
    Route::get('/print/labels', [\App\Http\Controllers\PrintController::class, 'labels'])->name('print.labels');
    Route::livewire('/settings/print', Settings\PrintDesign::class)->middleware('perm:settings.print')->name('settings.print');
    Route::livewire('/tools/barcode', \App\Livewire\Tools\BarcodeLabels::class)->middleware('perm:tools.barcode')->name('tools.barcode');

    // المرحلة 5: التقارير (الصلاحية لكل تقرير تُفحص داخل الشاشة)
    Route::livewire('/reports/{key}', ReportScreen::class)->name('reports.show');
    Route::get('/reports/{key}/export', ReportExportController::class)->name('reports.export');

    // المرحلة 4: الفواتير والتصنيع والشحن (صلاحية كل تصميم تُفحص داخل الشاشة)
    foreach (['transfer' => [7, 'invoice.transfer'], 'manufacturing' => [8, 'manufacturing.run']] as $name => [$kind, $perm]) {
        Route::get('/invoices/'.$name, function () use ($kind) {
            $design = \App\Models\Company\InvoiceType::orderBy('menu_order')->get()
                ->first(fn ($t) => in_array($kind, $t->allowed_kinds ?? [], true));
            abort_unless($design, 404, 'لا يوجد تصميم فواتير لهذا النوع؛ أضفه من تصميم إعدادات الفواتير.');

            return redirect()->route('invoices.screen', ['type' => $design->id]);
        })->middleware('perm:'.$perm)->name('invoices.'.$name);
    }
    Route::livewire('/invoices/{type}/{id?}', Invoices\InvoiceScreen::class)->whereNumber(['type', 'id'])->name('invoices.screen');
    Route::livewire('/manufacturing/recipes/{id?}', Cards\RecipeCard::class)->middleware('perm:manufacturing.recipe')->name('manufacturing.recipe');
    Route::livewire('/shipments/{id?}', Cards\ShipmentCard::class)->middleware('perm:invoice.shipment')->name('shipments');
    Route::livewire('/settings/invoice-types/{id?}', Settings\InvoiceTypes::class)->middleware('perm:settings.invoice_types')->name('settings.invoice_types');
});
