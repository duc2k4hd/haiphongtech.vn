<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Banner;
use App\Models\Brand;
use App\Models\Category;
use App\Models\HomeCategorySection;
use App\Models\Page;
use App\Models\Product;
use App\Models\Post;
use App\Services\Catalog\ProductCatalogService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    /**
     * Cột sản phẩm cần thiết cho hiển thị thẻ sản phẩm (tránh load cột content nặng vào RAM)
     */
    const PRODUCT_CARD_COLUMNS = [
        'id', 'name', 'slug', 'sku', 'price', 'sale_price',
        'published_at', 'category_id', 'brand_id', 'status'
    ];

    /**
     * Xây dựng payload mảng thuần cho các khối danh mục trang chủ (dùng chung cho Cache & Warmup).
     * Tối ưu 100% mảng thuần (tương thích serializable_classes => false) -> 0 DB query khi hit cache.
     */
    public static function buildCategorySectionsPayload(): array
    {
        $configuredRows = collect();
        $hasConfiguredTable = Schema::hasTable('home_category_sections');

        if ($hasConfiguredTable) {
            $totalConfigured = HomeCategorySection::count();
            if ($totalConfigured > 0) {
                $configuredRows = HomeCategorySection::with('category:id,name,slug,parent_id,icon,banner')
                    ->where('is_active', true)
                    ->orderBy('sort_order', 'asc')
                    ->orderBy('id', 'asc')
                    ->get();

                return self::hydrateConfiguredSections($configuredRows);
            }
        }

        // Fallback tự động nếu admin chưa tạo cấu hình nào trong bảng home_category_sections
        return self::buildFallbackAutoSections();
    }

    private static function hydrateConfiguredSections($configuredRows): array
    {
        if ($configuredRows->isEmpty()) {
            return [];
        }

        $descendantsMap = Category::getDescendantsMap('product')['descendants'] ?? [];
        $sectionPlan = [];
        $allNeededProductIds = [];

        foreach ($configuredRows as $row) {
            if (!$row->category) {
                continue;
            }

            $manualIds = array_values(array_unique(array_filter(array_map('intval', (array) ($row->product_ids ?? [])))));

            if (!empty($manualIds)) {
                $pIds = $manualIds;
            } else {
                $catIds = $descendantsMap[$row->category_id] ?? [$row->category_id];
                $limit = max(1, min(50, (int) ($row->product_limit ?: 10)));

                $pIds = Product::published()
                    ->where(function ($q) use ($catIds) {
                        $q->whereIn('category_id', $catIds)
                          ->orWhereExists(function ($sub) use ($catIds) {
                              $sub->selectRaw('1')
                                  ->from('category_product')
                                  ->whereColumn('category_product.product_id', 'products.id')
                                  ->whereIn('category_product.category_id', $catIds);
                          });
                    })
                    ->latest('published_at')
                    ->limit($limit)
                    ->pluck('id')
                    ->toArray();
            }

            $allNeededProductIds = array_merge($allNeededProductIds, $pIds);

            $displayTitle = trim((string) ($row->title ?: $row->category->name));
            $bannerUrl = ($row->show_banner && !empty($row->banner_image)) ? $row->banner_url : null;

            $sectionPlan[] = [
                'category' => [
                    'id' => $row->category->id,
                    'name' => $displayTitle,
                    'slug' => $row->category->slug,
                    'icon' => $row->category->icon,
                ],
                'banner' => [
                    'url' => $bannerUrl,
                    'link' => $row->banner_link ?: null,
                    'alt' => $row->banner_alt ?: $displayTitle,
                ],
                'product_ids' => $pIds,
            ];
        }

        return self::attachProductsToPlan($sectionPlan, $allNeededProductIds, true);
    }

    private static function buildFallbackAutoSections(): array
    {
        $allCats = Category::where('status', 'active')
            ->where('type', 'product')
            ->select(['id', 'name', 'slug', 'parent_id', 'icon', 'banner', 'position'])
            ->orderBy('position', 'asc')
            ->get();

        if ($allCats->isEmpty()) {
            return [];
        }

        $childrenMap = [];
        foreach ($allCats as $c) {
            $pId = $c->parent_id ?: 0;
            $childrenMap[$pId][] = $c->id;
        }

        $getDescendantIds = function ($parentId) use (&$getDescendantIds, &$childrenMap) {
            $ids = [$parentId];
            if (isset($childrenMap[$parentId])) {
                foreach ($childrenMap[$parentId] as $childId) {
                    $ids = array_merge($ids, $getDescendantIds($childId));
                }
            }
            return $ids;
        };

        $productCounts = ProductCatalogService::getProductCountsByCategory();
        $candidates = [];
        foreach ($allCats as $cat) {
            $allCatIds = $getDescendantIds($cat->id);
            $pCount = 0;
            foreach ($allCatIds as $cid) {
                $pCount += $productCounts[$cid] ?? 0;
            }
            if ($pCount > 0) {
                $candidates[] = [
                    'category' => [
                        'id' => $cat->id,
                        'name' => $cat->name,
                        'slug' => $cat->slug,
                        'icon' => $cat->icon,
                    ],
                    'cat_ids' => $allCatIds,
                    'count' => $pCount,
                    'is_child' => !is_null($cat->parent_id),
                ];
            }
        }

        usort($candidates, function ($a, $b) {
            if ($a['is_child'] === $b['is_child']) {
                return $b['count'] <=> $a['count'];
            }
            return $a['is_child'] ? -1 : 1;
        });

        $selected = array_slice($candidates, 0, 5);
        $sectionPlan = [];
        $allNeededProductIds = [];

        foreach ($selected as $item) {
            $catIds = $item['cat_ids'];
            $pIds = Product::published()
                ->where(function ($q) use ($catIds) {
                    $q->whereIn('category_id', $catIds)
                      ->orWhereExists(function ($sub) use ($catIds) {
                          $sub->selectRaw('1')
                              ->from('category_product')
                              ->whereColumn('category_product.product_id', 'products.id')
                              ->whereIn('category_product.category_id', $catIds);
                      });
                })
                ->latest('published_at')
                ->limit(10)
                ->pluck('id')
                ->toArray();

            if (!empty($pIds)) {
                $allNeededProductIds = array_merge($allNeededProductIds, $pIds);
                $sectionPlan[] = [
                    'category' => $item['category'],
                    'banner' => [
                        'url' => null,
                        'link' => null,
                        'alt' => $item['category']['name'],
                    ],
                    'product_ids' => $pIds,
                ];
            }
        }

        return self::attachProductsToPlan($sectionPlan, $allNeededProductIds, false);
    }

    private static function attachProductsToPlan(array $sectionPlan, array $allNeededProductIds, bool $keepIfBannerOnly): array
    {
        $allNeededProductIds = array_values(array_unique(array_filter($allNeededProductIds)));
        $fallbackImg = asset('clients/imgs/no-image.webp');

        $productsKeyed = !empty($allNeededProductIds)
            ? Product::published()
                ->select(self::PRODUCT_CARD_COLUMNS)
                ->with('thumbnailMedia')
                ->whereIn('id', $allNeededProductIds)
                ->get()
                ->keyBy('id')
            : collect();

        $payload = [];
        foreach ($sectionPlan as $sec) {
            $products = [];
            foreach ($sec['product_ids'] as $pid) {
                if (isset($productsKeyed[$pid])) {
                    $p = $productsKeyed[$pid];
                    $products[] = [
                        'id' => $p->id,
                        'name' => $p->name,
                        'slug' => $p->slug,
                        'price' => (float) ($p->price ?? 0),
                        'sale_price' => $p->sale_price ? (float) $p->sale_price : null,
                        'thumbnail_url' => ProductCatalogService::toRelativeOrExternalUrl($p->thumbnailMedia->first()?->url),
                    ];
                }
            }

            if (!empty($products) || ($keepIfBannerOnly && !empty($sec['banner']['url']))) {
                $payload[] = [
                    'category' => $sec['category'],
                    'banner' => $sec['banner'],
                    'products' => $products,
                ];
            }
        }

        return $payload;
    }

    public function index()
    {
        // 1. Banners: Cache mảng thuần nhóm theo vị trí (0 DB query khi hit cache)
        $bannersRaw = Cache::remember('home_banners_grouped_v2', 3600, function () {
            $rows = Banner::where('status', 'active')
                ->select(['id', 'title', 'image', 'link', 'position', 'status'])
                ->orderBy('position', 'asc')
                ->get();

            $grouped = [];
            foreach ($rows as $b) {
                $grouped[$b->position][] = [
                    'id'          => $b->id,
                    'title'       => $b->title,
                    'subtitle'    => $b->subtitle ?? '',
                    'description' => $b->description ?? '',
                    'button_text' => $b->button_text ?? null,
                    'image'       => $b->image,
                    'link'        => $b->link,
                    'position'    => $b->position,
                    'status'      => $b->status,
                ];
            }
            return $grouped;
        });

        $banners = collect(is_array($bannersRaw) ? $bannersRaw : [])->map(function ($items) {
            return collect($items)->map(fn ($item) => (object) $item);
        });

        // 2. Category Sections + Products + Banner 16/9 (0 DB query khi hit cache!)
        $categorySectionsRaw = Cache::remember('home_category_sections_payload_v3', 3600, function () {
            return self::buildCategorySectionsPayload();
        });

        $categorySections = collect(is_array($categorySectionsRaw) ? $categorySectionsRaw : [])->map(function ($sec) {
            $products = collect($sec['products'] ?? [])->map(fn ($p) => (object) $p);
            return (object) [
                'category' => (object) ($sec['category'] ?? []),
                'banner' => (object) ($sec['banner'] ?? ['url' => null, 'link' => null, 'alt' => '']),
                'products' => $products,
            ];
        });

        // 3. Blog Sections: Cache mảng thuần (0 DB query khi hit cache)
        $blogSectionsRaw = Cache::remember('home_blog_sections_payload_v2', 3600, function () {
            $postCats = Category::where('type', 'post')
                ->where('status', 'active')
                ->select(['id', 'name', 'slug'])
                ->take(4)
                ->get();

            $plan = [];
            $allPostIds = [];
            foreach ($postCats as $cat) {
                $postIds = Post::where('status', 'published')
                    ->where(function ($q) use ($cat) {
                        $q->where('category_id', $cat->id)
                          ->orWhereHas('categories', fn($cq) => $cq->where('categories.id', $cat->id));
                    })
                    ->latest('published_at')
                    ->take(3)
                    ->pluck('id')
                    ->toArray();

                if (!empty($postIds)) {
                    $allPostIds = array_merge($allPostIds, $postIds);
                    $plan[] = [
                        'id' => $cat->id,
                        'name' => $cat->name,
                        'slug' => $cat->slug,
                        'post_ids' => $postIds,
                    ];
                }
            }

            $allPostIds = array_values(array_unique($allPostIds));
            $allPosts = !empty($allPostIds)
                ? Post::whereIn('id', $allPostIds)
                    ->select(['id', 'title', 'slug', 'summary', 'published_at', 'category_id', 'created_at'])
                    ->with('thumbnailMedia')
                    ->get()
                    ->keyBy('id')
                : collect();

            $result = [];
            foreach ($plan as $bSec) {
                $catPosts = [];
                foreach ($bSec['post_ids'] as $pid) {
                    if (isset($allPosts[$pid])) {
                        $post = $allPosts[$pid];
                        $catPosts[] = [
                            'id' => $post->id,
                            'title' => $post->title,
                            'slug' => $post->slug,
                            'summary' => $post->summary,
                            'thumbnail_url' => ProductCatalogService::toRelativeOrExternalUrl($post->thumbnailMedia->first()?->url ?? '/wp-content/uploads/2025/03/logo-hai-phong-tech.webp'),
                        ];
                    }
                }
                if (!empty($catPosts)) {
                    $result[] = [
                        'id' => $bSec['id'],
                        'name' => $bSec['name'],
                        'slug' => $bSec['slug'],
                        'posts' => $catPosts,
                    ];
                }
            }
            return $result;
        });

        $blogSections = collect(is_array($blogSectionsRaw) ? $blogSectionsRaw : [])->map(function ($bSec) {
            return (object) [
                'id' => $bSec['id'] ?? 0,
                'name' => $bSec['name'] ?? '',
                'slug' => $bSec['slug'] ?? '',
                'posts' => collect($bSec['posts'] ?? [])->map(fn ($p) => (object) $p),
            ];
        });

        // 4. Partner Brands (mảng thuần)
        $partnerBrandsData = Cache::remember('home_partner_brands', 3600, function () {
            $prioritySlugs = [
                'autonics', 'omron', 'panasonic', 'pro-face', 'keyence', 'mitsubishi',
                'cognex', 'schneider', 'siemens', 'honeywell', 'delta', 'abb',
                'fuji', 'ls', 'smc', 'airtac', 'sick', 'festo',
            ];

            $brands = Brand::where('status', 'active')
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

        $partnerBrands = collect(is_array($partnerBrandsData) ? $partnerBrandsData : [])
            ->map(fn ($item) => (object) (is_array($item) ? $item : (array) $item));

        // 5. Home Page SEO Meta (mảng thuần, tránh cache Eloquent Model)
        $cachedHomePage = Cache::remember('home_page_role_data_v2', 3600, function () {
            try {
                $p = Page::where('page_role', 'home')->first();
                return $p ? $p->only(['id', 'title', 'slug', 'meta_title', 'meta_description', 'og_title', 'og_description', 'og_image']) : false;
            } catch (\Throwable $e) {
                return false;
            }
        });
        $homePage = is_array($cachedHomePage) ? (object) $cachedHomePage : null;

        return response()
            ->view('clients.pages.home.index', compact(
                'homePage',
                'banners',
                'categorySections',
                'partnerBrands',
                'blogSections'
            ))
            ->header('Cache-Control', 'public, max-age=120, stale-while-revalidate=600');
    }
}
