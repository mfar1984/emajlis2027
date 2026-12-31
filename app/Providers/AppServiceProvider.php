<?php

namespace App\Providers;

use App\Support\CardCatalog;
use App\Support\CardStudio;
use App\Support\Chip;
use App\Support\ChipSimulator;
use App\Support\Firewall;
use App\Support\Settings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->app->singleton(Firewall::class, fn () => new Firewall(config('admin.firewall_file')));
        $this->app->singleton(Settings::class, fn () => new Settings(config('admin.settings_file')));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Ramai tetamu menjawab melalui IP telco atau WiFi yang sama, jadi had dikira bagi setiap kad atau pautan keluarga.
        RateLimiter::for('rsvp', fn (Request $request) => $request->route('token')
            ? Limit::perMinutes(10, 30)->by('keluarga|'.$request->route('token'))
            : Limit::perMinutes(10, 60)->by("umum|{$request->route('slug')}|{$request->ip()}"));

        // Satu telefon, dan semua telefon di belakang satu WiFi dewan.
        RateLimiter::for('kamera', fn (Request $request) => [
            Limit::perMinutes(10, 120)->by("kamera|{$request->route('slug')}|".sha1((string) json_encode($request->input('device')))),
            Limit::perMinutes(10, 1500)->by("kamera-ip|{$request->ip()}"),
        ]);
        RateLimiter::for('nama', fn (Request $request) => Limit::perMinutes(10, 600)->by("nama-ip|{$request->ip()}"));

        // Cache config mesti kekal dengan nilai .env sahaja. Jika tidak, kunci rahsia tertulis di dalamnya
        // dan tetapan lama tetap hidup selepas ia ditukar dalam panel.
        if (! $this->app->runningConsoleCommand('config:cache', 'optimize')) {
            $this->app->make(Settings::class)->apply();
        }

        // Halaman yang tidak wujud tiada laluan, jadi ia memakai bahasa asal laman.
        $this->app->setLocale(config('site.default_locale'));
    }
}
