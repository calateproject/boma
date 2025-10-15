<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MarketThemeTranslation extends Model
{
  protected $fillable = ['market_theme_id', 'name', 'lang'];

  public function marketTheme(){
    return $this->belongsTo(MarketTheme::class);
  }
}
