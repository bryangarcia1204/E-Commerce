<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Añade cabeceras HTTP de seguridad recomendadas para producción.
 * Especialmente importante cuando la app se sirve detrás de un proxy / CDN.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // No tocar respuestas de streaming ni archivos binarios grandes.
        if ($response->isSuccessful() || $response->isClientError() || $response->isServerError()) {
            // Anti-clickjacking
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

            // Anti-MIME sniffing
            $response->headers->set('X-Content-Type-Options', 'nosniff');

            // Referrer (no filtrar: solo origen para evitar fugas en enlaces salientes)
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

            // Permisos de la plataforma web (desactiva cámara, micro, geo, etc.)
            $response->headers->set(
                'Permissions-Policy',
                'camera=(), microphone=(), geolocation=(), payment=(self "https:")'
            );

            $this->applyCsp($response);

            // HSTS sólo cuando servimos por HTTPS y APP_ENV=production.
            if ($request->isSecure() && app()->environment('production')) {
                $response->headers->set(
                    'Strict-Transport-Security',
                    'max-age=31536000; includeSubDomains; preload'
                );
            }
        }

        return $response;
    }

    /** Content-Security-Policy configurable (config/security.php). */
    private function applyCsp(Response $response): void
    {
        $mode = config('security.csp.mode', 'off');

        if (! in_array($mode, ['enforce', 'report-only'], true)) {
            return;
        }

        $extra = fn (string $key) => trim((string) config("security.csp.{$key}", ''));

        $directives = [
            "default-src 'self'",
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://js.stripe.com ".$extra('script_extra'),
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net",
            "font-src 'self' data: https://fonts.bunny.net",
            "img-src 'self' data: blob: https: ".$extra('img_extra'),
            "connect-src 'self' https://api.stripe.com ".$extra('connect_extra'),
            "frame-src 'self' https://js.stripe.com https://hooks.stripe.com ".$extra('frame_extra'),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'self'",
        ];

        $header = $mode === 'enforce'
            ? 'Content-Security-Policy'
            : 'Content-Security-Policy-Report-Only';

        $response->headers->set($header, implode('; ', array_map('trim', $directives)));
    }
}
