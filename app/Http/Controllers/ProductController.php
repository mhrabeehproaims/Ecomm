<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PackagingType;
use App\Models\Product;
use App\Models\Size;
use App\Models\SubCategory;
use App\Models\Tax;
use App\Models\Unit;
use App\Models\weight;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductController extends Controller
{
    public function index()
    {
        $products = Product::with(['category', 'brand', 'primaryImage', 'fabric', 'fitType', 'variants.colour', 'variants.size'])->orderBy('product_id', 'desc')->get();

        return view('Product.products', ['products' => $products]);
    }

    public function create()
    {
        return view('Product.create', $this->formData());
    }

    private function formData(?Product $product = null): array
    {
        $masters = \App\Models\ClothingMaster::active()->get();
        if ($product) {
            $existingIds = collect(array_keys(\App\Models\ClothingMaster::PRODUCT_FIELDS))->map(fn ($field) => $product->{$field})->filter()->all();
            $masters = $masters->merge(\App\Models\ClothingMaster::whereIn('id', $existingIds)->where('status', false)->get());
        }

        return ['product' => $product, 'categories' => Category::active()->get(), 'subcategories' => SubCategory::active()->get(),
            'brands' => Brand::active()->get(), 'package_types' => PackagingType::active()->get(), 'sizes' => Size::active()->orderBy('display_order')->get(),
            'units' => Unit::active()->get(), 'taxSchedules' => Tax::active()->get(), 'weights' => weight::active()->get(),
            'masters' => $masters->groupBy('kind'), 'sizeCharts' => \App\Models\SizeChart::where('status', 1)->when($product?->size_chart_id, fn ($q) => $q->orWhere('id', $product->size_chart_id))->get()];
    }

    public function getSubcategories($categoryId)
    {
        $subcategories = SubCategory::where('cat_id', $categoryId)->where('status', '1')->get();

        if ($subcategories->isNotEmpty()) {
            $data = [
                'status' => 'subCategory',
                'data' => $subcategories,
            ];
        } else {
            $products = Product::select('product_id', 'product_name')
                ->where('category_id', $categoryId)
                ->get();

            $data = [
                'status' => 'product',
                'data' => $products,
            ];
        }

        return response()->json($data);
    }

    public function getOfferProducts(Request $request)
    {
        abort_unless(\Illuminate\Support\Facades\Gate::any(['manage-offers', 'manage-catalogue']), 403);
        $categoryIds = array_filter($request->categories ?? []);
        $subcategoryIds = array_filter($request->subcategories ?? []);
        $brandIds = array_filter($request->brands ?? []);

        $products = Product::select('product_id', 'product_name', 'mrp', 'special_price')
            ->when(count($categoryIds), fn ($q) => $q->whereIn('category_id', $categoryIds))
            ->when(count($subcategoryIds), fn ($q) => $q->whereIn('sub_category_id', $subcategoryIds))
            ->when(count($brandIds), fn ($q) => $q->whereIn('brand_id', $brandIds))
            ->where('status', 1)
            ->get();

        return response()->json([
            'status' => 'success',
            'products' => $products,
        ]);
    }

    public function getproductsBySubcategories($sub_categoryId)
    {
        $products = Product::select('product_id', 'product_name', 'mrp', 'special_price')->where('sub_category_id', $sub_categoryId)->get();

        return response()->json($products);
    }

    public function store(StoreProductRequest $request)
    {
        app(\App\Services\Catalogue\ProductService::class)->save($request);

        return redirect()->route('products.index')->with('message', 'Product created successfully.');
    }

    public function updateStatus(Product $product)
    {
        $status = DB::transaction(function () use ($product) {
            $locked = Product::whereKey($product->product_id)->lockForUpdate()->firstOrFail();
            $locked->status = ! $locked->status;
            $locked->saveQuietly();
            app(\App\Services\Storefront\CatalogInvalidation::class)->changed();

            return $locked->status;
        }, 5);

        return response()->json([
            'message' => 'success',
            'status' => $status,
        ]);
    }

    public function show(Product $product)
    {
        $product->load(['images', 'descriptionImages']);

        $productData = [
            'name' => $product->product_name,
            'description' => $product->description,
            'health_benefit' => $product->health_benefit,
            'category' => $product->category->categ_name ?? '',
            'sub_category' => $product->sub_category_name ?? '',
            'stock' => $product->stock ?? '',
            'minimum_stock' => $product->minimum_stock ?? '',
            'brand_name' => $product->brand->brand_name ?? '',
            'size' => $product->size->size_name ?? '',
            'unit' => $product->unit->unit_name ?? '',
            'product_weight' => $product->weight->weight_name ?? '',
            'package_type' => $product->packageType->package_type ?? '',
            'mrp' => $product->mrp,
            'retail' => $product->retail ?? 0.0,
            'wholesale' => $product->wholesale ?? 0.0,
            'special_price' => $product->special_price ?? 0.0,
            'primary_price' => ucwords($product->primary_price) ?? '',
            'tax_schedule' => $product->taxSchedule->tax_name ?? '',
            'tax_percentage' => $product->taxSchedule?->tax_percentage ? $product->taxSchedule->tax_percentage.' (%)' : 0,
            'tax_igst' => $product->taxSchedule?->igst ? $product->taxSchedule->igst.' (%)' : 0,
            'tax_cgst' => $product->taxSchedule?->cgst ? $product->taxSchedule->cgst.' (%)' : 0,
            'tax_sgst' => $product->taxSchedule?->sgst ? $product->taxSchedule->sgst.' (%)' : 0,
            'package_weight' => $product->package_weight ?? null,
            'hsn_code' => $product->hsn_code,
            'created_at' => $product->created_at ? $product->created_at->format('d-m-Y') : '',
            'status' => $product->status == 1 ? 'Active' : 'Inactive',
            'images' => $product->images,
            'desc_images' => $product->descriptionImages,
        ];

        return response()->json([
            'status' => 'success',
            'data' => $productData,
        ]);
    }

    public function edit(Product $product)
    {
        $product->load(['images.colour', 'descriptionImages', 'variants.colour', 'variants.size']);

        return view('Product.edit', $this->formData($product));
    }

    public function calculateGST($product_netPrice, $taxPercent)
    {
        $result = [];
        $cgst = $taxPercent / 2;
        $sgst = $taxPercent / 2;
        if ($product_netPrice > 0 && $taxPercent) {
            $cgst_amount = ($cgst / 100) * $product_netPrice;
            $sgst_amount = ($sgst / 100) * $product_netPrice;
            $igst_amount = ($taxPercent / 100) * $product_netPrice;

            $result = [
                'cgst_amount' => number_format($cgst_amount, 2),
                'sgst_amount' => number_format($sgst_amount, 2),
                'igst_amount' => number_format($igst_amount, 2),
                'primary_price' => $product_netPrice,
            ];
        }

        return $result;
    }

    public function update(UpdateProductRequest $request, Product $product)
    {
        app(\App\Services\Catalogue\ProductService::class)->save($request, $product);

        return redirect()->route('products.index')->with('message', 'Product updated successfully.');
    }

    public function destroy(Product $product)
    {
        // Preserve orders, reservations, cart lines, media and inventory history.
        DB::transaction(fn () => Product::whereKey($product->product_id)->lockForUpdate()->firstOrFail()->update(['status' => 0]));

        return response()->json(['status' => 'success', 'message' => 'Product deactivated.']);
    }
}
