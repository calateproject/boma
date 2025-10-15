<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App;

class MarketTheme extends Model
{
    public function getTranslation($field = '', $lang = false){
        $lang = $lang == false ? App::getLocale() : $lang;
        $market_translation = $this->hasMany(MarketThemeTranslation::class)->where('lang', $lang)->first();
        return $market_translation != null ? $market_translation->$field : $this->$field;
    }

    public function market_translations(){
      return $this->hasMany(MarketThemeTranslation::class);
    }

    public function coverImage(){
    	return $this->belongsTo(Upload::class, 'thumb_img');
    }

    public function catIcon(){
    	return $this->belongsTo(Upload::class, 'icon');
    }

    public function category()
    {
        return $this->belongsToMany(Category::class,'market_categories');
    }

    public function marketSettings()
    {
        return $this->hasMany(MarketThemeSetting::class);
    }
    public function getSettingValue($field = ''){
        $market_setting = $this->hasMany(MarketThemeSetting::class)->where('type',$field)->first();
        return $market_setting != null ? $market_setting->value : $this->$field;
    }
}
