<?php

it('envía las cabeceras de seguridad básicas', function () {
    $res = $this->get('/');

    expect($res->headers->get('X-Frame-Options'))->toBe('SAMEORIGIN')
        ->and($res->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($res->headers->get('Referrer-Policy'))->toBe('strict-origin-when-cross-origin')
        ->and($res->headers->get('Permissions-Policy'))->toContain('camera=()');
});

it('no envía CSP cuando está desactivada (modo off)', function () {
    config(['security.csp.mode' => 'off']);

    expect($this->get('/')->headers->has('Content-Security-Policy'))->toBeFalse();
});

it('envía una CSP restrictiva en modo enforce', function () {
    config(['security.csp.mode' => 'enforce']);

    $csp = $this->get('/')->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'self'")
        ->toContain("base-uri 'self'")
        ->toContain('https://js.stripe.com');
});

it('en report-only usa la cabecera de solo informe', function () {
    config(['security.csp.mode' => 'report-only']);

    $res = $this->get('/');

    expect($res->headers->has('Content-Security-Policy-Report-Only'))->toBeTrue()
        ->and($res->headers->has('Content-Security-Policy'))->toBeFalse();
});

it('permite añadir el origen del proveedor de anuncios a la CSP', function () {
    config(['security.csp.mode' => 'enforce', 'security.csp.script_extra' => 'https://ads.example.com']);

    expect($this->get('/')->headers->get('Content-Security-Policy'))->toContain('https://ads.example.com');
});

it('añade HSTS solo en producción y por HTTPS', function () {
    $this->get('/')->assertHeaderMissing('Strict-Transport-Security');

    $this->app['env'] = 'production';
    $this->get('https://localhost/')->assertHeader('Strict-Transport-Security');
});
