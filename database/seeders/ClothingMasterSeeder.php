<?php

namespace Database\Seeders;

use App\Models\ClothingMaster;
use App\Models\Size;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ClothingMasterSeeder extends Seeder
{
    public function run(): void
    {
        $values = ['colours' => ['Black', 'White', 'Navy', 'Beige'], 'fabrics' => ['Cotton', 'Linen', 'Denim', 'Silk', 'Polyester'], 'patterns' => ['Solid', 'Striped', 'Checked', 'Printed'], 'fit-types' => ['Regular', 'Slim', 'Relaxed', 'Oversized'], 'sleeve-types' => ['Full sleeve', 'Short sleeve', 'Sleeveless'], 'neck-types' => ['Collar', 'Round neck', 'V neck'], 'occasions' => ['Casual', 'Formal', 'Festive'], 'target-groups' => ['Women', 'Men', 'Unisex', 'Kids'], 'size-groups' => ['Alphabetic', 'Numeric', 'Waist', 'Kids', 'Free size']];
        $hex = ['Black' => '#000000', 'White' => '#FFFFFF', 'Navy' => '#000080', 'Beige' => '#F5F5DC'];
        foreach ($values as $kind => $names) {
            foreach ($names as $order => $name) {
                ClothingMaster::firstOrCreate(['kind' => $kind, 'code' => Str::slug($name)], ['name' => $name, 'status' => true, 'display_order' => $order, 'hex' => $kind === 'colours' ? $hex[$name] : null]);
            }
        }
        $group = ClothingMaster::where('kind', 'size-groups')->where('code', 'alphabetic')->value('id');
        foreach (['XS', 'S', 'M', 'L', 'XL', 'XXL'] as $order => $name) {
            // Existing sizes are reused by name. Never create duplicate size records.
            $size = Size::firstOrCreate(['size_name' => $name], ['status' => 1, 'code' => $name, 'size_group_id' => $group, 'display_order' => $order]);
            if (! $size->size_group_id && ! $size->code) {
                $size->update(['size_group_id' => $group, 'code' => $name]);
            }
        }
    }
}
