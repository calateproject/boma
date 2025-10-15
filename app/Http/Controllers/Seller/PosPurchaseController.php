<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\Request;
use App\Models\OrderDetail;
use App\Models\WholesalePrice;
use App\Models\MarketTheme;
use App\Models\Category;
use App\Models\ProductTax;
use App\Models\ProductStock;
use App\Models\Product;
use App\Models\Order;
use App\Models\City;
use App\Models\User;
use App\Models\Address;
use App\Models\Addon;
use App\Models\InstallmentPayment;
use App\Models\TemplateOrder;
use App\Models\Ingredient;
use App\Models\Cart;
use Carbon\Carbon;
use Session;
use Auth;
use Mail;
use DB;
use App\Mail\InvoiceEmailManager;
use App\Http\Resources\PosProductCollection;
use App\Http\Controllers\ClubPointController;
use App\Models\Country;
use App\Models\State;
use App\Utility\CategoryUtility;
use Illuminate\Support\Facades\Log;

class PosPurchaseController extends Controller
{
    public function indexPos()
    {
        $customers = User::where('user_type', 'customer')
                    ->where('email_verified_at', '!=', null)
                    ->orderBy('created_at', 'desc')
                    ->get();

        if (get_setting('pos_activation_for_seller') == 1) {
            return view('seller.pos.pos_form', compact('customers'));
        }

        flash(translate('POS is disable for Sellers!!!'))->error();
        return back();
    }

    public function indexPurchase()
    {
        $templates = TemplateOrder::where('user_id',Auth::user()->id)
                    ->where('status','1')
                    ->orderBy('created_at','desc')
                    ->get();

        $marketCode = MarketTheme::where('id',Auth::user()->shop->market_theme_id)
                            ->pluck('code')
                            ->first();

        $categories = Category::where('parent_id', 0)
                    ->where('digital', 0)
                    ->with('childrenCategories')
                    ->get();

        if (get_setting('purchase_activation_for_seller') == 1) {

            if(Session::has('pos.cart')){
                $user_id = Auth::user()->id;
                $carts = Cart::where('user_id', $user_id)->get();
            }
            return view('seller.pos.purchase_form', compact('templates','categories'));
        }

        flash(translate('Purchase Order is disable for Sellers!!!'))->error();
        return back();
    }

    public function searchPos(Request $request)
    {
        if(Auth::user()->user_type == 'admin' || Auth::user()->user_type == 'staff'){
            $products = ProductStock::join('products','product_stocks.product_id', '=', 'products.id')
                        ->where('products.added_by', 'admin')
                        ->select('products.*','product_stocks.id as stock_id','product_stocks.variant','product_stocks.price as stock_price', 'product_stocks.qty as stock_qty', 'product_stocks.image as stock_image')
                        ->orderBy('products.created_at', 'desc');
            // $products = Product::where('added_by', 'admin')->where('published', '1');
        }
        else {
            $products = ProductStock::join('products','product_stocks.product_id', '=', 'products.id')
                        ->where('user_id', Auth::user()->id)
                        ->where('published', '1')
                        ->select('products.*','product_stocks.id as stock_id','product_stocks.variant','product_stocks.price as stock_price', 'product_stocks.qty as stock_qty', 'product_stocks.image as stock_image')
                        ->orderBy('products.created_at', 'desc');
            // $products = Product::where('user_id', Auth::user()->id)->where('published', '1');
        }

        if($request->category != null){
            $arr = explode('-', $request->category);
            if($arr[0] == 'category'){
                $category_ids = CategoryUtility::children_ids($arr[1]);
                $category_ids[] = $arr[1];
                $products = $products->whereIn('products.category_id', $category_ids);
            }
        }

        if($request->brand != null){
            $products = $products->where('products.brand_id', $request->brand);
        }

        if ($request->keyword != null) {
            $products = $products->where('products.name', 'like', '%'.$request->keyword.'%')->orWhere('products.barcode', $request->keyword);
        }

        switch ($request->sortby) {
            case 'newest':
                $products->orderBy('products.created_at', 'desc');
                break;
            case 'oldest':
                $products->orderBy('products.created_at', 'asc');
                break;
            case 'price-asc':
                $products->orderBy('products.unit_price', 'asc');
                break;
            case 'price-desc':
                $products->orderBy('products.unit_price', 'desc');
                break;
            default:
                $products->orderBy('products.id', 'desc');
                break;
        }

        $stocks = new PosProductCollection($products->paginate(15));
        $stocks->appends(['keyword' =>  $request->keyword,'category' => $request->category, 'brand' => $request->brand]);
        return $stocks;
    }

