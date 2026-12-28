<?php

use App\Http\Controllers\CameraController;
use App\Http\Controllers\CardController;
use App\Http\Controllers\CardPageController;
use App\Http\Controllers\ChipSimulatorController;
use App\Http\Controllers\ChipWebhookController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\TicketController;
use Illuminate\Support\Facades\Route;

/*
 | Laman hadapan. BM di "/", English di "/en", 中文 di "/zh".
 | Kumpulan "marketing" tidak memulakan sesi, jadi halaman ini boleh di-cache
 | dan tidak menyentuh pangkalan data.
 */
foreach (config('site.locales') as $locale => $options) {
    Route::middleware(['marketing', "locale:$locale"])
        ->prefix($options['prefix'])
        ->name("$locale.")
        ->group(function () {
            Route::get('/', [LandingController::class, 'home'])->name('home');
            Route::get('/demo', [LandingController::class, 'demo'])->name('demo');

            Route::get('/kad-digital', [CardController::class, 'index'])->name('kad-digital');
            Route::get('/kad-digital/{card}', [CardController::class, 'show'])->name('kad-digital.kad');

            // Pautan peribadi satu tempahan. Halaman ini membaca pangkalan data, tetapi masih tanpa sesi.
            Route::middleware('throttle:30,1,tempahan')->group(function () {
                Route::get('/tempahan/{token}', [OrderController::class, 'show'])->name('tempahan');
                Route::post('/tempahan/{token}/bayar', [OrderController::class, 'pay'])->name('tempahan.bayar');
            });

            // Wujud semasa ujian sahaja, apabila CHIP belum disambungkan.
            Route::get('/bayaran-ujian/{id}', [ChipSimulatorController::class, 'show'])->name('bayaran-ujian');
            Route::post('/bayaran-ujian/{id}', [ChipSimulatorController::class, 'store']);

            Route::get('/tiket', [TicketController::class, 'create'])->name('tiket');
            Route::post('/tiket', [TicketController::class, 'store'])->middleware('throttle:6,10,tiket-baru');
            Route::get('/tiket/{token}', [TicketController::class, 'show'])->middleware('throttle:30,1,tiket')->name('tiket.papar');
            Route::post('/tiket/{token}', [TicketController::class, 'reply'])->middleware('throttle:10,10,tiket-balas');

            foreach (array_keys(config('site.upcoming')) as $page) {
                Route::get("/$page", [LandingController::class, 'upcoming'])->defaults('page', $page)->name($page);
            }
        });
}

// Kad pelanggan yang dikongsi kepada tetamu. Bahasanya dipilih oleh tuan rumah, jadi alamatnya satu sahaja.
Route::controller(CardPageController::class)->prefix('k/{slug}')->name('kad.')->group(function () {
    Route::get('/', 'show')->name('papar');
    Route::get('/fail/{file}', 'file')->whereIn('file', ['gambar', 'qr'])->name('fail');
    Route::get('/lagu', 'song')->name('lagu');
    Route::get('/kongsi.jpg', 'image')->name('kongsi');
    Route::controller(CameraController::class)->group(function () {
        Route::get('/kamera', 'show')->name('kamera');
        Route::post('/kamera', 'store')->middleware('throttle:kamera');
        Route::get('/album', 'album')->name('album');
        Route::get('/album/{media}', 'photo')->whereNumber('media')->name('gambar');
    });
    Route::post('/', 'reply')->middleware('throttle:rsvp');
    Route::get('/{token}', 'show')->name('keluarga');
    Route::post('/{token}', 'reply')->middleware('throttle:rsvp');
});

// CHIP memanggil laluan ini, jadi ia tiada sesi dan CSRF. Setiap panggilan disahkan dengan tandatangan.
Route::post('/chip/webhook', ChipWebhookController::class)->middleware('throttle:240,1')->name('chip.webhook');
