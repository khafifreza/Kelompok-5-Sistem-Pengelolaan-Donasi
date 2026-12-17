<?php

use App\Http\Controllers\MidtransNotificationController;
use App\Http\Controllers\ProgramApiController;
use Illuminate\Support\Facades\Route;

Route::post('/midtrans/notifications', [MidtransNotificationController::class, 'handle'])
    ->name('midtrans.notifications');

Route::get('/programs', [ProgramApiController::class, 'index'])->name('programs.index');
Route::get('/programs/{id}', [ProgramApiController::class, 'show'])->whereNumber('id')->name('programs.show');
