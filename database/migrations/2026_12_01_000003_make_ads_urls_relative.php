<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los anuncios sembrados guardaban URLs absolutas con el host de desarrollo
 * (http://localhost:8000/...), que rompían imágenes y enlaces al servir el
 * sitio desde otro host (túnel, dominio real). Se convierten a rutas
 * relativas (/img/..., /productos) cuando apuntan a un host local o privado.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ads')->orderBy('id')->each(function ($ad) {
            $update = [];

            foreach (['image_url', 'target_url'] as $col) {
                $relative = $this->toRelative($ad->{$col});

                if ($relative !== null && $relative !== $ad->{$col}) {
                    $update[$col] = $relative;
                }
            }

            if ($update) {
                DB::table('ads')->where('id', $ad->id)->update($update);
            }
        });
    }

    public function down(): void
    {
        // Irreversible: el host original de cada fila no se conserva.
    }

    private function toRelative(?string $url): ?string
    {
        if (! $url || ! preg_match('~^https?://~i', $url)) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        $isLocal = $host === 'localhost'
            || (filter_var($host, FILTER_VALIDATE_IP)
                && ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));

        if (! $isLocal) {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH) ?: '/';
        $query = parse_url($url, PHP_URL_QUERY);
        $fragment = parse_url($url, PHP_URL_FRAGMENT);

        return $path.($query ? '?'.$query : '').($fragment ? '#'.$fragment : '');
    }
};
