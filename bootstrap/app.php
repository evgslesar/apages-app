<?php

use App\Http\Middleware\DomainRoutingMiddleware;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Runs before routing: a parked domain never reaches the panel.
        $middleware->prepend(DomainRoutingMiddleware::class);

        // The preview route is guarded by `auth`, and the application has no
        // `login` route of its own: without this callback Laravel would answer
        // guests with 401 instead of sending them to the panel login screen.
        $middleware->redirectGuestsTo(fn (): string => route('filament.admin.auth.login'));

        // Nginx runs on the same host and is the only proxy in front of PHP.
        // Real client IPs come from the Cloudflare real_ip module, so the
        // forwarded headers only need to be trusted from loopback instead of
        // from every peer.
        $middleware->trustProxies(
            at: ['127.0.0.1', '::1'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
