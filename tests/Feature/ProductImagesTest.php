<?php

use App\Services\ProductImageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** PNG real de 1200x800 generado con GD. */
function fakePng(int $w = 1200, int $h = 800): string
{
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 60, 90));
    ob_start();
    imagepng($img);

    return ob_get_clean();
}

beforeEach(function () {
    Storage::fake('public');
    config(['services.pexels.key' => 'pexels-key', 'services.pixabay.key' => 'pixabay-key']);
    ProductImageService::$resolver = fn () => ['93.184.216.34']; // IP pública
});

afterEach(fn () => ProductImageService::$resolver = null);

function pixabayFake(): void
{
    Http::fake([
        'pixabay.com/api/*' => Http::response(['hits' => [[
            'pageURL' => 'https://pixabay.com/photos/x-1/', 'user' => 'Luis',
            'largeImageURL' => 'https://cdn.pixabay.com/photo/large.png',
        ]]]),
        'cdn.pixabay.com/*' => Http::response(fakePng(), 200),
    ]);
}

function pexelsFake(): void
{
    Http::fake([
        'api.pexels.com/*' => Http::response(['photos' => [[
            'url' => 'https://www.pexels.com/photo/1/', 'photographer' => 'Ana',
            'src' => ['large' => 'https://images.pexels.com/photos/1/large.png'],
        ]]]),
        'images.pexels.com/*' => Http::response(fakePng(), 200, ['Content-Type' => 'image/png']),
    ]);
}

it('rellena con Pixabay (por defecto) los productos sin imagen y guarda un WebP reducido', function () {
    pixabayFake();
    $p = ownProduct(['name' => 'Vestido midi', 'slug' => 'vestido-midi', 'image' => null]);

    $this->artisan('products:images', ['--delay' => 0])->assertSuccessful();

    $path = $p->fresh()->image;
    expect($path)->toStartWith('products/vestido-midi-')->toEndWith('.webp');
    Storage::disk('public')->assertExists($path);

    $size = getimagesizefromstring(Storage::disk('public')->get($path));
    expect($size[0])->toBe(900)->and($size['mime'])->toBe('image/webp');
});

it('sigue funcionando con Pexels si se elige como origen', function () {
    pexelsFake();
    $p = ownProduct(['image' => null]);

    $this->artisan('products:images', ['--source' => 'pexels', '--delay' => 0])->assertSuccessful();

    expect($p->fresh()->image)->toEndWith('.webp');
});

it('usa la búsqueda de la categoría si el nombre no da resultados', function () {
    Http::fake([
        'pixabay.com/api/*' => Http::sequence()
            ->push(['hits' => []])
            ->push(['hits' => [['largeImageURL' => 'https://cdn.pixabay.com/p.png', 'user' => 'L', 'pageURL' => 'x']]]),
        'cdn.pixabay.com/*' => Http::response(fakePng(), 200),
    ]);
    $p = ownProduct(['image' => null]);

    $this->artisan('products:images', ['--delay' => 0])->assertSuccessful();

    expect($p->fresh()->image)->toEndWith('.webp');
});

it('no toca los productos que ya tienen imagen local', function () {
    pixabayFake();
    $p = ownProduct(['image' => 'products/ya-existe.webp']);

    $this->artisan('products:images', ['--delay' => 0])->assertSuccessful();

    expect($p->fresh()->image)->toBe('products/ya-existe.webp');
    Http::assertNothingSent();
});

it('copia a local las imágenes remotas de los feeds', function () {
    Http::fake(['cdn.tienda.com/*' => Http::response(fakePng(), 200)]);
    $p = ownProduct(['image' => 'https://cdn.tienda.com/img/a.jpg']);

    $this->artisan('products:images', ['--delay' => 0])->assertSuccessful();

    expect($p->fresh()->image)->not->toStartWith('http')->toEndWith('.webp');
});

it('bloquea URLs de feed hacia redes internas (SSRF)', function (string $url) {
    Http::fake();
    $p = ownProduct(['image' => $url]);

    $this->artisan('products:images', ['--delay' => 0])->assertFailed();

    expect($p->fresh()->image)->toBe($url);
    Http::assertNothingSent();
})->with([
    'http plano' => ['http://cdn.tienda.com/a.jpg'],
    'IP privada' => ['https://192.168.1.10/a.jpg'],
    'localhost' => ['https://127.0.0.1/a.jpg'],
    'metadata cloud' => ['https://169.254.169.254/latest/meta-data'],
]);

it('bloquea hosts que resuelven a IPs privadas', function () {
    ProductImageService::$resolver = fn () => ['10.0.0.5'];
    Http::fake();
    ownProduct(['image' => 'https://interno.tienda.com/a.jpg']);

    $this->artisan('products:images', ['--delay' => 0])->assertFailed();
    Http::assertNothingSent();
});

it('rechaza contenido que no es una imagen', function () {
    Http::fake(['cdn.tienda.com/*' => Http::response('<html>no soy una imagen</html>', 200)]);
    $p = ownProduct(['image' => 'https://cdn.tienda.com/a.jpg']);

    $this->artisan('products:images', ['--delay' => 0])->assertFailed();

    expect($p->fresh()->image)->toBe('https://cdn.tienda.com/a.jpg');
});

it('avisa y se detiene si falta PIXABAY_API_KEY', function () {
    config(['services.pixabay.key' => null]);
    Http::fake();
    ownProduct(['image' => null]);
    ownProduct(['image' => null]);

    $this->artisan('products:images')->expectsOutputToContain('PIXABAY_API_KEY')->assertFailed();

    Http::assertNothingSent();
});

it('se detiene al alcanzar el límite de Pixabay', function () {
    Http::fake(['pixabay.com/api/*' => Http::response('', 429)]);
    ownProduct(['image' => null]);
    ownProduct(['image' => null]);

    $this->artisan('products:images', ['--delay' => 0])->expectsOutputToContain('Límite')->assertFailed();

    Http::assertSentCount(1);
});

it('en modo --dry no descarga ni modifica nada', function () {
    Http::fake();
    $p = ownProduct(['image' => null]);

    $this->artisan('products:images', ['--dry' => true])->assertSuccessful();

    expect($p->fresh()->image)->toBeNull();
    Http::assertNothingSent();
});

it('con --source=none no consulta Pexels', function () {
    Http::fake();
    ownProduct(['image' => null]);

    $this->artisan('products:images', ['--source' => 'none'])->assertSuccessful();

    Http::assertNothingSent();
});

it('Product::image_url sirve la imagen local o el placeholder', function () {
    Storage::disk('public')->put('products/a.webp', 'x');

    expect(ownProduct(['image' => 'products/a.webp'])->image_url)->toContain('products/a.webp');
    expect(ownProduct(['image' => null])->image_url)->toContain('img/placeholder.svg');
});

it('la URL de la imagen usa el host de la petición, no APP_URL', function () {
    config(['app.url' => 'http://localhost:8000']);
    $p = ownProduct(['image' => 'products/a.webp']);

    $this->get('http://127.0.0.1:8000/');
    expect(url()->to('/'))->toStartWith('http://127.0.0.1:8000');
    expect($p->image_url)->toBe('http://127.0.0.1:8000/storage/products/a.webp');
});
