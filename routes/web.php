<?php

use App\Http\Controllers\Customer\AccountController;
use App\Http\Controllers\Customer\CheckoutController;
use App\Http\Controllers\Customer\EventController;
use Illuminate\Support\Facades\Route;

/*
 | Halaman pelanggan yang memerlukan sesi, dalam bahasa yang sama seperti laman hadapan.
 | Laman hadapan tanpa sesi berada dalam routes/marketing.php.
 */
foreach (config('site.locales') as $locale => $options) {
    Route::middleware(["locale:$locale", 'customer'])
        ->prefix($options['prefix'])
        ->name("$locale.")
        ->group(function () {
            Route::get('/tempah', [CheckoutController::class, 'start'])->name('tempah');
            Route::get('/kad-digital/{card}/tempah', [CheckoutController::class, 'card'])->name('kad-digital.tempah');
            Route::post('/kad-digital/{card}/tempah', [CheckoutController::class, 'storeCard']);

            Route::middleware('guest:customer')->controller(AccountController::class)->group(function () {
                Route::get('/daftar', 'register')->name('daftar');
                Route::post('/daftar', 'store')->middleware('throttle:10,10');
                Route::get('/log-masuk', 'login')->name('log-masuk');
                Route::post('/log-masuk', 'authenticate');
                Route::get('/lupa-kata-laluan', 'forgot')->name('lupa-kata-laluan');
                Route::post('/lupa-kata-laluan', 'sendLink')->middleware('throttle:5,10');
            });

            Route::middleware('throttle:20,1')->controller(AccountController::class)->group(function () {
                Route::get('/kata-laluan/{token}', 'password')->name('kata-laluan');
                Route::post('/kata-laluan/{token}', 'updatePassword');
            });

            Route::middleware(['auth:customer', 'auth.session'])->group(function () {
                Route::post('/log-keluar', [AccountController::class, 'logout'])->name('log-keluar');
                Route::get('/majlis', [EventController::class, 'index'])->name('majlis');
                Route::get('/tempah/pakej', [CheckoutController::class, 'plan'])->name('tempah.pakej');
                // Sesi dikunci supaya butang yang ditekan dua kali tidak membuat dua tempahan.
                Route::post('/tempah/pakej', [CheckoutController::class, 'storePlan'])->middleware('throttle:20,10')->block(30, 30);
            });
        });
}
