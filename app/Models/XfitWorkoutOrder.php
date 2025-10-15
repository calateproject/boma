<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class XfitWorkoutOrder extends Model
{
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function gymLocation()
    {
        return $this->belongsTo(XfitGymLocation::class, 'gym_location_id');
    }
}
