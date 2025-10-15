<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

class BookingController extends Controller
{    
    public function history()
    {
        $booking = [];//XfitGymLocation::findOrFail(1);
        return view('frontend.user.booking_history',compact('booking'));
    }
    
    public function booking_history_details($id)
    {
        return view('frontend.user.booking_details');
    }
}
