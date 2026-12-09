<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryChargeRateRequest;
use App\Http\Requests\DeliverySettingsRequest;
use App\Models\DeliveryChargeRate;
use App\Services\Delivery\DeliveryChargeService;
use App\Services\Storefront\CheckoutAccess;

class DeliveryChargeController extends Controller
{
    public function index(DeliveryChargeService $service)
    {
        $setting = $service->getOrCreateSettings();
        $rates = DeliveryChargeRate::query()
            ->orderBy('min_distance_m')
            ->orderBy('max_distance_m')
            ->get();
        $activeRates = $rates->where('is_active', true)->values();
        $gaps = $service->coverageGaps($activeRates);

        return view('DeliveryCharges.index', [
            'setting' => $setting,
            'rates' => $rates,
            'activeRateCount' => $activeRates->count(),
            'maxDistanceKm' => $activeRates->isNotEmpty()
                ? DeliveryChargeRate::formatKm((int) $activeRates->max('max_distance_m'))
                : null,
            'minFeeInr' => $activeRates->isNotEmpty()
                ? number_format(((int) $activeRates->min('charge_minor')) / 100, 2, '.', '')
                : null,
            'coverageGaps' => $gaps,
            'osrmConfigured' => (string) config('delivery.osrm_url', '') !== '',
            'googleRoutesConfigured' => (string) config('delivery.google_routes_api_key', '') !== '',
            'manualDeliveryPolicy' => CheckoutAccess::isManualDelivery(),
        ]);
    }

    public function updateSettings(DeliverySettingsRequest $request, DeliveryChargeService $service)
    {
        $service->updateSettings($request->validated());

        return redirect()
            ->route('delivery_charges.index')
            ->with('message', 'Delivery dispatch location and calculation settings updated.');
    }

    public function store(DeliveryChargeRateRequest $request, DeliveryChargeService $service)
    {
        $rate = $service->createRate($request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Delivery charge rule created.',
            'rate' => $rate,
        ], 201);
    }

    public function update(DeliveryChargeRateRequest $request, DeliveryChargeRate $deliveryCharge, DeliveryChargeService $service)
    {
        $rate = $service->updateRate($deliveryCharge, $request->validated());

        return response()->json([
            'status' => 'success',
            'message' => 'Delivery charge rule updated.',
            'rate' => $rate,
        ]);
    }

    public function toggleStatus(DeliveryChargeRate $deliveryCharge, DeliveryChargeService $service)
    {
        $rate = $service->toggleRateStatus($deliveryCharge);

        return response()->json([
            'status' => 'success',
            'is_active' => $rate->is_active,
            'message' => $rate->is_active ? 'Delivery charge rule activated.' : 'Delivery charge rule deactivated.',
        ]);
    }

    public function destroy(DeliveryChargeRate $deliveryCharge, DeliveryChargeService $service)
    {
        $service->deleteRate($deliveryCharge);

        return response()->json([
            'status' => 'success',
            'message' => 'Delivery charge rule deleted.',
        ]);
    }
}
