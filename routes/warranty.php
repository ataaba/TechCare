<?php

use App\Domains\Warranty\Http\WarrantyController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member'])->group(function () {
    Route::get('tickets/{ticket}/warranty', [WarrantyController::class, 'show'])->name('tickets.warranty');
    Route::post('tickets/{ticket}/claims', [WarrantyController::class, 'store'])->name('tickets.claims');
    Route::post('claims/{claim}/decision', [WarrantyController::class, 'decide'])->name('claims.decide');
    Route::put('claims/{claim}/cost', [WarrantyController::class, 'extraCost'])->name('claims.cost');
});
