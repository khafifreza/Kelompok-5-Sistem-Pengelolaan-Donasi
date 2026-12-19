<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminPaymentMethodController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\DonationPaymentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ProgramController;
use Illuminate\Support\Facades\Route;

// Halaman Utama
Route::get('/', [HomeController::class, 'index'])->name('home');

// Program
Route::get('/program', [ProgramController::class, 'index'])->name('program.index');
Route::get('/program/{id}', [ProgramController::class, 'show'])->name('program.show');
Route::post('/program/{id}/donasi', [DonationController::class, 'store'])->name('donasi.store');
Route::get('/donasi/{donation}/pembayaran', [DonationController::class, 'checkout'])
    ->middleware('signed')
    ->name('donasi.checkout');
Route::post('/donasi/{donation}/bukti-pembayaran', [DonationPaymentController::class, 'storeProof'])
    ->middleware('signed')
    ->name('donasi.proof.store');
Route::post('/donasi/{donation}/ulasan', [DonationPaymentController::class, 'storeReview'])
    ->middleware('signed')
    ->name('donasi.reviews.store');
// Auth
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'processLogin'])->middleware('throttle:login')->name('login.process');
Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
Route::post('/register', [AuthController::class, 'processRegister'])->name('register.process');
Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');
Route::get('/dashboard', [HomeController::class, 'donatur'])->middleware('auth')->name('dashboard');
Route::get('/donatur', [HomeController::class, 'donatur'])->middleware('auth')->name('donatur');

// Admin Routes
Route::prefix('admin')->name('admin.')->middleware(['auth', 'admin'])->group(function () {
    Route::get('/', [AdminController::class, 'index'])->name('dashboard');
    Route::get('/donasi', [AdminController::class, 'donasi'])->name('donasi');
    Route::get('/donasi/{donation}/bukti', [AdminController::class, 'paymentProof'])->name('donations.proof');
    Route::get('/program', [AdminController::class, 'program'])->name('program');
    Route::get('/penyaluran', [AdminController::class, 'penyaluran'])->name('penyaluran');
    Route::get('/donatur', [AdminController::class, 'donatur'])->name('donatur');
    Route::get('/laporan', [AdminController::class, 'laporan'])->name('laporan');
    Route::get('/pembayaran', [AdminPaymentMethodController::class, 'index'])->name('payment-methods.index');
    Route::post('/pembayaran/rekening', [AdminPaymentMethodController::class, 'storeBank'])->name('payment-methods.banks.store');
    Route::put('/pembayaran/rekening/{paymentMethod}', [AdminPaymentMethodController::class, 'updateBank'])->name('payment-methods.banks.update');
    Route::delete('/pembayaran/rekening/{paymentMethod}', [AdminPaymentMethodController::class, 'destroyBank'])->name('payment-methods.banks.destroy');
    Route::put('/pembayaran/qris', [AdminPaymentMethodController::class, 'updateQris'])->name('payment-methods.qris.update');
    Route::post('/program', [AdminController::class, 'storeProgram'])->name('programs.store');
    Route::put('/program/{program}', [AdminController::class, 'updateProgram'])->name('programs.update');
    Route::delete('/program/{program}', [AdminController::class, 'destroyProgram'])->name('programs.destroy');
    Route::get('/donasi/{donation}/bukti', [AdminController::class, 'donationProof'])->name('donations.proof');
    Route::patch('/donasi/{donation}', [AdminController::class, 'updateDonation'])->name('donations.update');
    Route::post('/penyaluran', [AdminController::class, 'storeDistribution'])->name('distributions.store');
    Route::delete('/penyaluran/{distribution}', [AdminController::class, 'destroyDistribution'])->name('distributions.destroy');
});
