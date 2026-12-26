<?php

use App\Domains\Platform\Http\ConsoleController;
use App\Domains\Platform\Http\SignupController;
use App\Domains\Platform\Http\SubscriptionController;
use App\Domains\Platform\Http\SupportAccessController;
use App\Domains\Platform\Http\SupportViewController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('inscription', [SignupController::class, 'create'])->name('signup');
    Route::post('inscription', [SignupController::class, 'store'])->middleware('throttle:signup')->name('signup.store');
});

Route::middleware(['auth', 'verified', 'tenant.member'])->group(function () {
    Route::get('subscription', [SubscriptionController::class, 'show'])->name('subscription.show');
    Route::post('subscription', [SubscriptionController::class, 'change'])->name('subscription.change');
    Route::get('support-access', [SupportAccessController::class, 'index'])->name('support.index');
    Route::post('support-access', [SupportAccessController::class, 'store'])->name('support.store');
    Route::delete('support-access/{grant}', [SupportAccessController::class, 'destroy'])->name('support.destroy');
});

Route::middleware(['auth', 'verified', 'superadmin'])->prefix('platform')->group(function () {
    Route::get('/', [ConsoleController::class, 'index'])->name('platform');
    Route::post('tenants', [ConsoleController::class, 'store'])->name('platform.tenants.store');
    Route::put('tenants/{company}', [ConsoleController::class, 'update'])->name('platform.tenants.update');
    Route::put('plans/{plan}', [ConsoleController::class, 'updatePlan'])->name('platform.plans.update');
    Route::post('invoices/{saasInvoice}/payment', [ConsoleController::class, 'pay'])->name('platform.invoices.pay');
    Route::get('tenants/{company}/support/tickets', [SupportViewController::class, 'tickets'])->name('platform.support.tickets');
    Route::get('tenants/{company}/support/tickets/{ticketId}', [SupportViewController::class, 'ticket'])->name('platform.support.ticket');
    Route::get('tenants/{company}/support/users', [SupportViewController::class, 'users'])->name('platform.support.users');
});
