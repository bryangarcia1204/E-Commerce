<?php

use App\Models\AffiliateClick;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

it('redirige a la tienda con tag y sub_id y registra el clic', function () {
    $p = dropshipProduct();

    $res = $this->get(route('affiliate.redirect', $p));

    $res->assertRedirect();
    $location = $res->headers->get('Location');
    expect($location)->toStartWith('https://www.amazon.es/dp/B000TEST')->toContain('moda-21');
    expect($res->headers->get('Cache-Control'))->toContain('no-store');

    $click = AffiliateClick::firstOrFail();
    expect($click->product_id)->toBe($p->id)->and($click->status)->toBe('pending');
    expect($location)->toContain($click->sub_id);
});

it('vincula el clic al usuario autenticado', function () {
    $user = User::factory()->create();
    $p = dropshipProduct();

    $this->actingAs($user)->get(route('affiliate.redirect', $p));

    expect(AffiliateClick::first()->user_id)->toBe($user->id);
});

it('bloquea destinos fuera de la lista blanca (anti open-redirect)', function () {
    $p = dropshipProduct(['external_url' => 'https://evil.example.com/phish']);

    $this->get(route('affiliate.redirect', $p))->assertForbidden();

    expect(AffiliateClick::count())->toBe(0);
});

it('da 404 a productos sin tienda externa, inactivos o con URL inválida', function () {
    $this->get(route('affiliate.redirect', ownProduct()))->assertNotFound();
    $this->get(route('affiliate.redirect', dropshipProduct(['is_active' => false])))->assertNotFound();
    $this->get(route('affiliate.redirect', dropshipProduct(['external_url' => 'javascript:alert(1)'])))->assertNotFound();
});

it('limita a 30 redirecciones por minuto e IP', function () {
    $p = dropshipProduct();
    RateLimiter::clear('affiliate-redirect:127.0.0.1');

    foreach (range(1, 30) as $_) {
        $this->get(route('affiliate.redirect', $p))->assertRedirect();
    }

    $this->get(route('affiliate.redirect', $p))->assertStatus(429);
});
