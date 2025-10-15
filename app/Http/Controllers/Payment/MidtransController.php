<?php

namespace App\Http\Controllers\Payment;

use App\Models\BusinessSetting;
use App\Http\Controllers\Controller;
use App\Http\Controllers\CheckoutController;
use Illuminate\Http\Request;
use GuzzleHttp\Client;
use Redirect;
use Session;
use Auth;
use Log;

class MidtransController extends Controller
{
    public function index(Request $request)
    {
        // Set your Merchant Server Key
        \Midtrans\Config::$serverKey = config('midtrans.server_key');
        // Set to Development/Sandbox Environment (default). Set to true for Production Environment (accept real transaction).
        \Midtrans\Config::$isProduction = false;
        // Set sanitization on (default)
        \Midtrans\Config::$isSanitized = true;
        // Set 3DS transaction for credit card to true
        \Midtrans\Config::$is3ds = true;

        $params = array(
            'transaction_details' => array(
                'order_id' => rand(),
                'gross_amount' => $request->total,
            ),
            'customer_details' => array(
                'first_name' => Auth::user()->name,
                'last_name' => '',
                'email' => Auth::user()->email,
                'phone' => Auth::user()->phone,
            ),
        );

        $snapToken = \Midtrans\Snap::getSnapToken($params);
        
        return response()->json(array('snap_token' => $snapToken));
    }

    public function pay(Request $request)
    {
        if (Session::has('payment_type')) {
            if (Session::get('payment_type') == 'cart_payment') {
                return (new CheckoutController)->checkout_done($request->session()->get('combined_order_id'), $request->payment_details);
            } elseif (Session::get('payment_type') == 'booking_payment') {
                return (new CheckoutController)->booking_done($request->session()->get('workout_order_id'), $request->payment_details);
            } elseif (Session::get('payment_type') == 'wallet_payment') {
                wallet_payment_done($request->user_id, $request->amount, 'Midtrans', $request->payment_details);
            }
        }
    }

    public function getStatus($id)
    {
        $auth = base64_encode(env('MIDTRANS_SERVER_SECRET'));
        if (BusinessSetting::where('type', 'midtrans_sandbox')->first()->value == 1) {
            $url = 'https://api.sandbox.midtrans.com/v2/'. $id .'/status';
        } else {
            $url = 'https://api.midtrans.com/v2/' . $id . '/status';
        }
        $client = new Client();
        $response = $client->request('GET', $url, [
            'headers' => [
              'accept' => 'application/json',
              'authorization' => 'Basic '.$auth,
            ],
        ]);
        $obj = json_decode($response->getBody());
        return $obj;
    }

    // public function getDone(Request $request)
    // {
    //     Log::debug("Midtrans Response Success ===>".$request->order_id."|".$request->status_code."|".$request->transaction_status);
    //     return (new CheckoutController)->checkout_done($request->order_id, $request->transaction_status);
    // }

    // public function getCancel(Request $request)
    // {
    //     Log::debug("Midtrans Response Success ===>".$request->order_id."|".$request->status_code."|".$request->transaction_status);
    //     flash(translate('Your order has been cancel'))->warning();
    //     return redirect()->route('order_confirmed');
    // }

    // public function getError(Request $request)
    // {
    //     Log::debug("Midtrans Response Success ===>".$request->order_id."|".$request->status_code."|".$request->transaction_status);
    //     flash(translate('Process Error!'))->warning();
    //     return redirect()->route('order_confirmed');
    // }
}
