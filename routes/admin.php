<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\CardController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\EventController;
use App\Http\Controllers\Admin\EventDrawController;
use App\Http\Controllers\Admin\EventScreenController;
use App\Http\Controllers\Admin\EventStudioController;
use App\Http\Controllers\Admin\HallController;
use App\Http\Controllers\Admin\IntegrationController;
use App\Http\Controllers\Admin\InvitationController;
use App\Http\Controllers\Admin\LogController;
use App\Http\Controllers\Admin\OrderController;
use App\Http\Controllers\Admin\OverviewController;
use App\Http\Controllers\Admin\PackageController;
use App\Http\Controllers\Admin\PaymentTestController;
use App\Http\Controllers\Admin\PromotionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SessionController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SongController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\TicketController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\TwoFactorController;
use App\Http\Controllers\Customer\PlaceController;
use Illuminate\Support\Facades\Route;

/*
 | Panel admin, di domainnya sendiri (admin.host). Setiap laluan menyemak kebenaran di pelayan;
 | menu yang disembunyikan dalam sidebar hanya untuk kekemasan.
 */
Route::middleware('guest:staff')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store']);
    Route::get('/login/code', [SessionController::class, 'code'])->name('login.code');
    Route::post('/login/code', [SessionController::class, 'verify']);
});

Route::post('/language', [SessionController::class, 'language'])->name('language');

Route::middleware('throttle:20,1')->group(function () {
    Route::get('/invitation/{token}', [InvitationController::class, 'show'])->name('invitation');
    Route::post('/invitation/{token}', [InvitationController::class, 'store']);
});

