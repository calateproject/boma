<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductCustom extends Model
{
    protected $fillable = ['product_id', 'ingredient', 'unit', 'price', 'image'];
    //
    public function product(){
    	return $this->belongsTo(Product::class);
    }

    public function wholesalePrices() {
        return $this->hasMany(WholesalePrice::class);
    }
}
