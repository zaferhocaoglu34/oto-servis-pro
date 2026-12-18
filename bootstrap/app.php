<?php

use App\Modules\Platform\Http\Middleware\AuthenticatePlatformAdmin;
use App\Modules\Provisioning\Http\Middleware\EnsureRegistrationEnabled;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware('web')
                ->domain(config('platform.admin_subdomain').'.'.config('platform.domain'))
                ->name('admin.')
                ->group(base_path('routes/admin.php'));
        },
    )
    ->withCommands([
        __DIR__.'/../app/Modules/Platform/Console',
        __DIR__.'/../app/Modules/Tenancy/Console',
        __DIR__.'/../app/Modules/Provisioning/Console',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'admin.auth' => AuthenticatePlatformAdmin::class,
            'registration.enabled' => EnsureRegistrationEnabled::class,
        ]);

        // Oturum açmış admin giriş sayfasına gelirse panele yönlendirilir.
        $middleware->redirectUsersTo(fn (Request $request) => $request->routeIs('admin.*') ? route('admin.dashboard') : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