    public function searchPurchase(Request $request)
    {
        if(Auth::user()->user_type == 'admin' || Auth::user()->user_type == 'staff'){
            $products = ProductStock::join('products','product_stocks.product_id', '=', 'products.id')
                        ->join('categories','products.category_id', '=', 'categories.id')
                        ->where('products.added_by', 'admin')
                        ->select('products.*','categories.name as category','product_stocks.id as stock_id','product_stocks.variant','product_stocks.price as stock_price', 'product_stocks.qty as stock_qty', 'product_stocks.image as stock_image');
            // $products = Product::where('added_by', 'admin')->where('published', '1');
        }else if(Auth::user()->user_type == 'customer' || Auth::user()->seller_type == '2') { //produk untuk seller
            $marketCode = MarketTheme::where('id',Auth::user()->shop->market_theme_id)
                                ->pluck('code')
                                ->first();

            $products = ProductStock::join('products','product_stocks.product_id', '=', 'products.id')
                        ->join('categories','products.category_id', '=', 'categories.id')
                        ->join('shops','shops.user_id','=','products.user_id')
                        ->where('shops.market_theme_id','LIKE','%'.Auth::user()->shop->market_theme_id.'%')
                        ->where('products.user_id','<>',Auth::user()->id)
                        ->where('published', '1')
                        ->select('products.*','categories.name as category','product_stocks.id as stock_id','product_stocks.variant','product_stocks.price as stock_price', 'product_stocks.qty as stock_qty', 'product_stocks.image as stock_image');
        }
        else {
            $products = ProductStock::join('products','product_stocks.product_id', '=', 'products.id')
                        ->join('categories','products.category_id', '=', 'categories.id')
                        ->where('user_id', Auth::user()->id)
                        ->where('published', '1')
                        ->select('products.*','categories.name as category','product_stocks.id as stock_id','product_stocks.variant','product_stocks.price as stock_price', 'product_stocks.qty as stock_qty', 'product_stocks.image as stock_image');
            // $products = Product::where('user_id', Auth::user()->id)->where('published', '1');
        }

        if($request->category != null){
            $arr = explode('-', $request->category);
            if($arr[0] == 'category'){
                $category_ids = CategoryUtility::children_ids($arr[1]);
                $category_ids[] = $arr[1];
                $products = $products->whereIn('products.category_id', $category_ids);
            }
        }

        if($request->brand != null){
            $products = $products->where('products.brand_id', $request->brand);
        }

        if ($request->keyword != null) {
            $products = $products->where('products.name', 'like', '%'.$request->keyword.'%')->orWhere('products.barcode', $request->keyword);
        }

        switch ($request->sortby) {
            case 'newest':
                $products->orderBy('products.created_at', 'desc');
                break;
            case 'oldest':
                $products->orderBy('products.created_at', 'asc');
                break;
            case 'price-asc':
                $products->orderBy('products.unit_price', 'asc');
                break;
            case 'price-desc':
                $products->orderBy('products.unit_price', 'desc');
                break;
            default:
                $products->orderBy('products.id', 'desc');
                break;
        }

        /*$p = $products->get();

        dd($p);*/

        $stocks = new PosProductCollection($products->paginate(15));
        $stocks->appends(['keyword' =>  $request->keyword,'category' => $request->category, 'brand' => $request->brand]);
        return $stocks;
    }

