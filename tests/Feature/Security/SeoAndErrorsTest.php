<?php

use App\Models\User;

it('sirve un sitemap.xml válido con productos y categorías activos', function () {
    $visible = ownProduct(['name' => 'Visible']);
    $oculto = ownProduct(['name' => 'Oculto', 'is_active' => false]);

    $res = $this->get('/sitemap.xml');

    $res->assertOk();
    expect($res->headers->get('Content-Type'))->toContain('application/xml');
    $xml = simplexml_load_string($res->getContent());
    expect($xml)->not->toBeFalse();

    $body = $res->getContent();
    expect($body)->toContain(route('products.show', $visible))
        ->not->toContain(route('products.show', $oculto))
        ->toContain(route('home'));
});

it('robots.txt apunta al sitemap y bloquea zonas privadas', function () {
    $robots = file_get_contents(public_path('robots.txt'));

    expect($robots)->toContain('Sitemap:')->toContain('Disallow: /admin')->toContain('Disallow: /checkout');
});

it('muestra una página 404 en español', function () {
    $this->get('/esta-ruta-no-existe')->assertNotFound()
        ->assertSee('Página no encontrada')->assertSee('Volver al inicio');
});

it('muestra una página 403 en español al entrar en admin sin permiso', function () {
    $this->actingAs(User::factory()->create())->get('/admin')
        ->assertForbidden()->assertSee('Acceso denegado');
});

it('tiene plantillas de error para los códigos habituales', function (int $code) {
    expect(view()->exists("errors.{$code}"))->toBeTrue();
})->with([403, 404, 419, 429, 500, 503]);

it('expone el health check /up', function () {
    $this->get('/up')->assertOk();
});

it('la home y el catálogo responden 200', function () {
    ownProduct();

    $this->get('/')->assertOk();
    $this->get(route('products.index'))->assertOk();
});
