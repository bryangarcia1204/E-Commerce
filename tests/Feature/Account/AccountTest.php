<?php

use App\Models\Order;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Support\Facades\Hash;

it('muestra el perfil al usuario autenticado y redirige a invitados', function () {
    $this->get(route('account.profile.edit'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('account.profile.edit'))->assertOk();
});

it('actualiza nombre y email', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('account.profile.update'), [
        'name' => 'Nuevo Nombre', 'email' => 'nuevo@example.com',
    ])->assertSessionHasNoErrors();

    expect($user->fresh())->name->toBe('Nuevo Nombre')->email->toBe('nuevo@example.com');
});

it('no permite usar el email de otro usuario', function () {
    $otro = User::factory()->create();
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('account.profile.update'), [
        'name' => 'X', 'email' => $otro->email,
    ])->assertSessionHasErrors('email');
});

it('cambia la contraseña solo con la actual correcta', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->patch(route('account.password.update'), [
        'current_password' => 'incorrecta', 'password' => 'NuevaClave123', 'password_confirmation' => 'NuevaClave123',
    ])->assertSessionHasErrors('current_password');

    $this->actingAs($user)->patch(route('account.password.update'), [
        'current_password' => 'password', 'password' => 'NuevaClave123', 'password_confirmation' => 'NuevaClave123',
    ])->assertSessionHasNoErrors();

    expect(Hash::check('NuevaClave123', $user->fresh()->password))->toBeTrue();
});

it('exige contraseña y la palabra ELIMINAR para borrar la cuenta', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->delete(route('account.profile.destroy'), ['password' => 'mala', 'confirm' => 'ELIMINAR'])
        ->assertSessionHasErrors('password');
    $this->actingAs($user)->delete(route('account.profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrors('confirm');

    expect(User::find($user->id))->not->toBeNull();
});

it('borra la cuenta conforme a RGPD: elimina datos personales y anonimiza pedidos', function () {
    $user = User::factory()->create();
    app(WalletService::class)->credit($user, 1000, 'promo');
    $user->paymentMethods()->create([
        'type' => 'card', 'provider' => 'visa', 'last4' => '4242',
        'expires_at' => '12/30', 'token' => 'demo_x', 'is_default' => true,
    ]);
    $order = Order::factory()->create([
        'user_id' => $user->id, 'customer_name' => 'Ana Real', 'customer_email' => 'ana@real.com',
        'customer_phone' => '600000000', 'shipping_address' => 'Calle Real 1',
    ]);

    $this->actingAs($user)
        ->delete(route('account.profile.destroy'), ['password' => 'password', 'confirm' => 'ELIMINAR'])
        ->assertRedirect('/');

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('payment_methods', ['user_id' => $user->id]);

    $order->refresh();
    expect($order->user_id)->toBeNull()
        ->and($order->customer_name)->toBe('Usuario eliminado')
        ->and($order->customer_email)->toBeNull()
        ->and($order->customer_phone)->toBeNull()
        ->and($order->shipping_address)->toBe('Datos eliminados (RGPD)')
        ->and((float) $order->total)->toBe(50.0); // se conserva por obligación contable
});

it('un cliente solo ve sus propios pedidos', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $orderB = Order::factory()->create(['user_id' => $b->id]);

    $this->actingAs($a)->get(route('account.orders.show', $orderB))->assertForbidden();
    $this->actingAs($a)->get(route('orders.show', $orderB))->assertForbidden();
    $this->actingAs($b)->get(route('account.orders.show', $orderB))->assertOk();
});

it('un cliente no puede borrar ni fijar como predeterminado el método de pago de otro', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $pm = $b->paymentMethods()->create([
        'type' => 'card', 'provider' => 'visa', 'last4' => '4242',
        'expires_at' => '12/30', 'token' => 'demo_x', 'is_default' => false,
    ]);

    $this->actingAs($a)->delete(route('payment-methods.destroy', $pm))->assertForbidden();
    $this->actingAs($a)->patch(route('payment-methods.default', $pm))->assertForbidden();

    $this->assertDatabaseHas('payment_methods', ['id' => $pm->id]);
});

it('guarda solo los últimos 4 dígitos y nunca expone el token', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('payment-methods.store'), [
        'type' => 'card', 'provider' => 'visa', 'last4' => '4242', 'expires_at' => '12/30',
    ])->assertSessionHasNoErrors();

    $pm = $user->paymentMethods()->first();
    expect($pm->last4)->toBe('4242')->and($pm->toArray())->not->toHaveKey('token');
});
