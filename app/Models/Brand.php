<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class Brand extends Model
{
    use HasFactory;
    protected $fillable = [
        'name', 'slug', 'logo', 'content', 'meta_title', 'meta_description',
        'source_wp_id', 'source_taxonomy', 'source_permalink', 'meta_robots',
        'canonical_url', 'og_title', 'og_description', 'og_image', 'schema_json',
        'status', 'position', 'in_sitemap', 'import_batch_id',
    ];

    protected $casts = [
        'in_sitemap' => 'boolean',
        'position'   => 'integer',
    ];

    public function scopeOrdered($query)
    {
        return $query
            ->orderByRaw('CASE WHEN position IS NULL OR position = 0 THEN 1 ELSE 0 END ASC')
            ->orderBy('position', 'asc')
            ->orderBy('name', 'asc');
    }

    public function products() { return $this->hasMany(Product::class); }
    public function series() { return $this->hasMany(Series::class); }

    /**
     * Lấy danh sách thương hiệu đối tác đã sắp xếp ưu tiên và lưu cache.
     */
    public static function getPartnerBrands(): Collection
    {
        $partnerBrandsData = Cache::remember('home_partner_brands', 3600, function () {
            $prioritySlugs = [
                'autonics', 'omron', 'panasonic', 'pro-face', 'keyence', 'mitsubishi',
                'cognex', 'schneider', 'siemens', 'honeywell', 'delta', 'abb',
                'fuji', 'ls', 'smc', 'airtac', 'sick', 'festo',
            ];

            $brands = static::where('status', 'active')
                ->select(['id', 'name', 'slug', 'logo'])
                ->orderBy('name', 'asc')
                ->get();

            return $brands->sortBy(function ($brand) use ($prioritySlugs) {
                $idx = array_search(strtolower((string) $brand->slug), $prioritySlugs, true);
                return $idx === false ? 999 . '_' . strtolower((string) $brand->name) : sprintf('%03d', $idx);
            })->values()->map(function ($brand) {
                return [
                    'id' => $brand->id,
                    'name' => $brand->name,
                    'slug' => $brand->slug,
                    'logo' => $brand->logo,
                ];
            })->all();
        });

        return collect(is_array($partnerBrandsData) ? $partnerBrandsData : [])
            ->map(fn ($item) => (object) (is_array($item) ? $item : (array) $item));
    }
}