    public function addToCart(Request $request)
    {
        $stock = ProductStock::find($request->stock_id);
        $product = $stock->product;

        $data = array();

        $user_id = Auth::user()->id;
        $data['owner_id'] = $product->user_id;
        $data['user_id'] = $user_id;
        $data['stock_id'] = $request->stock_id;
        $data['product_id'] = $product->id;
        $data['variant'] = $stock->variant;
        $data['quantity'] = $request->quantity;
        $data['dp'] = $product->down_payment;
        $data['installment_limit_order'] = $product->installment_limit_order;
        $data['installment_period'] = $product->installment_period;
        $data['shipping_cost'] = 0;
        $data['product_referral_code'] = null;
        $data['thumbnail_image'] = uploaded_asset($product->thumbnail_img);

        if($stock->qty < $product->min_qty){
            return array('success' => 0, 'message' => translate("This product doesn't have enough stock for minimum purchase quantity ").$product->min_qty, 'view' => view('pos.cart')->render());
        }

        $tax = 0;
        $price = $stock->price;

        // discount calculation
        $discount_applicable = false;
        if ($product->discount_start_date == null) {
            $discount_applicable = true;
        }
        elseif (strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
            strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date) {
            $discount_applicable = true;
        }
        if ($discount_applicable) {
            if($product->discount_type == 'percent'){
                $price -= ($price*$product->discount)/100;
            }
            elseif($product->discount_type == 'amount'){
                $price -= $product->discount;
            }
        }

        $group_buying = get_group_buying_qty($product);
        $sharing_order = $request->quantity;
        if ($product->wholesale_product) {
            $sharing_order = $sharing_order+$group_buying;
            Log::debug("check ====>".$sharing_order);
            $wholesalePrice = $stock->wholesalePrices
                            ->where('min_qty','<=',$sharing_order)
                            ->first();
            if ($wholesalePrice) {
                $price = $wholesalePrice->price;
            }
        }

        //tax calculation
        foreach ($product->taxes as $product_tax) {
            if($product_tax->tax_type == 'percent'){
                $tax += ($price * $product_tax->tax) / 100;
            }
            elseif($product_tax->tax_type == 'amount'){
                $tax += $product_tax->tax;
            }
        }

        $data['price'] = $price;
        $data['tax'] = $tax;

        if($request->session()->has('pos.cart')){
            $foundInCart = false;
            $cart = collect();

            foreach ($request->session()->get('pos.cart') as $key => $cartItem){
                if($cartItem['product_id'] == $product->id && $cartItem['stock_id'] == $stock->id){
                    $foundInCart = true;
                    $updateCartItem = Cart::where('product_id',$cartItem['product_id'])->first();
                    $loop_product = Product::find($cartItem['product_id']);
                    $product_stock = $loop_product->stocks->where('variant', $cartItem['variant'])->first();

                    if($product_stock->qty >= ($cartItem['quantity'] + 1)){
                        $cartItem['quantity'] += $request->quantity;
                    }else{
                        return array('success' => 0, 'message' => translate("This product doesn't have more stock."), 'view' => view('pos.cart')->render());
                    }

                    if($product->wholesale_product){
                        $sharing_order = $cartItem['quantity']+$group_buying;
                        $wsprice = WholesalePrice::where('product_stock_id',$stock->id)
                                ->where('min_qty','<=',$sharing_order)
                                ->orderBy('min_qty','DESC')
                                ->first();

                        if($wsprice) $cartItem['price'] = $wsprice->price;
                        else $cartItem['price'] = $price;
                    }
                    $updateCartItem->quantity   = $cartItem['quantity'];
                    $updateCartItem->price      = $cartItem['price'];
                    $updateCartItem->save();
                }
                $cart->push($cartItem);
            }

            if (!$foundInCart) {
                $cart->push($data);

                Cart::create($data);
            }
            $request->session()->put('pos.cart', $cart);
            //Log::debug("message 1================>".json_encode($cart));
            //$cart = collect($cart)->sortBy('owner_id')->reverse()->toArray();
            //Log::debug("message 2================>".json_encode($cart));
        }
        else{
            $cart = collect([$data]);
            $request->session()->put('pos.cart', $cart);

            Cart::create($data);
        }

        $request->session()->put('pos.cart', $cart);
        $item_count = count(Session::get('pos.cart'));

        return array('success' => 1, 'message' => '', 'count_item' => $item_count, 'view' => view('pos.cart')->render());
    }

