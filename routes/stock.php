<?php

use App\Domains\Stock\Http\LocationController;
use App\Domains\Stock\Http\StockController;
use App\Domains\Stock\Http\SupplierController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member', 'feature:stock'])->group(function () {
    Route::get('stock', [StockController::class, 'index'])->name('stock.index');
    Route::post('stock/entries', [StockController::class, 'entry'])->name('stock.entry');
    Route::post('stock/exits', [StockController::class, 'exit'])->name('stock.exit');
    Route::post('stock/counts', [StockController::class, 'count'])->name('stock.count');
    Route::post('stock/transfers', [StockController::class, 'transfer'])->name('stock.transfer');
    Route::post('stock/locations', [LocationController::class, 'store'])->name('stock.locations.store');
    Route::put('stock/locations/{location}', [LocationController::class, 'update'])->name('stock.locations.update');
    Route::resource('suppliers', SupplierController::class)->only(['index', 'store', 'update']);
    Route::post('tickets/{ticket}/reservations', [StockController::class, 'reserve'])->name('tickets.reservations');
    Route::delete('reservations/{reservation}', [StockController::class, 'unreserve'])->name('reservations.destroy');
});
