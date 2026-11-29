<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class HomeCategorySection extends Model
{
    protected $table = 'home_category_sections';

    protected $fillable = [
        'category_id',
        'title',
        'product_ids',
        'product_limit',
        'banner_image',
        'banner_link',
        'banner_alt',
        'show_banner',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'product_ids' => 'array',
        'product_limit' => 'integer',
        'show_banner' => 'boolean',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function getBannerUrlAttribute(): ?string
    {
        if (empty($this->banner_image)) {
            return null;
        }

        if (Str::startsWith($this->banner_image, ['http://', 'https://', '/'])) {
            return $this->banner_image;
        }

        return asset('storage/clients/imgs/home-banners/' . ltrim($this->banner_image, '/'));
    }
}
