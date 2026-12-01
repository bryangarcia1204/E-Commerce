<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Seguro anti-desastres: RefreshDatabase ejecuta migrate:fresh, así que
     * las pruebas NUNCA pueden correr contra MySQL (p. ej. por un
     * bootstrap/cache/config.php antiguo). Si la conexión no es SQLite en
     * memoria, abortamos antes de tocar la base de datos.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $default = $this->app['config']->get('database.default');
        $database = $this->app['config']->get("database.connections.{$default}.database");

        if ($default !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "Las pruebas deben usar sqlite :memory: (actual: {$default} / {$database}). ".
                'Ejecuta "php artisan config:clear" y revisa phpunit.xml.'
            );
        }
    }
}
