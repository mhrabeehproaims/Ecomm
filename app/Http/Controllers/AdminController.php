<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\SalesReturn;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

class AdminController extends Controller
{
    public function index()
    {
        return view('Admin.profile');
    }

    public function dashboard()
    {
        $user = Auth::user();
        $canOrders = $user instanceof User && $user->can('manage-orders');
        $canReturns = $user instanceof User && $user->can('view-returns');
        $canCatalogue = $user instanceof User && $user->can('manage-catalogue');
        $canInventory = $user instanceof User && $user->can('manage-inventory');
        $canCustomers = $user instanceof User && $user->can('manage-customers');

        $total_orders = $canOrders ? Order::count() : 0;
        $pending_orders = $canOrders
            ? Order::whereIn('status', ['ordered', 'confirmed', 'processing', 'despatched', 'ontransist'])->count()
            : 0;
        $delivered_orders = $canOrders ? Order::where('status', 'delivered')->count() : 0;
        $order_status_counts = $canOrders
            ? Order::selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status')->all()
            : [];
        $last_five_orders = $canOrders
            ? Order::with(['customer', 'items.product.primaryImage'])->latest()->take(5)->get()
            : collect();

        $net_sales_display = null;
        $net_sales_note = null;
        if ($canOrders) {
            $hasFinancialTable = Schema::hasTable('storefront_financial_entries');
            $hasLedgerEntries = $hasFinancialTable && DB::table('storefront_financial_entries')->exists();
            $paidOrdersCount = Order::where('payment_status', 'paid')->count();

            if ($hasLedgerEntries) {
                $captured = (int) DB::table('storefront_financial_entries')->whereIn('kind', ['capture', 'cod_collection'])->sum('amount_minor');
                $refunded = (int) DB::table('storefront_financial_entries')->where('kind', 'refund')->sum('amount_minor');
                $net_sales_display = '₹'.number_format(($captured - $refunded) / 100, 2);
                $net_sales_note = 'Net storefront ledger (INR)';
            } elseif ($paidOrdersCount === 0) {
                $net_sales_display = '₹0.00';
                $net_sales_note = 'Verified storefront ledger (INR)';
            } else {
                $net_sales_display = 'Unavailable';
                $net_sales_note = 'No storefront financial ledger entries recorded';
            }
        }

        $total_return = $canReturns ? SalesReturn::count() : 0;
        $open_returns = $canReturns
            ? SalesReturn::whereNotIn('status', ['refunded', 'replaced', 'rejected', 'cancelled'])->count()
            : 0;
        $exchange_returns = $canReturns ? SalesReturn::where('is_variant_exchange', true)->count() : 0;
        $recent_returns = $canReturns
            ? SalesReturn::with(['customer', 'order'])->latest()->take(4)->get()
            : collect();

        $active_products = $canCatalogue ? Product::where('status', 1)->count() : 0;
        $total_products = $canCatalogue ? Product::count() : 0;
        $active_variants = $canCatalogue ? ProductVariant::where('status', 1)->count() : 0;
        $recent_products = $canCatalogue
            ? Product::with(['category', 'brand', 'primaryImage', 'variants.colour', 'variants.size'])->latest('product_id')->take(6)->get()
            : collect();

        $available_stock = $canInventory ? (int) Product::where('status', 1)->sum('stock') : 0;
        $low_stock_variants_count = $canInventory
            ? ProductVariant::where('status', 1)->whereColumn('stock', '<=', 'minimum_stock')->count()
            : 0;
        $out_of_stock_variants_count = $canInventory
            ? ProductVariant::where('status', 1)->where('stock', '<=', 0)->count()
            : 0;
        $low_stock_variants = $canInventory
            ? ProductVariant::with(['product.primaryImage', 'colour', 'size'])
                ->where('status', 1)
                ->whereColumn('stock', '<=', 'minimum_stock')
                ->orderBy('stock')
                ->take(6)
                ->get()
            : collect();

        $total_customers = $canCustomers ? Customer::count() : 0;

        return view('index', compact(
            'canOrders',
            'canReturns',
            'canCatalogue',
            'canInventory',
            'canCustomers',
            'total_orders',
            'pending_orders',
            'delivered_orders',
            'order_status_counts',
            'last_five_orders',
            'net_sales_display',
            'net_sales_note',
            'total_return',
            'open_returns',
            'exchange_returns',
            'recent_returns',
            'active_products',
            'total_products',
            'active_variants',
            'recent_products',
            'available_stock',
            'low_stock_variants_count',
            'out_of_stock_variants_count',
            'low_stock_variants',
            'total_customers'
        ));
    }

    public function profile_update(Request $request)
    {

        $user = Auth::user();

        $validated = $request->validate([
            'user_name' => 'required|min:3|string|max:255',
            'user_email' => ['required', 'email', 'max:255', \Illuminate\Validation\Rule::unique('users', 'email')->ignore($user->id)],
            'oldPassword' => 'required_with:newPassword|nullable|string|max:128',
            'newPassword' => 'nullable|string|min:8|max:128',
            'manage_catalogue' => 'prohibited',
            'return_abilities' => 'prohibited',
            'admin_abilities' => 'prohibited',
        ]);

        $data = [
            'name' => $validated['user_name'],
            'email' => $validated['user_email'],
        ];

        if (! empty($validated['newPassword']) && ! empty($validated['oldPassword'])) {
            if (Hash::check($validated['oldPassword'], $user->password)) {
                $data['password'] = Hash::make($validated['newPassword']);
            } else {
                return back()->withErrors(['oldPassword' => 'Old password is incorrect']);
            }
        }
        $user->update($data);

        return redirect()->route('admin.profile')->with('message', 'Profile Updated!');
    }
}
