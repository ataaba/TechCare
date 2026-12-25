<?php

use App\Domains\Identity\Http\AcceptInvitationController;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');
});

Route::get('invitation/{user}', AcceptInvitationController::class)
    ->middleware(['guest', 'signed', 'throttle:6,1'])
    ->name('invitation.accept');

require __DIR__.'/settings.php';
require __DIR__.'/company.php';
require __DIR__.'/tickets.php';
