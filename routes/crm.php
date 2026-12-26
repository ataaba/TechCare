<?php

use App\Domains\Crm\Http\CrmController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member'])->group(function () {
    Route::get('prospects', [CrmController::class, 'index'])->name('prospects.index');
    Route::post('prospects', [CrmController::class, 'store'])->name('prospects.store');
    Route::put('prospects/{prospect}', [CrmController::class, 'update'])->name('prospects.update');
    Route::post('prospects/{prospect}/notes', [CrmController::class, 'note'])->name('prospects.notes');
    Route::post('prospects/{prospect}/convert', [CrmController::class, 'convert'])->name('prospects.convert');
    Route::get('commissions', [CrmController::class, 'commissions'])->name('commissions.index');
    Route::post('commissions', [CrmController::class, 'compute'])->name('commissions.compute');
    Route::post('commissions/{commission}/status', [CrmController::class, 'advance'])->name('commissions.status');
});
