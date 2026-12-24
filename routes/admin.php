<?php

use App\Enums\PermissionName;
use App\Http\Controllers\Admin\HistoryController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('users', UserController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware(PermissionMiddleware::using(PermissionName::ManageUsers));

    Route::resource('roles', RoleController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->middleware(PermissionMiddleware::using(PermissionName::ManageRoles));

    Route::get('history', [HistoryController::class, 'index'])
        ->middleware(PermissionMiddleware::using(PermissionName::ViewActivity))
        ->name('history.index');
});
