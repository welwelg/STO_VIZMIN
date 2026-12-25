<?php

use App\Http\Controllers\ArrivalController;
use App\Http\Controllers\StoController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::get('arrivals', ArrivalController::class)->name('arrivals.index');

    Route::get('stos/products', [StoController::class, 'products'])->name('stos.products');
    Route::resource('stos', StoController::class)->whereNumber('sto');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
