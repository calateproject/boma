<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use App\Models\Product;
use App\Models\Category;
use App\Models\MarketTheme;
use App\Utility\CategoryUtility;
use Session;
use Cache;

class MarketplaceController extends Controller
{
    /**
     * Show the application frontend home.
     *
     * @return \Illuminate\Http\Response
     */
    public function index($slug)
    {
        $marketplace = MarketTheme::where('slug',$slug)->first();
        $main_category = $marketplace->category->pluck('id')->toArray();
        if($marketplace){
            $merge_ids = [];
            $category   = Category::whereIn('id',$main_category)->get();
            foreach($category AS $data){
                $category_ids = CategoryUtility::children_ids($data->id);
                $category_ids[] = $data->id;
                $merge_ids = array_merge($merge_ids,$category_ids);
            }
            Session::put('marketplace', $marketplace);
            Session::put('category_ids', $merge_ids);
            Session::put('market_slug', $slug);

            $featured_categories    = Category::whereIn('id',$main_category)->where('featured', 1)->get();
            $todays_deal_products   = filter_products(Product::whereIn('category_id', $merge_ids)->where('published', 1)->where('todays_deal', '1'))->get();
            $newest_products        = filter_products(Product::whereIn('category_id', $merge_ids)->latest())->limit(12)->get();

            return view('frontend.' . $marketplace->theme_categories . '.index', compact('marketplace','featured_categories', 'todays_deal_products', 'newest_products'));
        }else{
            abort(404);
        }
    }

    public function all_themes(Request $request)
    {
        $marketthemes = MarketTheme::orderBy('created_at', 'asc')->get();

        // dd($categories);
        return view('frontend.all_market_theme', compact('marketthemes'));
    }

    public function load_featured_section()
    {
        return view('frontend.partials.featured_products_section');
    }

    public function load_best_selling_section()
    {
        $merge_ids = 0;
        if(Session::has('category_ids')){
            $merge_ids = Session::get('category_ids');
        }
        $best_selling_products = filter_products(Product::whereIn('category_id', $merge_ids)->where('published', 1)->orderBy('num_of_sale', 'desc'))->limit(20)->get();
        return view('marketplace.partials.best_selling_section', compact('best_selling_products'));
    }

    public function load_home_market_section()
    {
        $featured_marketplace = get_market_list();
        return view('marketplace.partials.home_market_section', compact('featured_marketplace'));
    }

    public function load_home_categories_section()
    {
        $marketplace = [];

        if(Session::has('marketplace')){
            $marketplace = Session::get('marketplace');
        }

        return view('marketplace.partials.home_categories_section', compact('marketplace'));
    }

    public function load_best_sellers_section()
    {
        return view('marketplace.partials.best_sellers_section');
    }
}