Route::middleware(['auth:staff', 'auth.session', 'staff.active'])->group(function () {
    Route::get('/', OverviewController::class)->name('overview');
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');
    Route::get('/active', [SessionController::class, 'active'])->name('active');

    Route::get('/account', [AccountController::class, 'edit'])->name('account');
    Route::put('/account', [AccountController::class, 'update']);
    Route::put('/account/password', [AccountController::class, 'password'])->middleware('throttle:10,1')->name('account.password');

    Route::controller(TwoFactorController::class)->prefix('account/two-factor')->middleware('throttle:10,1')->group(function () {
        Route::post('/', 'store')->name('account.two-factor');
        Route::post('/confirm', 'confirm')->name('account.two-factor.confirm');
        Route::post('/cancel', 'cancel')->name('account.two-factor.cancel');
        Route::post('/codes', 'codes')->name('account.two-factor.codes');
        Route::delete('/', 'destroy');
    });

    Route::controller(StaffController::class)->prefix('users')->group(function () {
        Route::get('/', 'index')->middleware('can.do:users.view')->name('users');
        Route::post('/', 'store')->middleware('can.do:users.add');
        Route::put('/{staff}', 'update')->middleware('can.do:users.edit')->name('users.update');
        Route::post('/{staff}/suspend', 'suspend')->middleware('can.do:users.edit')->name('users.suspend');
        Route::post('/{staff}/activate', 'activate')->middleware('can.do:users.edit')->name('users.activate');
        Route::post('/{staff}/link', 'link')->middleware('can.do:users.edit')->name('users.link');
        Route::post('/{staff}/reset-two-factor', 'resetTwoFactor')->middleware('can.do:users.edit')->name('users.two-factor');
        Route::delete('/{staff}', 'destroy')->middleware('can.do:users.delete');
    });

    Route::controller(RoleController::class)->prefix('roles')->group(function () {
        Route::get('/', 'index')->middleware('can.do:roles.view')->name('roles');
        Route::get('/create', 'create')->middleware('can.do:roles.add')->name('roles.create');
        Route::post('/', 'store')->middleware('can.do:roles.add');
        Route::get('/{role}', 'edit')->middleware('can.do:roles.view')->name('roles.edit');
        Route::put('/{role}', 'update')->middleware('can.do:roles.edit');
        Route::delete('/{role}', 'destroy')->middleware('can.do:roles.delete');
    });

    Route::controller(OrderController::class)->prefix('orders')->group(function () {
        Route::get('/', 'index')->middleware('can.do:orders.view')->name('orders');
        Route::get('/export', 'export')->middleware('can.do:orders.view,special.export')->name('orders.export');
        Route::get('/create', 'create')->middleware('can.do:orders.add')->name('orders.create');
        Route::get('/customers', 'customers')->middleware('can.do:orders.add')->name('orders.customers');
        Route::post('/', 'store')->middleware('can.do:orders.add');
        Route::get('/{order}', 'show')->middleware('can.do:orders.view')->name('orders.show');
        Route::put('/{order}/note', 'note')->middleware('can.do:orders.edit')->name('orders.note');
        Route::post('/{order}/pay', 'pay')->middleware('can.do:orders.edit')->name('orders.pay');
        Route::post('/{order}/cancel', 'cancel')->middleware('can.do:orders.edit')->name('orders.cancel');
        Route::post('/{order}/receipt', 'receipt')->middleware(['can.do:orders.edit', 'throttle:10,1'])->name('orders.receipt');
        Route::post('/payments/{payment}/check', 'check')->middleware(['can.do:orders.edit', 'throttle:20,1'])->name('orders.check');
        Route::post('/payments/{payment}/refund', 'refund')->middleware('can.do:orders.view,special.refund')->name('orders.refund');
    });

    Route::controller(TransactionController::class)->prefix('transactions')->group(function () {
        Route::get('/', 'index')->middleware('can.do:transactions.view')->name('transactions');
        Route::get('/export', 'export')->middleware('can.do:transactions.view,special.export')->name('transactions.export');
        Route::post('/webhook', 'connect')->middleware(['can.do:integrations.edit', 'throttle:5,1'])->name('transactions.webhook');
        Route::post('/webhook/{call}/retry', 'retry')->middleware('can.do:transactions.view,orders.edit')->name('transactions.retry');
    });

    Route::controller(PromotionController::class)->prefix('promotions')->group(function () {
        Route::get('/', 'index')->middleware('can.do:promotions.view')->name('promotions');
        Route::post('/', 'store')->middleware('can.do:promotions.add');
        Route::put('/{promotion}', 'update')->middleware('can.do:promotions.edit')->name('promotions.update');
        Route::post('/{promotion}/payouts', 'payout')->middleware('can.do:promotions.edit')->name('promotions.payouts');
        Route::delete('/{promotion}', 'destroy')->middleware('can.do:promotions.delete');
    });

    Route::controller(EventController::class)->prefix('events')->group(function () {
        Route::get('/', 'index')->middleware('can.do:events.view')->name('events');
        Route::get('/create', 'create')->middleware('can.do:events.add')->name('events.create');
        Route::get('/customers', 'customers')->middleware('can.do:events.add')->name('events.customers');
        Route::post('/', 'store')->middleware('can.do:events.add');

        Route::scopeBindings()->prefix('{event}')->group(function () {
            Route::get('/', 'show')->middleware('can.do:events.view')->name('events.show');
            Route::put('/', 'update')->middleware('can.do:events.edit');
            Route::delete('/', 'destroy')->middleware('can.do:events.delete');
            Route::put('/card', 'updateCard')->middleware('can.do:events.edit')->name('events.card');
            // Studio kad yang sama seperti dalam dashboard pelanggan.
            Route::controller(EventStudioController::class)->middleware('can.do:events.edit')->group(function () {
                Route::get('/studio', 'edit')->name('events.studio');
                Route::post('/studio', 'update');
                Route::post('/studio/place', PlaceController::class)->middleware('throttle:30,1,tempat')->name('events.place');
                Route::post('/studio/wish', 'wish')->name('events.wish');
                Route::get('/preview', 'preview')->name('events.preview');
                Route::get('/songs/{song}', 'listen')->withoutScopedBindings()->name('events.song');
            });
            // Latar dan logo skrin dewan, dengan penyunting yang sama seperti pelanggan.
            Route::controller(EventScreenController::class)->middleware('can.do:events.edit')->prefix('screen')->group(function () {
                Route::get('/', 'edit')->name('events.screen');
                Route::post('/', 'update');
                Route::get('/try', 'preview')->name('events.screen.preview');
                Route::get('/files/{file}', 'file')->whereAlphaNumeric('file')->name('events.screen.file');
            });
            Route::controller(EventDrawController::class)->middleware('can.do:events.edit')->group(function () {
                Route::get('/draw', 'show')->name('events.draw');
                Route::post('/draw', 'act')->middleware('throttle:60,1,cabut');
            });
            Route::put('/camera', 'updateCamera')->middleware('can.do:events.edit')->name('events.camera');
            Route::post('/hours', 'updateHours')->middleware('can.do:events.edit')->name('events.hours');
            // Membuka pakej tanpa bayaran sama kuasanya dengan membuat tempahan percuma.
            Route::put('/rights', 'updateRights')->middleware('can.do:events.edit,orders.add')->name('events.rights');
            Route::get('/files/{file}', 'file')->whereIn('file', ['photo', 'gift_qr'])->middleware('can.do:events.view')->name('events.file');
            Route::post('/files/{file}', 'updateFile')->whereIn('file', ['photo', 'gift_qr'])->middleware('can.do:events.edit');
            Route::delete('/files/{file}', 'updateFile')->whereIn('file', ['photo', 'gift_qr'])->middleware('can.do:events.edit');
            Route::put('/album', 'updateAlbum')->middleware('can.do:events.edit')->name('events.album');
            Route::put('/seating', 'updateSeating')->middleware('can.do:events.edit')->name('events.seating');
            Route::post('/rsvps', 'storeRsvp')->middleware('can.do:events.edit')->name('events.rsvps');
            Route::put('/rsvps/{rsvp}', 'updateRsvp')->middleware('can.do:events.edit')->name('events.rsvp');
            Route::delete('/rsvps/{rsvp}', 'destroyRsvp')->middleware('can.do:events.edit');
            Route::get('/media/{media}', 'media')->middleware('can.do:events.view,special.photos')->name('events.media');
            Route::post('/media/{media}/hide', 'hideMedia')->middleware('can.do:events.edit,special.photos')->name('events.media.hide');
            Route::delete('/media/{media}', 'destroyMedia')->middleware('can.do:events.delete,special.photos');
        });
    });

    Route::controller(CustomerController::class)->prefix('customers')->group(function () {
        Route::get('/', 'index')->middleware('can.do:customers.view')->name('customers');
        Route::get('/export', 'export')->middleware('can.do:customers.view,special.export')->name('customers.export');
        Route::post('/', 'store')->middleware('can.do:customers.add');
        Route::get('/{customer}', 'show')->middleware('can.do:customers.view')->name('customers.show');
        Route::put('/{customer}', 'update')->middleware('can.do:customers.edit');
        Route::post('/{customer}/link', 'link')->middleware(['can.do:customers.edit', 'throttle:10,1'])->name('customers.link');
        Route::post('/{customer}/send-verification', 'sendVerification')->middleware(['can.do:customers.edit', 'throttle:10,1'])->name('customers.send-verification');
        Route::post('/{customer}/verify', 'verify')->middleware('can.do:customers.edit')->name('customers.verify');
        Route::post('/{customer}/block', 'block')->middleware('can.do:customers.edit')->name('customers.block');
        Route::delete('/{customer}', 'destroy')->middleware('can.do:customers.delete');
    });

    Route::controller(TicketController::class)->prefix('tickets')->group(function () {
        Route::get('/', 'index')->middleware('can.do:tickets.view')->name('tickets');
        Route::get('/customers', 'customers')->middleware('can.do:tickets.add,customers.view')->name('tickets.customers');
        Route::post('/', 'store')->middleware('can.do:tickets.add');
        Route::get('/{ticket}', 'show')->middleware('can.do:tickets.view')->name('tickets.show');
        Route::post('/{ticket}/reply', 'reply')->middleware(['can.do:tickets.edit', 'throttle:30,1'])->name('tickets.reply');
        Route::post('/{ticket}/resolve', 'resolve')->middleware('can.do:tickets.edit')->name('tickets.resolve');
        Route::delete('/{ticket}', 'destroy')->middleware('can.do:tickets.delete');
    });

    Route::controller(CardController::class)->prefix('cards')->group(function () {
        Route::get('/', 'index')->middleware('can.do:cards.view')->name('cards');
        Route::get('/create', 'create')->middleware('can.do:cards.add')->name('cards.create');
        Route::post('/', 'store')->middleware('can.do:cards.add');
        Route::post('/preview', 'preview')->middleware('can.do:cards.view')->name('cards.preview');
        Route::post('/themes', 'storeTheme')->middleware('can.do:cards.add')->name('cards.themes');
        Route::put('/themes/{theme}', 'updateTheme')->middleware('can.do:cards.edit')->name('cards.theme');
        Route::delete('/themes/{theme}', 'destroyTheme')->middleware('can.do:cards.delete');
        Route::get('/{card}', 'edit')->middleware('can.do:cards.view')->name('cards.edit');
        // POST kerana borang ini boleh membawa gambar.
        Route::post('/{card}', 'update')->middleware('can.do:cards.edit');
        Route::delete('/{card}', 'destroy')->middleware('can.do:cards.delete');
    });

    Route::controller(SongController::class)->prefix('songs')->group(function () {
        Route::get('/', 'index')->middleware('can.do:songs.view')->name('songs');
        Route::post('/', 'store')->middleware('can.do:songs.add');
        Route::post('/categories', 'storeCategory')->middleware('can.do:songs.add')->name('songs.categories');
        Route::put('/categories/{category}', 'updateCategory')->middleware('can.do:songs.edit')->name('songs.category');
        Route::delete('/categories/{category}', 'destroyCategory')->middleware('can.do:songs.delete');
        Route::post('/licences', 'storeLicence')->middleware('can.do:songs.add')->name('songs.licences');
        Route::put('/licences/{licence}', 'updateLicence')->middleware('can.do:songs.edit')->name('songs.licence');
        Route::delete('/licences/{licence}', 'destroyLicence')->middleware('can.do:songs.delete');
        Route::get('/{song}/audio', 'audio')->middleware('can.do:songs.view')->name('songs.audio');
        Route::post('/{song}', 'update')->middleware('can.do:songs.edit')->name('songs.update');
        Route::delete('/{song}', 'destroy')->middleware('can.do:songs.delete');
    });

    Route::controller(PackageController::class)->prefix('packages')->group(function () {
        Route::get('/', 'index')->middleware('can.do:packages.view')->name('packages');
        Route::put('/filters', 'filters')->middleware('can.do:packages.edit')->name('packages.filters');
        Route::put('/addons/{addon}', 'addon')->middleware('can.do:packages.edit')->name('packages.addon');
        Route::put('/{plan}', 'update')->middleware('can.do:packages.edit')->name('packages.update');
    });

    Route::controller(HallController::class)->prefix('halls')->group(function () {
        Route::get('/', 'index')->middleware('can.do:halls.view')->name('halls');
        Route::get('/create', 'create')->middleware('can.do:halls.add')->name('halls.create');
        Route::post('/', 'store')->middleware('can.do:halls.add');
        Route::put('/defaults', 'defaults')->middleware('can.do:halls.edit')->name('halls.defaults');
        Route::get('/{plan}', 'edit')->middleware('can.do:halls.view')->name('halls.edit');
        Route::put('/{plan}', 'update')->middleware('can.do:halls.edit');
        Route::delete('/{plan}', 'destroy')->middleware('can.do:halls.delete');
    });

    Route::get('/logs', [LogController::class, 'index'])->middleware('can.do:logs.view')->name('logs');
    Route::get('/logs/export', [LogController::class, 'export'])->middleware('can.do:logs.view,special.export')->name('logs.export');

    Route::controller(SettingsController::class)->prefix('settings')->group(function () {
        Route::get('/', 'index')->middleware('can.do:settings.view')->name('settings');
        Route::post('/images/{kind}', 'image')->middleware(['can.do:settings.edit', 'throttle:20,1'])->name('settings.image');
        Route::delete('/images/{kind}', 'resetImage')->middleware('can.do:settings.edit');
        Route::post('/blocked', 'block')->middleware('can.do:settings.edit')->name('settings.block');
        Route::delete('/blocked/{blocked}', 'open')->middleware('can.do:settings.edit')->name('settings.open');
        Route::put('/{tab}', 'update')->middleware(['can.do:settings.edit', 'throttle:30,1,tetapan'])->name('settings.update');
    });

    Route::post('/integrations/chip/payment', PaymentTestController::class)->middleware(['can.do:integrations.edit', 'throttle:10,1'])->name('integrations.payment');
    Route::controller(IntegrationController::class)->prefix('integrations')->group(function () {
        Route::get('/', 'index')->middleware('can.do:integrations.view')->name('integrations');
        // Had ini turut menahan percubaan meneka kata laluan staf melalui borang kunci.
        Route::put('/chip/webhook', 'webhook')->middleware(['can.do:integrations.edit', 'throttle:20,1,kunci'])->name('integrations.webhook');
        Route::post('/check', 'check')->middleware(['can.do:integrations.edit', 'throttle:10,1,semak'])->name('integrations.check');
        Route::put('/{service}', 'update')->middleware(['can.do:integrations.edit', 'throttle:20,1,kunci'])->name('integrations.update');
        Route::post('/{service}/test', 'test')->middleware(['can.do:integrations.edit', 'throttle:10,1'])->name('integrations.test');
        Route::delete('/{service}', 'destroy')->middleware(['can.do:integrations.edit', 'throttle:20,1,kunci']);
    });

});

// Laman awam tidak dibuka di domain panel, jadi alamat lain berhenti di sini.
Route::any('/{any}', fn () => abort(404))->where('any', '.*')->name('missing');
