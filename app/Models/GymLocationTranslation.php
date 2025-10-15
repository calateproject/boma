<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class GymLocationTranslation extends Model
{
    protected $fillable = ['gym_location_id', 'name', 'title', 'description', 'lang'];

    public function gym_location(){
    	return $this->belongsTo(GymLocation::class);
    }
}
