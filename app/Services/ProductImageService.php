<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Obtiene imágenes de producto y las guarda en LOCAL (disco "public") como
 * WebP optimizado. Dos orígenes:
 *
 *  - Pixabay o Pexels (APIs gratuitas, licencia de uso comercial, sin
 *    atribución obligatoria): fotos de stock para productos propios sin imagen.
 *  - URL remota (imágenes que traen los feeds de afiliados): se copian a
 *    local para no depender del hotlinking (se rompe) ni cargar CDNs ajenos.
 *
 * NO scrapea tiendas: viola sus ToS y las fotos tienen copyright.
 */
class ProductImageService
{
    private const MAX_BYTES = 8 * 1024 * 1024;

    private const MAX_WIDTH = 900;

    /** Resolver DNS sustituible en pruebas (host => lista de IPs). */
    public static ?\Closure $resolver = null;

    /**
     * Primera foto de Pixabay (API gratuita; licencia de uso comercial sin
     * atribución; sus términos exigen alojar las imágenes en tu servidor).
     */
    public function searchPixabay(string $query): ?array
    {
        $key = (string) config('services.pixabay.key');

        if ($key === '') {
            throw new RuntimeException('Falta PIXABAY_API_KEY en el .env (clave gratis al registrarte en pixabay.com/api/docs).');
        }

        $res = Http::timeout(15)->get('https://pixabay.com/api/', [
            'key' => $key,
            'q' => mb_substr($query, 0, 100),
            'lang' => 'es',
            'image_type' => 'photo',
            'orientation' => 'vertical',
            'safesearch' => 'true',
            'per_page' => 3,
        ]);

        if ($res->status() === 429) {
            throw new RuntimeException('Límite de la API de Pixabay alcanzado (100 peticiones/minuto). Reintenta en un minuto.');
        }

        if (! $res->successful()) {
            throw new RuntimeException('Pixabay respondió '.$res->status().'.');
        }

        $hit = $res->json('hits.0');

        if (! $hit) {
            return null;
        }

        return [
            'url' => $hit['largeImageURL'] ?? $hit['webformatURL'] ?? null,
            'photographer' => $hit['user'] ?? null,
            'page' => $hit['pageURL'] ?? null,
        ];
    }

    /** Primera foto de Pexels para la búsqueda, o null si no hay resultados. */
    public function searchPexels(string $query): ?array
    {
        $key = (string) config('services.pexels.key');

        if ($key === '') {
            throw new RuntimeException('Falta PEXELS_API_KEY en el .env (clave gratis en pexels.com/api).');
        }

        $res = Http::withHeaders(['Authorization' => $key])
            ->timeout(15)
            ->get('https://api.pexels.com/v1/search', [
                'query' => $query,
                'per_page' => 1,
                'orientation' => 'portrait',
                'locale' => 'es-ES',
            ]);

        if ($res->status() === 429) {
            throw new RuntimeException('Límite de la API de Pexels alcanzado (200 peticiones/hora). Reintenta más tarde.');
        }

        if (! $res->successful()) {
            throw new RuntimeException('Pexels respondió '.$res->status().'.');
        }

        $photo = $res->json('photos.0');

        if (! $photo) {
            return null;
        }

        return [
            'url' => $photo['src']['large'] ?? $photo['src']['original'] ?? null,
            'photographer' => $photo['photographer'] ?? null,
            'page' => $photo['url'] ?? null,
        ];
    }

    /**
     * Descarga una imagen, la reduce y la guarda como WebP.
     *
     * @param  bool  $trusted  true = origen de una API de confianza (Pexels/Pixabay);
     *                         false = URL de un feed: se aplica el filtro SSRF.
     * @return string ruta relativa en el disco "public" (products/xxx.webp)
     */
    public function storeFromUrl(string $url, string $slug, bool $trusted = false): string
    {
        if (! $trusted && ! $this->isSafeUrl($url)) {
            throw new RuntimeException('URL de imagen no permitida (solo https hacia hosts públicos).');
        }

        $res = Http::timeout(20)->withOptions(['allow_redirects' => ['max' => 3]])->get($url);

        if (! $res->successful()) {
            throw new RuntimeException('No se pudo descargar la imagen ('.$res->status().').');
        }

        $bytes = $res->body();

        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException('La imagen está vacía o supera 8 MB.');
        }

        $src = @imagecreatefromstring($bytes);

        if ($src === false) {
            throw new RuntimeException('El contenido descargado no es una imagen válida.');
        }

        $w = imagesx($src);
        $h = imagesy($src);

        if ($w > self::MAX_WIDTH) {
            $src = imagescale($src, self::MAX_WIDTH, (int) round($h * self::MAX_WIDTH / $w));
        }

        imagepalettetotruecolor($src);

        ob_start();
        imagewebp($src, null, 82);
        $webp = ob_get_clean();

        $path = 'products/'.Str::slug($slug).'-'.substr(sha1($bytes), 0, 8).'.webp';
        Storage::disk('public')->put($path, $webp);

        return $path;
    }

    /** Solo https y hosts que resuelvan a IPs públicas (anti SSRF). */
    public function isSafeUrl(string $url): bool
    {
        $parts = parse_url($url);

        if (($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])) {
            return false;
        }

        $host = $parts['host'];
        $ips = filter_var($host, FILTER_VALIDATE_IP)
            ? [$host]
            : (self::$resolver ? (self::$resolver)($host) : (gethostbynamel($host) ?: []));

        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return false;
            }
        }

        return true;
    }
}
