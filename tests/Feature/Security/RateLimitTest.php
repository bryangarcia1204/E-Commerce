<?php

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(fn () => RateLimiter::clear('x'));

it('limita el formulario de contacto a 3 envíos por minuto', function () {
    $data = ['name' => 'Ana', 'email' => 'a@example.com', 'subject' => 'Hola', 'message' => 'Mensaje de prueba largo'];

    foreach (range(1, 3) as $_) {
        expect($this->post(route('contacto.store'), $data)->status())->not->toBe(429);
    }

    $this->post(route('contacto.store'), $data)->assertStatus(429);
});

it('limita el registro a 5 intentos por minuto', function () {
    foreach (range(1, 5) as $_) {
        expect($this->post('/register', [])->status())->not->toBe(429);
    }

    $this->post('/register', [])->assertStatus(429);
});

it('bloquea el login tras 5 intentos fallidos', function () {
    $user = User::factory()->create();

    foreach (range(1, 5) as $_) {
        $this->post('/login', ['email' => $user->email, 'password' => 'mal']);
    }

    $this->post('/login', ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('limita los webhooks por IP', function () {
    foreach (range(1, 120) as $_) {
        $this->postJson('/webhooks/affiliate/amazon', []);
    }

    $this->postJson('/webhooks/affiliate/amazon', [])->assertStatus(429);
});
