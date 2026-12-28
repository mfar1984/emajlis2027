<?php

use App\Http\Middleware\AdminPanel;
use App\Http\Middleware\AdminRequest;
use App\Http\Middleware\EnsurePermission;
use App\Http\Middleware\EnsureStaffIsActive;
use App\Http\Middleware\Guard;
use App\Http\Middleware\MainHost;
use App\Http\Middleware\MarketingGate;
use App\Http\Middleware\OwnEvent;
use App\Http\Middleware\PrivatePage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Panel didaftarkan dahulu, supaya /login di domainnya tidak dijawab oleh /login pelanggan.
            Route::middleware('admin')->domain(config('admin.host'))->name('admin.')->group(base_path('routes/admin.php'));
            Route::group([], base_path('routes/web.php'));
            Route::group([], base_path('routes/marketing.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(MainHost::class);
        // Berjalan selepas proksi dikenali, supaya yang disekat ialah alamat pelawat dan bukan alamat Cloudflare.
        $middleware->append(Guard::class);
        $middleware->trustProxies(at: (require __DIR__.'/../config/proxies.php')['cloudflare'], headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PROTO);
        $middleware->alias([
            'own.event' => OwnEvent::class,
            'staff.active' => EnsureStaffIsActive::class,
            'can.do' => EnsurePermission::class,
        ]);
        $middleware->group('marketing', [MarketingGate::class, SubstituteBindings::class]);
        $middleware->group('admin', ['web', AdminRequest::class, 'inertia.encrypt', AdminPanel::class]);

        // Bahasa ditetapkan sebelum log masuk disemak, supaya pelawat dibawa ke halaman log masuk dalam bahasa yang sama.
        $middleware->group('customer', [MarketingGate::class, 'web', PrivatePage::class]);

        // Dua pintu masuk: staf di domain panel, dan pelanggan di laman hadapan dalam bahasa halaman yang dibuka.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->getHost() === config('admin.host') ? route('admin.login') : lroute('log-masuk'));
        $middleware->redirectUsersTo(fn (Request $request) => $request->getHost() === config('admin.host') ? route('admin.overview') : lroute('majlis'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Alamat yang tidak wujud tiada laluan yang menetapkan bahasanya, jadi awalan alamat yang menentukannya.
        $exceptions->render(function (NotFoundHttpException $error, Request $request) {
            if (! $request->route() && $request->getHost() !== config('admin.host')) {
                app()->setLocale(isset(site_locales()[$request->segment(1)]) ? $request->segment(1) : config('site.default_locale'));
            }
        });

        // Ralat dalam panel admin dipaparkan dengan rupa panel, kecuali semasa membangun supaya butirannya kelihatan.
        $exceptions->respond(function (Response $response, Throwable $error, Request $request) {
            $status = $response->getStatusCode();

            // Borang pelanggan yang dibuka terlalu lama: kembali ke borang itu dengan token baharu.
            if ($status === 419 && $request->route() && $request->getHost() !== config('admin.host') && ! $request->expectsJson()) {
                return back()->withInput($request->except(['password', '_token']))->withErrors(['session' => __('akaun.error.session')]);
            }

            if ($request->getHost() !== config('admin.host') || ! in_array($status, [403, 404, 419, 429, 500, 503]) || $request->expectsJson() && ! $request->inertia()) {
                return $response;
            }

            if ($status >= 500 && config('app.debug')) {
                return $response;
            }

            if ($status === 419) {
                return back()->withErrors(['session' => __('admin.errors.session')]);
            }

            Inertia::setRootView('admin');

            return Inertia::render('Error', [
                'title' => __("admin.errors.$status.title"),
                'about' => __("admin.errors.$status.about"),
                'home' => __('admin.errors.home'),
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
