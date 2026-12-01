<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Tareas programadas (requiere: * * * * * php artisan schedule:run)
|--------------------------------------------------------------------------
*/
use Illuminate\Support\Facades\Schedule;

Schedule::command('cache:warm')->hourly()->withoutOverlapping()->onOneServer();
Schedule::command('cache:external-products')->everyThirtyMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('scrape:news')->everySixHours()->withoutOverlapping()->onOneServer();
Schedule::command('queue:prune-failed --hours=168')->daily();
Schedule::command('model:prune')->daily();
Schedule::command('sanctum:prune-expired --hours=24')->daily();
