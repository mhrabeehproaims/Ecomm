<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\AuthControllerAdmin;
use App\Http\Controllers\BannerController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\Categories;
use App\Http\Controllers\CheckoutEventController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\Customers;
use App\Http\Controllers\DeliveryChargeController;
use App\Http\Controllers\DeliveryPartnerController;
use App\Http\Controllers\FeaturedProductController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PackagingTypeController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReturnPolicyController;
use App\Http\Controllers\SalesReturnController;
use App\Http\Controllers\SizeController;
use App\Http\Controllers\StockManagementController;
use App\Http\Controllers\SubCategoryController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\WeightController;
use App\Http\Controllers\WholesaleEnquiryController;
use App\Http\Controllers\WishlistWebController;
use Illuminate\Support\Facades\Route;

if (! auth()->check()) {
    Route::get('/', [AuthControllerAdmin::class, 'index'])->name('login.index')->middleware('guest');
} else {
    return redirect()->route('home');
}
Route::post('validate_creds', [AuthControllerAdmin::class, 'validate'])->middleware('throttle:admin-auth')->name('login.validate');

Route::middleware('AuthMiddleware')->group(function () {
    Route::get('/dashboard', [AdminController::class, 'dashboard'])->middleware('can:view-dashboard')->name('home');

    Route::middleware('can:manage-catalogue')->group(function () {
        Route::resource('categories', Categories::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('sub-categories', SubCategoryController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('featured-products', FeaturedProductController::class)->only(['index', 'store', 'destroy']);
        Route::delete('/featured-products/delete-multiple', [FeaturedProductController::class, 'destroy']);
        Route::resource('brands', BrandController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('units', UnitController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('packages', PackagingTypeController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('sizes', SizeController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::resource('tax-master', TaxController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::patch('tax-master/{tax_master}/updateStatus', [TaxController::class, 'updateStatus'])->name('tax-master.update.status');
        Route::resource('weight', WeightController::class)->only(['index', 'store', 'update', 'destroy']);
        Route::patch('weight/{weight}/updateStatus', [WeightController::class, 'updateStatus'])->name('weight.update.status');
        Route::get('get-subcategories/{categoryId}', [ProductController::class, 'getSubcategories']);
        Route::get('get-productBy-subcategories/{subCatId}', [ProductController::class, 'getproductsBySubcategories']);
        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::get('products_create', [ProductController::class, 'create'])->name('products.create');
        Route::post('products/store', [ProductController::class, 'store'])->name('products.store');
        Route::patch('products/{product}/updateStatus', [ProductController::class, 'updateStatus'])->name('products.update.status');
        Route::get('products/show/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::get('products-edit-{product}', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('products/update/{product}', [ProductController::class, 'update'])->name('products.update');
        Route::delete('products/{product}', [ProductController::class, 'destroy'])->name('products.delete');
        Route::get('clothing-masters/{kind}', [\App\Http\Controllers\ClothingMasterController::class, 'index'])->name('clothing-masters.index');
        Route::get('clothing-masters/{kind}/{record}/edit', [\App\Http\Controllers\ClothingMasterController::class, 'edit'])->name('clothing-masters.edit');
        Route::post('clothing-masters/{kind}', [\App\Http\Controllers\ClothingMasterController::class, 'store'])->name('clothing-masters.store');
        Route::put('clothing-masters/{kind}/{record}', [\App\Http\Controllers\ClothingMasterController::class, 'update'])->name('clothing-masters.update');
        Route::delete('clothing-masters/{kind}/{record}', [\App\Http\Controllers\ClothingMasterController::class, 'destroy'])->name('clothing-masters.destroy');
    });

    Route::get('get-offer-products', [ProductController::class, 'getOfferProducts']);

    Route::middleware('can:manage-inventory')->group(function () {
        Route::resource('stocks', StockManagementController::class);
        Route::post('products/{product}/variants/{variant}/adjust', [\App\Http\Controllers\VariantInventoryController::class, 'store'])->name('variants.adjust');
    });

    Route::middleware('can:manage-delivery')->group(function () {
        Route::resource('delivery_partners', DeliveryPartnerController::class);
        Route::patch('delivery_partners/switchStatus/{delivery_partner}', [DeliveryPartnerController::class, 'switchStatus']);
    });

    Route::middleware('can:manage-delivery-charges')->group(function () {
        Route::get('delivery-charges', [DeliveryChargeController::class, 'index'])->name('delivery_charges.index');
        Route::put('delivery-charges/settings', [DeliveryChargeController::class, 'updateSettings'])->name('delivery_charges.settings.update');
        Route::post('delivery-charges', [DeliveryChargeController::class, 'store'])->name('delivery_charges.store');
        Route::put('delivery-charges/{deliveryCharge}', [DeliveryChargeController::class, 'update'])->name('delivery_charges.update');
        Route::patch('delivery-charges/{deliveryCharge}/status', [DeliveryChargeController::class, 'toggleStatus'])->name('delivery_charges.status');
        Route::delete('delivery-charges/{deliveryCharge}', [DeliveryChargeController::class, 'destroy'])->name('delivery_charges.destroy');
    });

    Route::middleware('can:manage-customers')->group(function () {
        Route::resource('customers', Customers::class);
        Route::get('/customers/purchase-history/{id}', [Customers::class, 'purchase_history'])->name('customers.purchaseHistory');
        Route::patch('customers/{customer}/updateStatus', [Customers::class, 'updateStatus'])->name('customer.update.status');
        Route::get('wholesale-enquiries', [WholesaleEnquiryController::class, 'index'])->name('wholsale.enquiry');
        Route::put('enquiries/update-status', [WholesaleEnquiryController::class, 'updateStatus'])->name('enquiry.update');
        Route::delete('enquiries/delete/{id}', [WholesaleEnquiryController::class, 'destroy'])->name('enquiry.destroy');
        Route::get('wishlist', [WishlistWebController::class, 'index'])->name('web.wishlist.index');
        Route::post('get_wishist_byCustomer', [WishlistWebController::class, 'get_wishist_byCustomer'])->name('web.wishlist.byCustomer');
        Route::get('carts', [CheckoutEventController::class, 'index'])->name('web.carts.index');
        Route::post('get_carts_byCustomer', [CheckoutEventController::class, 'get_carts_byCustomer'])->name('web.carts.byCustomer');
        Route::get('carts/{id}', [CheckoutEventController::class, 'show'])->name('web.carts.show');
    });

    Route::middleware('can:manage-orders')->group(function () {
        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('today_deliveries', [OrderController::class, 'today_deliveries'])->name('orders.today_deliveries');
        Route::post('today_deliveries/add_followup', [OrderController::class, 'add_followup'])->name('today_deliveries.followup');
        Route::get('today_deliveries/show_history/{id}', [OrderController::class, 'get_followup_history'])->name('today_deliveries.show_history');
        Route::get('get-orders', [OrderController::class, 'getOrders'])->name('orders.getOrders');
        Route::get('order-details/{id}', [OrderController::class, 'show'])->name('order.show');
        Route::put('update-order-status/{id}', [OrderController::class, 'update_status']);
        Route::post('orders/{order}/cod-receipt', [\App\Http\Controllers\CodAccountingController::class, 'store'])->whereNumber('order')->name('orders.cod-receipt');
    });

    Route::middleware('can:manage-content')->group(function () {
        Route::resource('banner', BannerController::class);
        Route::get('banner/getBannerTypes/{type}', [BannerController::class, 'getBannerTypes'])->name('banner.BannerTypes');
    });

    Route::resource('policies', ReturnPolicyController::class)->middleware('can:manage-policies');
    Route::resource('coupons', CouponController::class)->middleware('can:manage-coupons');
    Route::resource('offers', OfferController::class)->middleware('can:manage-offers');
    Route::resource('notification', NotificationController::class)->middleware('can:manage-notifications');

    // Sales Return & Exchanges
    Route::get('sales-return', [SalesReturnController::class, 'index'])->middleware('can:view-returns')->name('sales-return.index');
    Route::get('sales-return/{sales_return}', [SalesReturnController::class, 'show'])->middleware('can:view-returns')->name('sales-return.show');
    Route::put('update-return-status/{id}', [SalesReturnController::class, 'update_status']);
    Route::post('sales-return/{id}/receipt', [SalesReturnController::class, 'recordReceipt'])->middleware('can:receive-returns')->whereNumber('id')->name('sales-return.receipt');
    Route::post('sales-return/{id}/inspect', [SalesReturnController::class, 'recordInspection'])->middleware('can:inspect-returns')->whereNumber('id')->name('sales-return.inspect');
    Route::post('sales-return/{id}/restock', [SalesReturnController::class, 'restock'])->middleware('can:restock-returns')->whereNumber('id')->name('sales-return.restock');
    Route::post('sales-return/{id}/exchange/reserve', [SalesReturnController::class, 'reserveExchange'])->middleware('can:reserve-exchanges')->whereNumber('id')->name('sales-return.exchange.reserve');
    Route::post('sales-return/{id}/exchange/fulfill', [SalesReturnController::class, 'fulfillExchange'])->middleware('can:fulfill-exchanges')->whereNumber('id')->name('sales-return.exchange.fulfill');
    Route::post('sales-return/{id}/exchange/cancel', [SalesReturnController::class, 'cancelExchange'])->middleware('can:cancel-exchanges')->whereNumber('id')->name('sales-return.exchange.cancel');
    Route::post('sales-return/{id}/exchange/release-expired', [SalesReturnController::class, 'releaseExpiredExchange'])->middleware('can:reserve-exchanges')->whereNumber('id')->name('sales-return.exchange.release-expired');
    Route::post('sales-return/{id}/exchange/delivery-evidence', [SalesReturnController::class, 'recordDeliveryEvidence'])->middleware('can:fulfill-exchanges')->whereNumber('id')->name('sales-return.exchange.delivery-evidence');

    // Admin profile (self only; never escalates abilities)
    Route::get('admin-profile', [AdminController::class, 'index'])->name('admin.profile');
    Route::put('admin-profile-update', [AdminController::class, 'profile_update'])->name('profile.update');

    Route::middleware('can:manage-reviews')->group(function () {
        Route::get('admin/reviews', [\App\Http\Controllers\ProductReviewModerationController::class, 'index'])->name('admin.reviews.index');
        Route::patch('admin/reviews/{review}/moderate', [\App\Http\Controllers\ProductReviewModerationController::class, 'moderate'])->whereNumber('review')->name('admin.reviews.moderate');
        Route::post('admin/reviews/{review}/reply', [\App\Http\Controllers\ProductReviewModerationController::class, 'reply'])->whereNumber('review')->name('admin.reviews.reply');
    });

    Route::middleware('can:view-analytics')->group(function () {
        Route::get('admin/analytics', [AnalyticsController::class, 'index'])->name('admin.analytics');
        Route::get('admin/analytics/tab/{tab}', [AnalyticsController::class, 'tab'])
            ->where('tab', 'overview|live|sales|products|customers|inventory|marketing')
            ->name('admin.analytics.tab');
        Route::get('admin/analytics/live-data', [AnalyticsController::class, 'liveData'])->name('admin.analytics.live');
        Route::get('admin/analytics/export/{report}', [AnalyticsController::class, 'export'])
            ->where('report', 'sales|products|inventory|returns|customers|marketing|funnel')
            ->name('admin.analytics.export');
        Route::get('admin/checkout-history', [AnalyticsController::class, 'getCheckoutHistory'])->name('admin.checkoutHistory');
    });

    Route::post('logout', [AuthControllerAdmin::class, 'logout'])->name('logout');
});

Route::get('/download-invoice/{filename}', [\App\Http\Controllers\OrderDocumentController::class, 'invoice'])->name('download.invoice');
Route::get('/download-packing-slip/{filename}', [\App\Http\Controllers\OrderDocumentController::class, 'packingSlip'])->name('download.packing-slip');

// Route::get('/razorpay', [PaymentController::class, 'index']);
// Route::post('/razorpay/payment', [PaymentController::class, 'payment'])->name('razorpay.payment');
// Route::post('/razorpay/success', [PaymentController::class, 'success'])->name('razorpay.success');
