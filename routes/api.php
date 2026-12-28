<?php

use App\Domains\Api\Http\BillingController;
use App\Domains\Api\Http\ClientController;
use App\Domains\Api\Http\PublicController;
use App\Domains\Api\Http\QuoteController;
use App\Domains\Api\Http\TicketController;
use App\Domains\Api\Http\TokenController;
use App\Domains\OnlinePayments\Http\OnlinePaymentController;
use App\Domains\Platform\Http\SubscriptionPaymentController;
use Illuminate\Support\Facades\Route;

// Préfixe /v1 (voir bootstrap/app.php).
Route::post('auth/token', [TokenController::class, 'store'])->middleware('throttle:api-login')->name('api.token.store');

Route::post('webhooks/payments/{tenant}', [OnlinePaymentController::class, 'webhook'])->middleware('tenant.public')->name('api.webhooks.payments');

Route::post('webhooks/dexpay', [SubscriptionPaymentController::class, 'webhook'])->name('api.webhooks.dexpay');

Route::prefix('public/{tenant}')->middleware('tenant.public')->group(function () {
    Route::post('requests', [PublicController::class, 'store'])->middleware('throttle:public-request')->name('api.public.requests');
    Route::post('client/code', [PublicController::class, 'code'])->middleware('throttle:otp')->name('api.public.code');
    Route::post('client/token', [PublicController::class, 'token'])->middleware('throttle:otp')->name('api.public.token');
});

Route::get('client/tickets/{ticket}', [ClientController::class, 'show'])->middleware('api.auth:client')->name('api.client.tickets.show');

Route::middleware('api.auth:any')->group(function () {
    Route::post('quotes/{version}/accept', [QuoteController::class, 'accept'])->name('api.quotes.accept');
    Route::post('quotes/{version}/refuse', [QuoteController::class, 'refuse'])->name('api.quotes.refuse');
});

Route::middleware('api.auth:staff')->group(function () {
    Route::delete('auth/token', [TokenController::class, 'destroy'])->name('api.token.destroy');
    Route::get('tickets', [TicketController::class, 'index'])->name('api.tickets.index');
    Route::get('tickets/{ticket}', [TicketController::class, 'show'])->name('api.tickets.show');
    Route::post('tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('api.tickets.assign');
    Route::post('tickets/{ticket}/transition', [TicketController::class, 'transition'])->name('api.tickets.transition');
    Route::post('invoices', [BillingController::class, 'invoice'])->name('api.invoices.store');
    Route::post('payments', [BillingController::class, 'payment'])->name('api.payments.store');
});