    public function addTemplateToCart(Request $request)
    {
        $templates      = TemplateOrder::find($request->template_id);
        $dataTemplates  = json_decode($templates->product_list);

        foreach ($dataTemplates as $key => $value) {
            $ingredient = Ingredient::find($value->ingredient);
            $product = Product::where('category_id',$ingredient->category_id)
                    ->where('name','LIKE','%'.$ingredient->title.'%')
                    ->first();
            $stock  = $product->stocks->where('qty','>',$value->qty)->first();


            $data = array();
            if($product){

                //Log::debug("product =>".$product->id);

                $data['owner_id'] = $product->user_id;
                $data['stock_id'] = $stock->id;
                $data['product_id'] = $product->id;
                $data['variant'] = $stock->variant;
                $data['quantity'] = $value->qty;
                $data['dp'] = $product->down_payment;
                $data['installment_limit_order'] = $product->installment_limit_order;
                $data['installment_period'] = $product->installment_period;
                $data['shipping_cost'] = 0;
                $data['product_referral_code'] = null;
                $data['thumbnail_image'] = uploaded_asset($product->thumbnail_img);

                $tax = 0;
                $price = $stock->price;

                $group_buying = get_group_buying_qty($product);
                $sharing_order = $value->qty;
                if($product->wholesale_product){
                    $sharing_order = $sharing_order+$group_buying;
                    $wsprice = WholesalePrice::where('product_stock_id', $stock->id)
                            ->where('min_qty','<=',$sharing_order)
                            ->orderBy('min_qty','DESC')
                            ->first();

                    if($wsprice) $price = $wsprice->price;
                }

                // discount calculation
                $discount_applicable = false;
                if ($product->discount_start_date == null) {
                    $discount_applicable = true;
                }
                elseif (strtotime(date('d-m-Y H:i:s')) >= $product->discount_start_date &&
                    strtotime(date('d-m-Y H:i:s')) <= $product->discount_end_date) {
                    $discount_applicable = true;
                }
                if ($discount_applicable) {
                    if($product->discount_type == 'percent'){
                        $price -= ($price*$product->discount)/100;
                    }
                    elseif($product->discount_type == 'amount'){
                        $price -= $product->discount;
                    }
                }

                //tax calculation
                $taxes  = ProductTax::where('product_id',$product->id)->get();
                foreach ($taxes as $product_tax) {
                    if($product_tax->tax_type == 'percent'){
                        $tax += ($price * $product_tax->tax) / 100;
                    }
                    elseif($product_tax->tax_type == 'amount'){
                        $tax += $product_tax->tax;
                    }
                }

                $data['price'] = $price;
                $data['tax'] = $tax;
                if($request->session()->has('pos.cart')){
                    $foundInCart = false;
                    $cart = collect();

                    foreach ($request->session()->get('pos.cart') as $key => $cartItem){
                        if($cartItem['product_id'] == $product->id && $cartItem['stock_id'] ==  $stock->id){
                            $foundInCart = true;
                            $loop_product = Product::find($cartItem['product_id']);
                            $product_stock = $loop_product->stocks->where('variant', $cartItem['variant'])->first();

                            if($product_stock->qty >= ($cartItem['quantity'] + 1)){
                                $cartItem['quantity'] += 1;
                            }else{
                                return array('success' => 0, 'message' => translate("This product doesn't have more stock."), 'view' => view('pos.cart')->render());
                            }

                            if($product->wholesale_product){
                                $sharing_order = $cartItem['quantity']+$group_buying;
                                $wsprice = WholesalePrice::where('product_stock_id', $stock->id)
                                        ->where('min_qty','<=',$sharing_order)
                                        ->orderBy('min_qty','DESC')
                                        ->first();

                                if($wsprice) $cartItem['price'] = $wsprice->price;
                                else $cartItem['price'] = $price;
                            }
                        }
                        $cart->push($cartItem);
                    }

                    if (!$foundInCart) {
                        $cart->push($data);
                    }
                    $request->session()->put('pos.cart', $cart);
                }
                else{
                    $cart = collect([$data]);
                    $request->session()->put('pos.cart', $cart);
                }
            }
        }
        $request->session()->put('pos.cart', $cart);
        $item_count = count(Session::get('pos.cart'));

        return array('success' => 1, 'message' => '', 'count_item' => $item_count, 'view' => view('pos.cart')->render());

    }

    //updated the quantity for a cart item
    public function updateQuantity(Request $request)
    {
        $cart = $request->session()->get('pos.cart', collect([]));
        $cart = $cart->map(function ($object, $key) use ($request) {
            if($key == $request->key){
                $updateCartItem = Cart::where('product_id',$object['product_id'])->first();
                $product = Product::find($object['product_id']);
                $product_stock = $product->stocks->where('id', $object['stock_id'])->first();

                if($product_stock->qty >= $request->quantity){
                    $object['quantity'] = $request->quantity;
                }else{
                    return array('success' => 0, 'message' => translate("This product doesn't have more stock."), 'view' => view('pos.cart')->render());
                }

                $group_buying = get_group_buying_qty($product);
                $sharing_order = $object['quantity'];
                if($product->wholesale_product){
                    $sharing_order = $sharing_order+$group_buying;
                    $wsprice = WholesalePrice::where('product_stock_id',$object['stock_id'])
                            ->where('min_qty','<=',$sharing_order)
                            ->orderBy('min_qty','DESC')
                            ->first();

                    if($wsprice) $object['price'] = $wsprice->price;
                    else $object['price'] = $product_stock->price;
                }

                $updateCartItem->quantity   = $object['quantity'];
                $updateCartItem->price      = $object['price'];
                $updateCartItem->save();
            }

            return $object;
        });
        $request->session()->put('pos.cart', $cart);

        return array('success' => 1, 'message' => '', 'view' => view('pos.cart')->render());
    }

