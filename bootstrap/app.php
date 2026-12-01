<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Cabeceras de seguridad para producción (HSTS, X-Frame-Options,
        // X-Content-Type-Options, Referrer-Policy, Permissions-Policy).
        $middleware->append(SecurityHeaders::class);

        // Confianza de proxies (balanceadores / CDN / terminación TLS).
        // En producción solo se confía en los proxies indicados en
        // TRUSTED_PROXIES (IPs/CIDR separados por coma, o "*" si el
        // balanceador no tiene IP fija). Sin valor: ninguno. En local/test
        // se acepta cualquiera para trabajar detrás de túneles.
        $trusted = env('TRUSTED_PROXIES');
        $middleware->trustProxies(at: $trusted !== null && $trusted !== ''
            ? array_map('trim', explode(',', $trusted))
            : (env('APP_ENV') === 'production' ? [] : '*'));

        // Alias de middleware de la aplicación.
        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
        ]);

        // Excluir webhooks de CSRF (los firma el proveedor con su propio
        // mecanismo: HMAC compartida, no tokens de sesión).
        $middleware->preventRequestForgery(except: [
            'webhooks/affiliate/*',
            'webhooks/stripe',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
