<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class XfitGymLocationTranslation extends Model
{
    protected $fillable = ['xfit_gym_location_id', 'name', 'title', 'description', 'lang'];

    public function xfit_gym_location(){
    	return $this->belongsTo(XfitGymLocation::class);
    }
}