    //removes from Cart
    public function removeFromCart(Request $request)
    {
        Cart::where('product_id',$request->id)->delete();
        if(Session::has('pos.cart')){
            $cart = Session::get('pos.cart', collect([]));
            $cart->forget($request->key);
            Session::put('pos.cart', $cart);

            $request->session()->put('pos.cart', $cart);
        }

        return view('pos.cart');
    }

    //Shipping Address for admin
    public function getShippingAddress(Request $request){
        $user_id = $request->id;
        if($user_id == ''){
            return view('pos.guest_shipping_address');
        }
        else{
            return view('pos.shipping_address', compact('user_id'));
        }
    }

    //Shipping Address for seller
    public function getShippingAddressForSeller(Request $request){
        $user_id = $request->id;
        if($user_id == ''){
            return view('pos.frontend.seller.pos.guest_shipping_address');
        }
        else{
            return view('pos.frontend.seller.pos.shipping_address', compact('user_id'));
        }
    }

    public function set_shipping_address(Request $request) {
        if ($request->address_id != null) {
            $address = Address::findOrFail($request->address_id);
            $data['name'] = $address->user->name;
            $data['email'] = $address->user->email;
            $data['address'] = $address->address;
            $data['country'] = $address->country->name;
            $data['state'] = $address->state->name;
            $data['city'] = $address->city->name;
            $data['postal_code'] = $address->postal_code;
            $data['phone'] = $address->phone;
        } else {
            $data['name'] = $request->name;
            $data['email'] = $request->email;
            $data['address'] = $request->address;
            $data['country'] = Country::find($request->country_id)->name;
            $data['state'] = State::find($request->state_id)->name;
            $data['city'] = City::find($request->city_id)->name;
            $data['postal_code'] = $request->postal_code;
            $data['phone'] = $request->phone;
        }

        $shipping_info = $data;
        $request->session()->put('pos.shipping_info', $shipping_info);
    }

    //set Discount
    public function setDiscount(Request $request){
        if($request->discount >= 0){
            Session::put('pos.discount', $request->discount);
        }
        return view('pos.cart');
    }

    //set Shipping Cost
    public function setShipping(Request $request){
        if($request->shipping != null){
            Session::put('pos.shipping', $request->shipping);
        }
        return view('pos.cart');
    }

    //order summary
    public function get_order_summary(Request $request){
        return view('pos.order_summary');
    }

