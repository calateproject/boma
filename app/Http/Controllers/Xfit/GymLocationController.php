<?php

namespace App\Http\Controllers\Xfit;

use App\Models\XfitGymLocation;
use App\Models\XfitGymLocationTranslation;
use App\Models\XfitWorkoutOrder;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Artisan;
use Auth;
use Str;
use Log;

class GymLocationController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $sort_search =null;
        $gyms = XfitGymLocation::orderBy('created_at', 'desc');
        if ($request->has('search')){
            $sort_search = $request->search;
            $gyms = $gym->where('name', 'like', '%'.$sort_search.'%');
        }
        $gyms = $gyms->paginate(15);
        return view('backend.xfit.gym_location.index', compact('gyms', 'sort_search'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('backend.xfit.gym_location.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $gym            = new XfitGymLocation;

        $gym->name              = $request->name;
        $gym->title             = $request->title;
        $gym->cover_image       = $request->thumbnail_img;
        $gym->gallery_image     = $request->photos;
        $gym->description       = $request->description;
        $gym->slug              = preg_replace('/[^A-Za-z0-9\-]/', '', str_replace(' ', '-', $request->name)).'-'.Str::random(5);
        $gym->meta_title        = $request->meta_title;
        $gym->meta_description  = $request->meta_description;
        $gym->meta_img          = $request->meta_img;
        $gym->save();

        $gym_translation = XfitGymLocationTranslation::firstOrNew(['lang' => env('DEFAULT_LANGUAGE'), 'gym_location_id' => $gym->id]);
        $gym_translation->name          = $request->name;
        $gym_translation->title         = $request->title;
        $gym_translation->description   = $request->description;
        $gym_translation->save();

        flash(translate('Gym has been inserted successfully'))->success();

        Artisan::call('view:clear');
        Artisan::call('cache:clear');

        return redirect()->route('gym-location.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit(Request $request, $id)
    {
        $lang = $request->lang;
        $gym  = XfitGymLocation::findOrFail($id);
        $schedule = json_decode($gym->operational_hours);
        return view('backend.xfit.gym_location.edit', compact('gym','schedule','lang'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function workout_cancel($id)
    {
        $workout = XfitWorkoutOrder::findOrFail($id);
        if ($workout && ($workout->used_status == 'pending' && $workout->payment_status == 'unpaid')) {
            $workout->used_status = 'cancelled';
            $workout->save();

            flash(translate('Workout order has been canceled successfully'))->success();
        } else {
            flash(translate('Something went wrong'))->error();
        }
        return back();
    }

    public function history()
    {
        $workouts = XfitWorkoutOrder::where('user_id',Auth::user()->id)->orderBy('created_at','DESC')->get();
        return view('frontend.user.workout.history',compact('workouts'));
    }

    public function workout_history_details($id)
    {
        $workout = XfitWorkoutOrder::findOrFail(decrypt($id));        
        return view('frontend.user.workout.details',compact('workout'));
    }

    public function workout_qrcode_scan(Request $request)
    {
        if($request->qrcode=='1234567891'){
            $workout = XfitWorkoutOrder::where('code',$request->code)->first();
            if($workout){
                $today          = Carbon::now();
                $checkin_date   = date('Y-m-d', $workout->date);

                if($workout->used_status=='used' || $workout->access_time!=null) return 4;
                elseif($today<$checkin_date.' '.$workout->start_time) return 3;
                elseif($workout->paid_status=='unpaid') return 2;
                else {
                    $status = sonoff_ewelink_trigger();
                    if($status->error===0){
                        $workout->access_time = Carbon::now()->format('H:i:a');
                        $workout->used_status = 'used';
                        $workout->save();
                        return 1;
                    }else{ return 0; }
                }
            }
            return 5;
        }
        return 0;
    }

    public function workout_reschedule(Request $request)
    {
        $data['order'] = XfitWorkoutOrder::findOrFail($request->id);        
        $data['gym']  = XfitGymLocation::findOrFail($data['order']->gym_location_id);
        $returnHTML = view('frontend.user.workout.reschedule_modal', $data)->render();
        return response()->json(array('data' => $data, 'html' => $returnHTML));

    }

    public function workout_reschedule_update(Request $request)
    {        
        $workout_order = XfitWorkoutOrder::findOrFail($request->order_id);   
        $time = date_create($request->check_in_time);
        $timePlus = 60*$workout_order->duration_time;   

        $workout_order->date        = strtotime($request->check_in);
        $workout_order->start_time  = $request->check_in_time;
        $workout_order->end_time    = $time->modify('+'.$timePlus.' Minutes');
        $workout_order->save();
        
        flash(translate('Workout order has been updated successfully'))->success();

        return back();
    }

    public function updateFeatured(Request $request)
    {
        $gym = XfitGymLocation::findOrFail($request->id);
        $gym->featured = $request->status;
        if ($gym->save()) {
            Artisan::call('view:clear');
            Artisan::call('cache:clear');
            return 1;
        }
        return 0;
    }

    public function gym_fitness_detail($slug)
    {        
        $gym  = XfitGymLocation::with('reviews')->where('slug', $slug)->first();
        if ($gym != null) {    
            $reviews = $gym->reviews()->paginate(3);        
            return view('frontend.gym_fitness_details',compact('gym','reviews'));  
        }
        abort(404);
    }
    
    public function booking_price(Request $request)
    {
        $gym = XfitGymLocation::find($request->id);

        // $str = '';
        // $quantity = 0;
        // $tax = 0;
        // $max_limit = 0;
        // $group_buying = get_group_buying_qty($product);
        // $sharing_order = $request->quantity;

        // if(count(json_decode($product->customize))>0){
            
        //     $product_stock = $product->stocks->first();
        //     $price = $product_stock->price;

        //     $price = $this->custom_price($request, $product);
        //     $quantity = 1;
        //     $max_limit = $product_stock->qty;
        //     $in_stock = 1;
        //     Log::debug("hasil akhir ===>". $price);
        // }else{
        //     if ($request->has('color')) {
        //         $str = $request['color'];
        //     }

        //     if (json_decode($product->choice_options) != null) {
        //         foreach (json_decode($product->choice_options) as $key => $choice) {
        //             if ($str != null) {
        //                 $str .= '-' . str_replace(' ', '', $request['attribute_id_' . $choice->attribute_id]);
        //             } else {
        //                 $str .= str_replace(' ', '', $request['attribute_id_' . $choice->attribute_id]);
        //             }
        //         }
        //     }

        //     $product_stock = $product->stocks->where('variant', $str)->first();
        //     $price = $product_stock->price;

        //     if ($product->wholesale_product) {
        //         $sharing_order = $sharing_order+$group_buying;
        //         // $wholesalePrice = $product_stock->wholesalePrices
        //         //                 ->where('min_qty', '<=', $request->quantity)
        //         //                 ->where('max_qty', '>=', $request->quantity)
        //         //                 ->first();
        //         $wholesalePrice = WholesalePrice::where('product_stock_id', $product_stock->id)
        //                         ->where('min_qty','<=',$sharing_order)
        //                         ->orderBy('min_qty','DESC')
        //                         ->first();
        //         if ($wholesalePrice) {
        //             $price = $wholesalePrice->price;
        //         }
        //     }

        //     $quantity = $product_stock->qty;
        //     $max_limit = $product_stock->qty;

        //     if ($quantity >= 1 && $product->min_qty <= $quantity) {
        //         $in_stock = 1;
        //     } else {
        //         $in_stock = 0;
        //     }

        //     //Product Stock Visibility
        //     if ($product->stock_visibility_state == 'text') {
        //         if ($quantity >= 1 && $product->min_qty < $quantity) {
        //             $quantity = translate('In Stock');
        //         } else {
        //             $quantity = translate('Out Of Stock');
        //         }
        //     }

        //     //discount calculation
        //     $discount_applicable = false;

        //     if ($product->discount_start_date == null) {
        //         $discount_applicable = true;
        //     } elseif (
        //         strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
        //         strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date
        //     ) {
        //         $discount_applicable = true;
        //     }

        //     if ($discount_applicable) {
        //         if ($product->discount_type == 'percent') {
        //             $price -= ($price * $product->discount) / 100;
        //         } elseif ($product->discount_type == 'amount') {
        //             $price -= $product->discount;
        //         }
        //     }

        //     // taxes
        //     foreach ($product->taxes as $product_tax) {
        //         if ($product_tax->tax_type == 'percent') {
        //             $tax += ($price * $product_tax->tax) / 100;
        //         } elseif ($product_tax->tax_type == 'amount') {
        //             $tax += $product_tax->tax;
        //         }
        //     }
        // }
        // $price += $tax;

        return array(
            'price' => single_price($gym->unit_price * $request->quantity)
        );
    }

    public function bookNow(Request $request)
    {
        $gym = XfitGymLocation::find($request->id);
        $cars = array(
            'id'    => $request->id,
            'slug'  => $gym->slug,
            'check_in' => Carbon::createFromFormat('Y-m-d',$request->check_in)->format('d-m-Y'),
            'check_in_time' => $request->check_in_time,
            'duration'  => $request->quantity,
            'total_price' => $request->quantity*$gym->unit_price
        );

        return array(
            'status' => 1,
            'modal_view' => view('frontend.'.switch_theme('homepage_select').'.x-fit.bookingNow', compact('gym','cars'))->render(),
        );
    }

    public function checkPayStatus($id,$order_id)
    {
        $decorator  = new \App\Http\Controllers\Payment\MidtransController;
        $response   = $decorator->getStatus($order_id);

        Log::debug("===>".json_encode($response));
        $booking = XfitWorkoutOrder::findOrFail($id);
        if($response->transaction_status=='settlement'){
            $booking->payment_status = 'paid';
        }
        $booking->payment_details = json_encode($response);
        $booking->save();

        return response()->json(['status' => $response->status_code, 'message' => $response->status_message]);

    }
}
