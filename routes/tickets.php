<?php

use App\Domains\Billing\Http\BillingController;
use App\Domains\Customers\Http\ContactController;
use App\Domains\Customers\Http\CustomerController;
use App\Domains\Customers\Http\EquipmentController;
use App\Domains\Diagnostics\Http\DiagnosticController;
use App\Domains\Media\Http\MediaController;
use App\Domains\Quotes\Http\QuoteController;
use App\Domains\Reception\Http\ReceptionController;
use App\Domains\Reporting\Http\ReportingController;
use App\Domains\Tickets\Http\ClientController;
use App\Domains\Tickets\Http\PublicRequestController;
use App\Domains\Tickets\Http\TicketController;
use App\Domains\WorkOrders\Http\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'tenant.member'])->group(function () {
    Route::resource('customers', CustomerController::class)->only(['index', 'show', 'store', 'update']);
    Route::post('customers/{customer}/contacts', [ContactController::class, 'store'])->name('customers.contacts.store');
    Route::put('customers/{customer}/contacts/{contact}', [ContactController::class, 'update'])->name('customers.contacts.update');
    Route::delete('customers/{customer}/contacts/{contact}', [ContactController::class, 'destroy'])->name('customers.contacts.destroy');
    Route::post('customers/{customer}/equipments', [EquipmentController::class, 'store'])->name('customers.equipments.store');
    Route::put('customers/{customer}/equipments/{equipment}', [EquipmentController::class, 'update'])->name('customers.equipments.update');
    Route::resource('tickets', TicketController::class)->only(['index', 'show', 'store']);
    Route::post('tickets/{ticket}/qualify', [TicketController::class, 'qualify'])->name('tickets.qualify');
    Route::post('tickets/{ticket}/assign', [TicketController::class, 'assign'])->name('tickets.assign');
    Route::post('tickets/{ticket}/transition', [TicketController::class, 'transition'])->name('tickets.transition');
    Route::post('tickets/{ticket}/appointment', [TicketController::class, 'appointment'])->name('tickets.appointment');
    Route::post('tickets/{ticket}/messages', [TicketController::class, 'message'])->name('tickets.messages');
    Route::post('tickets/{ticket}/media', [MediaController::class, 'store'])->name('tickets.media');
    Route::get('media/{media}', [MediaController::class, 'show'])->name('media.show');

    Route::post('tickets/{ticket}/reception', [ReceptionController::class, 'store'])->name('tickets.reception');
    Route::get('tickets/{ticket}/reception/pdf', [ReceptionController::class, 'document'])->name('tickets.reception.pdf');
    Route::get('tickets/{ticket}/handover/pdf', [ReceptionController::class, 'handoverDocument'])->name('tickets.handover.pdf');
    Route::post('tickets/{ticket}/handover', [ReceptionController::class, 'handover'])->name('tickets.handover');
    Route::post('tickets/{ticket}/custody', [ReceptionController::class, 'transfer'])->name('tickets.custody');
    Route::put('tickets/{ticket}/quote', [QuoteController::class, 'save'])->name('tickets.quote');
    Route::post('quotes/versions/{version}/send', [QuoteController::class, 'send'])->name('quotes.send');
    Route::post('quotes/versions/{version}/decision', [QuoteController::class, 'decide'])->name('quotes.decide');
    Route::get('quotes/versions/{version}/pdf', [QuoteController::class, 'pdf'])->name('quotes.pdf');
    Route::get('tickets/{ticket}/work', [WorkOrderController::class, 'show'])->name('tickets.work');
    Route::post('tickets/{ticket}/work/checklist', [WorkOrderController::class, 'addChecklistItem'])->name('work.checklist.add');
    Route::put('work/checklist/{item}', [WorkOrderController::class, 'check'])->name('work.checklist.check');
    Route::delete('work/checklist/{item}', [WorkOrderController::class, 'removeChecklistItem'])->name('work.checklist.remove');
    Route::delete('work/time/{entry}', [WorkOrderController::class, 'removeTime'])->name('work.time.remove');
    Route::delete('work/consumables/{consumable}', [WorkOrderController::class, 'removeConsumable'])->name('work.consumables.remove');
    Route::get('tickets/{ticket}/work/pdf', [WorkOrderController::class, 'report'])->name('tickets.work.pdf');
    Route::post('tickets/{ticket}/work/time', [WorkOrderController::class, 'addTime'])->name('work.time');
    Route::post('tickets/{ticket}/work/consumables', [WorkOrderController::class, 'addConsumable'])->name('work.consumables');
    Route::post('tickets/{ticket}/work/complete', [WorkOrderController::class, 'complete'])->name('work.complete');
    Route::post('tickets/{ticket}/quality', [WorkOrderController::class, 'control'])->name('tickets.quality');
    Route::get('tickets/{ticket}/billing', [BillingController::class, 'show'])->name('tickets.billing');
    Route::post('tickets/{ticket}/invoices', [BillingController::class, 'invoice'])->name('tickets.invoices');
    Route::post('tickets/{ticket}/payments', [BillingController::class, 'pay'])->name('tickets.payments');
    Route::post('tickets/{ticket}/balance-reminder', [BillingController::class, 'remind'])->middleware('throttle:6,1')->name('tickets.remind');
    Route::post('invoices/{invoice}/credit-notes', [BillingController::class, 'creditNote'])->name('invoices.credit');
    Route::get('invoices/export', [BillingController::class, 'exportInvoices'])->name('invoices.export');
    Route::get('credit-notes/{creditNote}/pdf', [BillingController::class, 'creditNotePdf'])->name('credit.pdf');
    Route::get('invoices/{invoice}/pdf', [BillingController::class, 'invoicePdf'])->name('invoices.pdf');
    Route::get('payments/export', [BillingController::class, 'export'])->name('payments.export');
    Route::get('payments/{payment}/receipt', [BillingController::class, 'receipt'])->name('payments.receipt');
    Route::get('cash-register', [BillingController::class, 'register'])->name('register.show');
    Route::post('cash-register', [BillingController::class, 'openRegister'])->name('register.open');
    Route::post('cash-register/{session}/close', [BillingController::class, 'closeRegister'])->name('register.close');
    Route::get('reports', [ReportingController::class, 'index'])->name('reports');
    Route::put('tickets/{ticket}/diagnostic', [DiagnosticController::class, 'save'])->name('tickets.diagnostic');
});

