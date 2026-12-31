<?php

use App\Http\Controllers\CameraController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CardPageController;
use App\Http\Controllers\ChipSimulatorController;
use App\Http\Controllers\ChipWebhookController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\OrderLookupController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ScreenController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

/*
 | Laman hadapan. Bahasa asal (site.default_locale) di "/", bahasa lain di "/ms", "/zh" atau "/en".
 | Kumpulan "main" mengikut tetapan semasa permintaan dibuat, jadi bahasa asal boleh ditukar walaupun laluan di-cache.
 | Kumpulan "marketing" tidak memulakan sesi, jadi halaman ini boleh di-cache
 | dan tidak menyentuh pangkalan data.
 */
foreach (['main' => '', ...array_combine($codes = array_keys(config('site.locales')), $codes)] as $name => $prefix) {
    Route::middleware('marketing')
        ->prefix($prefix)
        ->name("$name.")
        ->group(function () {
            Route::get('/', [LandingController::class, 'home'])->name('home');
            Route::get('/demo', [LandingController::class, 'demo'])->name('demo');

            Route::get('/cards', [CardController::class, 'index'])->name('kad-digital');
            Route::get('/cards/{card}', [CardController::class, 'show'])->name('kad-digital.kad');

            // Pautan peribadi satu tempahan. Halaman ini membaca pangkalan data, tetapi masih tanpa sesi.
            Route::middleware('throttle:30,1,tempahan')->group(function () {
                Route::get('/orders/{token}', [OrderController::class, 'show'])->name('tempahan');
                Route::post('/orders/{token}/pay', [OrderController::class, 'pay'])->name('tempahan.bayar');
                Route::post('/orders/{token}/code', [OrderController::class, 'code'])->name('tempahan.kod');
            });

            // Wujud semasa ujian sahaja, apabila CHIP belum disambungkan.
            Route::get('/test-payment/{id}', [ChipSimulatorController::class, 'show'])->name('bayaran-ujian');
            Route::post('/test-payment/{id}', [ChipSimulatorController::class, 'store']);

            Route::get('/tickets', [TicketController::class, 'create'])->name('tiket');
            Route::post('/tickets', [TicketController::class, 'store'])->middleware('throttle:6,10,tiket-baru');
            Route::get('/tickets/{token}', [TicketController::class, 'show'])->middleware('throttle:30,1,tiket')->name('tiket.papar');
            Route::post('/tickets/{token}', [TicketController::class, 'reply'])->middleware('throttle:10,10,tiket-balas');

            Route::controller(PageController::class)->group(function () {
                Route::get('/contact', 'contact')->name('hubungi');
                Route::get('/corporate', 'corporate')->name('korporat');
                Route::get('/partners', 'partners')->name('rakan-niaga');
                Route::get('/terms', 'policy')->defaults('policy', 'terms')->name('terma-syarat');
                Route::get('/privacy', 'policy')->defaults('policy', 'privacy')->name('polisi-privasi');
                Route::get('/refunds', 'policy')->defaults('policy', 'refunds')->name('polisi-bayaran-balik');
            });

            Route::get('/find-order', [OrderLookupController::class, 'show'])->name('semak-tempahan');
            Route::post('/find-order', [OrderLookupController::class, 'send'])->middleware('throttle:6,10,semak-tempahan');
        });
}

// Kad pelanggan yang dikongsi kepada tetamu. Bahasanya dipilih oleh tuan rumah, jadi alamatnya satu sahaja.
Route::controller(CardPageController::class)->prefix('k/{slug}')->name('kad.')->group(function () {
    Route::get('/', 'show')->name('papar');
    Route::get('/file/{file}', 'file')->where('file', 'photo|qr|latar|butang|[A-Za-z0-9]{40}')->name('fail');
    Route::get('/song', 'song')->name('lagu');
    Route::get('/share.jpg', 'image')->name('kongsi');
    Route::controller(CameraController::class)->group(function () {
        Route::get('/camera', 'show')->name('kamera');
        Route::post('/camera', 'store')->middleware('throttle:kamera');
        Route::get('/camera/state', 'state')->name('waktu');
        Route::post('/camera/name', 'name')->middleware('throttle:nama')->name('nama');
        Route::get('/album', 'album')->name('album');
        Route::get('/album/{media}', 'photo')->whereNumber('media')->name('gambar');
        Route::get('/logo/{file}', 'logo')->whereAlphaNumeric('file')->name('logo');
    });
    Route::post('/', 'reply')->middleware('throttle:rsvp');
    Route::get('/{token}', 'show')->name('keluarga');
    Route::post('/{token}', 'reply')->middleware('throttle:rsvp');
});

// Skrin dewan pada projektor. Alamat rahsianya dibuat dan ditukar oleh tuan rumah.
Route::controller(ScreenController::class)->prefix('screen/{token}')->group(function () {
    Route::get('/', 'show')->name('skrin');
    Route::get('/items', 'feed')->name('skrin.data');
    Route::get('/photos/{media}', 'photo')->where('media', '[0-9]+(-[a-z0-9]+)?')->name('skrin.gambar');
    Route::get('/files/{file}', 'file')->whereAlphaNumeric('file')->name('skrin.fail');
    Route::get('/songs/{song}', 'song')->whereNumber('song')->name('skrin.lagu');
});

// CHIP memanggil laluan ini, jadi ia tiada sesi dan CSRF. Setiap panggilan disahkan dengan tandatangan.
Route::post('/chip/webhook', ChipWebhookController::class)->middleware('throttle:240,1')->name('chip.webhook');
