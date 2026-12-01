<?php

use App\Services\Payment\PaymentService;
use App\Services\Payment\SandboxGateway;
use App\Services\Payment\StripeGateway;

it('usa el sandbox cuando no hay clave de Stripe (fuera de producción)', function () {
    config(['services.stripe.secret' => null]);

    expect(app(PaymentService::class)->gateway())->toBeInstanceOf(SandboxGateway::class)
        ->and(app(PaymentService::class)->isSandbox())->toBeTrue();
});

it('usa Stripe cuando hay clave', function () {
    config(['services.stripe.secret' => 'sk_test_real']);

    expect(app(PaymentService::class)->gateway())->toBeInstanceOf(StripeGateway::class);
});

it('NUNCA cae al sandbox en producción', function () {
    config(['services.stripe.secret' => null]);
    $this->app['env'] = 'production';

    expect(fn () => app(PaymentService::class)->gateway())
        ->toThrow(RuntimeException::class, 'sandbox está desactivado en producción');
});

it('trata la clave de ejemplo sk_test_xxx como no configurada', function () {
    config(['services.stripe.secret' => 'sk_test_xxx']);

    expect(app(PaymentService::class)->isSandbox())->toBeTrue();
});
