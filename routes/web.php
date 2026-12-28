<?php

use App\Http\Controllers\ArrivalController;
use App\Http\Controllers\ClosedMonthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DashboardExportController;
use App\Http\Controllers\DispatchPlanController;
use App\Http\Controllers\DispatchPlanSaveController;
use App\Http\Controllers\DispatchPlanUpdateController;
use App\Http\Controllers\LoadingPlanExportController;
use App\Http\Controllers\MonthController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ReplenController;
use App\Http\Controllers\SameCvController;
use App\Http\Controllers\SapConfirmationController;
use App\Http\Controllers\SapImportController;
use App\Http\Controllers\SapRowController;
use App\Http\Controllers\ShipmentController;
use App\Http\Controllers\ShipmentLoadController;
use App\Http\Controllers\ShipmentTableController;
use App\Http\Controllers\StoController;
use App\Http\Controllers\StoDetailController;
use App\Http\Controllers\TableExportController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('dashboard/export', DashboardExportController::class)->name('dashboard.export');

    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::patch('notifications', [NotificationController::class, 'update'])->name('notifications.update');

    Route::post('exports', [TableExportController::class, 'store'])->name('exports.store');
    Route::get('exports/{reportExport}', [TableExportController::class, 'download'])->whereNumber('reportExport')->name('exports.download');

    Route::prefix('containers')->name('shipments.')->whereNumber('shipment')->group(function () {
        Route::get('/', [ShipmentController::class, 'index'])->name('index');
        Route::get('table', ShipmentTableController::class)->name('table');
        Route::get('table/export', [TableExportController::class, 'show'])->name('table.export');
        Route::get('create', [ShipmentLoadController::class, 'create'])->name('create');
        Route::post('/', [ShipmentLoadController::class, 'store'])->name('store');
        Route::get('{shipment}', [ShipmentController::class, 'show'])->name('show');
        Route::patch('{shipment}', [ShipmentController::class, 'update'])->name('update');
        Route::delete('{shipment}', [ShipmentController::class, 'destroy'])->name('destroy');
        Route::post('{shipment}/approve-cv', SameCvController::class)->name('cv.approve');
        Route::get('{shipment}/load', [ShipmentLoadController::class, 'edit'])->name('load.edit');
        Route::post('{shipment}/load', [ShipmentLoadController::class, 'add'])->name('load.add');
        Route::patch('{shipment}/load', [ShipmentLoadController::class, 'update'])->name('load.update');
    });

    Route::patch('months/{month}', MonthController::class)->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('months.update');
    Route::get('closed-months', [ClosedMonthController::class, 'index'])->name('closed-months.index');
    Route::get('closed-months/{month}', [ClosedMonthController::class, 'show'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('closed-months.show');

    Route::get('dispatch-plan', DispatchPlanController::class)->name('dispatch.index');
    Route::get('dispatch-plan/loading-plan', LoadingPlanExportController::class)->name('dispatch.loading-plan');
    Route::patch('dispatch-plan', DispatchPlanUpdateController::class)->name('dispatch.update');
    Route::patch('dispatch-plan/changes', DispatchPlanSaveController::class)->name('dispatch.save');
    Route::get('arrivals', ArrivalController::class)->name('arrivals.index');

    Route::post('replens/{replen}/import', [ReplenController::class, 'import'])->whereNumber('replen')->name('replens.import');
    Route::resource('replens', ReplenController::class)->only(['index', 'store', 'show', 'destroy'])->whereNumber('replen');

    Route::prefix('sap/{sapImport}')->name('sap.')->whereNumber(['sapImport', 'row'])->scopeBindings()->group(function () {
        Route::post('confirm', SapConfirmationController::class)->name('confirm');
        Route::get('rows/{row}', [SapRowController::class, 'edit'])->name('rows.edit');
        Route::put('rows/{row}', [SapRowController::class, 'update'])->name('rows.update');
    });
    Route::resource('sap', SapImportController::class)->only(['index', 'store', 'show', 'update', 'destroy'])
        ->parameters(['sap' => 'sapImport'])->whereNumber('sapImport');

    Route::get('stos/products', [StoController::class, 'products'])->name('stos.products');
    Route::patch('stos/{sto}/details', StoDetailController::class)->whereNumber('sto')->name('stos.details');
    Route::resource('stos', StoController::class)->whereNumber('sto');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
