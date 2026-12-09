<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Services\Analytics\StorefrontEventTracker;
use App\Services\Catalogue\CartService;
use App\Services\Catalogue\ProductPricingService;
use App\Services\Storefront\Money;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CartController extends Controller
{
    public function index(Request $request)
    {
        $items = Cart::with(['product.primaryImage','variant.colour','variant.size'])->where('user_id', $request->user()->customer_id)->where('quantity','>',0)->get();
        $data = $items->map(function ($cart) {
            $p = $cart->product; $variant = $cart->variant;
            $price = $p ? app(ProductPricingService::class)->price($p,$variant) : null;
            return ['cart_id'=>$cart->cart_id,'variant_id'=>$cart->variant_id,'quantity'=>$cart->quantity,
                'variant'=>$variant ? ['variant_id'=>$variant->variant_id,'sku'=>$variant->sku,'size'=>$variant->size?->size_name,'colour'=>$variant->colour?->name,'stock'=>$variant->status && $p->status ? min(99,$variant->stock) : 0] : null,
                'product'=>$p ? ['encrypted_product_id'=>$p->encrypted_product_id,'public_id'=>$p->public_id,'product_name'=>$p->product_name,
                    'stock'=>$p->status ? min(99,$variant ? ($variant->status ? $variant->stock : 0) : $p->stock) : 0,
                    'primary_price'=>'retail','retail'=>Money::decimal($price['unit_minor']),'mrp'=>Money::decimal($price['mrp_minor']),
                    'primary_image'=>$p->primaryImage ? ['image_path'=>$p->primaryImage->image_path] : null] : null];
        });
        return response()->json(['status'=>'success','data'=>$data]);
    }

    private function identity(Request $request): array
    {
        $data = $request->validate(['product_id'=>'required|string|max:4096','variant_id'=>'nullable|integer|min:1','cart_id'=>'nullable|integer|min:1']);
        try { $id = decrypt($data['product_id']); } catch (\Throwable $e) { throw ValidationException::withMessages(['product_id'=>'Invalid product ID.']); }
        if (!is_numeric($id) || (int)$id < 1) throw ValidationException::withMessages(['product_id'=>'Invalid product ID.']);
        return [(int)$id, isset($data['variant_id']) ? (int)$data['variant_id'] : null, isset($data['cart_id']) ? (int)$data['cart_id'] : null];
    }

    public function store(Request $request)
    {
        [$id,$variant,$cart] = $this->identity($request);
        $data = $request->validate(['quantity'=>'required|integer|min:1|max:99']);
        $line = app(CartService::class)->mutate($request->user()->customer_id,$id,$variant,'add',$data['quantity']);
        app(StorefrontEventTracker::class)->recordServerEvent('add_to_cart', $request->user()->customer_id, $request->header('X-Vanthara-Session'), $id, $variant, null, (int) $data['quantity']);
        return response()->json(['status'=>'success','data'=>$line],201);
    }

    public function change_count(Request $request)
    {
        [$id,$variant,$cart] = $this->identity($request);
        $data = $request->validate(['count'=>'required|integer|min:1|max:99']);
        $line = app(CartService::class)->mutate($request->user()->customer_id,$id,$variant,'update',$data['count'],$cart);
        return response()->json(['status'=>'success','message'=>'Cart updated successfully','data'=>$line]);
    }

    public function remove(Request $request)
    {
        [$id,$variant,$cart] = $this->identity($request);
        app(CartService::class)->mutate($request->user()->customer_id,$id,$variant,'remove',0,$cart);
        app(StorefrontEventTracker::class)->recordServerEvent('remove_from_cart', $request->user()->customer_id, $request->header('X-Vanthara-Session'), $id, $variant);
        return response()->json(['status'=>'success','message'=>'Product removed from cart successfully']);
    }
}
