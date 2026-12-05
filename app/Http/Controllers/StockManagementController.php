<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\StockManagement;
use App\Models\SubCategory;
use Illuminate\Http\Request;

class StockManagementController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        $query = Product::with(['category', 'subCategory', 'brand', 'unit', 'variants.colour', 'variants.size']);

        // Optional Filters
        if ($request->filled('category')) {
            $query->where('category_id', $request->category);
        }

        if ($request->filled('subcategory')) {
            $query->where('sub_category_id', $request->subcategory);
        }

        if ($request->filled('brand_name')) {
            $query->where('brand_id', $request->brand_name);
        }

        if ($request->filled('product_name')) {
            $query->where('product_id', $request->product_name);
            // OR: if your product_name filter is based on text input, use LIKE
            // $query->where('product_name', 'LIKE', '%' . $request->product_name . '%');
        }

        // Sorting
        $products = $query->orderBy('stock', 'asc')->get();

        // Dropdown Data
        $categories = Category::active()->get();
        $brands = Brand::active()->get();

        // Optional: load subcategories if category is selected (for dependent dropdown)
        $subcategories = collect();
        if ($request->filled('category')) {
            $subcategories = SubCategory::where('cat_id', $request->category)->get();
        }

        return view('Stock.stocks', compact('products', 'categories', 'brands', 'subcategories'));
    }


    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $request->validate(['product_id'=>'required|integer|exists:products,product_id', 'variant_id'=>'nullable|integer|min:1',
            'new_stock'=>'required|integer|min:1|max:2147483647', 'stock_status'=>'required|in:in_stock,out_stock', 'request_key'=>'required|uuid', 'reason'=>'required|string|min:5|max:1000']);
        $product = Product::findOrFail($data['product_id']);
        $variant = app(\App\Services\Catalogue\ProductVariantService::class)->resolve($product,$data['variant_id'] ?? null);
        app(\App\Services\Catalogue\ProductInventoryService::class)->move($product->product_id,$variant?->variant_id,
            ($data['stock_status']==='out_stock' ? -1 : 1)*$data['new_stock'], 'admin:'.$data['request_key'],$data['reason']);
        return response()->json(['status'=>'success','message'=>'Stock adjusted.','cur_stock'=>$product->refresh()->stock,'unit'=>$product->unit?->unit_name]);
    }

    public function show($product_id)
    {
        $product = Product::select(['product_id', 'product_name'])
            ->findOrFail($product_id);

        // Paginate stock entries for this product
        $history = $product->stock()->with(['variant.colour','variant.size'])->orderBy('created_at', 'asc')->paginate(10);

        return view('Stock.stock-history', compact('product', 'history'));
    }


    /**
     * Show the form for editing the specified resource.
     */
    public function edit(StockManagement $stockManagement)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, StockManagement $stockManagement)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(StockManagement $stockManagement)
    {
        //
    }
}
