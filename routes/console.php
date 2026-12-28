<?php

use App\Support\AlbumLife;
use App\Support\ConnectionCheck;
use App\Support\Firewall;
use App\Support\Sales;
use App\Support\StrayFiles;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('orders:cancel-stale', function (Sales $sales) {
    $this->info($sales->cancelStale().' tempahan dibatalkan.');
})->purpose('Batalkan tempahan yang terlalu lama tidak dibayar');

Artisan::command('album:clean', function () {
    $this->info(StrayFiles::clean().' fail dibuang.');
})->purpose('Buang fail album yang tertinggal selepas muat naik atau padam yang terputus');

Artisan::command('album:expire', function () {
    $done = AlbumLife::run();
    $this->info("{$done['warned']} e-mel amaran dihantar, {$done['deleted']} fail dipadam.");
})->purpose('Beri amaran kepada tuan rumah, kemudian padam gambar album yang sudah tamat tempoh');

Artisan::command('integrations:check', function (ConnectionCheck $check) {
    $check->daily();
    $this->info('Sambungan disemak.');
})->purpose('Uji semua sambungan, dan ingatkan Administrator tentang kunci lama');

Artisan::command('firewall:clean', function (Firewall $firewall) {
    $firewall->clean();
    $this->info('Sekatan yang tamat dibuang.');
})->purpose('Buang sekatan alamat yang sudah tamat dan kiraan serangan lama');

Schedule::command('integrations:check')->dailyAt('09:00')->timezone(config('admin.timezone'))->withoutOverlapping(30);
Schedule::command('firewall:clean')->daily();
Schedule::command('album:expire')->twiceDaily(10, 16)->timezone(config('admin.timezone'))->withoutOverlapping(60);
Schedule::command('album:clean')->daily()->withoutOverlapping();
Schedule::command('orders:cancel-stale')->hourly()->withoutOverlapping();
Schedule::command('model:prune')->daily();
