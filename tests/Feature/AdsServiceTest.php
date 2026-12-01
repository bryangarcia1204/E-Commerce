<?php

use App\Models\Ad;
use App\Services\AdsService;
use Illuminate\Support\Facades\Cache;

beforeEach(fn () => config(['services.ads.enabled' => true]));

it('devuelve un Ad real desde la caché con serializable_classes=false', function () {
    // Caché con el mismo ajuste que producción: serializa y no deserializa
    // objetos (el store array de pruebas no serializa por defecto).
    config(['cache.stores.array.serialize' => true, 'cache.serializable_classes' => false]);
    Cache::purge();

    $ad = Ad::create([
        'name' => 'Banner', 'provider' => 'internal', 'position' => 'home_top',
        'type' => 'image', 'image_url' => '/img/ads/banner-1.svg',
        'target_url' => 'https://example.com', 'is_active' => true,
    ]);
    $svc = app(AdsService::class);

    $first = $svc->forPosition($ad->position);   // miss: consulta BD
    $second = $svc->forPosition($ad->position);  // hit: lee de caché

    expect($first)->toBeInstanceOf(Ad::class)
        ->and($second)->toBeInstanceOf(Ad::class)
        ->and($second->id)->toBe($ad->id)
        ->and($second->exists)->toBeTrue();
});

it('devuelve null (y lo recuerda) si la posición no tiene anuncio', function () {
    $svc = app(AdsService::class);

    expect($svc->forPosition('inexistente'))->toBeNull()
        ->and($svc->forPosition('inexistente'))->toBeNull();
});

it('devuelve null con los anuncios desactivados', function () {
    config(['services.ads.enabled' => false]);

    expect(app(AdsService::class)->forPosition('home_top'))->toBeNull();
});
