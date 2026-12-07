<?php

use App\Keuangan\Http\Middleware\EnsureAksesKeuangan;
use App\Keuangan\Http\Middleware\EnsureUserHasPermission;
use App\Keuangan\Http\Middleware\EnsureUserHasRole;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            // Modul Keuangan (pindahan aplikasi gkt): sesi login /admin, bukan token.
            Route::middleware('web')->prefix('api/keuangan')->group(base_path('routes/keuangan.php'));
        },
    )
    ->withCommands([__DIR__.'/../app/Keuangan/Console/Commands'])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'keuangan' => EnsureAksesKeuangan::class,
            'keuangan.role' => EnsureUserHasRole::class,
            'keuangan.permission' => EnsureUserHasPermission::class,
        ]);
        $middleware->redirectGuestsTo(fn () => route('filament.admin.auth.login'));
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
