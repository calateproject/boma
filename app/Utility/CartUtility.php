<?php

namespace App\Utility;

use App\Models\Cart;
use App\Models\User;
use App\Models\Product;
use App\Models\Coupon;
use App\Models\CouponUsage;
use Illuminate\Support\Facades\Log;
use Session;
use Cookie;

class CartUtility
{

    public static function create_cart_variant($product, $request)
    {
        $str = null;
        if (isset($request['color'])) {
            $str = $request['color'];
        }

        if (isset($product->choice_options) && count(json_decode($product->choice_options)) > 0) {
            //Gets all the choice values of customer choice option and generate a string like Black-S-Cotton
            foreach (json_decode($product->choice_options) as $key => $choice) {
                if ($str != null) {
                    $str .= '-' . str_replace(' ', '', $request['attribute_id_' . $choice->attribute_id]);
                } else {
                    $str .= str_replace(' ', '', $request['attribute_id_' . $choice->attribute_id]);
                }
            }
        }
        return $str;
    }

    public static function get_price($product, $product_stock, $quantity)
    {
        $price = $product_stock->price;
        if ($product->auction_product == 1) {
            $price = $product->bids->max('amount');
        }

        if ($product->wholesale_product) {
            $wholesalePrice = $product_stock->wholesalePrices->where('min_qty', '<=', $quantity)
                ->where('max_qty', '>=', $quantity)
                ->first();
            if ($wholesalePrice) {
                $price = $wholesalePrice->price;
            }
        }

        $price = self::discount_calculation($product, $price);
        $custom_price = 0;
        if(Session::has('product.customs')) {
            foreach(Session::get('product.customs') AS $key => $value){
                $custom_price += $value['quantity']*$value['price'];
            }
        }
        return $price+$custom_price;
        //return $price;
    }

    public static function discount_calculation($product, $price)
    {
        $discount_applicable = false;

        if (
            $product->discount_start_date == null ||
            (strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
                strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date)
        ) {
            $discount_applicable = true;
        }

        if ($discount_applicable) {
            if ($product->discount_type == 'percent') {
                $price -= ($price * $product->discount) / 100;
            } elseif ($product->discount_type == 'amount') {
                $price -= $product->discount;
            }
        }
        return $price;
    }

    public static function tax_calculation($product, $price)
    {
        $tax = 0;
        foreach ($product->taxes as $product_tax) {
            if ($product_tax->tax_type == 'percent') {
                $tax += ($price * $product_tax->tax) / 100;
            } elseif ($product_tax->tax_type == 'amount') {
                $tax += $product_tax->tax;
            }
        }

        return $tax;
    }

    public static function save_cart_data($cart, $product, $price, $tax, $quantity)
    {
        $cart->quantity = $quantity;
        $cart->product_id = $product->id;
        $cart->owner_id = $product->user_id;
        $cart->price = $price;
        $cart->tax = $tax;
        $cart->product_referral_code = null;

        if (Cookie::has('referred_product_id') && Cookie::get('referred_product_id') == $product->id) {
            $cart->product_referral_code = Cookie::get('product_referral_code');
        }

        // Cart::create($data);
        $cart->save();
    }

    public static function check_auction_in_cart($carts)
    {
        foreach ($carts as $cart) {
            if ($cart->product->auction_product == 1) {
                return true;
            }
        }

        return false;
    }

