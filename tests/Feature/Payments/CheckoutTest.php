<?php

use App\Models\Order;
use App\Models\Settlement;
use App\Models\User;
use App\Services\WalletService;

function cartWith(User $user, $product, int $qty = 1): void
{
    test()->actingAs($user)->post(route('cart.add', $product), ['quantity' => $qty]);
}

function cardPayload(array $o = []): array
{
    return checkoutPayload(array_merge([
        'payment_method' => 'card',
        'card_holder' => 'Ana Pérez',
        'card_number' => '4242424242424242',
        'card_exp_month' => 12,
        'card_exp_year' => (int) now()->format('Y') + 2,
        'card_cvc' => '123',
    ], $o));
}

beforeEach(function () {
    config(['services.stripe.secret' => null]); // fuerza SandboxGateway
    $this->user = User::factory()->create();
});

it('exige iniciar sesión para el checkout', function () {
    $this->get(route('checkout.index'))->assertRedirect(route('login'));
    $this->post(route('checkout.store'), checkoutPayload())->assertRedirect(route('login'));
});

it('redirige al carrito si está vacío', function () {
    $this->actingAs($this->user)->get(route('checkout.index'))->assertRedirect(route('cart.index'));
    $this->actingAs($this->user)->post(route('checkout.store'), checkoutPayload())->assertRedirect(route('cart.index'));
});

it('crea un pedido contra reembolso y descuenta stock', function () {
    $p = ownProduct(['price' => 60, 'stock' => 5]);
    cartWith($this->user, $p, 2);

    $res = $this->actingAs($this->user)->post(route('checkout.store'), checkoutPayload());

    $order = Order::firstOrFail();
    $res->assertRedirect(route('checkout.success', $order));

    expect((float) $order->total)->toBe(120.0)
        ->and($order->payment_status)->toBe(Order::PAYMENT_PENDING)
        ->and($p->fresh()->stock)->toBe(3);
    $this->assertDatabaseHas('order_items', ['order_id' => $order->id, 'quantity' => 2]);
});

it('añade gastos de envío por debajo del umbral gratuito', function () {
    cartWith($this->user, ownProduct(['price' => 10]));

    $this->actingAs($this->user)->post(route('checkout.store'), checkoutPayload());

    expect((float) Order::first()->shipping)->toBe(4.99);
});

it('cobra con tarjeta sandbox y marca el pedido como pagado', function () {
    cartWith($this->user, ownProduct(['price' => 60]));

    $this->actingAs($this->user)->post(route('checkout.store'), cardPayload())->assertRedirect();

    $order = Order::firstOrFail();
    expect($order->payment_status)->toBe(Order::PAYMENT_PAID)
        ->and(data_get($order->external_refs, 'payment.transaction_id'))->toStartWith('sbx_pi_');
    expect(Settlement::where('order_id', $order->id)
        ->where('type', Settlement::TYPE_RECEIVABLE_CUSTOMER)->value('status'))
        ->toBe(Settlement::STATUS_SETTLED);
});

it('repone el stock y no cobra si el banco rechaza la tarjeta', function () {
    $p = ownProduct(['price' => 60, 'stock' => 5]);
    cartWith($this->user, $p, 2);

    $this->actingAs($this->user)
        ->post(route('checkout.store'), cardPayload(['card_number' => '4000000000000002']))
        ->assertSessionHas('error');

    expect($p->fresh()->stock)->toBe(5);
    $order = Order::first();
    expect($order?->payment_status)->not->toBe(Order::PAYMENT_PAID);
    expect($order?->status)->toBe(Order::STATUS_CANCELLED);
});

it('paga con billetera y debita el saldo', function () {
    app(WalletService::class)->credit($this->user, 10000, 'promo');
    cartWith($this->user, ownProduct(['price' => 60]));

    $this->actingAs($this->user)
        ->post(route('checkout.store'), checkoutPayload(['payment_method' => 'wallet']))
        ->assertRedirect();

    $order = Order::firstOrFail();
    expect($order->payment_status)->toBe(Order::PAYMENT_PAID)
        ->and(app(WalletService::class)->balance($this->user))->toBe(4000);
});

it('rechaza el pago con billetera si no hay saldo y no crea pedido', function () {
    $p = ownProduct(['price' => 60, 'stock' => 5]);
    cartWith($this->user, $p);

    $this->actingAs($this->user)
        ->post(route('checkout.store'), checkoutPayload(['payment_method' => 'wallet']))
        ->assertSessionHas('error');

    expect(Order::count())->toBe(0)->and($p->fresh()->stock)->toBe(5);
});

it('no vende más unidades que el stock', function () {
    $p = ownProduct(['price' => 60, 'stock' => 5]);
    cartWith($this->user, $p, 2);
    $p->update(['stock' => 1]); // otro cliente compró mientras tanto

    $this->actingAs($this->user)->post(route('checkout.store'), checkoutPayload());

    // El carrito se recorta al stock real: se vende 1 y nunca queda negativo.
    expect(Order::firstOrFail()->items()->sum('quantity'))->toBe(1)
        ->and($p->fresh()->stock)->toBe(0);
});

it('no crea pedido si el producto se agota por completo', function () {
    $p = ownProduct(['price' => 60, 'stock' => 5]);
    cartWith($this->user, $p);
    $p->update(['stock' => 0]);

    $this->actingAs($this->user)->post(route('checkout.store'), checkoutPayload());

    expect(Order::count())->toBe(0)->and($p->fresh()->stock)->toBe(0);
});

it('un pedido solo dropshipping no cobra ni descuenta stock local', function () {
    $d = dropshipProduct(['price' => 100, 'stock' => 7]);
    cartWith($this->user, $d);

    $this->actingAs($this->user)
        ->post(route('checkout.store'), checkoutPayload(['payment_method' => 'card', 'card_number' => null]))
        ->assertRedirect();

    $order = Order::firstOrFail();
    expect($d->fresh()->stock)->toBe(7)
        ->and((float) $order->margin_total)->toBe(90.0)
        ->and((float) $order->commission_total)->toBe(5.0);
});

it('valida los campos obligatorios y el método de pago', function () {
    cartWith($this->user, ownProduct());

    $this->actingAs($this->user)
        ->post(route('checkout.store'), ['payment_method' => 'bitcoin'])
        ->assertSessionHasErrors(['customer_name', 'customer_email', 'shipping_address', 'payment_method']);
});

it('no permite usar el método de pago guardado de otro usuario', function () {
    $otro = User::factory()->create();
    $pm = $otro->paymentMethods()->create([
        'type' => 'card', 'provider' => 'visa', 'last4' => '4242',
        'expires_at' => '12/30', 'token' => 'demo_x', 'is_default' => true,
    ]);
    cartWith($this->user, ownProduct(['price' => 60]));

    $this->actingAs($this->user)
        ->post(route('checkout.store'), checkoutPayload(['payment_method' => 'card', 'saved_payment_method_id' => $pm->id]))
        ->assertSessionHas('error');

    expect(Order::count())->toBe(0);
});

it('impide ver la página de éxito de un pedido ajeno (IDOR)', function () {
    $order = Order::factory()->create(['user_id' => $this->user->id]);

    $this->actingAs(User::factory()->create())->get(route('checkout.success', $order))->assertForbidden();
    $this->actingAs($this->user)->get(route('checkout.success', $order))->assertOk();
    $this->actingAs(adminUser())->get(route('checkout.success', $order))->assertOk();
});
