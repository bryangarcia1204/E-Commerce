<?php

use App\Models\User;

it('añade un producto al carrito de invitado', function () {
    $p = ownProduct();

    $this->post(route('cart.add', $p), ['quantity' => 2])->assertRedirect();

    $this->get(route('cart.index'))->assertOk()->assertSee($p->name);
});

it('no permite superar el stock disponible', function () {
    $p = ownProduct(['stock' => 3]);

    $this->post(route('cart.add', $p), ['quantity' => 99]);

    expect(session('cart')[$p->id]['quantity'])->toBe(3);
});

it('no añade productos sin stock ni inactivos', function () {
    $sinStock = ownProduct(['stock' => 0]);
    $inactivo = ownProduct(['is_active' => false]);

    $this->post(route('cart.add', $sinStock))->assertSessionHas('error');
    $this->post(route('cart.add', $inactivo))->assertSessionHas('error');

    expect(session('cart', []))->toBeEmpty();
});

it('persiste el carrito en BD para usuarios autenticados', function () {
    $user = User::factory()->create();
    $p = ownProduct();

    $this->actingAs($user)->post(route('cart.add', $p), ['quantity' => 2]);

    $this->assertDatabaseHas('cart_items', ['product_id' => $p->id, 'quantity' => 2]);
});

it('vacía el carrito', function () {
    $p = ownProduct();
    $this->post(route('cart.add', $p));

    $this->post(route('cart.clear'))->assertRedirect();

    expect(session('cart', []))->toBeEmpty();
});
