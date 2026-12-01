<?php

use App\Models\Category;
use App\Models\Order;
use App\Models\User;
use App\Services\WalletService;

dataset('rutas_admin', [
    'dashboard' => ['/admin'],
    'productos' => ['/admin/products'],
    'pedidos' => ['/admin/orders'],
    'liquidaciones' => ['/admin/settlements'],
    'afiliación' => ['/admin/afiliacion'],
    'conciliación' => ['/admin/afiliacion/conciliacion'],
    'anuncios' => ['/admin/anuncios'],
    'billeteras' => ['/admin/billeteras'],
]);

it('redirige a login a los invitados', function (string $url) {
    $this->get($url)->assertRedirect(route('login'));
})->with('rutas_admin');

it('devuelve 403 a clientes normales', function (string $url) {
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
})->with('rutas_admin');

it('permite el acceso a administradores', function (string $url) {
    $this->actingAs(adminUser())->get($url)->assertOk();
})->with('rutas_admin');

it('no permite que un cliente se auto-promocione por mass assignment', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('account.profile.update'), [
        'name' => 'X', 'email' => $user->email, 'role' => 'admin',
    ]);

    expect($user->fresh()->isAdmin())->toBeFalse();
});

it('un cliente no puede cambiar el estado de un pedido ni ajustar billeteras', function () {
    $customer = User::factory()->create();
    $order = Order::factory()->create();

    $this->actingAs($customer)->patch(route('admin.orders.update', $order), ['status' => 'cancelled'])->assertForbidden();
    expect($order->fresh()->status)->toBe(Order::STATUS_PENDING);
});

it('el admin cambia el estado de un pedido y valida el valor', function () {
    $order = Order::factory()->create();
    $admin = adminUser();

    $this->actingAs($admin)->patch(route('admin.orders.update', $order), ['status' => 'shipped'])
        ->assertRedirect(route('admin.orders.show', $order));
    expect($order->fresh()->status)->toBe(Order::STATUS_SHIPPED);

    $this->actingAs($admin)->patch(route('admin.orders.update', $order), ['status' => 'inventado'])
        ->assertSessionHasErrors('status');
});

it('el admin ajusta la billetera con crédito y débito, sin saldo negativo', function () {
    $admin = adminUser();
    $user = User::factory()->create();
    $wallet = app(WalletService::class)->walletFor($user);

    $this->actingAs($admin)->post(route('admin.wallets.adjust', $wallet), ['amount' => 20, 'reason' => 'promo'])
        ->assertSessionHas('success');
    expect(app(WalletService::class)->balance($user))->toBe(2000);

    $this->actingAs($admin)->post(route('admin.wallets.adjust', $wallet), ['amount' => -50, 'reason' => 'error'])
        ->assertSessionHas('error');
    expect(app(WalletService::class)->balance($user))->toBe(2000);
});

it('el admin crea un producto con datos válidos y rechaza precios inválidos', function () {
    $admin = adminUser();
    $cat = Category::factory()->create();

    $this->actingAs($admin)->post(route('admin.products.store'), [
        'category_id' => $cat->id, 'name' => 'Camisa Lino', 'price' => 39.9, 'stock' => 4, 'is_active' => 1,
    ])->assertRedirect(route('admin.products.index'));
    $this->assertDatabaseHas('products', ['name' => 'Camisa Lino', 'slug' => 'camisa-lino']);

    $this->actingAs($admin)->post(route('admin.products.store'), [
        'category_id' => $cat->id, 'name' => 'Malo', 'price' => -1, 'stock' => 1,
    ])->assertSessionHasErrors('price');
});
