<?php

namespace App\Services;

use App\Models\ProductCustom;

class ProductCustomService
{
    public function store(array $data, $product)
    {
        $collection = collect($data);
        if (
            isset($collection['custom_active']) && 
            $collection['custom_active'] &&
            $collection['customize'] &&
            count($collection['customize']) > 0
        ) {
            foreach ($collection['customize'] as $key => $ingredient) {
                $product_custome              = new ProductCustom;    
                $product_custome->product_id  = $product->id;
                $product_custome->ingredient_id  = $ingredient;
                $product_custome->ingredient  = request()['ingredient_'.$ingredient];
                $product_custome->unit        = request()['unit_'.$ingredient];
                $product_custome->price       = request()['price_'.$ingredient];
                $product_custome->qty         = request()['qty_'.$ingredient];
                $product_custome->image       = request()['img_'.$ingredient];
                $product_custome->save();
            }
        }
    }

    public function product_duplicate_store($product_custom , $product_new)
    {
        foreach ($product_custom as $key => $custom) {
            $product_custome              = new ProductCustom;
            $product_custome->product_id  = $product_new->id;
            $product_custome->ingredient  = $custome->ingredient;
            $product_custome->unit        = $custome->unit;
            $product_custome->price       = $custome->price;
            $product_custome->qty         = $custome->qty;
            $product_custome->image       = $custome->image;
            $product_custome->save();
        }
    }

}
