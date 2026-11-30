<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Services\Catalog\ProductCatalogService;
use App\Support\WpLengthAwarePaginator;
use App\Support\WpUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CategoryController extends Controller
{
    public function __construct(
        private readonly ProductCatalogService $catalogService
    ) {
    }

    public function show(Request $request, $slug, int $page = 1)
    {
        $category = Category::where('type', 'product')
            ->where('slug', $slug)
            ->first()
            ?? Category::where('slug', $slug)->firstOrFail();

        $allCatIds = $category->getAllChildrenIds();
        $page = max(1, $page);

        // Kiểm tra xem người dùng có truyền filter/search/sort không (trước khi merge 'category')
        $isDefaultCategoryView = empty(array_diff_key($request->query(), ['page' => true, 'category' => true]));

        // Preserve request context for client-side category.js filters without clobbering user params
        $request->merge(['category' => $category->slug]);

        // Đọc sidebar dùng chung từ 1 cache key duy nhất (0 query DB khi warm)
        $sidebarBundle = ProductCatalogService::getShopSidebarBundle();
        $parentCategories = collect($sidebarBundle['parent_categories'] ?? [])->map(fn ($item) => (object) $item);
        $maxPrice = $sidebarBundle['max_price'] ?? 0;
        $priceBrackets = $sidebarBundle['price_brackets'] ?? [];

        $ver = ProductCatalogService::getCacheVersion();

        if ($isDefaultCategoryView) {
            // Gom toàn bộ dữ liệu trang danh mục (breadcrumbs + brands + danh sách sản phẩm trang hiện tại)
            // vào 1 cache key mảng thuần duy nhất -> Cold load chỉ 1 lần ghi cache, Warm load 0 query sản phẩm/media/brand!
            $catPageKey = "catalog_cat_page_v{$ver}:{$category->id}:p{$page}";
            $catPayload = Cache::remember($catPageKey, 3600, function () use ($request, $category, $allCatIds, $page) {
                // 1. Breadcrumbs
                $bcList = [];
                $cursor = $category;
                $visited = [];
                while ($cursor && !isset($visited[$cursor->id])) {
                    $visited[$cursor->id] = true;
                    array_unshift($bcList, [
                        'id'   => $cursor->id,
                        'name' => $cursor->name,
                        'slug' => $cursor->slug,
                    ]);
                    $cursor = $cursor->parent_id ? Category::select(['id', 'name', 'slug', 'parent_id'])->find($cursor->parent_id) : null;
                }

                // 2. Brands trong danh mục bằng EXISTS (... LIMIT 1) -> chịu tải hàng triệu sản phẩm
                $brandsArr = ProductCatalogService::getActiveBrandsFast($allCatIds);

                // 3. Sản phẩm trang hiện tại KHÔNG dùng COUNT(*) (chỉ lấy LIMIT 25 IDs -> siêu tốc)
                $baseQuery = $this->catalogService->buildQuery(
                    $request,
                    forcedCategoryIds: $allCatIds,
                    includeSearchKeywordParam: true
                );

                $offset = max(0, ($page - 1) * ProductCatalogService::PER_PAGE);
                $rawIds = (clone $baseQuery)
                    ->select('products.id')
                    ->skip($offset)
                    ->take(ProductCatalogService::PER_PAGE + 1)
                    ->pluck('id')
                    ->all();

                $hasMore = count($rawIds) > ProductCatalogService::PER_PAGE;
                $idSlice = $hasMore ? array_slice($rawIds, 0, ProductCatalogService::PER_PAGE) : $rawIds;
                $virtualTotal = $hasMore
                    ? (($page * ProductCatalogService::PER_PAGE) + 1)
                    : ($offset + count($idSlice));

                $models = !empty($idSlice)
                    ? Product::whereIn('id', array_map('intval', $idSlice))
                        ->select(ProductCatalogService::PRODUCT_CARD_COLUMNS)
                        ->with(['category:id,name,slug', 'brand:id,name,slug', 'thumbnailMedia'])
                        ->orderByRaw('FIELD(id, ' . implode(',', array_map('intval', $idSlice)) . ')')
                        ->get()
                    : collect();

                return [
                    'breadcrumbs' => $bcList,
                    'brands'      => $brandsArr,
                    'total'       => $virtualTotal,
                    'has_more'    => $hasMore,
                    'items'       => ProductCatalogService::serializeProductCards($models),
                ];
            });

            $breadcrumbs = array_map(fn ($b) => (object) $b, $catPayload['breadcrumbs'] ?? []);
            $brands = collect($catPayload['brands'] ?? [])->map(fn ($b) => (object) $b);
            $items = ProductCatalogService::deserializeProductCards($catPayload['items'] ?? []);

            $queryParams = $request->query();
            unset($queryParams['page']);
            $products = new WpLengthAwarePaginator(
                $items,
                (int) ($catPayload['total'] ?? 0),
                ProductCatalogService::PER_PAGE,
                $page,
                [
                    'path'  => "/{$category->slug}",
                    'query' => $queryParams,
                ]
            );
            $products->setWpBaseSlashedPath("/{$category->slug}/");
        } else {
            // Trường hợp có lọc / tìm kiếm / sắp xếp
            $brandsArr = Cache::remember("category_brands_fast_v{$ver}_{$category->id}", 3600, function () use ($allCatIds) {
                return ProductCatalogService::getActiveBrandsFast($allCatIds);
            });
            $brands = collect($brandsArr)->map(fn ($b) => (object) $b);

            $baseQuery = $this->catalogService->buildQuery(
                $request,
                forcedCategoryIds: $allCatIds,
                includeSearchKeywordParam: true
            );

            $products = $this->catalogService->paginateDeferred(
                $baseQuery,
                $page,
                ProductCatalogService::PER_PAGE,
                "/{$category->slug}/",
                $request->query()
            );

            $breadcrumbs = [];
            $cursor = $category;
            $visited = [];
            while ($cursor && !isset($visited[$cursor->id])) {
                $visited[$cursor->id] = true;
                array_unshift($breadcrumbs, $cursor);
                $cursor = $cursor->parent_id ? Category::select(['id', 'name', 'slug', 'parent_id'])->find($cursor->parent_id) : null;
            }
        }

        if ($page > 1 && $products->isEmpty()) {
            abort(404);
        }

        $totalProducts = $products->total();
        $lastPage = max(1, $products->lastPage());
        $baseTitle = $category->meta_title ?: ($category->name . ' - Hải Phòng Tech');
        $paginationLinks = WpUrl::paginationLinks(
            $page,
            $products->hasMorePages(),
            static fn (int $p): string => WpUrl::categoryUrl($category->slug, $p)
        );

        $seoCategory = [
            'title'       => $page > 1 ? "{$category->name} - Trang {$page} trên {$lastPage} - Hải Phòng Tech" : $baseTitle,
            'description' => $category->meta_description ?: (!empty($category->content) ? \Illuminate\Support\Str::limit(strip_tags($category->content), 160) : (!empty($category->description) ? \Illuminate\Support\Str::limit(strip_tags($category->description), 160) : '')),
            'robots'      => $page > 1 ? 'noindex, follow' : ($category->meta_robots ?: 'follow, index, max-snippet:-1, max-video-preview:-1, max-image-preview:large'),
            'canonical'   => $paginationLinks['canonical'],
            'prev_url'    => $paginationLinks['prev'],
            'next_url'    => $paginationLinks['next'],
            'current_url' => $paginationLinks['canonical'],
            'schema_json' => $page > 1 ? null : WpUrl::adaptSchemaJson($category->schema_json),
        ];

        $viewedProductIds = session()->get('viewed_products', []);
        $viewedProducts = [];
        if (!empty($viewedProductIds)) {
            $placeholders = implode(',', array_fill(0, count($viewedProductIds), '?'));
            $viewedProducts = Product::published()
                ->select(ShopController::PRODUCT_CARD_COLUMNS)
                ->with(['category:id,name,slug', 'brand:id,name,slug', 'thumbnailMedia'])
                ->whereIn('id', $viewedProductIds)
                ->orderByRaw("FIELD(id, {$placeholders})", array_map('intval', $viewedProductIds))
                ->take(8)
                ->get();
        }

        $response = response()->view('clients.pages.categories.show', compact(
            'category',
            'breadcrumbs',
            'seoCategory',
            'parentCategories',
            'brands',
            'products',
            'totalProducts',
            'maxPrice',
            'priceBrackets',
            'viewedProducts'
        ));

        if ($isDefaultCategoryView) {
            $response->header('Cache-Control', 'public, max-age=120, stale-while-revalidate=600');
        }

        return $response;
    }
}
