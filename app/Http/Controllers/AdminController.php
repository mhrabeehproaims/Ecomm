<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\SalesReturn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AdminController extends Controller
{
    public function index()
    {
        return view('Admin.profile');
    }

    public function dashboard()
    {
        $user = Auth::user();
        $canOrders = $user instanceof \App\Models\User && $user->can('manage-orders');
        $canReturns = $user instanceof \App\Models\User && $user->can('view-returns');

        $total_orders = $canOrders ? Order::count() : 0;
        $total_return = $canReturns ? SalesReturn::count() : 0;
        $last_five_orders = $canOrders ? Order::with('customer')->latest()->take(5)->get() : collect();

        return view('index', compact('total_orders', 'total_return', 'last_five_orders'));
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
