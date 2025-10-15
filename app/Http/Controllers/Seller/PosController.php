<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\Request;
use App\Models\TemplateOrder;
use App\Models\MarketTheme;
use App\Models\Ingredient;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\User;
use App\Http\Resources\PosProductCollection;
use App\Models\Cart;
use App\Utility\FontUtility;
use App\Utility\PosUtility;
use App\Utility\CartUtility;
use Illuminate\Support\Facades\Log;
use Session;
use Auth;
use Mpdf\Mpdf;

class PosController extends Controller
{
    public function index()
    {
        $customers = User::where('user_type', 'customer')->where('email_verified_at', '!=', null)->orderBy('created_at', 'desc')->get();
        if (get_setting('pos_activation_for_seller') == 1) {
            $coupon_discount = 0;
            return view('seller.pos.index', compact('customers','coupon_discount'));
        }
        else {
            flash(translate('POS is disable for Sellers!!!'))->error();
            return back();
        }
    }

    public function indexPurchase()
    {
        if (Auth::user()->seller_type == '2') {
            $templates = TemplateOrder::where('user_id',Auth::user()->id)
                        ->where('status','1')
                        ->orderBy('created_at','desc')
                        ->get();

            $categories = Category::where('parent_id', 0)
                        ->where('digital', 0)
                        ->with('childrenCategories')
                        ->get();

            if(Session::has('pos.cart')){
                $user_id = Auth::user()->id;
                $carts = Cart::where('user_id', $user_id)->get();
            }
            return view('seller.pos.purchase_form', compact('templates','categories'));
        }

        flash(translate('Purchase Order is disable for Sellers!!!'))->error();
        return back();
    }

