<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Services\CacheService;
use App\Services\ProductImageService;
use Illuminate\Console\Command;

/**
 * products:images — rellena las imágenes de producto, por etapas:
 *
 *  1) Productos con URL remota (feeds de afiliados): se copian a local.
 *  2) Productos sin imagen: foto de stock de Pixabay (por defecto) o Pexels.
 *
 * Uso:
 *   php artisan products:images --dry
 *   php artisan products:images --source=pixabay --limit=20
 *   php artisan products:images --refresh      # rehace también las que ya tienen
 */
class FetchProductImages extends Command
{
    protected $signature = 'products:images
        {--source=pixabay : Origen para productos sin imagen (pixabay|pexels|none)}
        {--limit=0 : Máximo de productos a procesar (0 = todos)}
        {--delay=1 : Segundos entre peticiones (Pixabay: 100/min; Pexels: 200/hora)}
        {--refresh : Reprocesa también productos que ya tienen imagen local}
        {--dry : Solo muestra lo que haría}';

    protected $description = 'Descarga imágenes de producto (feeds de afiliados, Pixabay o Pexels) y las guarda en local como WebP.';

    public function handle(ProductImageService $images, CacheService $cache): int
    {
        $query = Product::query()->with('category');

        if (! $this->option('refresh')) {
            $query->where(fn ($q) => $q->whereNull('image')
                ->orWhere('image', '')
                ->orWhere('image', 'like', 'http%'));
        }

        if ($limit = (int) $this->option('limit')) {
            $query->limit($limit);
        }

        $products = $query->get();
        $this->info("Productos a procesar: {$products->count()}");

        $ok = $failed = $skipped = 0;

        foreach ($products as $product) {
            $remote = $product->image && str_starts_with($product->image, 'http');
            $label = "#{$product->id} «{$product->name}»";

            try {
                if ($remote) {
                    $this->line("  {$label}: copiando imagen remota a local");
                    $path = $this->option('dry') ? null : $images->storeFromUrl($product->image, $product->slug);
                } elseif (in_array($source = $this->option('source'), ['pixabay', 'pexels'], true)) {
                    $term = trim($product->name.' '.($product->category?->name ?? '').' moda');
                    $this->line("  {$label}: buscando en {$source} «{$term}»");

                    if ($this->option('dry')) {
                        continue;
                    }

                    $search = fn (string $q) => $source === 'pixabay'
                        ? $images->searchPixabay($q)
                        : $images->searchPexels($q);

                    $photo = $search($term)
                        ?? ($product->category ? $search($product->category->name.' moda') : null);

                    if (! $photo || ! $photo['url']) {
                        $this->warn('    sin resultados');
                        $skipped++;

                        continue;
                    }

                    $path = $images->storeFromUrl($photo['url'], $product->slug, trusted: true);
                    $this->line("    foto de {$photo['photographer']} ({$photo['page']})");
                    usleep((int) ((float) $this->option('delay') * 1_000_000));
                } else {
                    $skipped++;

                    continue;
                }

                if ($path) {
                    $product->update(['image' => $path]);
                    $ok++;
                }
            } catch (\Throwable $e) {
                $failed++;
                $this->error("    {$e->getMessage()}");

                // Sin clave o límite alcanzado: seguir no sirve de nada.
                if (preg_match('/_API_KEY|Límite/', $e->getMessage())) {
                    break;
                }
            }
        }

        if ($ok > 0) {
            $cache->bumpVersions(['catalog', 'home']);
        }

        $this->info("Hecho: {$ok} actualizadas, {$skipped} sin resultado, {$failed} con error.");

        return $failed > 0 && $ok === 0 ? self::FAILURE : self::SUCCESS;
    }
}
