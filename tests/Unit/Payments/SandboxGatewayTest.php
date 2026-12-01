<?php

use App\Services\Payment\SandboxGateway;

function sandboxCard(array $o = []): array
{
    return array_merge([
        'holder' => 'Ana Pérez', 'number' => '4242 4242 4242 4242',
        'exp_month' => 12, 'exp_year' => now()->year + 2, 'cvc' => '123',
    ], $o);
}

it('acepta una tarjeta de test válida', function () {
    $r = (new SandboxGateway)->charge(1000, 'eur', sandboxCard());

    expect($r->success)->toBeTrue()
        ->and($r->transactionId)->toStartWith('sbx_pi_');
});

it('rechaza importes no positivos', function () {
    expect((new SandboxGateway)->charge(0, 'eur', sandboxCard())->errorCode)->toBe('invalid_amount');
});

it('rechaza números que no pasan Luhn', function () {
    $r = (new SandboxGateway)->charge(1000, 'eur', sandboxCard(['number' => '4242424242424241']));

    expect($r->success)->toBeFalse()->and($r->errorCode)->toBe('invalid_number');
});

it('rechaza tarjetas caducadas', function () {
    $r = (new SandboxGateway)->charge(1000, 'eur', sandboxCard(['exp_year' => now()->year - 1]));

    expect($r->errorCode)->toBe('expired_card');
});

it('valida el CVC', function () {
    $r = (new SandboxGateway)->charge(1000, 'eur', sandboxCard(['cvc' => '12']));

    expect($r->errorCode)->toBe('invalid_cvc');
});

it('simula los rechazos del banco', function (string $number, string $code) {
    $r = (new SandboxGateway)->charge(1000, 'eur', sandboxCard(['number' => $number]));

    expect($r->success)->toBeFalse()->and($r->errorCode)->toBe($code);
})->with([
    'declinada' => ['4000000000000002', 'card_declined'],
    'sin saldo' => ['4000000000009995', 'insufficient_funds'],
]);

it('exige datos de tarjeta cuando no hay método guardado', function () {
    expect((new SandboxGateway)->charge(1000, 'eur', [])->errorCode)->toBe('missing_card');
});

it('no verifica webhooks (sandbox)', function () {
    expect((new SandboxGateway)->verifyWebhook(request()))->toBeNull();
});
