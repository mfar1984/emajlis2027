<?php

use App\Http\Controllers\Customer\AccountController;
use App\Http\Controllers\Customer\AlbumController;
use App\Http\Controllers\Customer\CardController;
use App\Http\Controllers\Customer\CheckoutController;
use App\Http\Controllers\Customer\EventController;
use App\Http\Controllers\Customer\GuestController;
use App\Http\Controllers\Customer\SeatingController;
use App\Http\Middleware\SeatingPanel;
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
                Route::post('/daftar', 'store')->middleware('throttle:10,10,daftar');
                Route::get('/log-masuk', 'login')->name('log-masuk');
                Route::post('/log-masuk', 'authenticate');
                Route::get('/lupa-kata-laluan', 'forgot')->name('lupa-kata-laluan');
                Route::post('/lupa-kata-laluan', 'sendLink')->middleware('throttle:5,10,lupa');
            });

            Route::middleware('throttle:20,1,pautan')->controller(AccountController::class)->group(function () {
                Route::get('/kata-laluan/{token}', 'password')->name('kata-laluan');
                Route::post('/kata-laluan/{token}', 'updatePassword');
            });

            Route::middleware(['auth:customer', 'auth.session'])->group(function () {
                Route::post('/log-keluar', [AccountController::class, 'logout'])->name('log-keluar');
                Route::get('/majlis', [EventController::class, 'index'])->name('majlis');
                Route::get('/tempah/pakej', [CheckoutController::class, 'plan'])->name('tempah.pakej');
                // Sesi dikunci supaya butang yang ditekan dua kali tidak membuat dua tempahan.
                Route::post('/tempah/pakej', [CheckoutController::class, 'storePlan'])->middleware('throttle:20,10')->block(30, 30);
                Route::get('/akaun', [AccountController::class, 'settings'])->name('akaun');
                Route::post('/akaun', [AccountController::class, 'updateSettings']);
                Route::get('/lagu/{song}', [CardController::class, 'song'])->whereNumber('song')->name('lagu');

                // Dashboard satu majlis, untuk pemiliknya sahaja.
                Route::middleware('own.event')->prefix('majlis/{event}')->whereNumber('event')->scopeBindings()->group(function () {
                    Route::controller(EventController::class)->group(function () {
                        Route::get('/', 'show')->name('urus');
                        Route::get('/lagi', 'more')->name('urus.lagi');
                        Route::get('/bayaran', 'payments')->name('urus.bayaran');
                        Route::get('/kamera', 'camera')->name('urus.kamera');
                        Route::post('/kamera', 'addCamera')->middleware('throttle:20,10')->block(30, 30);
                    });

                    Route::controller(AlbumController::class)->group(function () {
                        Route::get('/album', 'index')->name('urus.album');
                        Route::post('/album', 'settings');
                        Route::get('/album/semua.zip', 'zip')->name('urus.album.zip');
                        Route::get('/album/{media}', 'file')->whereNumber('media')->name('urus.album.fail');
                        Route::post('/album/{media}', 'mark')->whereNumber('media');
                        Route::delete('/album/{media}', 'destroy')->whereNumber('media');
                        Route::get('/kad-qr', 'cards')->name('urus.kad-qr');
                        Route::get('/cuba-kamera', 'preview')->name('urus.cuba-kamera');
                    });

                    Route::controller(CardController::class)->group(function () {
                        Route::get('/kad', 'edit')->name('urus.kad');
                        Route::post('/kad', 'update');
                        Route::get('/pratonton', 'preview')->name('urus.pratonton');
                    });

                    Route::controller(GuestController::class)->prefix('tetamu')->group(function () {
                        Route::get('/', 'index')->name('urus.tetamu');
                        Route::post('/', 'store');
                        Route::get('/senarai.csv', 'export')->name('urus.tetamu.csv');
                        Route::post('/had', 'limits')->name('urus.tetamu.had');
                        Route::put('/{rsvp}', 'update')->name('urus.tetamu.satu');
                        Route::delete('/{rsvp}', 'destroy');
                        Route::post('/{rsvp}/hantar', 'send')->name('urus.tetamu.hantar');
                    });

                    Route::middleware(SeatingPanel::class)->controller(SeatingController::class)->prefix('meja')->group(function () {
                        Route::get('/', 'show')->name('urus.meja');
                        Route::put('/', 'update');
                        Route::get('/cetak', 'print')->name('urus.meja.cetak');
                    });
                });
            });
        });
}
