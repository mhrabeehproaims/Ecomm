<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Tax;
use App\Models\User;
use App\Models\weight;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinalHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function seedBaseline(): array
    {
        $cat = Category::create(['categ_name' => 'Apparel', 'status' => 1]);
        $brandId = DB::table('brands')->insertGetId(['brand_name' => 'Vanthara', 'status' => 1, 'created_at' => now(), 'updated_at' => now()], 'brand_id');
        $tax = Tax::create(['tax_name' => 'GST 12', 'tax_percentage' => 12, 'cgst' => 6, 'sgst' => 6, 'igst' => 12, 'status' => 1]);
        $weight = weight::create(['weight_name' => 'Light', 'status' => 1]);
        $product = Product::create(['product_name' => 'Hardening Shirt', 'category_id' => $cat->categ_id, 'brand_id' => $brandId, 'tax_schedule_id' => $tax->tax_id, 'mrp' => 1200, 'retail' => 1000, 'primary_price' => 'retail', 'stock' => 5, 'status' => 1]);
        $customer = Customer::create(['first_name' => 'Alice', 'last_name' => 'Shopper', 'phone' => '9000000099', 'email' => 'alice.h@example.test', 'password' => 'Pass1234!', 'status' => 1]);
        $orderId = DB::table('orders')->insertGetId(['customer_id' => $customer->customer_id, 'total_amount' => 1000, 'discount' => 0, 'status' => 'ordered', 'payment_status' => 'unpaid', 'created_at' => now(), 'updated_at' => now()], 'order_id');
        Storage::fake('documents');
        $pdfBytes = '%PDF-1.4 sample';
        $pdfPath = 'order-documents/inv-hardening.pdf';
        Storage::disk('documents')->put($pdfPath, $pdfBytes);
        $invoice = Invoice::create(['order_id' => $orderId, 'invoice_number' => 'INV-HARDEN-1', 'invoice_date' => now()->toDateString(), 'total_amount' => 1000]);
        DB::table('storefront_order_documents')->insert([
            'invoice_id' => $invoice->id,
            'order_id' => $orderId,
            'kind' => 'invoice',
            'path' => $pdfPath,
            'sha256' => hash('sha256', $pdfBytes),
            'snapshot' => '{}',
            'source' => 'order_snapshot',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return compact('cat', 'tax', 'weight', 'product', 'customer', 'orderId', 'invoice');
    }

    public function test_state_changing_get_endpoints_are_eliminated_and_require_patch_or_post(): void
    {
        $f = $this->seedBaseline();
        $admin = User::factory()->create(['manage_catalogue' => true]);
        $this->actingAs($admin, 'web');

        // Customer status toggle: GET rejected 405, customer remains active; PATCH toggles cleanly.
        $this->get('/customers/'.$f['customer']->customer_id.'/updateStatus')->assertStatus(405);
        $this->assertSame(1, (int) $f['customer']->fresh()->status);
        $this->patchJson('/customers/'.$f['customer']->customer_id.'/updateStatus')->assertOk()->assertJsonPath('status', 0);
        $this->assertSame(0, (int) $f['customer']->fresh()->status);

        // Tax and weight edit GET routes no longer mutate status; PATCH endpoints do.
        $this->get('/tax-master/'.$f['tax']->tax_id.'/edit')->assertStatus(404);
        $this->assertSame(1, (int) $f['tax']->fresh()->status);
        $this->patchJson('/tax-master/'.$f['tax']->tax_id.'/updateStatus')->assertOk()->assertJsonPath('status', 0);
        $this->assertSame(0, (int) $f['tax']->fresh()->status);

        $this->get('/weight/'.$f['weight']->weight_id.'/edit')->assertStatus(404);
        $this->assertSame(1, (int) $f['weight']->fresh()->status);
        $this->patchJson('/weight/'.$f['weight']->weight_id.'/updateStatus')->assertOk()->assertJsonPath('status', 0);
        $this->assertSame(0, (int) $f['weight']->fresh()->status);

        // Logout: GET rejected 405 and keeps session authenticated; POST invalidates session.
        $this->get('/logout')->assertStatus(405);
        $this->assertAuthenticated('web');
        $this->post('/logout')->assertRedirect(route('login.index'));
        $this->assertGuest('web');
    }

    public function test_restricted_admin_permissions_enforced_server_side_and_privilege_escalation_blocked(): void
    {
        $f = $this->seedBaseline();
        $restricted = User::factory()->create([
            'password' => Hash::make('OldSecret123!'),
            'manage_catalogue' => false,
            'return_abilities' => null,
            'admin_abilities' => ['view-dashboard'],
        ]);

        $this->actingAs($restricted, 'web');

        // Allowed dashboard, but order metrics & customer names are suppressed server-side.
        $dash = $this->get('/dashboard')->assertOk();
        $this->assertSame(0, $dash->viewData('total_orders'));
        $this->assertCount(0, $dash->viewData('last_five_orders'));

        // Every restricted module rejects direct URL/API access with 403.
        $this->get('/products')->assertStatus(403);
        $this->get('/categories')->assertStatus(403);
        $this->patchJson('/tax-master/'.$f['tax']->tax_id.'/updateStatus')->assertStatus(403);
        $this->patchJson('/weight/'.$f['weight']->weight_id.'/updateStatus')->assertStatus(403);
        $this->get('/stocks')->assertStatus(403);
        $this->get('/orders')->assertStatus(403);
        $this->get('/order-details/'.encrypt($f['orderId']))->assertStatus(403);
        $this->putJson('/update-order-status/'.$f['orderId'], ['status' => 'confirmed'])->assertStatus(403);
        $this->get('/download-invoice/'.$f['invoice']->invoice_number.'.pdf')->assertStatus(404);
        $this->get('/customers')->assertStatus(403);
        $this->patchJson('/customers/'.$f['customer']->customer_id.'/updateStatus')->assertStatus(403);
        $this->get('/carts')->assertStatus(403);
        $this->get('/wishlist')->assertStatus(403);
        $this->get('/wholesale-enquiries')->assertStatus(403);
        $this->get('/coupons')->assertStatus(403);
        $this->get('/offers')->assertStatus(403);
        $this->get('/get-offer-products')->assertStatus(403);
        $this->get('/delivery_partners')->assertStatus(403);
        $this->get('/policies')->assertStatus(403);
        $this->get('/banner')->assertStatus(403);
        $this->get('/notification')->assertStatus(403);
        $this->get('/admin/analytics')->assertStatus(403);
        $this->get('/sales-return')->assertStatus(403);

        // Restricted admin cannot escalate own abilities via profile update.
        $this->put('/admin-profile-update', [
            'user_name' => 'Escalate Me',
            'user_email' => $restricted->email,
            'manage_catalogue' => 1,
            'return_abilities' => ['process-refunds'],
            'admin_abilities' => ['manage-orders', 'manage-admins'],
        ])->assertSessionHasErrors(['manage_catalogue', 'return_abilities', 'admin_abilities']);

        $fresh = $restricted->fresh();
        $this->assertFalse($fresh->manage_catalogue);
        $this->assertNull($fresh->return_abilities);
        $this->assertSame(['view-dashboard'], $fresh->admin_abilities);

        // Role-scoped user with manage-orders only: accesses orders & invoice download, still blocked from customers/coupons/catalogue.
        $orderClerk = User::factory()->create([
            'manage_catalogue' => false,
            'return_abilities' => null,
            'admin_abilities' => ['view-dashboard', 'manage-orders'],
        ]);
        $this->actingAs($orderClerk, 'web');
        $this->get('/orders')->assertOk();
        $this->get('/order-details/'.encrypt($f['orderId']))->assertOk();
        $this->get('/download-invoice/'.$f['invoice']->invoice_number.'.pdf')->assertOk();
        $this->get('/customers')->assertStatus(403);
        $this->get('/coupons')->assertStatus(403);
        $this->get('/offers')->assertStatus(403);
        $this->get('/products')->assertStatus(403);

        // Legacy full administrator compatibility preserved without touching extra columns.
        $legacySuper = User::factory()->create(['manage_catalogue' => true]);
        $this->actingAs($legacySuper, 'web');
        $this->get('/orders')->assertOk();
        $this->get('/customers')->assertOk();
        $this->get('/coupons')->assertOk();
        $this->get('/offers')->assertOk();
        $this->get('/products')->assertOk();
        $this->get('/download-invoice/'.$f['invoice']->invoice_number.'.pdf')->assertOk();
    }
}
