<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\TrackStorefrontEventRequest;
use App\Services\Analytics\StorefrontEventTracker;

class StorefrontAnalyticsController extends Controller
{
    public function store(TrackStorefrontEventRequest $request, StorefrontEventTracker $tracker)
    {
        $result = $tracker->recordFromRequest($request, $request->validated());

        return response()->json(['status' => true, ...$result], 202);
    }
}
