<?php

use App\Domains\Billing\Http\BillingController;
use App\Domains\Contracts\Http\ContractController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member', 'feature:contracts'])->group(function () {
    Route::resource('contracts', ContractController::class)->only(['index', 'show', 'store']);
    Route::post('contracts/{contract}/equipments', [ContractController::class, 'addEquipment'])->name('contracts.equipments');
    Route::post('contracts/{contract}/terminate', [ContractController::class, 'terminate'])->name('contracts.terminate');
    Route::post('contracts/{contract}/payments', [BillingController::class, 'payContract'])->name('contracts.payments');
    Route::get('contracts/{contract}/report', [ContractController::class, 'report'])->name('contracts.report');
    Route::post('tickets/{ticket}/contract', [ContractController::class, 'attach'])->name('tickets.contract');
});
