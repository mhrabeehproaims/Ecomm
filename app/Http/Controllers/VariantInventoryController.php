<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustVariantStockRequest;
use App\Models\Product;
use App\Services\Catalogue\ProductInventoryService;

class VariantInventoryController extends Controller
{
    public function store(AdjustVariantStockRequest $request, Product $product, int $variant)
    {
        $data = $request->validated();
        app(ProductInventoryService::class)->move($product->product_id, $variant, $data['delta'], 'admin:'.$data['request_key'], $data['reason']);

        return $request->expectsJson() ? response()->json(['message' => 'Stock adjusted.']) : back()->with('message', 'Stock adjusted.');
    }
}
