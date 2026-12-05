<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClothingMaster extends Model
{
    public const KINDS = ['colours' => 'Colour', 'fabrics' => 'Fabric', 'patterns' => 'Pattern', 'fit-types' => 'Fit Type', 'sleeve-types' => 'Sleeve Type', 'neck-types' => 'Neck / Collar Type', 'occasions' => 'Occasion', 'target-groups' => 'Target Group', 'size-groups' => 'Size Group'];

    public const PRODUCT_FIELDS = ['fabric_id' => 'fabrics', 'pattern_id' => 'patterns', 'fit_type_id' => 'fit-types', 'sleeve_type_id' => 'sleeve-types', 'neck_type_id' => 'neck-types', 'occasion_id' => 'occasions', 'target_group_id' => 'target-groups', 'size_group_id' => 'size-groups'];

    protected $guarded = ['id'];

    protected $casts = ['status' => 'boolean'];

    public function scopeActive($query)
    {
        return $query->where('status', true)->orderBy('display_order')->orderBy('name');
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class, 'colour_id');
    }
}
