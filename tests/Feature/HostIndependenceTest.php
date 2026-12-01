<?php

use App\Models\Ad;

it('el HTML cacheado usa el host de cada petición (túnel, IP local, dominio)', function (string $path) {
    $p = ownProduct(['name' => 'Vestido test', 'slug' => 'vestido-test', 'image' => 'products/a.webp']);

    // 1ª petición desde la IP local: rellena la caché.
    $local = $this->get('http://127.0.0.1:8000'.$path)->assertOk()->getContent();
    expect($local)->toContain('http://127.0.0.1:8000/productos/vestido-test');

    // 2ª petición (cache HIT) desde el túnel de Cloudflare, con HTTPS.
    $tunnel = $this->get('https://demo.trycloudflare.com'.$path)->assertOk()->getContent();

    expect($tunnel)->toContain('https://demo.trycloudflare.com/productos/vestido-test')
        ->toContain('https://demo.trycloudflare.com/storage/products/a.webp')
        ->not->toContain('127.0.0.1')
        ->not->toContain('__APP_HOST__');
})->with(['home' => ['/'], 'catálogo' => ['/productos']]);

it('la ficha de producto cacheada tampoco arrastra el host anterior', function () {
    $p = ownProduct(['slug' => 'camisa-x']);

    $this->get('http://localhost:8000/productos/camisa-x')->assertOk();
    $res = $this->get('https://demo.trycloudflare.com/productos/camisa-x')->assertOk()->getContent();

    expect($res)->not->toContain('localhost:8000')->not->toContain('__APP_HOST__');
});

it('los banners de anuncios usan rutas relativas y el clic redirige dentro del mismo host', function () {
    config(['services.ads.enabled' => true]);
    $ad = Ad::create([
        'name' => 'B', 'provider' => 'internal', 'position' => Ad::POSITION_HOME_MID,
        'type' => Ad::TYPE_IMAGE, 'image_url' => '/img/ads/banner-1.svg',
        'target_url' => '/productos', 'is_active' => true,
    ]);

    $html = $this->get('https://demo.trycloudflare.com/')->assertOk()->getContent();
    expect($html)->toContain('src="/img/ads/banner-1.svg"');

    $this->get('https://demo.trycloudflare.com/ads/click/'.$ad->id)
        ->assertRedirect('https://demo.trycloudflare.com/productos');
});

it('la migración convierte anuncios con URLs locales en rutas relativas', function () {
    $local = Ad::create([
        'name' => 'L', 'provider' => 'internal', 'position' => 'home_mid', 'type' => 'image',
        'image_url' => 'http://localhost:8000/img/ads/banner-3.svg',
        'target_url' => 'http://127.0.0.1:8000/productos?sort=price_asc#x', 'is_active' => true,
    ]);
    $externo = Ad::create([
        'name' => 'E', 'provider' => 'internal', 'position' => 'home_mid', 'type' => 'image',
        'image_url' => 'https://cdn.marca.com/b.png', 'target_url' => 'https://marca.com/oferta', 'is_active' => true,
    ]);

    (require database_path('migrations/2026_12_01_000003_make_ads_urls_relative.php'))->up();

    expect($local->fresh()->image_url)->toBe('/img/ads/banner-3.svg')
        ->and($local->fresh()->target_url)->toBe('/productos?sort=price_asc#x')
        ->and($externo->fresh()->image_url)->toBe('https://cdn.marca.com/b.png')
        ->and($externo->fresh()->target_url)->toBe('https://marca.com/oferta');
});

it('los enlaces de paginación del catálogo cacheado usan el host de la petición', function () {
    foreach (range(1, 14) as $i) {
        ownProduct(['slug' => "producto-{$i}"]);
    }

    $this->get('http://127.0.0.1:8000/productos')->assertOk();
    $html = $this->get('https://demo.trycloudflare.com/productos')->assertOk()->getContent();

    expect($html)->toContain('https://demo.trycloudflare.com/productos?page=2')
        ->not->toContain('127.0.0.1')
        ->not->toContain('__APP_HOST__');
});
