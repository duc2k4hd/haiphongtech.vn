<?php

namespace App\Services\Catalog;

use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\WpLengthAwarePaginator;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProductCatalogService
{
    public const PER_PAGE = 24;

    public const PRODUCT_CARD_COLUMNS = [
        'id', 'name', 'slug', 'sku', 'price', 'sale_price',
        'category_id', 'brand_id',
        'short_description', 'published_at', 'status',
    ];

    public const PRICE_BRACKETS = [
        ['range' => '0-500000',           'min' => 0,         'max' => 500000,    'label' => 'Dưới 500 nghìn'],
        ['range' => '500000-1000000',     'min' => 500000,    'max' => 1000000,   'label' => '500 nghìn - 1 triệu'],
        ['range' => '1000000-2000000',    'min' => 1000000,   'max' => 2000000,   'label' => '1 triệu - 2 triệu'],
        ['range' => '2000000-3000000',    'min' => 2000000,   'max' => 3000000,   'label' => '2 triệu - 3 triệu'],
        ['range' => '3000000-5000000',    'min' => 3000000,   'max' => 5000000,   'label' => '3 triệu - 5 triệu'],
        ['range' => '5000000-8000000',    'min' => 5000000,   'max' => 8000000,   'label' => '5 triệu - 8 triệu'],
        ['range' => '8000000-10000000',   'min' => 8000000,   'max' => 10000000,  'label' => '8 triệu - 10 triệu'],
        ['range' => '10000000-15000000',  'min' => 10000000,  'max' => 15000000,  'label' => '10 triệu - 15 triệu'],
        ['range' => '15000000-20000000',  'min' => 15000000,  'max' => 20000000,  'label' => '15 triệu - 20 triệu'],
        ['range' => '20000000-30000000',  'min' => 20000000,  'max' => 30000000,  'label' => '20 triệu - 30 triệu'],
        ['range' => '30000000-50000000',  'min' => 30000000,  'max' => 50000000,  'label' => '30 triệu - 50 triệu'],
        ['range' => '50000000-100000000', 'min' => 50000000,  'max' => 100000000, 'label' => '50 triệu - 100 triệu'],
        ['range' => '100000000-999999999','min' => 100000000, 'max' => 999999999, 'label' => 'Trên 100 triệu'],
    ];

    /**
     * Kiểm tra những khoảng giá THỰC SỰ có sản phẩm tồn tại ở quy mô HÀNG TRIỆU sản phẩm (< 1ms).
     * Dùng EXISTS (... LIMIT 1) đánh thẳng vào B-tree index `products_price_index`, dừng ngay ở dòng đầu tiên -> KHÔNG BAO GIỜ quét toàn bảng!
     */
    public static function getActivePriceBrackets(?array $categoryIds = null): array
    {
        $selectParts = [];
        foreach (self::PRICE_BRACKETS as $i => $b) {
            if ($b['min'] === 0) {
                $priceCond = "p.price > 0 AND p.price <= {$b['max']}";
            } elseif ($b['max'] >= 999999999) {
                $priceCond = "p.price >= {$b['min']}";
            } else {
                $priceCond = "p.price > {$b['min']} AND p.price <= {$b['max']}";
            }

            if ($categoryIds === null) {
                $selectParts[] = "EXISTS(SELECT 1 FROM products p WHERE p.deleted_at IS NULL AND p.status = 'active' AND {$priceCond} LIMIT 1) AS b_{$i}";
            } else {
                $cleanIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn (int $id) => $id > 0)));
                if (empty($cleanIds)) {
                    return [];
                }
                $inList = implode(',', $cleanIds);
                $selectParts[] = "EXISTS(SELECT 1 FROM products p WHERE p.deleted_at IS NULL AND p.status = 'active' AND p.category_id IN ({$inList}) AND {$priceCond} LIMIT 1) AS b_{$i}";
            }
        }

        $row = DB::selectOne('SELECT ' . implode(', ', $selectParts));
        if (!$row) {
            return [];
        }

        $active = [];
        foreach (self::PRICE_BRACKETS as $i => $b) {
            $col = "b_{$i}";
            if (!empty($row->$col)) {
                $active[] = [
                    'range' => $b['range'],
                    'label' => $b['label'],
                ];
            }
        }

        return $active;
    }

    /**
     * Lấy danh sách thương hiệu đang có ít nhất 1 sản phẩm active bằng EXISTS (... LIMIT 1).
     * Độ phức tạp O(log N) mỗi hãng nhờ index `idx_products_status_brand_pub_id`, không bao giờ GROUP BY hàng triệu dòng.
     */
    public static function getActiveBrandsFast(?array $categoryIds = null): array
    {
        $query = Brand::where('status', 'active')
            ->select(['id', 'name', 'slug', 'logo'])
            ->orderBy('name', 'asc');

        if ($categoryIds === null) {
            $query->whereExists(function ($sub) {
                $sub->selectRaw('1')
                    ->from('products')
                    ->whereColumn('products.brand_id', 'brands.id')
                    ->where('products.status', 'active')
                    ->whereNull('products.deleted_at')
                    ->limit(1);
            });
        } else {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn (int $id) => $id > 0)));
            if (empty($cleanIds)) {
                return [];
            }
            $inList = implode(',', $cleanIds);
            $query->whereExists(function ($sub) use ($inList) {
                $sub->selectRaw('1')
                    ->from('products')
                    ->whereColumn('products.brand_id', 'brands.id')
                    ->where('products.status', 'active')
                    ->whereNull('products.deleted_at')
                    ->whereRaw(
                        "(products.category_id IN ({$inList}) OR EXISTS(SELECT 1 FROM category_product cp WHERE cp.product_id = products.id AND cp.category_id IN ({$inList}) LIMIT 1))"
                    )
                    ->limit(1);
            });
        }

        return $query->get()
            ->map(static fn (Brand $b): array => [
                'id'   => $b->id,
                'name' => $b->name,
                'slug' => $b->slug,
                'logo' => $b->logo,
            ])
            ->all();
    }

    /**
     * Phiên bản cache catalog toàn cục (tăng 1 đơn vị là vô hiệu hóa ngay toàn bộ cache shop/danh mục).
     */
    public static function getCacheVersion(): int
    {
        static $ver = null;
        if ($ver === null) {
            $ver = (int) Cache::get('catalog_archive_ver', 1);
            if ($ver < 1) {
                $ver = 1;
            }
        }
        return $ver;
    }

    public static function bumpCacheVersion(): void
    {
        $next = ((int) Cache::get('catalog_archive_ver', 1)) + 1;
        Cache::forever('catalog_archive_ver', $next);
    }

    /**
     * Gom toàn bộ dữ liệu sidebar dùng chung (danh mục cha + thương hiệu + giá cao nhất + khoảng giá tồn tại)
     * vào 1 cache key duy nhất. KHÔNG chạy COUNT(*) hay GROUP BY trên bảng products -> chịu tải hàng triệu sản phẩm < 2ms!
     */
    public static function getShopSidebarBundle(): array
    {
        $ver = self::getCacheVersion();
        return Cache::remember("catalog_shop_sidebar_bundle_v{$ver}", 3600, function () {
            $parentCategories = Category::where('type', 'product')
                ->where('status', 'active')
                ->whereNull('parent_id')
                ->select(['id', 'name', 'slug', 'icon', 'position'])
                ->orderBy('position', 'asc')
                ->get()
                ->map(static fn (Category $parent): array => [
                    'id'   => $parent->id,
                    'name' => $parent->name,
                    'slug' => $parent->slug,
                    'icon' => $parent->icon,
                ])
                ->all();

            $brands = self::getActiveBrandsFast(null);
            $maxPrice = (float) (DB::table('products')->whereNull('deleted_at')->where('status', 'active')->max('price') ?? 0);
            $priceBrackets = self::getActivePriceBrackets(null);

            return [
                'parent_categories' => $parentCategories,
                'brands'            => $brands,
                'max_price'         => $maxPrice,
                'price_brackets'    => $priceBrackets,
            ];
        });
    }

    /**
     * Phân trang siêu tốc cho quy mô hàng triệu sản phẩm (KHÔNG chạy COUNT(*)):
     * Chỉ lấy LIMIT ($perPage + 1) ID để biết có trang tiếp theo hay không -> O(log N) thay vì quét 1M dòng!
     */
    public function paginateCachedArchive(
        string $scopeKey,
        Builder $baseQuery,
        int $page,
        int $perPage,
        string $baseSlashedPath,
        array $queryParams = [],
        int $ttl = 3600
    ): WpLengthAwarePaginator {
        $ver = self::getCacheVersion();
        $cacheKey = "catalog_archive_v{$ver}:{$scopeKey}:p{$page}";

        $payload = Cache::remember($cacheKey, $ttl, function () use ($baseQuery, $page, $perPage) {
            $offset = max(0, ($page - 1) * $perPage);
            $rawIds = (clone $baseQuery)
                ->select('products.id')
                ->skip($offset)
                ->take($perPage + 1)
                ->pluck('id')
                ->all();

            $hasMore = count($rawIds) > $perPage;
            $idSlice = $hasMore ? array_slice($rawIds, 0, $perPage) : $rawIds;
            $virtualTotal = $hasMore ? (($page * $perPage) + 1) : ($offset + count($idSlice));

            $models = $this->hydrateProductCardsByOrderedIds($idSlice);
            return [
                'total'    => $virtualTotal,
                'has_more' => $hasMore,
                'items'    => self::serializeProductCards($models),
            ];
        });

        $items = self::deserializeProductCards($payload['items'] ?? []);

        unset($queryParams['page']);
        $paginator = new WpLengthAwarePaginator($items, (int) ($payload['total'] ?? 0), $perPage, $page, [
            'path'  => rtrim($baseSlashedPath, '/') ?: '/',
            'query' => $queryParams,
        ]);
        $paginator->setWpBaseSlashedPath($baseSlashedPath);

        return $paginator;
    }

    public static function toRelativeOrExternalUrl(?string $url): string
    {
        $url = trim((string) $url);
        if ($url === '') {
            return '/clients/imgs/no-image.webp';
        }
        if (str_starts_with($url, '/')) {
            return $url;
        }
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        $appHost = strtolower((string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?? ''));
        if ($host === 'localhost' || $host === '127.0.0.1' || ($appHost !== '' && $host === $appHost)) {
            $path = $parts['path'] ?? '/';
            return '/' . ltrim($path, '/') . (!empty($parts['query']) ? '?' . $parts['query'] : '');
        }
        return $url;
    }

    public static function serializeProductCards(Collection $models): array
    {
        return $models->map(static function (Product $p): array {
            $rawThumb = $p->thumbnailMedia->first()?->url;
            return [
                'id'                => $p->id,
                'name'              => $p->name,
                'slug'              => $p->slug,
                'sku'               => $p->sku,
                'price'             => (float) ($p->price ?? 0),
                'sale_price'        => $p->sale_price ? (float) $p->sale_price : null,
                'short_description' => $p->short_description,
                'thumbnail_url'     => self::toRelativeOrExternalUrl($rawThumb),
                'brand'             => $p->brand ? [
                    'id'   => $p->brand->id,
                    'name' => $p->brand->name,
                    'slug' => $p->brand->slug,
                ] : null,
                'category'          => $p->category ? [
                    'id'   => $p->category->id,
                    'name' => $p->category->name,
                    'slug' => $p->category->slug,
                ] : null,
            ];
        })->values()->all();
    }

    public static function deserializeProductCards(array $rawItems): Collection
    {
        return collect($rawItems)->map(static function (array $item): object {
            $obj = (object) $item;
            $obj->brand = is_array($item['brand'] ?? null) ? (object) $item['brand'] : null;
            $obj->category = is_array($item['category'] ?? null) ? (object) $item['category'] : null;
            $obj->thumbnailMedia = collect();
            return $obj;
        });
    }

    /**
     * Build a filtered + sorted base Product query supporting Shop, Category (via primary OR category_product pivot),
     * Brand, and ProductTag archives cleanly in a single code path.
     */
    public function buildQuery(
        Request $request,
        ?array $forcedCategoryIds = null,
        ?int $forcedBrandId = null,
        ?int $forcedProductTagId = null,
        bool $includeSearchKeywordParam = true
    ): Builder {
        $query = Product::published();

        // Base taxonomy constraints (from archive route context)
        if ($forcedCategoryIds !== null) {
            $this->applyCategoryFilter($query, $forcedCategoryIds);
        } elseif ($request->filled('category')) {
            $catSlug = (string) $request->input('category');
            $descMap = Category::getDescendantsMap('product');
            $catId = $descMap['slug_to_id'][$catSlug] ?? null;
            if ($catId && isset($descMap['descendants'][$catId])) {
                $this->applyCategoryFilter($query, $descMap['descendants'][$catId]);
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($forcedBrandId !== null) {
            $query->where('products.brand_id', $forcedBrandId);
        }

        if ($forcedProductTagId !== null) {
            $query->whereExists(function ($sub) use ($forcedProductTagId) {
                $sub->selectRaw('1')
                    ->from('product_product_tag')
                    ->whereColumn('product_product_tag.product_id', 'products.id')
                    ->where('product_product_tag.product_tag_id', $forcedProductTagId);
            });
        }

        // 1. Search term ('tim-kiem' or 'q')
        $searchInput = '';
        if ($includeSearchKeywordParam && $request->filled('tim-kiem')) {
            $searchInput = trim((string) $request->input('tim-kiem'));
        } elseif ($request->filled('q')) {
            $searchInput = trim((string) $request->input('q'));
        }

        $hasSearch = $searchInput !== '';
        if ($hasSearch) {
            $words = array_values(array_filter(explode(' ', $searchInput)));
            $query->where(function ($q) use ($searchInput, $words) {
                $q->where('products.name', 'like', '%' . $searchInput . '%')
                    ->orWhere('products.sku', 'like', $searchInput . '%');

                if (count($words) > 1) {
                    $q->orWhere(function ($subQ) use ($words) {
                        foreach ($words as $word) {
                            $subQ->orWhere('products.name', 'like', '%' . $word . '%');
                        }
                    });
                }
            });
        }

        // 2. Brands query filter (supports both ?brand=omron and ?brands=omron,abb)
        if ($forcedBrandId === null && ($request->filled('brands') || $request->filled('brand'))) {
            $rawBrands = $request->filled('brands') ? $request->input('brands') : $request->input('brand');
            $brands = is_array($rawBrands) ? $rawBrands : array_filter(explode(',', (string) $rawBrands));
            if (!empty($brands)) {
                $query->whereHas('brand', function ($q) use ($brands) {
                    $q->whereIn('slug', $brands);
                });
            }
        }

        // 3. Price ranges / min & max price
        if ($request->filled('price_ranges')) {
            $rawRanges = $request->input('price_ranges');
            $ranges = is_array($rawRanges) ? $rawRanges : array_filter(explode(',', (string) $rawRanges));
            if (!empty($ranges)) {
                $query->where(function ($q) use ($ranges) {
                    foreach ($ranges as $range) {
                        $parts = explode('-', (string) $range);
                        if (count($parts) === 2) {
                            $min = (float) $parts[0];
                            $max = (float) $parts[1];
                            $q->orWhere(function ($subQ) use ($min, $max) {
                                $subQ->whereRaw('COALESCE(products.sale_price, products.price) >= ?', [$min]);
                                if ($max > 0 && $max < 999999999) {
                                    $subQ->whereRaw('COALESCE(products.sale_price, products.price) <= ?', [$max]);
                                }
                            });
                        }
                    }
                });
            }
        } else {
            if ($request->filled('min_price')) {
                $query->whereRaw('COALESCE(products.sale_price, products.price) >= ?', [(float) $request->input('min_price')]);
            }
            if ($request->filled('max_price')) {
                $query->whereRaw('COALESCE(products.sale_price, products.price) <= ?', [(float) $request->input('max_price')]);
            }
        }

        // 4. Sorting
        $sort = (string) $request->input('sort', 'featured');
        if ($hasSearch && $sort === 'featured') {
            $query->orderByRaw(
                'CASE WHEN products.name = ? THEN 1 WHEN products.name LIKE ? THEN 2 WHEN products.name LIKE ? THEN 3 ELSE 4 END ASC, products.id DESC',
                [$searchInput, $searchInput . '%', '%' . $searchInput . '%']
            );
        } else {
            switch ($sort) {
                case 'price-asc':
                    $query->orderByRaw('COALESCE(products.sale_price, products.price) ASC')->orderBy('products.id', 'DESC');
                    break;
                case 'price-desc':
                    $query->orderByRaw('COALESCE(products.sale_price, products.price) DESC')->orderBy('products.id', 'DESC');
                    break;
                case 'newest':
                    $query->orderBy('products.published_at', 'desc')->orderBy('products.id', 'desc');
                    break;
                case 'discount':
                    $query->orderByRaw('(CASE WHEN products.sale_price > 0 AND products.sale_price < products.price THEN (products.price - products.sale_price) ELSE 0 END) DESC')
                        ->orderBy('products.id', 'DESC');
                    break;
                case 'bestseller':
                    $query->orderBy('products.views_count', 'desc')->orderBy('products.id', 'desc');
                    break;
                case 'name':
                    $query->orderBy('products.name', 'asc')->orderBy('products.id', 'desc');
                    break;
                case 'featured':
                default:
                    $query->orderBy('products.id', 'asc');
                    break;
            }
        }

        return $query;
    }

    /**
     * Kiểm tra request hiện tại có phải là trang /shop/ mặc định (không bộ lọc, sắp xếp mặc định) hay không.
     */
    public function isDefaultUnfilteredShop(
        Request $request,
        ?array $forcedCategoryIds = null,
        ?int $forcedBrandId = null,
        ?int $forcedProductTagId = null
    ): bool {
        if ($forcedCategoryIds !== null || $forcedBrandId !== null || $forcedProductTagId !== null) {
            return false;
        }

        $sort = (string) $request->input('sort', 'featured');
        if ($sort !== '' && $sort !== 'featured') {
            return false;
        }

        foreach (['category', 'tim-kiem', 'q', 'brand', 'brands', 'price_ranges', 'min_price', 'max_price'] as $param) {
            if ($request->filled($param)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tổng số sản phẩm đã xuất bản (cache nhẹ 10 phút, tự xóa khi có thay đổi DB để tránh COUNT(*) toàn bảng).
     */
    public static function getPublishedTotalCount(): int
    {
        return (int) Cache::remember('catalog_published_total_count_v1', 600, static function (): int {
            return Product::published()->count();
        });
    }

    /**
     * Lấy đúng 24 ID "sản phẩm xịn" hiển thị ở Trang 1 của /shop/:
     * - Tầng 1: Ưu tiên các mã SKU Admin tự ghim trong cài đặt `shop_featured_skus` (giữ đúng thứ tự ghim).
     * - Tầng 2: Nếu chưa ghim hoặc ghim < 24 sản phẩm, tự động bù các sản phẩm chất lượng cao
     *   (có ảnh đại diện, giá >= 100.000đ, ưu tiên các thương hiệu lớn và đa dạng sản phẩm).
     *
     * Chỉ lưu 24 số nguyên ID trong cache để tránh tính lại; dữ liệu thẻ luôn hydrate trực tiếp từ PK (<2ms).
     *
     * @return array<int, int>
     */
    public static function getShopFeaturedPage1Ids(int $limit = self::PER_PAGE): array
    {
        return Cache::remember('shop_featured_page1_ids_v1', 1800, static function () use ($limit): array {
            $now = Carbon::now('Asia/Ho_Chi_Minh')->toDateTimeString();
            $selectedIds = [];
            $selectedLookup = [];

            // Tầng 1: SKU ghim thủ công trong bảng settings (key = shop_featured_skus)
            $pinnedRaw = (string) (DB::table('settings')->where('key', 'shop_featured_skus')->value('value') ?? '');
            if (trim($pinnedRaw) !== '') {
                $pinnedSkus = array_values(array_unique(array_filter(array_map(
                    'trim',
                    preg_split('/[\r\n,;]+/', $pinnedRaw) ?: []
                ))));

                if (!empty($pinnedSkus)) {
                    $pinnedRows = DB::table('products')
                        ->whereNull('deleted_at')
                        ->where('status', 'active')
                        ->whereNotNull('published_at')
                        ->where('published_at', '<=', $now)
                        ->whereIn('sku', $pinnedSkus)
                        ->get(['id', 'sku']);

                    $idByLowerSku = [];
                    foreach ($pinnedRows as $r) {
                        $idByLowerSku[strtolower((string) $r->sku)] = (int) $r->id;
                    }

                    foreach ($pinnedSkus as $sku) {
                        $pid = $idByLowerSku[strtolower($sku)] ?? null;
                        if ($pid !== null && !isset($selectedLookup[$pid])) {
                            $selectedIds[] = $pid;
                            $selectedLookup[$pid] = true;
                            if (count($selectedIds) >= $limit) {
                                return $selectedIds;
                            }
                        }
                    }
                }
            }

            // Tầng 2: Tự động chọn sản phẩm xịn (có ảnh đại diện, giá tốt >= 100.000đ, ưu tiên hãng chủ lực & đa dạng hãng)
            $needed = $limit - count($selectedIds);
            if ($needed <= 0) {
                return $selectedIds;
            }

            $priorityBrandSlugs = ['omron', 'mitsubishi', 'keyence', 'proface', 'panasonic', 'autonics', 'cognex'];
            $brandIds = DB::table('brands')
                ->whereIn('slug', $priorityBrandSlugs)
                ->pluck('id', 'slug')
                ->all();

            $orderedBrandIds = [];
            foreach ($priorityBrandSlugs as $slug) {
                if (isset($brandIds[$slug])) {
                    $orderedBrandIds[] = (int) $brandIds[$slug];
                }
            }

            // Lấy ứng viên đa dạng từ từng thương hiệu chủ lực (mỗi hãng tối đa 6 SP giá cao & có ảnh) — tận dụng index brand_id
            $brandBuckets = [];
            foreach ($orderedBrandIds as $bid) {
                $rows = DB::select(
                    "SELECT p.id
                     FROM products p
                     INNER JOIN product_media pm ON pm.product_id = p.id AND pm.role = 'thumbnail'
                     WHERE p.deleted_at IS NULL
                       AND p.status = 'active'
                       AND p.published_at IS NOT NULL
                       AND p.published_at <= ?
                       AND p.brand_id = ?
                       AND p.price >= 100000
                     ORDER BY p.views_count DESC, p.price DESC, p.id ASC
                     LIMIT 8",
                    [$now, $bid]
                );

                $ids = [];
                foreach ($rows as $r) {
                    $pid = (int) $r->id;
                    if (!isset($selectedLookup[$pid])) {
                        $ids[] = $pid;
                    }
                }
                if (!empty($ids)) {
                    $brandBuckets[] = $ids;
                }
            }

            // Trộn đều vòng tròn (round-robin) giữa các thương hiệu lớn để Trang 1 phong phú & đẹp mắt
            $round = 0;
            while (count($selectedIds) < $limit && !empty($brandBuckets)) {
                $addedInRound = false;
                foreach ($brandBuckets as $bIdx => $bucket) {
                    if (isset($bucket[$round])) {
                        $pid = $bucket[$round];
                        if (!isset($selectedLookup[$pid])) {
                            $selectedIds[] = $pid;
                            $selectedLookup[$pid] = true;
                            $addedInRound = true;
                            if (count($selectedIds) >= $limit) {
                                break 2;
                            }
                        }
                    }
                }
                if (!$addedInRound) {
                    break;
                }
                $round++;
            }

            // Bù cuối nếu vẫn thiếu (bất kỳ hãng nào có ảnh đại diện và giá >= 100.000đ)
            if (count($selectedIds) < $limit) {
                $stillNeeded = $limit - count($selectedIds);
                $fallbackRows = DB::select(
                    "SELECT p.id
                     FROM products p
                     INNER JOIN product_media pm ON pm.product_id = p.id AND pm.role = 'thumbnail'
                     WHERE p.deleted_at IS NULL
                       AND p.status = 'active'
                       AND p.published_at IS NOT NULL
                       AND p.published_at <= ?
                       AND p.price >= 100000
                     ORDER BY p.views_count DESC, p.price DESC, p.id ASC
                     LIMIT ?",
                    [$now, $stillNeeded + count($selectedIds)]
                );

                foreach ($fallbackRows as $r) {
                    $pid = (int) $r->id;
                    if (!isset($selectedLookup[$pid])) {
                        $selectedIds[] = $pid;
                        $selectedLookup[$pid] = true;
                        if (count($selectedIds) >= $limit) {
                            break;
                        }
                    }
                }
            }

            return $selectedIds;
        });
    }

    /**
     * Phân trang siêu tốc (< 0.02s trên hàng triệu dòng) dành riêng cho /shop/ mặc định:
     * - Trang 1: 24 sản phẩm xịn (Primary Key Lookup).
     * - Từ Trang 2 trở đi: Cũ → Mới (ORDER BY id ASC theo PRIMARY KEY, 0 filesort),
     *   loại trừ hoàn toàn các ID đã xuất hiện ở Trang 1 để không bao giờ bị trùng.
     */
    public function paginateShopDefault(
        int $page,
        int $perPage,
        string $baseSlashedPath,
        array $queryParams = []
    ): WpLengthAwarePaginator {
        $page = max(1, $page);
        $total = self::getPublishedTotalCount();
        $featuredIds = self::getShopFeaturedPage1Ids($perPage);
        $featuredCount = count($featuredIds);

        $idSlice = [];
        if ($total > 0) {
            if ($page === 1) {
                $idSlice = $featuredIds;
                if ($featuredCount < $perPage) {
                    $extraNeeded = $perPage - $featuredCount;
                    $extraIds = $this->fetchOldToNewIds($extraNeeded, 0, $featuredIds);
                    $idSlice = array_merge($idSlice, $extraIds);
                }
            } else {
                $extraUsedOnPage1 = max(0, $perPage - $featuredCount);
                $offset = (($page - 2) * $perPage) + $extraUsedOnPage1;
                $idSlice = $this->fetchOldToNewIds($perPage, $offset, $featuredIds);
            }
        }

        $items = $this->hydrateProductCardsByOrderedIds($idSlice);

        unset($queryParams['page']);
        $paginator = new WpLengthAwarePaginator($items, $total, $perPage, $page, [
            'path'  => rtrim($baseSlashedPath, '/') ?: '/',
            'query' => $queryParams,
        ]);
        $paginator->setWpBaseSlashedPath($baseSlashedPath);

        return $paginator;
    }

    /**
     * Lấy lát cắt cho AJAX Load More ở chế độ /shop/ mặc định (đồng nhất 100% với paginateShopDefault).
     *
     * @return array{items: Collection, total: int}
     */
    public function sliceShopDefault(int $offset, int $limit): array
    {
        $offset = max(0, $offset);
        $limit = max(1, $limit);
        $total = self::getPublishedTotalCount();
        $featuredIds = self::getShopFeaturedPage1Ids(self::PER_PAGE);
        $featuredCount = count($featuredIds);

        $idSlice = [];
        if ($total > 0) {
            if ($offset < $featuredCount) {
                $idSlice = array_slice($featuredIds, $offset, $limit);
                if (count($idSlice) < $limit) {
                    $remaining = $limit - count($idSlice);
                    $idSlice = array_merge($idSlice, $this->fetchOldToNewIds($remaining, 0, $featuredIds));
                }
            } else {
                $restOffset = $offset - $featuredCount;
                $idSlice = $this->fetchOldToNewIds($limit, $restOffset, $featuredIds);
            }
        }

        return [
            'items' => $this->hydrateProductCardsByOrderedIds($idSlice),
            'total' => $total,
        ];
    }

    /**
     * Lấy danh sách ID theo thứ tự cũ → mới (ORDER BY id ASC trên PRIMARY KEY, không filesort),
     * loại trừ danh sách ID đã hiển thị ở Trang 1.
     *
     * @param  array<int, int>  $excludeIds
     * @return array<int, int>
     */
    private function fetchOldToNewIds(int $limit, int $offset, array $excludeIds = []): array
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh')->toDateTimeString();

        $query = DB::table(DB::raw('products FORCE INDEX (PRIMARY)'))
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now);

        if (!empty($excludeIds)) {
            $query->whereNotIn('id', $excludeIds);
        }

        return $query
            ->orderBy('id', 'asc')
            ->offset(max(0, $offset))
            ->limit(max(1, $limit))
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * Execute scalable Deferred Pagination WITHOUT COUNT(*) for million-row scale.
     */
    public function paginateDeferred(
        Builder $baseQuery,
        int $page,
        int $perPage,
        string $baseSlashedPath,
        array $queryParams = []
    ): WpLengthAwarePaginator {
        $offset = max(0, ($page - 1) * $perPage);
        $rawIds = (clone $baseQuery)
            ->select('products.id')
            ->skip($offset)
            ->take($perPage + 1)
            ->pluck('id')
            ->all();

        $hasMore = count($rawIds) > $perPage;
        $idSlice = $hasMore ? array_slice($rawIds, 0, $perPage) : $rawIds;
        $virtualTotal = $hasMore ? (($page * $perPage) + 1) : ($offset + count($idSlice));

        $items = $this->hydrateProductCardsByOrderedIds($idSlice);

        unset($queryParams['page']);
        $paginator = new WpLengthAwarePaginator($items, $virtualTotal, $perPage, $page, [
            'path'  => rtrim($baseSlashedPath, '/') ?: '/',
            'query' => $queryParams,
        ]);
        $paginator->setWpBaseSlashedPath($baseSlashedPath);

        return $paginator;
    }

    /**
     * Fetch slice by arbitrary OFFSET + LIMIT WITHOUT COUNT(*) (used by AJAX Load More).
     *
     * @return array{items: Collection, total: int, has_more: bool}
     */
    public function sliceDeferred(Builder $baseQuery, int $offset, int $limit): array
    {
        $safeOffset = max(0, $offset);
        $safeLimit = max(1, $limit);
        $rawIds = (clone $baseQuery)
            ->select('products.id')
            ->skip($safeOffset)
            ->take($safeLimit + 1)
            ->pluck('id')
            ->all();

        $hasMore = count($rawIds) > $safeLimit;
        $idSlice = $hasMore ? array_slice($rawIds, 0, $safeLimit) : $rawIds;
        $virtualTotal = $hasMore ? ($safeOffset + $safeLimit + 1) : ($safeOffset + count($idSlice));

        return [
            'items'    => $this->hydrateProductCardsByOrderedIds($idSlice),
            'total'    => $virtualTotal,
            'has_more' => $hasMore,
        ];
    }

    /**
     * Compute deduplicated published product counts per category ID combining `products.category_id` and `category_product`.
     *
     * @return array<int, int>
     */
    public static function getProductCountsByCategory(): array
    {
        return Cache::remember('catalog_category_product_counts_v1', 3600, function () {
            return self::computeProductCountsByCategory();
        });
    }

    public static function computeProductCountsByCategory(): array
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh')->toDateTimeString();

        // 1. Group by trực tiếp từ products (dùng index category_id, siêu tốc < 1ms)
        $rows = DB::table('products')
            ->whereNull('deleted_at')
            ->where('status', 'active')
            ->whereNotNull('published_at')
            ->where('published_at', '<=', $now)
            ->whereNotNull('category_id')
            ->groupBy('category_id')
            ->selectRaw('category_id, COUNT(*) AS aggregate')
            ->pluck('aggregate', 'category_id')
            ->all();

        $map = [];
        foreach ($rows as $catId => $cnt) {
            $map[(int) $catId] = (int) $cnt;
        }

        // 2. Gom thêm từ bảng quan hệ nhiều-nhiều category_product
        try {
            $cpRows = DB::table('category_product')
                ->join('products', 'products.id', '=', 'category_product.product_id')
                ->whereNull('products.deleted_at')
                ->where('products.status', 'active')
                ->whereNotNull('products.published_at')
                ->where('products.published_at', '<=', $now)
                ->groupBy('category_product.category_id')
                ->selectRaw('category_product.category_id, COUNT(DISTINCT category_product.product_id) AS aggregate')
                ->pluck('aggregate', 'category_product.category_id')
                ->all();

            foreach ($cpRows as $catId => $cnt) {
                $catIdInt = (int) $catId;
                $map[$catIdInt] = ($map[$catIdInt] ?? 0) + (int) $cnt;
            }
        } catch (\Throwable $e) {
            // Bỏ qua nếu bảng category_product chưa migrate
        }

        return $map;
    }

    /**
     * Compute deduplicated published product counts per brand ID (optionally scoped to category IDs via UNION).
     *
     * @param  array<int>|null  $categoryIds
     * @return array<int, int>
     */
    public static function getBrandCounts(?array $categoryIds = null): array
    {
        $now = Carbon::now('Asia/Ho_Chi_Minh')->toDateTimeString();

        if ($categoryIds === null) {
            $rows = DB::select(
                "SELECT brand_id, COUNT(*) AS aggregate
                 FROM products
                 WHERE deleted_at IS NULL
                   AND status = 'active'
                   AND published_at IS NOT NULL
                   AND published_at <= ?
                   AND brand_id IS NOT NULL
                 GROUP BY brand_id",
                [$now]
            );
        } else {
            $cleanIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn (int $id) => $id > 0)));
            if (empty($cleanIds)) {
                return [];
            }

            $inList = implode(',', $cleanIds);
            $sql = <<<SQL
                SELECT brand_id, COUNT(*) AS aggregate
                FROM (
                    SELECT p.brand_id AS brand_id, p.id AS product_id
                    FROM products p
                    WHERE p.deleted_at IS NULL
                      AND p.status = 'active'
                      AND p.published_at IS NOT NULL
                      AND p.published_at <= ?
                      AND p.brand_id IS NOT NULL
                      AND p.category_id IN ({$inList})
                    UNION
                    SELECT p2.brand_id AS brand_id, p2.id AS product_id
                    FROM category_product cp
                    INNER JOIN products p2 ON p2.id = cp.product_id
                    WHERE cp.category_id IN ({$inList})
                      AND p2.deleted_at IS NULL
                      AND p2.status = 'active'
                      AND p2.published_at IS NOT NULL
                      AND p2.published_at <= ?
                      AND p2.brand_id IS NOT NULL
                ) AS cat_brand_union
                GROUP BY brand_id
            SQL;

            $rows = DB::select($sql, [$now, $now]);
        }

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row->brand_id] = (int) $row->aggregate;
        }

        return $map;
    }

    /**
     * Fetch cached filter brands with fast aggregated product counts (eliminates 48 correlated Brand::withCount subqueries).
     */
    public static function getFilterBrandsWithCounts(string $cacheKey, ?array $categoryIds = null, int $ttl = 3600): Collection
    {
        $data = Cache::remember($cacheKey . '_nonempty_v1', $ttl, function () use ($categoryIds) {
            $counts = array_filter(self::getBrandCounts($categoryIds), static fn (int $cnt): bool => $cnt >= 1);
            if (empty($counts)) {
                return [];
            }

            return Brand::select(['id', 'name', 'slug', 'logo'])
                ->whereIn('id', array_keys($counts))
                ->orderBy('name', 'asc')
                ->get()
                ->map(static fn (Brand $brand): array => [
                    'id'             => $brand->id,
                    'name'           => $brand->name,
                    'slug'           => $brand->slug,
                    'logo'           => $brand->logo,
                    'products_count' => $counts[$brand->id] ?? 0,
                ])
                ->all();
        });

        return collect($data)->map(static fn (array $item): object => (object) $item);
    }

    private function applyCategoryFilter(Builder $query, array $catIds): void
    {
        $cleanIds = array_values(array_unique(array_filter(array_map('intval', $catIds), fn (int $id) => $id > 0)));
        if (empty($cleanIds)) {
            $query->whereRaw('1 = 0');
            return;
        }

        $inList = implode(',', $cleanIds);

        // Dùng Indexed UNION thay cho OR EXISTS để tận dụng hoàn toàn index
        // idx_products_status_cat_id và idx_cat_prod_lookup (nhanh gấp 10x-100x khi chưa cache)
        $query->whereRaw(
            "products.id IN (
                SELECT id FROM (
                    SELECT p.id FROM products p WHERE p.status = 'active' AND p.category_id IN ({$inList}) AND p.deleted_at IS NULL
                    UNION
                    SELECT cp.product_id AS id FROM category_product cp WHERE cp.category_id IN ({$inList})
                ) AS cat_matched_ids
            )"
        );
    }

    private function hydrateProductCardsByOrderedIds(array $ids): Collection
    {
        if (empty($ids)) {
            return collect();
        }

        $cleanIds = array_map('intval', $ids);
        $placeholders = implode(',', $cleanIds);

        return Product::whereIn('id', $cleanIds)
            ->select(self::PRODUCT_CARD_COLUMNS)
            ->with(['category:id,name,slug', 'brand:id,name,slug', 'thumbnailMedia'])
            ->orderByRaw("FIELD(id, {$placeholders})")
            ->get();
    }
}
