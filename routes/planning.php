<?php

use App\Domains\Planning\Http\PlanningController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member'])->group(function () {
    Route::get('planning', [PlanningController::class, 'index'])->name('planning');
    Route::post('tickets/{ticket}/slots', [PlanningController::class, 'store'])->name('tickets.slots');
    Route::put('slots/{slot}', [PlanningController::class, 'update'])->name('slots.update');
    Route::post('slots/{slot}/status', [PlanningController::class, 'status'])->name('slots.status');
});
