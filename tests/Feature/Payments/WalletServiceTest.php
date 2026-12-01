<?php

use App\Models\User;
use App\Services\WalletService;

beforeEach(fn () => $this->wallet = app(WalletService::class));

it('acredita y suma el saldo en céntimos', function () {
    $user = User::factory()->create();

    $this->wallet->credit($user, 1500, 'promo');
    $this->wallet->credit($user, 500, 'promo');

    expect($this->wallet->balance($user))->toBe(2000)
        ->and($user->wallet_balance)->toBe(20.0);
});

it('impide que el saldo quede negativo', function () {
    $user = User::factory()->create();
    $this->wallet->credit($user, 1000, 'promo');

    expect(fn () => $this->wallet->debit($user, 1001, 'compra'))
        ->toThrow(RuntimeException::class, 'Saldo insuficiente');

    expect($this->wallet->balance($user))->toBe(1000);
});

it('es idempotente con la misma clave', function () {
    $user = User::factory()->create();

    $a = $this->wallet->credit($user, 1000, 'promo', idempotencyKey: 'k-1');
    $b = $this->wallet->credit($user, 1000, 'promo', idempotencyKey: 'k-1');

    expect($b->id)->toBe($a->id)
        ->and($this->wallet->balance($user))->toBe(1000);
});

it('rechaza importes cero o negativos', function () {
    $user = User::factory()->create();

    expect(fn () => $this->wallet->credit($user, 0, 'x'))->toThrow(InvalidArgumentException::class);
    expect(fn () => $this->wallet->debit($user, -5, 'x'))->toThrow(InvalidArgumentException::class);
});

it('mantiene el saldo igual a la suma del ledger', function () {
    $user = User::factory()->create();

    $this->wallet->credit($user, 5000, 'a');
    $this->wallet->debit($user, 1250, 'b');
    $this->wallet->credit($user, 300, 'c');

    expect($this->wallet->balance($user))->toBe(4050)
        ->and($this->wallet->walletFor($user)->entries()->sum('amount'))->toBe(4050);
});
