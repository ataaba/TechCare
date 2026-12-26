<?php

use App\Domains\Identity\Http\AcceptInvitationController;
use App\Domains\Reporting\Http\DashboardController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::inertia('/', 'welcome')->name('home');

// Pages d'information, ouvertes à tous.
Route::inertia('confidentialite', 'legal/privacy')->name('privacy');
Route::inertia('conditions', 'legal/terms')->name('terms');
Route::get('aide', fn () => Inertia::render('legal/help', ['contact' => config('techcare.contact')]))->name('help');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
});

Route::get('invitation/{user}', AcceptInvitationController::class)
    ->middleware(['guest', 'signed', 'throttle:6,1'])
    ->name('invitation.accept');

require __DIR__.'/settings.php';
require __DIR__.'/company.php';
require __DIR__.'/tickets.php';
require __DIR__.'/stock.php';
require __DIR__.'/warranty.php';
require __DIR__.'/planning.php';
require __DIR__.'/contracts.php';
require __DIR__.'/crm.php';
require __DIR__.'/platform.php';
