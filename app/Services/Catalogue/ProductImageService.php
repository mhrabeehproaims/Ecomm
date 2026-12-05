<?php

namespace App\Services\Catalogue;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class ProductImageService
{
    public function save(Product $product, Request $request, array &$uploaded): void
    {
        foreach ([['images', 'image_id', 'image_path', 'product_images', 'remove_images', 'Products'], ['descriptionImages', 'id', 'image_name', 'desc_images', 'remove_description_images', 'DescriptionImages']] as [$relation, $key, $pathColumn, $input, $remove, $directory]) {
            foreach ($product->{$relation}()->whereIn($key, $request->validated($remove, []))->get() as $image) {
                $path = $image->{$pathColumn};
                $image->delete();
                DB::afterCommit(function () use ($path) {
                    try {
                        Storage::disk('public')->delete($path);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Committed catalogue image cleanup requires retry.', ['path' => $path]);
                    }
                });
            }
            foreach ($request->file($input, []) as $index => $file) {
                $path = $file->store($directory, 'public');
                if (! $path) {
                    throw new \RuntimeException('Image upload failed.');
                }
                $uploaded[] = $path;
                $attributes = [$pathColumn => $path];
                if ($relation === 'images') {
                    $meta = $request->validated('new_images_meta.'.$index, []);
                    $attributes += ['colour_id' => $meta['colour_id'] ?? null, 'alt_text' => $meta['alt_text'] ?? $product->product_name, 'display_order' => $meta['display_order'] ?? $index, 'is_primary' => false];
                }
                $product->{$relation}()->create($attributes);
            }
        }
        foreach ($request->validated('images_meta', []) as $meta) {
            if (in_array((int) $meta['image_id'], array_map('intval', $request->validated('remove_images', [])), true)) {
                continue;
            }
            $product->images()->whereKey($meta['image_id'])->firstOrFail()->update(collect($meta)->only(['colour_id', 'alt_text', 'display_order'])->all());
        }
        $primary = $request->validated('primary_image_id');
        if ($primary && $product->images()->whereKey($primary)->exists()) {
            $product->images()->update(['is_primary' => false]);
            $product->images()->whereKey($primary)->update(['is_primary' => true]);
        }
        if (! $product->images()->where('is_primary', true)->exists()) {
            $product->images()->first()?->update(['is_primary' => true]);
        }
    }
}