    public function search(Request $request)
    {
        $products = PosUtility::product_search($request->only('category', 'brand', 'keyword'));

        $stocks = new PosProductCollection($products);
        $stocks->appends(['keyword' =>  $request->keyword, 'category' => $request->category, 'brand' => $request->brand]);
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
        }else if(Auth::user()->seller_type == '2') { //produk untuk seller

            $products = ProductStock::join('products','product_stocks.product_id', '=', 'products.id')
                        ->join('categories','products.category_id', '=', 'categories.id')
                        ->join('shops','shops.user_id','=','products.user_id')
                        //->where('shops.market_theme_id','LIKE','%'.Auth::user()->shop->market_theme_id.'%')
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

    // Add product To cart
    public function addToCart(Request $request)
    {   
        $stockId    = $request->stock_id;
        $userID     = Session::get('pos.user_id');
        $temUserId  = Session::get('pos.temp_user_id');
        if (!$temUserId && !$userID) {
            $temUserId = bin2hex(random_bytes(10));
            Session::put('pos.temp_user_id', $temUserId);
        }
        $response = PosUtility::addToCart($stockId, $userID, $temUserId);
        if(Session::has('pos.coupon_code')){
            $response_message = CartUtility::apply_coupon($userID, $temUserId, Session::get('pos.coupon_code'));
        }
        return array(
            'success' => $response['success'],
            'message' => $response['message'],
            'view' => view('backend.pos.cart')->render()
        );
    }

    public function addTemplateToCart(Request $request)
    {
        $templates      = TemplateOrder::find($request->template_id);
        $dataTemplates  = json_decode($templates->product_list);

        foreach ($dataTemplates as $key => $value) {
            $ingredient = Ingredient::find($value->ingredient);
            $product    = Product::where('category_id',$ingredient->category_id)
                    ->where('name','LIKE','%'.$ingredient->title.'%')
                    ->first();
            $stock  = $product->stocks->where('qty','>',$value->qty)->first();


            $data = array();
            if($product){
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
        $cart = Cart::find($request->cartId);
        $response = PosUtility::updateCartItemQuantity($cart, $request->only(['cartId', 'quantity']));
        
        if(Session::has('pos.coupon_code')){
            $user_id    = Session::get('pos.user_id');
            $temp_user  = Session::get('pos.temp_user_id');
            $response_message = CartUtility::apply_coupon($user_id, $temp_user, Session::get('pos.coupon_code'));
        }
        return array('success' => $response['success'], 'message' => $response['message'], 'view' => view('backend.pos.cart')->render());
    }

    //removes from Cart
    public function removeFromCart(Request $request)
    {
        Cart::where('id', $request->id)->delete();
        if(Session::has('pos.coupon_code')){
            $user_id    = Session::get('pos.user_id');
            $temp_user  = Session::get('pos.temp_user_id');
            $response_message = CartUtility::apply_coupon($user_id, $temp_user, Session::get('pos.coupon_code'));
        }
        return view('backend.pos.cart');
    }

    //Shipping Address for seller
    public function getShippingAddress(Request $request)
    {   
        Session::forget('pos.shipping_info');
        $user_id = $request->id;
        return ($user_id == '') ? view('seller.pos.guest_shipping_address') : view('seller.pos.shipping_address', compact('user_id'));
    }

    public function set_shipping_address(Request $request)
    {
        $data = PosUtility::get_shipping_address($request);

        $shipping_info = $data;
        $request->session()->put('pos.shipping_info', $shipping_info);
    }

    // Update user Cart data when user is changed 
    public function updateSessionUserCartData(Request $request){
        PosUtility::updateCartOnUserChange($request->only(['userId']));
        return view('backend.pos.cart');
    }

    //set Discount
    public function setDiscount(Request $request){
        if($request->discount >= 0){
            Session::put('pos.discount', $request->discount);
        }
        return view('backend.pos.cart');
    }

    //set Shipping Cost
    public function setShipping(Request $request){
        if($request->shipping != null){
            Session::put('pos.shipping', $request->shipping);
        }
        return view('backend.pos.cart');
    }

    //order summary
    public function get_order_summary(Request $request){
        return view('backend.pos.order_summary');
    }

   //order place
   public function order_store(Request $request)
   {
        $request->merge(['temp_usder_id' => Session::get('pos.temp_user_id'), 'shippingInfo' => Session::get('pos.shipping_info'), 'shippingCost' => Session::get('pos.shipping', 0), 'discount' => Session::get('pos.discount')]);
        $response = PosUtility::orderStore($request->except(['_token']));

        if ($response['success']) {
            Session::forget('pos.shipping_info');
            Session::forget('pos.shipping');
            Session::forget('pos.discount');
            Session::forget('pos.coupon_code');
            Session::forget('pos.user_id');
            Session::forget('pos.temp_user_id');
        }

        return $response;
   }

    public function configuration()
    {
        return view('seller.pos.pos_activation');
    }

    public function posConfigurationUpdate (Request $request) {
        $shop = auth()->user()->shop;
        $shop->thermal_printer_width = $request->thermal_printer_width;
        $shop->save();

        flash(translate('Pos Configuration Updated Successfully'));
        return back();
    }

    public function invoice($id)
    {
        $order = Order::findOrFail($id);
        if(auth()->user()->id != $order->seller_id) {
            return back();
        }
        $print_width = get_setting('print_width_seller_pos');
        if ($print_width == null) {
            flash(translate('Print Size does not set for thermal printer from POS configuration'))->warning();
            return back();
        }
        
        $pdf_style_data = FontUtility::get_font_family();
        
        $html = view('backend.pos.thermal_invoice', compact('order', 'pdf_style_data'));

        $mpdf = new Mpdf(['mode' => 'utf-8', 'format' => [$print_width, 1000]]);
        $mpdf->WriteHTML($html);
        // $mpdf->WriteHTML('<h1>Hello world!</h1>');
        $mpdf->page   = 0;
        $mpdf->state  = 0;
        unset($mpdf->pages[0]);
        // The $p needs to be passed by reference
        $p = 'P';
        // dd($mpdf->y);
        $mpdf->_setPageSize(array($print_width, $mpdf->y), $p);
        
        $mpdf->addPage();
        $mpdf->WriteHTML($html);

        $mpdf->Output('order-' . $order->code . '.pdf', 'I');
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

    public function apply_coupon_code(Request $request)
    {
        $user_id    = Session::get('pos.user_id');
        $temp_user  = Session::get('pos.temp_user_id');
        $response_message = CartUtility::apply_coupon($user_id, $temp_user, $request->code);
        
        //$carts = $user != null ? Cart::where('user_id', $user->id)->get() : Cart::where('temp_user_id', $temp_user)->get();
        // $shipping_info = Address::where('id', $carts[0]['address_id'])->first();

        $returnHTML = view('backend.pos.cart')->render();
        return response()->json(array('response_message' => $response_message, 'html'=>$returnHTML));
    }

    public function remove_coupon_code(Request $request)
    {
        //$user       = auth()->user();
        //$temp_user  = Session::has('temp_user_id') ? Session::get('temp_user_id') : null;
        $user_id    = Session::get('pos.user_id');
        $temp_user  = Session::get('pos.temp_user_id');
        $user       = User::find($user_id);
        $carts = $user != null ? Cart::where('user_id', $user->id) : Cart::where('temp_user_id', $temp_user);
        $carts->update(
            [
                'discount' => 0.00,
                'coupon_code' => '',
                'coupon_applied' => 0
            ]
        );
        Session::forget('pos.coupon_code');

        //$coupon = Coupon::where('code', $request->code)->first();
        //$carts = $carts->get();

        // $shipping_info = Address::where('id', $carts[0]['address_id'])->first();

        return view('backend.pos.cart');
    }
}
