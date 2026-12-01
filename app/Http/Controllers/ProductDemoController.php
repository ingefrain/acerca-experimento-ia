<?php

namespace App\Http\Controllers;

class ProductDemoController extends Controller
{
    public function __invoke(string $product)
    {
        $catalog = config('product_demos');
        abort_unless(isset($catalog[$product]), 404);

        return view('demo.product', ['product' => $product, 'demo' => $catalog[$product], 'catalog' => $catalog]);
    }
}
