<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSizeRequest;
use App\Http\Requests\UpdateSizeRequest;
use App\Models\Size;
use App\Models\SizeChart;

class SizeController extends Controller
{
    public function index()
    {
        $sizes = Size::latest()->get();

        return view('Size.sizes', ['sizes' => $sizes]);
    }

    public function store(StoreSizeRequest $request)
    {

        $data = [
            'size_name' => $request->validated()['size_name'],
            'status' => $request->validated()['size_status'],
        ];

        Size::create($data);

        return response()->json(['message' => 'success']);
    }

    public function update(UpdateSizeRequest $request, string $id)
    {
        $data = [
            'size_name' => $request->validated()['size_name'],
            'status' => $request->validated()['size_status'],
        ];

        $size = Size::findOrFail($id);

        $size->update($data);

        return response()->json(['message' => 'success']);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $size = Size::findOrFail($id);
        $usedInChart = SizeChart::select('id', 'measurements')->cursor()
            ->contains(fn ($chart) => array_key_exists((string) $size->size_id, $chart->measurements ?? []));
        if ($size->products()->exists() || $size->variants()->exists() || $usedInChart) {
            $size->update(['status' => 0]);

            return response()->json(['status' => 'success', 'message' => 'Referenced size deactivated.']);
        }
        $size->delete();

        return response()->json(['status' => 'success']);
    }
}
