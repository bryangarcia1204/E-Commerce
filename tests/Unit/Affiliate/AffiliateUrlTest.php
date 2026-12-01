<?php

use App\Services\Affiliate\Networks\GenericNetwork;
use Illuminate\Http\Request;

it('añade tag y sub_id a una URL sin query', function () {
    $url = (new GenericNetwork)->buildAffiliateUrl('https://shop.test/p/1', 'moda-21', 'abc');

    expect($url)->toBe('https://shop.test/p/1?affid=moda-21&sub_id=abc');
});

it('respeta los parámetros existentes de la URL', function () {
    $url = (new GenericNetwork)->buildAffiliateUrl('https://shop.test/p?id=9', 'moda-21', 'abc');

    expect($url)->toStartWith('https://shop.test/p?id=9&')->toContain('affid=moda-21');
});

it('devuelve la URL intacta si no hay tag ni sub_id', function () {
    expect((new GenericNetwork)->buildAffiliateUrl('https://shop.test/p', null, null))
        ->toBe('https://shop.test/p');
});

it('verifica el token del webhook en tiempo constante', function () {
    config(['services.affiliate.generic_webhook_secret' => 's3cret']);
    $net = new GenericNetwork;

    $ok = Request::create('/x', 'POST', [], [], [], ['HTTP_X_AFFILIATE_TOKEN' => 's3cret']);
    $bad = Request::create('/x', 'POST', [], [], [], ['HTTP_X_AFFILIATE_TOKEN' => 'otro']);

    expect($net->verify($ok))->toBeTrue()->and($net->verify($bad))->toBeFalse();
});

it('rechaza el webhook si no hay secreto configurado', function () {
    config(['services.affiliate.generic_webhook_secret' => null]);

    $req = Request::create('/x', 'POST', [], [], [], ['HTTP_X_AFFILIATE_TOKEN' => '']);

    expect((new GenericNetwork)->verify($req))->toBeFalse();
});
