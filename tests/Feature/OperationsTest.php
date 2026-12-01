<?php

use App\Services\Payment\PaymentService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Schema;

it('programa las tareas de mantenimiento en el scheduler', function () {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e) => $e->command)->implode(' | ');

    foreach (['cache:warm', 'cache:external-products', 'scrape:news', 'queue:prune-failed', 'model:prune'] as $cmd) {
        expect($commands)->toContain($cmd);
    }
});

it('orders tiene payment_intent_id indexado y customer_email nullable', function () {
    expect(Schema::hasColumn('orders', 'payment_intent_id'))->toBeTrue();

    $indexes = collect(Schema::getIndexes('orders'))->pluck('columns')->flatten()->all();
    expect($indexes)->toContain('payment_intent_id');

    $email = collect(Schema::getColumns('orders'))->firstWhere('name', 'customer_email');
    expect($email['nullable'])->toBeTrue();
});

it('el sandbox de pagos está prohibido en producción (configuración)', function () {
    config(['services.stripe.secret' => '']);
    $this->app['env'] = 'production';

    expect(fn () => app(PaymentService::class)->isSandbox())
        ->toThrow(RuntimeException::class);
});
