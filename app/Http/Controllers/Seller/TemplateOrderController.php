<?php

namespace App\Http\Controllers\Seller;

use Illuminate\Http\Request;
use App\Models\TemplateOrder;
use App\Models\Ingredient;
use App\Models\UnitType;
use Artisan;
use Session;
use Auth;

class TemplateOrderController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $search     = null;
        $templates  = TemplateOrder::where('user_id', Auth::user()->id)->orderBy('created_at', 'desc');
        if ($request->has('search')) {
            $search = $request->search;
            $templates = $templates->where('name', 'like', '%' . $search . '%');
        }
        $templates = $templates->paginate(10);
        return view('seller.template_orders.index', compact('templates', 'search'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $ingredients    = Ingredient::where('user_id',Auth::user()->id)->orderBy('title','ASC')->get();
        $units          = UnitType::where('status','1')->get();
        return view('seller.template_orders.create',compact('ingredients','units'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $total_qty      = 0;
        $total_item     = 0;
        $data           = [];
        $collect        = array();
        foreach ($request->ingredient as $key => $value) {
            $total_qty  += $request->quantity[$key];
            $total_item ++;
            $data['ingredient'] = $value;
            $data['unit_type']  = $request->unit_type[$key];
            $data['qty']        = $request->quantity[$key];
            $collect[]          = $data;
        }

        $template               = new TemplateOrder;
        $template->user_id      = Auth::user()->id;
        $template->title        = $request->title;
        $template->product_list = json_encode($collect);
        $template->total_qty    = $total_qty;
        $template->total_item   = $total_item;
        $template->save();

        flash(translate('Templates Orders has been inserted successfully'))->success();
        return redirect()->route('seller.templates-order.index');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $template = TemplateOrder::find($id);
        return view('seller.template_orders.show',compact('template'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        //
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
    public function destroy($id)
    {
        if (TemplateOrder::destroy($id)) {

            flash(translate('Templates Orders has been deleted successfully'))->success();

            Artisan::call('view:clear');
            Artisan::call('cache:clear');

            return back();
        } else {
            flash(translate('Something went wrong'))->error();
            return back();
        }
    }

    public function updateFeatured(Request $request)
    {
        $template = TemplateOrder::findOrFail($request->id);
        $template->status = $request->status;
        $template->save();
        //Cache::forget('featured_categories');
        return 1;
    }
}
