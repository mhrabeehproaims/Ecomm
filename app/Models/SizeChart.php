<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SizeChart extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['definitions' => 'array', 'measurements' => 'array', 'status' => 'boolean'];

    public function sizeGroup()
    {
        return $this->belongsTo(ClothingMaster::class, 'size_group_id');
    }

    public function category()
    {
        return $this->belongsTo(Category::class, 'category_id', 'categ_id');
    }

    public function subCategory()
    {
        return $this->belongsTo(SubCategory::class, 'sub_category_id', 'subCat_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }
}
