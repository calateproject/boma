<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App;

class XfitCategory extends Model
{
    protected $with = ['xfit_category_translations'];

    public function getTranslation($field = '', $lang = false){
        $lang = $lang == false ? App::getLocale() : $lang;
        $category_translation = $this->xfit_category_translations->where('lang', $lang)->first();
        return $category_translation != null ? $category_translation->$field : $this->$field;
    }

    public function xfit_category_translations(){
    	return $this->hasMany(XfitCategoryTranslation::class,'category_id');
    }

    public function coverImage(){
    	return $this->belongsTo(Upload::class, 'cover_image');
    }

    public function catIcon(){
    	return $this->belongsTo(Upload::class, 'icon');
    }

    // public function products()
    // {
    //     return $this->belongsToMany(Product::class, 'product_categories');
    // }

    public function bannerImage(){
    	return $this->belongsTo(Upload::class, 'banner');
    }

    // public function classified_products(){
    // 	return $this->hasMany(CustomerProduct::class);
    // }

    // public function categories()
    // {
    //     return $this->hasMany(Category::class, 'parent_id');
    // }

    // public function childrenCategories()
    // {
    //     return $this->hasMany(Category::class, 'parent_id')->with('categories');
    // }

    // public function parentCategory()
    // {
    //     return $this->belongsTo(Category::class, 'parent_id');
    // }

    // public function attributes()
    // {
    //     return $this->belongsToMany(Attribute::class);
    // }

    // public function sizeChart()
    // {
    //     return $this->belongsTo(SizeChart::class, 'id', 'category_id');
    // }
}
