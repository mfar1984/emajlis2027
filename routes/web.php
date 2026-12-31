<?php

use App\Http\Controllers\Customer\AccountController;
use App\Http\Controllers\Customer\AlbumController;
use App\Http\Controllers\Customer\CardController;
use App\Http\Controllers\Customer\CheckoutController;
use App\Http\Controllers\Customer\DrawController;
use App\Http\Controllers\Customer\EventController;
use App\Http\Controllers\Customer\GuestController;
use App\Http\Controllers\Customer\HelperController;
use App\Http\Controllers\Customer\PlaceController;
use App\Http\Controllers\Customer\RecapController;
use App\Http\Controllers\Customer\ScreenController;
use App\Http\Controllers\Customer\ScreenDesignController;
use App\Http\Controllers\Customer\SeatingController;
use App\Http\Controllers\Customer\VerificationController;
use App\Http\Middleware\OwnLanguage;
use App\Http\Middleware\SeatingPanel;
use Illuminate\Support\Facades\Route;

/*
 | Halaman pelanggan yang memerlukan sesi, dalam bahasa yang sama seperti laman hadapan.
 | Laman hadapan tanpa sesi berada dalam routes/marketing.php.
 */
foreach (['main' => '', ...array_combine($codes = array_keys(config('site.locales')), $codes)] as $name => $prefix) {
    Route::middleware('customer')
        ->prefix($prefix)
        ->name("$name.")
        ->group(function () {
            Route::get('/book', [CheckoutController::class, 'start'])->name('tempah');
            Route::get('/book/camera', [CheckoutController::class, 'camera'])->name('tempah.kamera');
            Route::post('/book/camera', [CheckoutController::class, 'storeCamera']);
            Route::get('/cards/{card}/book', [CheckoutController::class, 'card'])->name('kad-digital.tempah');
            Route::post('/cards/{card}/book', [CheckoutController::class, 'storeCard']);

            Route::middleware('guest:customer')->controller(AccountController::class)->group(function () {
                Route::get('/register', 'register')->name('daftar');
                Route::post('/register', 'store')->middleware('throttle:10,10,daftar');
                Route::get('/login', 'login')->name('log-masuk');
                Route::post('/login', 'authenticate');
                Route::get('/forgot-password', 'forgot')->name('lupa-kata-laluan');
                Route::post('/forgot-password', 'sendLink')->middleware('throttle:5,10,lupa');
            });

            Route::middleware('throttle:20,1,pautan')->controller(AccountController::class)->group(function () {
                Route::get('/password/{token}', 'password')->name('kata-laluan');
                Route::post('/password/{token}', 'updatePassword');
            });

            // Pautan dalam e-mel boleh dibuka pada peranti yang belum log masuk.
            Route::middleware('throttle:20,1,sah')->controller(VerificationController::class)->group(function () {
                Route::get('/verify-email/{token}', 'show')->name('sah-emel');
                Route::post('/verify-email/{token}', 'confirm');
            });

            // Jemputan untuk mengurus majlis bersama. Pautannya boleh dibuka sebelum log masuk.
            Route::middleware('throttle:30,1,jemputan')->controller(HelperController::class)->prefix('invitations/{token}')->group(function () {
                Route::get('/', 'invitation')->name('jemputan');
                Route::post('/', 'accept')->middleware(['auth:customer', 'auth.session']);
            });

            Route::post('/language', [AccountController::class, 'language'])->middleware(['auth:customer', 'auth.session'])->name('bahasa');

            Route::middleware(['auth:customer', 'auth.session', OwnLanguage::class])->group(function () {
                Route::post('/logout', [AccountController::class, 'logout'])->name('log-keluar');
                Route::post('/verify-email', [VerificationController::class, 'send'])->middleware('throttle:10,10,sah-hantar')->name('sah-hantar');
                Route::get('/events', [EventController::class, 'index'])->name('majlis');
                Route::get('/book/package', [CheckoutController::class, 'plan'])->name('tempah.pakej');
                // Sesi dikunci supaya butang yang ditekan dua kali tidak membuat dua tempahan.
                Route::post('/book/package', [CheckoutController::class, 'storePlan'])->middleware('throttle:20,10')->block(30, 30);
                Route::post('/book/code', [CheckoutController::class, 'code'])->middleware('throttle:20,10,kod')->name('tempah.kod');
                Route::get('/account', [AccountController::class, 'settings'])->name('akaun');
                Route::post('/account', [AccountController::class, 'updateSettings']);
                Route::get('/songs/{song}', [CardController::class, 'song'])->whereNumber('song')->name('lagu');

                // Dashboard satu majlis, untuk pemiliknya dan orang yang dijemputnya. Had setiap peranan berada dalam EventHelper.
                Route::middleware('own.event')->prefix('events/{event}')->whereNumber('event')->scopeBindings()->group(function () {
                    Route::controller(EventController::class)->group(function () {
                        Route::get('/', 'show')->name('urus');
                        Route::post('/details', 'details')->name('urus.butiran');
                        Route::get('/more', 'more')->name('urus.lagi');
                        Route::get('/payments', 'payments')->name('urus.bayaran');
                        Route::get('/camera', 'camera')->name('urus.kamera');
                        Route::post('/camera', 'addCamera')->middleware('throttle:20,10')->block(30, 30);
                    });

                    Route::controller(HelperController::class)->group(function () {
                        Route::post('/leave', 'leave')->name('urus.keluar');
                        Route::get('/helpers', 'index')->name('urus.bersama');
                        Route::post('/helpers', 'store')->middleware('throttle:15,10,bersama');
                        Route::put('/helpers/{helper}', 'update')->name('urus.bersama.satu');
                        Route::delete('/helpers/{helper}', 'destroy');
                        Route::post('/helpers/{helper}/link', 'renew')->name('urus.bersama.pautan');
                    });

                    Route::controller(AlbumController::class)->group(function () {
                        Route::get('/album', 'index')->name('urus.album');
                        Route::post('/album', 'settings');
                        Route::post('/album/hours', 'hours')->middleware('throttle:60,1,waktu')->name('urus.album.waktu');
                        Route::get('/album/all.zip', 'zip')->name('urus.album.zip');
                        Route::get('/album/{media}', 'file')->whereNumber('media')->name('urus.album.fail');
                        Route::post('/album/{media}', 'mark')->whereNumber('media');
                        Route::post('/album/{media}/turn', 'turn')->whereNumber('media')->name('urus.album.pusing');
                        Route::delete('/album/{media}', 'destroy')->whereNumber('media');
                        Route::get('/qr-cards', 'cards')->name('urus.kad-qr');
                        Route::get('/try-camera', 'preview')->name('urus.cuba-kamera');
                    });

                    Route::controller(ScreenController::class)->prefix('screen')->group(function () {
                        Route::get('/', 'show')->name('urus.skrin');
                        Route::post('/', 'settings');
                        Route::get('/items', 'items')->name('urus.skrin.isi');
                        Route::post('/items', 'mark');
                        Route::post('/link', 'renew')->name('urus.skrin.pautan');
                        Route::get('/design', [ScreenDesignController::class, 'edit'])->name('urus.skrin.reka');
                        Route::post('/design', [ScreenDesignController::class, 'update'])->middleware('throttle:240,1,reka');
                        Route::get('/files/{file}', [ScreenDesignController::class, 'file'])->whereAlphaNumeric('file')->name('urus.skrin.fail');
                        Route::get('/draw', [DrawController::class, 'show'])->name('urus.skrin.cabut');
                        Route::post('/draw', [DrawController::class, 'act'])->middleware('throttle:60,1,cabut');
                        Route::get('/try', 'preview')->name('urus.skrin.cuba');
                        Route::post('/buy', 'buy')->middleware('throttle:20,10')->block(30, 30)->name('urus.skrin.beli');
                    });

                    Route::controller(RecapController::class)->prefix('video')->group(function () {
                        Route::get('/', 'show')->name('urus.video');
                        Route::post('/', 'update')->middleware('throttle:120,1,video');
                        Route::get('/photos/{media}', 'photo')->whereNumber('media')->withoutScopedBindings()->name('urus.video.gambar');
                        Route::post('/buy', 'buy')->middleware('throttle:20,10')->block(30, 30)->name('urus.video.beli');
                    });

                    Route::controller(CardController::class)->group(function () {
                        Route::get('/card', 'edit')->name('urus.kad');
                        Route::post('/card', 'update');
                        Route::post('/card/place', PlaceController::class)->middleware('throttle:30,1,tempat')->name('urus.kad.tempat');
                        Route::post('/card/wish', 'wish')->name('urus.kad.ucapan');
                        Route::get('/preview', 'preview')->name('urus.pratonton');
                    });

                    Route::controller(GuestController::class)->prefix('guests')->group(function () {
                        Route::get('/', 'index')->name('urus.tetamu');
                        Route::post('/', 'store');
                        Route::get('/list.csv', 'export')->name('urus.tetamu.csv');
                        Route::post('/limits', 'limits')->name('urus.tetamu.had');
                        Route::put('/{rsvp}', 'update')->name('urus.tetamu.satu');
                        Route::delete('/{rsvp}', 'destroy');
                        Route::post('/{rsvp}/send', 'send')->name('urus.tetamu.hantar');
                    });

                    Route::middleware(SeatingPanel::class)->controller(SeatingController::class)->prefix('tables')->group(function () {
                        Route::get('/', 'show')->name('urus.meja');
                        Route::put('/', 'update');
                        Route::get('/print', 'print')->name('urus.meja.cetak');
                    });
                });
            });
        });
}