    //order place
    public function order_store(Request $request){
        if(Session::get('pos.shipping_info') == null || Session::get('pos.shipping_info')['name'] == null || Session::get('pos.shipping_info')['phone'] == null || Session::get('pos.shipping_info')['address'] == null){
            return array('success' => 0, 'message' => translate("Please Add Shipping Information."));
        }

        if(Session::has('pos.cart') && count(Session::get('pos.cart')) > 0){
            $order = new Order;

            $shipping_info = Session::get('pos.shipping_info');
            if ($request->user_id == null) {
                $order->guest_id    = mt_rand(100000, 999999);
            }
            else {
                $order->user_id = $request->user_id;
            }
            $data['name']           = $shipping_info['name'];
            $data['email']          = $shipping_info['email'];
            $data['address']        = $shipping_info['address'];
            $data['country']        = $shipping_info['country'];
            $data['city']           = $shipping_info['city'];
            $data['postal_code']    = $shipping_info['postal_code'];
            $data['phone']          = $shipping_info['phone'];
            $order->shipping_address = json_encode($data);

            $order->payment_type = $request->payment_type;
            $order->delivery_viewed = '0';
            $order->payment_status_viewed = '0';
            $order->code = date('Ymd-His').rand(10,99);
            $order->date = strtotime('now');
            $order->payment_status = $request->payment_type == 'cash' ? 'paid' : 'unpaid';
            $order->payment_details = $request->payment_type;

            if($request->payment_type == 'offline_payment'){
                if($request->offline_trx_id == null){
                    return array('success' => 0, 'message' => translate("Transaction ID can not be null."));
                }
                $data['name']   = $request->offline_payment_method;
                $data['amount'] = $request->offline_payment_amount;
                $data['trx_id'] = $request->offline_trx_id;
                $data['photo']  = $request->offline_payment_proof;
                $order->manual_payment_data = json_encode($data);
                $order->manual_payment = 1;
            }


            $shipping_info = Session::get('pos.shipping_info');

            DB::beginTransaction();
            try {

                if($order->save()){
                    $subtotal = 0;
                    $tax = 0;
                    $downpayment = 0;
                    $installment_period = 0;
                    foreach (Session::get('pos.cart') as $key => $cartItem){

                        $delivery_date  = isset($request->delivery_date[$key])?Carbon::parse($request->delivery_date[$key]):null;

                        $product_stock = ProductStock::find($cartItem['stock_id']);
                        $product = $product_stock->product;
                        $product_variation = $product_stock->variant;

                        $subtotal += $cartItem['price']*$cartItem['quantity'];
                        $tax += $cartItem['tax']*$cartItem['quantity'];

                        if($cartItem['dp']>0){
                            $downpayment += ($cartItem['price']*$cartItem['quantity']*$cartItem['dp'])/100;
                        }else{
                            $downpayment += ($cartItem['price'] * $cartItem['quantity']);
                        }


                        if($cartItem['quantity'] > $product_stock->qty){
                            $order->delete();
                            return array('success' => 0, 'message' => $product->name.' ('.$product_variation.') '.translate(" just stock outs."));
                        }
                        else {
                            $product_stock->qty -= $cartItem['quantity'];
                            $product_stock->save();
                        }

                        $order_detail = new OrderDetail;
                        $order_detail->order_id  = $order->id;
                        $order_detail->seller_id = $product->user_id;
                        $order_detail->product_id = $product->id;
                        $order_detail->payment_status = $request->payment_type == 'cash' ? 'paid' : 'unpaid';
                        $order_detail->variation = $product_variation;
                        $order_detail->price = $cartItem['price'] * $cartItem['quantity'];
                        $order_detail->tax = $cartItem['tax'] * $cartItem['quantity'];
                        $order_detail->quantity = $cartItem['quantity'];
                        $order_detail->shipping_type = null;
                        $order_detail->down_payment = $cartItem['dp'];
                        $order_detail->delivery_date_request = $delivery_date;

                        if (Session::get('pos.shipping', 0) >= 0){
                            $order_detail->shipping_cost = Session::get('pos.shipping', 0)/count(Session::get('pos.cart'));
                        }
                        else {
                            $order_detail->shipping_cost = 0;
                        }

                        $order_detail->save();

                        $product->num_of_sale++;
                        $product->save();

                        if($cartItem['dp']>0){
                            $now            = Carbon::now();
                            $installment_period = $cartItem['installment_period'];

                            //save installment data
                            $dp = new InstallmentPayment;
                            $dp->order_id = $order->id;
                            $dp->product_id = $product->id;
                            $dp->amount = $downpayment;
                            $dp->payment_type = 'DP';
                            $dp->deadline = Carbon::now()->addDays(2);
                            $dp->save();

                            //reset harga barang group buy
                            $resetOrderDetail = OrderDetail::where('product_id',$product->id)
                                                ->where('payment_status','unpaid')
                                                ->where('down_payment','>',0)
                                                ->get();

                            foreach($resetOrderDetail as $value){
                                $value->price = $cartItem['price']*$value->quantity;
                                $value->save();
                            }

                            if($installment_period>0){
                                $distanceDate = 0;
                                $distance = round($delivery_date->diffInDays($now)/$installment_period);

                                for($i=1; $i<=$installment_period; $i++)
                                {
                                    $distanceDate += $distance;

                                    if($i==$installment_period){$distanceDate = $distanceDate-2;}

                                    $dp = new InstallmentPayment;
                                    $dp->order_id = $order->id;
                                    $dp->product_id = $product->id;
                                    $dp->amount = ($order_detail->price-$downpayment)/$installment_period;
                                    $dp->payment_type = 'T'.$i;
                                    $dp->deadline = Carbon::now()->addDays($distanceDate);
                                    $dp->save();
                                }
                            }else{
                                $dp = new InstallmentPayment;
                                $dp->order_id = $order->id;
                                $dp->product_id = $product->id;
                                $dp->amount = $order_detail->price-$downpayment;
                                $dp->payment_type = 'FL';
                                $dp->deadline = $delivery_date;
                                $dp->save();
                            }

                            //reset Grand Total Order before
                            $reset_detail = OrderDetail::where('product_id',$product->id)
                                            ->where('payment_status','unpaid')
                                            ->whereDate('delivery_date_request','>',Carbon::now())
                                            ->get();
                            foreach($reset_detail as $detail){
                                $detail->price = $cartItem['price'] * $detail->quantity;
                                $detail->save();
                            }
                        }
                    }

                    $order->grand_total = $subtotal + $tax + Session::get('pos.shipping', 0);
                    $order->down_payment = $downpayment;

                    if(Session::has('pos.discount')){
                        $order->grand_total -= Session::get('pos.discount');
                        $order->coupon_discount = Session::get('pos.discount');
                    }

                    $order->seller_id = $product->user_id;
                    $order->save();

                    $array['view'] = 'emails.invoice';
                    $array['subject'] = 'Your order has been placed - '.$order->code;
                    $array['from'] = env('MAIL_USERNAME');
                    $array['order'] = $order;

                    $admin_products = array();
                    $seller_products = array();

                    foreach ($order->orderDetails as $key => $orderDetail){
                        if($orderDetail->product->added_by == 'admin'){
                            array_push($admin_products, $orderDetail->product->id);
                        }
                        else{
                            $product_ids = array();
                            if(array_key_exists($orderDetail->product->user_id, $seller_products)){
                                $product_ids = $seller_products[$orderDetail->product->user_id];
                            }
                            array_push($product_ids, $orderDetail->product->id);
                            $seller_products[$orderDetail->product->user_id] = $product_ids;
                        }
                    }

                    foreach($seller_products as $key => $seller_product){
                        try {
                            Mail::to(User::find($key)->email)->queue(new InvoiceEmailManager($array));
                        } catch (\Exception $e) {

                        }
                    }

                    //sends email to customer with the invoice pdf attached
                    if(env('MAIL_USERNAME') != null){
                        try {
                            Mail::to($request->session()->get('pos.shipping_info')['email'])->queue(new InvoiceEmailManager($array));
                            Mail::to(User::where('user_type', 'admin')->first()->email)->queue(new InvoiceEmailManager($array));
                        } catch (\Exception $e) {

                        }
                    }

                    if($request->user_id != NULL){
                        if (Addon::where('unique_identifier', 'club_point')->first() != null && Addon::where('unique_identifier', 'club_point')->first()->activated) {

                            $clubpointController = new ClubPointController;
                            $clubpointController->processClubPoints($order);
                        }
                    }

                    calculateCommissionAffilationClubPoint($order);

                    Cart::where('user_id', $request->user_id)->delete();

                    Session::forget('pos.shipping_info');
                    Session::forget('pos.shipping');
                    Session::forget('pos.discount');
                    Session::forget('pos.cart');

                    DB::commit();
                    return array('success' => 1, 'message' => translate('Order Completed Successfully.'));
                }
                else {
                    return array('success' => 0, 'message' => translate('Please input customer information.'));
                }
            } catch (\Exception $e) {
                DB::rollback();
                Log::debug("error ===>".$e);
                return array('success' => 0, 'message' => translate("Error save process! Please refresh the page."));
            }
        }
        return array('success' => 0, 'message' => translate("Please select a product."));
    }

    public function pos_product_detail(Request $request)
    {
        $detailedProduct  = Product::with('reviews', 'brand', 'stocks', 'user', 'user.shop')->where('auction_product', 0)->where('id', $request->id)->where('approved', 1)->first();

        if ($detailedProduct != null && $detailedProduct->published) {
            if ($detailedProduct->digital == 1) {
                return array('success' => 0, 'message' => translate("This product doesn't have more stock"), 'view' => '');
            } else {
                return array('success' => 1, 'message' => '', 'view' => view('seller.pos.detail_product', compact('detailedProduct'))->render());
            }
        }
        return array('success' => 0, 'message' => translate('Something error!'), 'view' => '');
    }
}