    public static function apply_coupon($user_id,$temp_user,$code)
    {
        $user       = User::find($user_id);
        $coupon     = Coupon::where('code', $code)->first();
        $response_message = array();

        // if the Coupon type is Welcome base, check the user has this coupon or not
        $canUseCoupon = true;
        if($coupon && $coupon->type == 'welcome_base'){
            if($user != null) {
                // $userCoupon = user assigned coupon
                $userCoupon = $user->userCoupon;
                if(!$userCoupon){
                    $canUseCoupon = false;
                }
            }
            else {
                $canUseCoupon = false;
            }
        }

        if ($coupon != null && $canUseCoupon) {

            //  Coupon expiry Check
            if($coupon->type != 'welcome_base') {
                $validationDateCheckCondition  = strtotime(date('d-m-Y')) >= $coupon->start_date && strtotime(date('d-m-Y')) <= $coupon->end_date;
            }
            else {
                $validationDateCheckCondition = false;
                if($userCoupon){
                    $validationDateCheckCondition  = $userCoupon->expiry_date >= strtotime(date('d-m-Y H:i:s')) ;
                }
            }
            
            if ($validationDateCheckCondition) {
                if (($user == null && $temp_user) || CouponUsage::where('user_id', $user->id)->where('coupon_id', $coupon->id)->first() == null) {
                    $coupon_details = json_decode($coupon->details);

                    $carts = $user != null ?
                            Cart::where('user_id', $user->id)->where('owner_id', $coupon->user_id)->get() :
                            Cart::where('owner_id', $coupon->user_id)->where('temp_user_id', $temp_user)->get();

                    $coupon_discount = 0;

                    if ($coupon->type == 'customer_base' || $coupon->type == 'cart_base' || $coupon->type == 'welcome_base') {
                        $subtotal = 0;
                        $tax = 0;
                        $shipping = 0;
                        foreach ($carts as $key => $cartItem) {
                            $product = Product::find($cartItem['product_id']);
                            $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                            $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                            $shipping += $cartItem['shipping_cost'];
                        }
                        $sum = $subtotal + $tax + $shipping;
                        if (($coupon->type == 'customer_base' || $coupon->type == 'cart_base') && $sum >= $coupon_details->min_buy) {
                            if ($coupon->discount_type == 'percent') {
                                $coupon_discount = ($sum * $coupon->discount) / 100;
                                if ($coupon_discount > $coupon_details->max_discount) {
                                    $coupon_discount = $coupon_details->max_discount;
                                }
                            } elseif ($coupon->discount_type == 'amount') {
                                $coupon_discount = $coupon->discount;
                            }
                        }
                        elseif ($coupon->type == 'welcome_base' && $sum >= $userCoupon->min_buy)  {
                            $coupon_discount  = $userCoupon->discount_type == 'percent' ?  (($sum * $userCoupon->discount) / 100) : $userCoupon->discount;
                        }
                    }
                    elseif ($coupon->type == 'product_base') {
                        foreach ($carts as $key => $cartItem) {
                            $product = Product::find($cartItem['product_id']);
                            foreach ($coupon_details as $key => $coupon_detail) {
                                if ($coupon_detail->product_id == $cartItem['product_id']) {
                                    if ($coupon->discount_type == 'percent') {
                                        $coupon_discount += (cart_product_price($cartItem, $product, false, false) * $coupon->discount / 100) * $cartItem['quantity'];
                                    } elseif ($coupon->discount_type == 'amount') {
                                        $coupon_discount += $coupon->discount * $cartItem['quantity'];
                                    }
                                }
                            }
                        }
                    }

                    if ($coupon_discount > 0) {

                        $cart = $user != null ?
                                    Cart::where('user_id', $user->id)->where('owner_id', $coupon->user_id):
                                    Cart::where('temp_user_id', $temp_user)->where('owner_id', $coupon->user_id);

                        $cart->update(
                            [
                                'discount' => $coupon_discount / count($carts),
                                'coupon_code' => $code,
                                'coupon_applied' => 1
                            ]
                        );
                        Session::put('pos.coupon_code', $code);

                        $response_message['response'] = 'success';
                        $response_message['message'] = translate('Coupon has been applied');
                    } else {
                        if(Session::has('pos.coupon_code')){
                            $cart = $user != null ?
                                    Cart::where('user_id', $user->id)->where('owner_id', $coupon->user_id):
                                    Cart::where('temp_user_id', $temp_user)->where('owner_id', $coupon->user_id);
                                    
                            $cart->update(
                                [
                                    'discount' => 0.00,
                                    'coupon_code' => '',
                                    'coupon_applied' => 0
                                ]
                            );
                        }
                        $response_message['response'] = 'warning';
                        $response_message['message'] = translate('This coupon is not applicable to your cart products!');
                    }
                } else {
                    $response_message['response'] = 'warning';
                    $response_message['message'] = translate('You already used this coupon!');
                }
            } else {
                $response_message['response'] = 'warning';
                $response_message['message'] = translate('Coupon expired!');
            }
        } else {
            //check if used referral code
            $referral = User::where('referral_code',$code)->first();
            if($referral && get_affliate_purchase_discount_status()) {
                $commission_product_purchasing = 0;
                $commission_type_product_purchasing = '';
                $commission_min_buy = 0;
                $commission_max_discount = 0;
                $commission_set_point = 0;
                $subtotal = 0;
                $tax = 0;
                $shipping = 0;
                $referral_discount = 0;

                $carts = $user != null ?
                            Cart::where('user_id', $user->id)->get() :
                            Cart::where('temp_user_id', $temp_user)->get();

                foreach ($carts as $key => $cartItem) {
                    $product = Product::find($cartItem['product_id']);
                    $subtotal += cart_product_price($cartItem, $product, false, false) * $cartItem['quantity'];
                    $tax += cart_product_tax($cartItem, $product, false) * $cartItem['quantity'];
                    $shipping += $cartItem['shipping_cost'];
                }
                $sum = $subtotal + $tax + $shipping;
                if(\App\Models\AffiliateOption::where('type', 'product_purchasing')->first() != null && \App\Models\AffiliateOption::where('type', 'product_purchasing')->first()->details != null){
                    $commission_product_purchasing = json_decode(\App\Models\AffiliateOption::where('type', 'product_purchasing')->first()->details)->commission;
                    $commission_type_product_purchasing = json_decode(\App\Models\AffiliateOption::where('type', 'product_purchasing')->first()->details)->commission_type;
                    $commission_min_buy = json_decode(\App\Models\AffiliateOption::where('type', 'product_purchasing')->first()->details)->min_buy;
                    $commission_max_discount = json_decode(\App\Models\AffiliateOption::where('type', 'product_purchasing')->first()->details)->max_discount;
                    $commission_set_point = json_decode(\App\Models\AffiliateOption::where('type', 'product_purchasing')->first()->details)->set_point;
                }
                if($sum>$commission_min_buy){
                    if($commission_type_product_purchasing=='percent')
                    $referral_discount = $commission_product_purchasing*$sum/100;
                    else
                    $referral_discount = $commission_product_purchasing;
                }
                if($referral_discount>$commission_max_discount){
                    $referral_discount = $commission_max_discount;
                }

                if ($referral_discount > 0) {
                    $cart = $user != null ?
                            Cart::where('user_id', $user->id):
                            Cart::where('temp_user_id', $temp_user);

                    $cart->update(
                        [
                            'discount' => $referral_discount / count($carts),
                            'coupon_code' => $code,
                            'coupon_applied' => 1
                        ]
                    );
                    Session::put('pos.coupon_code', $code);

                    $response_message['response'] = 'success';
                    $response_message['message'] = translate('Coupon has been applied');
                }

            } else {
                $response_message['response'] = 'danger';
                $response_message['message'] = translate('Invalid coupon!');
            }
        }
        return $response_message;
    }
}
