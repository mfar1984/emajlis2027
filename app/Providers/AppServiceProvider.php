<?php

namespace App\Providers;

use App\Support\CardCatalog;
use App\Support\CardStudio;
use App\Support\Chip;
use App\Support\ChipSimulator;
use App\Support\Settings;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(CardCatalog::class, fn () => new CardCatalog(public_path('koleksi-kad'), public_path('koleksi-kad-panel')));
        $this->app->singleton(CardStudio::class, fn ($app) => new CardStudio($app->make(CardCatalog::class), public_path('koleksi-kad-panel')));
        $this->app->bind(Chip::class, fn () => ChipSimulator::wanted() ? new ChipSimulator : new Chip);
        $this->app->singleton(Settings::class, fn () => new Settings(config('admin.settings_file')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Cache config mesti kekal dengan nilai .env sahaja. Jika tidak, kunci rahsia tertulis di dalamnya
        // dan tetapan lama tetap hidup selepas ia ditukar dalam panel.
        if (! $this->app->runningConsoleCommand('config:cache', 'optimize')) {
            $this->app->make(Settings::class)->apply();
        }
    }
}
