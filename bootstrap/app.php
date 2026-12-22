<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Http\Request;
use App\Providers\TenancyServiceProvider;
use App\Http\Middleware\LogUserActivity;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\InitializeTenancyBySlug;

return Application::configure(basePath: dirname(__DIR__))
    ->withProviders([
        TenancyServiceProvider::class,
    ])
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Derrière le proxy o2switch (HTTPS terminé par Apache) :
        // sans cela, route()/url() génèrent des URL http:// qui sont
        // bloquées en contenu mixte depuis les pages https
        $middleware->trustProxies(at: '*');

        $middleware->alias([
            'log.activity' => LogUserActivity::class,
            'tenancy.slug' => InitializeTenancyBySlug::class,
            'super.admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
        ]);
        $middleware->append(LogUserActivity::class);
        $middleware->append(SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Notifie par email les erreurs en production (throttle 15 min
        // par erreur) — voir App\Services\ErrorReporter
        $exceptions->report(function (\Throwable $e) {
            app(\App\Services\ErrorReporter::class)->report($e);
        });

        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->is('logout') || $request->routeIs('logout')) {
                auth()->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return redirect()->route('login')
                    ->with('success', 'Vous avez été déconnecté.');
            }
        });

        // Asset tenant introuvable sur le domaine central (tenancy par
        // domaine, non utilisée ici) : simple 404, pas une erreur serveur
        $exceptions->render(function (\Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException $e, Request $request) {
            return response()->view('errors.404', [], 404);
        });
    })->create();
