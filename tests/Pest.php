<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Unit: sin base de datos, pero con el contenedor de Laravel (config, now()).
pest()->extend(TestCase::class)->in('Unit');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

use App\Models\Category;
use App\Models\Product;
use App\Models\User;

/** Producto propio (stock local, se cobra en MODA). */
function ownProduct(array $attrs = []): Product
{
    return Product::factory()->create(array_merge([
        'category_id' => Category::factory(),
        'price' => 20.00,
        'discount_price' => null,
        'stock' => 10,
        'is_active' => true,
    ], $attrs));
}

/** Producto dropshipping (se paga en la tienda externa). */
function dropshipProduct(array $attrs = []): Product
{
    return ownProduct(array_merge([
        'is_dropshipping' => true,
        'external_store' => 'amazon',
        'external_url' => 'https://www.amazon.es/dp/B000TEST',
        'affiliate_tag' => 'moda-21',
        'cost_price' => 10.00,
        'commission_rate' => 5,
        'commission_type' => 'percent',
    ], $attrs));
}

function adminUser(): User
{
    return User::factory()->admin()->create();
}

/** Datos mínimos válidos del formulario de checkout. */
function checkoutPayload(array $overrides = []): array
{
    return array_merge([
        'customer_name' => 'Ana Pérez',
        'customer_email' => 'ana@example.com',
        'customer_phone' => '600123123',
        'shipping_address' => 'Calle Mayor 1, Madrid',
        'payment_method' => 'cod',
    ], $overrides);
}
