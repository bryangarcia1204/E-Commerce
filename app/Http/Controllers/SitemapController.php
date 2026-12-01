<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Cache;

class SitemapController extends Controller
{
    public function __invoke()
    {
        $xml = Cache::remember('sitemap.xml', 3600, function () {
            $urls = [
                [route('home'), null, 'daily', '1.0'],
                [route('products.index'), null, 'daily', '0.9'],
                [route('pages.novedades'), null, 'daily', '0.6'],
                [route('pages.envios'), null, 'yearly', '0.3'],
                [route('pages.devoluciones'), null, 'yearly', '0.3'],
                [route('pages.privacidad'), null, 'yearly', '0.3'],
                [route('pages.terminos'), null, 'yearly', '0.3'],
                [route('pages.nosotros'), null, 'yearly', '0.3'],
                [route('pages.contacto'), null, 'yearly', '0.3'],
            ];

            Category::where('is_active', true)->get()->each(function ($c) use (&$urls) {
                $urls[] = [route('categories.show', $c), $c->updated_at, 'weekly', '0.7'];
            });

            Product::where('is_active', true)->get()->each(function ($p) use (&$urls) {
                $urls[] = [route('products.show', $p), $p->updated_at, 'weekly', '0.8'];
            });

            return view('sitemap', ['urls' => $urls])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
