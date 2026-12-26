<?php

use App\Domains\Catalog\Http\CatalogImportController;
use App\Domains\Catalog\Http\CatalogItemController;
use App\Domains\Catalog\Http\CategoryController;
use App\Domains\Catalog\Http\TaxController;
use App\Domains\Identity\Http\AuditLogController;
use App\Domains\Identity\Http\UserController;
use App\Domains\Tenancy\Http\AgencyController;
use App\Domains\Tenancy\Http\CompanySettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member'])->group(function () {
    Route::get('company', [CompanySettingsController::class, 'edit'])->name('company.edit');
    Route::put('company', [CompanySettingsController::class, 'update'])->name('company.update');
    Route::get('company/logo', [CompanySettingsController::class, 'logo'])->name('company.logo');

    Route::resource('agencies', AgencyController::class)->only(['index', 'store', 'update']);
    Route::resource('users', UserController::class)->only(['index', 'store', 'update']);
    Route::delete('users/{user}/sessions', [UserController::class, 'revokeSessions'])->name('users.sessions');
    Route::get('audit', AuditLogController::class)->name('audit');
    Route::post('users/{user}/invitation', [UserController::class, 'resendInvitation'])
        ->middleware('throttle:6,1')->name('users.invitation');

    Route::resource('catalog/categories', CategoryController::class)->only(['index', 'store', 'update']);
    Route::resource('catalog/taxes', TaxController::class)->only(['index', 'store', 'update']);
    Route::get('catalog/items/import/template', [CatalogImportController::class, 'template'])->name('items.import.template');
    Route::post('catalog/items/import', [CatalogImportController::class, 'store'])->middleware('throttle:10,1')->name('items.import');
    Route::resource('catalog/items', CatalogItemController::class)->only(['index', 'store', 'update']);
});
