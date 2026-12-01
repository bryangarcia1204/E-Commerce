<?php

use App\Models\AffiliateClick;

beforeEach(function () {
    config(['services.affiliate.amazon_webhook_secret' => 'tok_123']);

    $this->click = AffiliateClick::create([
        'product_id' => dropshipProduct()->id, 'ip_address' => '1.1.1.1',
        'sub_id' => 'sub-abc', 'network' => 'amazon', 'external_store' => 'amazon',
        'redirect_url' => 'https://x.test', 'sale_price' => 20,
        'estimated_commission' => 1, 'commission_amount' => 1, 'status' => 'pending',
    ]);
});

function hook(array $body, ?string $token = 'tok_123', string $network = 'amazon')
{
    $headers = $token === null ? [] : ['X-Amz-Sns-Token' => $token];

    return test()->postJson("/webhooks/affiliate/{$network}", $body, $headers);
}

it('rechaza redes sin integración dedicada (generic y desconocidas)', function () {
    hook(['sub_id' => 'sub-abc'], network: 'nope')->assertNotFound();
    hook(['sub_id' => 'sub-abc'], network: 'generic')->assertNotFound();
});

it('rechaza token inválido o ausente', function () {
    hook(['sub_id' => 'sub-abc'], token: 'mal')->assertStatus(401);
    hook(['sub_id' => 'sub-abc'], token: null)->assertStatus(401);

    expect($this->click->fresh()->status)->toBe('pending');
});

it('exige sub_id', function () {
    hook(['commission' => 3])->assertStatus(422);
});

it('convierte el clic y guarda la comisión real', function () {
    hook(['sub_id' => 'sub-abc', 'commission' => 4.5, 'order_id' => 'AMZ-1'])->assertOk();

    $c = $this->click->fresh();
    expect($c->status)->toBe('converted')
        ->and((float) $c->commission_amount)->toBe(4.5)
        ->and($c->external_order_id)->toBe('AMZ-1')
        ->and($c->converted_at)->not->toBeNull();
});

it('es idempotente con el mismo order_id', function () {
    hook(['sub_id' => 'sub-abc', 'commission' => 4.5, 'order_id' => 'AMZ-1'])->assertOk();
    hook(['sub_id' => 'sub-abc', 'commission' => 9.9, 'order_id' => 'AMZ-1'])
        ->assertOk()->assertJson(['status' => 'already_processed']);

    expect((float) $this->click->fresh()->commission_amount)->toBe(4.5);
});

it('no reconvierte un clic rechazado en conciliación', function () {
    $this->click->update(['status' => 'rejected']);

    hook(['sub_id' => 'sub-abc', 'commission' => 4.5])->assertOk()->assertJson(['status' => 'ignored']);

    expect($this->click->fresh()->status)->toBe('rejected');
});

it('ignora con 200 un sub_id desconocido', function () {
    hook(['sub_id' => 'no-existe'])->assertOk()->assertJson(['status' => 'ignored']);
});
