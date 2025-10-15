<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\MarketTheme;
use App\Models\MarketThemeTranslation;
use App\Models\MarketThemeSetting;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Session;
use Artisan;
use Cache;

class MarketThemeController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $sort_search = null;
        $market_themes = MarketTheme::orderBy('created_at', 'desc');
        if ($request->has('search')){
            $sort_search = $request->search;
            $market_themes = $market_themes->where('name', 'like', '%'.$sort_search.'%');
        }
        $market_themes = $market_themes->paginate(15);
        
        Session::forget('market_slug');
        return view('backend.market_theme.index', compact('market_themes', 'sort_search'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return view('backend.market_theme.create');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $category                   = new MarketTheme;
        $category->name             = $request->title;
        $category->code             = $request->code;
        $category->thumb_img        = $request->thumb_img;
        //$category->header_logo      = $request->logo;
        //$category->icon             = $request->icon;
        $category->theme_categories = $request->theme_categories;
        $category->active_pos       = isset($request->active_pos);
        $category->active_staff     = isset($request->active_staff);
        $category->slug             = strtolower(preg_replace('/[^A-Za-z0-9\-]/', '', str_replace(' ', '-', $request->title)).'-'.Str::random(5));
        $category->meta_title       = $request->meta_title;
        $category->meta_description = $request->meta_description;
        $category->save();

        $category_translation = MarketThemeTranslation::firstOrNew(['lang' => env('DEFAULT_LANGUAGE'), 'market_theme_id' => $category->id]);
        $category_translation->name = $request->title;
        $category_translation->save();

        flash(translate('Market theme has been inserted successfully'))->success();
        return redirect()->route('market-themes.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        //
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
        $market_theme = MarketTheme::find($id);
        Session::put('market_slug', $market_theme->slug);
        return view('backend.market_theme.edit',compact('market_theme','lang'));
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
        $category                   = MarketTheme::findOrFail($id);        
        $category->theme_categories = $request->theme_categories;
        $category->save();

        flash(translate('Market theme has been updated successfully'))->success();
        return redirect()->route('market-themes.index');
    }
    
    public function updateSettings(Request $request)
    {
        if($request->tab=='market_setting'){        
            $category                   = MarketTheme::findOrFail($request->id);    
            $category->name             = $request->title;
            $category->thumb_img        = $request->thumb_img;
            //$category->icon             = $request->icon;
            $category->active_pos       = isset($request->active_pos);
            $category->active_staff     = isset($request->active_staff);
            $category->meta_title       = $request->meta_title;
            $category->meta_description = $request->meta_description;
            if ($request->slug != null) {
                $category->slug = strtolower($request->slug);
            }
            else {
                $category->slug = strtolower(preg_replace('/[^A-Za-z0-9\-]/', '', str_replace(' ', '-', $request->title)).'-'.Str::random(5));
            }
            $category->save();

            $category_translation = MarketThemeTranslation::firstOrNew(['lang' => $request->lang, 'market_theme_id' => $category->id]);
            $category_translation->name = $request->title;
            $category_translation->save();
        }

        foreach ($request->types as $key => $type) {
            $lang = null;
            if (gettype($type) == 'array') {
                $lang = array_key_first($type);
                $type = $type[$lang];
                $market_settings = MarketThemeSetting::where('market_theme_id',$request->id)->where('type', $type)->where('lang', $lang)->first();
            } else {
                $market_settings = MarketThemeSetting::where('market_theme_id',$request->id)->where('type', $type)->first();
            }

            if ($market_settings != null) {
                if (gettype($request[$type]) == 'array') {
                    $market_settings->value = json_encode($request[$type]);
                } else {
                    $market_settings->value = $request[$type];
                }
                $market_settings->lang = $lang;
                $market_settings->save();
            } else {
                $market_settings = new MarketThemeSetting;
                $market_settings->market_theme_id = $request->id;
                $market_settings->type = $type;
                if (gettype($request[$type]) == 'array') {
                    $market_settings->value = json_encode($request[$type]);
                } else {
                    $market_settings->value = $request[$type];
                }
                $market_settings->lang = $lang;
                $market_settings->save();
            }
        }

        //Artisan::call('cache:clear');
        Session::forget('market_slug');
        
        flash(translate("Market Theme Settings updated successfully"))->success();
        // If the request from a tabs with tab input
        if ($request->has('tab')) {
            return Redirect::to(URL::previous() . "#" . $request->tab);
        }
        return redirect()->back();
    }

    public function updateFeatured(Request $request)
    {
        $category = MarketTheme::findOrFail($request->id);
        $category->featured = $request->featured;
        $category->save();
        Cache::forget('featured_market_theme');
        return 1;
    }

    public function updateStatus(Request $request)
    {
        $category = MarketTheme::findOrFail($request->id);
        $category->status = $request->status;
        $category->save();
        Cache::forget('status_market_theme');
        return 1;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        if(MarketTheme::destroy($id)){
            flash(translate('Market theme has been deleted successfully'))->success();
            return redirect()->route('market-themes.index');
        }
        else{
            flash(translate('Something went wrong'))->error();
            return back();
        }
    }
}
