<?php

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

Schedule::command('album:clean')->daily()->withoutOverlapping();
Schedule::command('orders:cancel-stale')->hourly()->withoutOverlapping();
Schedule::command('model:prune')->daily();