// Pages publiques, sans compte.
Route::prefix('{tenant}')->middleware('tenant.public')->group(function () {
    Route::get('demande', [PublicRequestController::class, 'create'])->name('public.request');
    Route::post('demande', [PublicRequestController::class, 'store'])->middleware('throttle:public-request')->name('public.request.store');

    Route::get('suivi', [ClientController::class, 'lookup'])->name('client.lookup');
    Route::post('suivi/code', [ClientController::class, 'requestCode'])->middleware('throttle:otp')->name('client.code');
    Route::post('suivi/verification', [ClientController::class, 'verifyCode'])->middleware('throttle:otp')->name('client.verify');
    Route::get('suivi/acces/{ticket}', [ClientController::class, 'access'])->middleware('signed')->name('client.access');
    Route::get('suivi/dossiers/{ticket}', [ClientController::class, 'show'])->name('client.tickets.show');
    Route::post('suivi/dossiers/{ticket}/messages', [ClientController::class, 'message'])->middleware('throttle:10,1')->name('client.messages');
    Route::post('suivi/dossiers/{ticket}/devis/{version}', [QuoteController::class, 'decideAsClient'])->middleware('throttle:10,1')->name('client.quote.decide');
    Route::get('suivi/dossiers/{ticket}/devis/{version}/pdf', [QuoteController::class, 'pdfForClient'])->name('client.quote.pdf');
    Route::get('suivi/dossiers/{ticket}/factures/{invoice}/pdf', [ClientController::class, 'invoice'])->name('client.invoice.pdf');
    Route::get('suivi/dossiers/{ticket}/avoirs/{creditNote}/pdf', [ClientController::class, 'creditNote'])->name('client.credit.pdf');
    Route::get('suivi/dossiers/{ticket}/recus/{payment}/pdf', [ClientController::class, 'receipt'])->name('client.receipt.pdf');
    Route::post('suivi/dossiers/{ticket}/avis', [ReportingController::class, 'survey'])->middleware('throttle:10,1')->name('client.survey');
    Route::post('suivi/dossiers/{ticket}/fichiers', [MediaController::class, 'storeFromClient'])->middleware('throttle:20,1')->name('client.media');
});
