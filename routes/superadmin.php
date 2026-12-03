<?php

use App\Http\Controllers\SuperAdmin\CustodyController;
use App\Http\Controllers\SuperAdmin\DashboardController;
use App\Http\Controllers\SuperAdmin\LoginController;
use App\Http\Controllers\SuperAdmin\OtpController;
use App\Http\Controllers\SuperAdmin\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('account.nowpayments.io')->name('superadmin.')->group(function () {
    Route::middleware('guest:superadmin')->group(function () {
        Route::get('/sign-in', [LoginController::class, 'show'])->name('login');
        Route::post('/sign-in', [LoginController::class, 'login'])
            ->middleware('throttle:superadmin-login')
            ->name('login.submit');
        Route::get('/otp', [OtpController::class, 'show'])->name('otp');
        Route::post('/otp', [OtpController::class, 'verify'])
            ->middleware('throttle:otp-verify')
            ->name('otp.submit');
        Route::post('/otp/resend', [OtpController::class, 'resend'])
            ->middleware('throttle:otp-issue')
            ->name('otp.resend');
    });

    Route::middleware(['auth:superadmin', 'superadmin'])->group(function () {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/dashboard.json', [DashboardController::class, 'json'])->name('dashboard.json');

        Route::get('/payments', [PaymentController::class, 'index'])->name('payments');
        Route::get('/payments.json', [PaymentController::class, 'json'])->name('payments.json');
        Route::get('/payments.csv', [PaymentController::class, 'csv'])->name('payments.csv');
        Route::get('/payments/{paymentId}.json', [PaymentController::class, 'show'])
            ->where('paymentId', '[0-9]+')
            ->name('payments.show');

        Route::get('/custody', [CustodyController::class, 'index'])->name('custody');
        Route::get('/custody.json', [CustodyController::class, 'json'])->name('custody.json');
        Route::post('/custody/topup', [CustodyController::class, 'topup'])->name('custody.topup');
        Route::get('/custody/topups/{paymentId}.json', [CustodyController::class, 'topupStatus'])
            ->where('paymentId', '[0-9]+')
            ->name('custody.topup.status');
        Route::post('/custody/withdraw/preview', [CustodyController::class, 'previewWithdraw'])->name('custody.withdraw.preview');
        Route::post('/custody/withdraw', [CustodyController::class, 'withdraw'])->name('custody.withdraw');
        Route::get('/custody/payouts/{payoutId}.json', [CustodyController::class, 'payoutStatus'])
            ->where('payoutId', '[A-Za-z0-9_-]+')
            ->name('custody.payout.status');
        Route::post('/custody/convert', [CustodyController::class, 'convert'])->name('custody.convert');

        Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
    });
});
