<?php

namespace App\Http\Controllers;

use App\Http\Requests\ClothingMasterRequest;
use App\Models\Category;
use App\Models\ClothingMaster;
use App\Models\Size;
use App\Models\SizeChart;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ClothingMasterController extends Controller
{
    private function query(string $kind)
    {
        abort_unless(isset(ClothingMaster::KINDS[$kind]) || in_array($kind, ['sizes', 'size-charts', 'category-profiles']), 404);

        return match ($kind) {
            'sizes' => Size::query(), 'size-charts' => SizeChart::query(), 'category-profiles' => Category::query(),
            default => ClothingMaster::where('kind', $kind),
        };
    }

    public function index(Request $request, string $kind)
    {
        $query = $this->query($kind);
        $nameColumn = match ($kind) {
            'sizes' => 'size_name', 'category-profiles' => 'categ_name', default => 'name'
        };
        $records = $query->when($request->filled('q'), fn ($q) => $q->where($nameColumn, 'like', '%'.$request->string('q').'%'))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->integer('status')))->orderBy($nameColumn)->paginate(20)->withQueryString();

        return view('ClothingMasters.index', ['kind' => $kind, 'records' => $records, 'record' => null, 'groups' => ClothingMaster::where('kind', 'size-groups')->active()->get(), 'categories' => Category::active()->get(), 'sizes' => Size::active()->get(), 'subcategories' => \App\Models\SubCategory::active()->get()]);
    }

    public function edit(Request $request, string $kind, int $record)
    {
        $response = $this->index($request, $kind);

        return $response->with('record', $this->query($kind)->findOrFail($record));
    }

    public function store(ClothingMasterRequest $request, string $kind)
    {
        return $this->persist($request, $kind);
    }

    public function update(ClothingMasterRequest $request, string $kind, int $record)
    {
        return $this->persist($request, $kind, $record);
    }

    private function persist(ClothingMasterRequest $request, string $kind, ?int $id = null)
    {
        $query = $this->query($kind);
        $uploaded = null;
        try {
            DB::transaction(function () use ($request, $kind, $id, $query, &$uploaded) {
                $data = $request->validated();
                $record = $id ? $query->lockForUpdate()->findOrFail($id) : $query->make();
                abort_if($kind === 'category-profiles' && ! $id, 422, 'Select an existing category.');
                if ($kind === 'sizes') {
                    $data['size_name'] = $data['name'];
                    unset($data['name']);
                }
                if (isset(ClothingMaster::KINDS[$kind])) {
                    $data['kind'] = $kind;
                }
                unset($data['swatch']);
                if ($request->hasFile('swatch')) {
                    $uploaded = $request->file('swatch')->store('Swatches', 'public');
                    if (! $uploaded) {
                        throw new \RuntimeException('Swatch storage failed.');
                    }
                    $old = $record->swatch_image;
                    $data['swatch_image'] = $uploaded;
                    if ($old) {
                        DB::afterCommit(fn () => Storage::disk('public')->delete($old));
                    }
                }
                $record->fill($data)->save();
            });
        } catch (\Throwable $e) {
            if ($uploaded) {
                Storage::disk('public')->delete($uploaded);
            } throw $e;
        }

        return redirect()->route('clothing-masters.index', $kind)->with('message', 'Master saved.');
    }

    public function destroy(string $kind, int $record)
    {
        abort_if($kind === 'category-profiles', 422, 'Category deletion is managed in Categories.');
        // Deactivation is safe for all existing product, chart and transaction dependencies.
        DB::transaction(fn () => $this->query($kind)->lockForUpdate()->findOrFail($record)->update(['status' => false]));

        return redirect()->route('clothing-masters.index', $kind)->with('message', 'Master deactivated. Existing references were preserved.');
    }
}
