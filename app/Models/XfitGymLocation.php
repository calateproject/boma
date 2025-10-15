<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App;

class XfitGymLocation extends Model
{
    protected $with = ['xfitGymLocation_translations'];

    public function getTranslation($field = '', $lang = false){
        $lang = $lang == false ? App::getLocale() : $lang;
        $xfitGymLocation_translations = $this->xfitGymLocation_translations->where('lang', $lang)->first();
        return $xfitGymLocation_translations != null ? $xfitGymLocation_translations->$field : $this->$field;
    }

    public function xfitGymLocation_translations(){
    	return $this->hasMany(XfitGymLocationTranslation::class);
    }

    public function reviews()
    {
        return $this->hasMany(Review::class,'product_id')->where('status', 1);
    }

    public function product_queries()
    {
        return $this->hasMany(ProductQuery::class,'product_id');
    }
}
