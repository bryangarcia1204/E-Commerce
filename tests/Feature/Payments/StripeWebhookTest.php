<?php

use App\Models\Order;
use App\Models\Settlement;

const WHSEC = 'whsec_test_123';

function stripeEvent(string $type, string $intentId): string
{
    return json_encode(['type' => $type, 'data' => ['object' => ['id' => $intentId]]]);
}

function postStripe(string $payload, ?string $secret = WHSEC, ?int $timestamp = null)
{
    $headers = ['CONTENT_TYPE' => 'application/json'];

    if ($secret !== null) {
        $t = $timestamp ?? time();
        $sig = hash_hmac('sha256', $t.'.'.$payload, $secret);
        $headers['HTTP_STRIPE_SIGNATURE'] = "t={$t},v1={$sig}";
    }

    return test()->call('POST', route('stripe.webhook'), [], [], [], $headers, $payload);
}

beforeEach(function () {
    config([
        'services.stripe.secret' => 'sk_test_real',
        'services.stripe.webhook_secret' => WHSEC,
    ]);
});

it('rechaza peticiones sin firma', function () {
    postStripe(stripeEvent('payment_intent.succeeded', 'pi_1'), secret: null)->assertStatus(400);
});

it('rechaza una firma incorrecta', function () {
    postStripe(stripeEvent('payment_intent.succeeded', 'pi_1'), secret: 'otra_clave')->assertStatus(400);
});

it('rechaza firmas antiguas (anti replay)', function () {
    postStripe(stripeEvent('payment_intent.succeeded', 'pi_1'), timestamp: time() - 3600)->assertStatus(400);
});

it('rechaza todo si no hay webhook secret configurado', function () {
    config(['services.stripe.webhook_secret' => '']);

    postStripe(stripeEvent('payment_intent.succeeded', 'pi_1'))->assertStatus(400);
});

it('marca el pedido como pagado y liquida el cobro', function () {
    $order = Order::factory()->create(['payment_intent_id' => 'pi_ok']);
    Settlement::create([
        'order_id' => $order->id, 'user_id' => $order->user_id,
        'type' => Settlement::TYPE_RECEIVABLE_CUSTOMER, 'amount' => 50,
        'status' => Settlement::STATUS_PENDING, 'currency' => 'EUR', 'description' => 'x',
    ]);

    postStripe(stripeEvent('payment_intent.succeeded', 'pi_ok'))->assertOk()->assertJson(['status' => 'ok']);

    expect($order->fresh()->payment_status)->toBe(Order::PAYMENT_PAID)
        ->and(Settlement::where('order_id', $order->id)->value('status'))->toBe(Settlement::STATUS_SETTLED);
});

it('es idempotente: un segundo succeeded no rompe nada', function () {
    $order = Order::factory()->paid()->create(['payment_intent_id' => 'pi_dup']);

    postStripe(stripeEvent('payment_intent.succeeded', 'pi_dup'))->assertOk();

    expect($order->fresh()->payment_status)->toBe(Order::PAYMENT_PAID);
});

it('marca el pago como fallido', function () {
    $order = Order::factory()->create(['payment_intent_id' => 'pi_fail']);

    postStripe(stripeEvent('payment_intent.payment_failed', 'pi_fail'))->assertOk();

    expect($order->fresh()->payment_status)->toBe(Order::PAYMENT_FAILED);
});

it('un pago fallido tardío no revierte un pedido ya pagado', function () {
    $order = Order::factory()->paid()->create(['payment_intent_id' => 'pi_late']);

    postStripe(stripeEvent('payment_intent.payment_failed', 'pi_late'))->assertOk();

    expect($order->fresh()->payment_status)->toBe(Order::PAYMENT_PAID);
});

it('ignora con 200 un intent sin pedido (evita reintentos infinitos)', function () {
    postStripe(stripeEvent('payment_intent.succeeded', 'pi_desconocido'))
        ->assertOk()->assertJson(['status' => 'ignored']);
});

it('no necesita token CSRF', function () {
    postStripe(stripeEvent('payment_intent.succeeded', 'pi_x'))->assertStatus(200);
});
