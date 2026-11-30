<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductTag;
use App\Services\Catalog\ProductCatalogService;
use App\Support\WpUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

class ShopController extends Controller
{
    public const PRODUCT_CARD_COLUMNS = ProductCatalogService::PRODUCT_CARD_COLUMNS;

    public function __construct(
        private readonly ProductCatalogService $catalogService
    ) {
    }

    /**
     * Lấy danh sách danh mục cha bên Sidebar kèm số lượng sản phẩm (từ bundle cache duy nhất)
     */
    public static function getSidebarCategories()
    {
        $bundle = ProductCatalogService::getShopSidebarBundle();
        return collect($bundle['parent_categories'] ?? [])->map(fn ($item) => (object) $item);
    }

    /**
     * Lấy danh sách thương hiệu kèm số lượng sản phẩm (từ bundle cache duy nhất)
     */
    public static function getFilterBrands()
    {
        $bundle = ProductCatalogService::getShopSidebarBundle();
        return collect($bundle['brands'] ?? [])->map(fn ($item) => (object) $item);
    }

    /**
     * Lấy mức giá cao nhất của sản phẩm (từ bundle cache duy nhất)
     */
    public static function getMaxPrice()
    {
        $bundle = ProductCatalogService::getShopSidebarBundle();
        return $bundle['max_price'] ?? 0;
    }

    public function countProducts(Request $request)
    {
        $query = $this->catalogService->buildQuery($request);
        $count = $query->count('products.id');
        return response()->json(['count' => $count]);
    }

    /**
     * API gợi ý tìm kiếm nhanh trên thanh header (chỉ tìm từ 3 ký tự trở lên).
     */
    public function suggestProducts(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q, 'UTF-8') < 3) {
            return response()->json([
                'query' => $q,
                'items' => [],
                'view_all_url' => '/shop/',
            ]);
        }

        $escaped = addcslashes($q, '%_\\');
        $prefixLike = $escaped . '%';
        $containsLike = '%' . $escaped . '%';

        $products = Product::published()
            ->select(['id', 'name', 'slug', 'sku', 'price', 'sale_price'])
            ->with('thumbnailMedia')
            ->where(function ($sub) use ($prefixLike, $containsLike) {
                $sub->where('sku', 'like', $prefixLike)
                    ->orWhere('name', 'like', $containsLike)
                    ->orWhere('sku', 'like', $containsLike);
            })
            ->orderByRaw(
                'CASE WHEN sku = ? THEN 1 WHEN sku LIKE ? THEN 2 WHEN name LIKE ? THEN 3 ELSE 4 END ASC, id DESC',
                [$q, $prefixLike, $prefixLike]
            )
            ->take(8)
            ->get();

        $fallbackThumb = asset('storage/clients/imgs/products/no-image.png');

        $items = $products->map(static function (Product $p) use ($fallbackThumb): array {
            $hasSale = $p->sale_price && $p->sale_price > 0 && $p->sale_price < $p->price;
            $effectivePrice = $hasSale ? (float) $p->sale_price : (float) ($p->price ?? 0);

            return [
                'id' => $p->id,
                'name' => $p->name,
                'sku' => (string) ($p->sku ?? ''),
                'url' => WpUrl::productUrl($p->slug),
                'thumbnail' => $p->thumbnailMedia->first()?->url ?? $fallbackThumb,
                'price_formatted' => $effectivePrice > 0 ? number_format($effectivePrice, 0, ',', '.') . ' VNĐ' : 'Liên hệ báo giá',
                'old_price_formatted' => $hasSale ? number_format((float) $p->price, 0, ',', '.') . ' VNĐ' : null,
            ];
        })->values()->all();

        return response()->json([
            'query' => $q,
            'items' => $items,
            'view_all_url' => '/shop?q=' . urlencode($q),
        ]);
    }

    public function index(
        Request $request,
        int $page = 1,
        ?Brand $activeBrand = null,
        ?ProductTag $activeProductTag = null
    ) {
        $bundle = ProductCatalogService::getShopSidebarBundle();
        $parentCategories = collect($bundle['parent_categories'] ?? [])->map(fn ($item) => (object) $item);
        $brands = collect($bundle['brands'] ?? [])->map(fn ($item) => (object) $item);
        $maxPrice = $bundle['max_price'] ?? 0;
        $priceBrackets = $bundle['price_brackets'] ?? [];

        $forcedBrandId = $activeBrand?->id;
        $forcedTagId = $activeProductTag?->id;

        if ($activeBrand) {
            $basePath = "/{$activeBrand->slug}/";
            $scopeKey = "brand_{$activeBrand->id}";
        } elseif ($activeProductTag) {
            $basePath = "/tag-san-pham/{$activeProductTag->slug}/";
            $scopeKey = "tag_{$activeProductTag->id}";
        } else {
            $basePath = '/shop/';
            $scopeKey = 'shop';
        }

        $isDefaultArchive = empty(array_diff_key($request->query(), ['page' => true]));

        if ($this->catalogService->isDefaultUnfilteredShop($request, null, $forcedBrandId, $forcedTagId)) {
            $products = $this->catalogService->paginateShopDefault(
                max(1, $page),
                ProductCatalogService::PER_PAGE,
                $basePath,
                $request->query()
            );
        } else {
            $baseQuery = $this->catalogService->buildQuery(
                $request,
                forcedCategoryIds: null,
                forcedBrandId: $forcedBrandId,
                forcedProductTagId: $forcedTagId
            );

            $products = $isDefaultArchive
                ? $this->catalogService->paginateCachedArchive(
                    $scopeKey,
                    $baseQuery,
                    max(1, $page),
                    ProductCatalogService::PER_PAGE,
                    $basePath,
                    $request->query()
                )
                : $this->catalogService->paginateDeferred(
                    $baseQuery,
                    max(1, $page),
                    ProductCatalogService::PER_PAGE,
                    $basePath,
                    $request->query()
                );
        }

        if ($page > 1 && $products->isEmpty()) {
            abort(404);
        }

        $totalProducts = $products->total();
        $seoArchive = $this->buildArchiveSeo($page, max(1, $products->lastPage()), $products->hasMorePages(), $activeBrand, $activeProductTag);

        $viewedProductIds = session()->get('viewed_products', []);
        $viewedProducts = [];
        if (!empty($viewedProductIds)) {
            $placeholders = implode(',', array_fill(0, count($viewedProductIds), '?'));
            $viewedProducts = Product::published()
                ->select(self::PRODUCT_CARD_COLUMNS)
                ->with(['category:id,name,slug', 'brand:id,name,slug', 'thumbnailMedia'])
                ->whereIn('id', $viewedProductIds)
                ->orderByRaw("FIELD(id, {$placeholders})", array_map('intval', $viewedProductIds))
                ->take(8)
                ->get();
        }

        $response = response()->view('clients.pages.shop.index', compact(
            'parentCategories',
            'brands',
            'products',
            'totalProducts',
            'maxPrice',
            'priceBrackets',
            'viewedProducts',
            'activeBrand',
            'activeProductTag',
            'seoArchive'
        ));

        if ($isDefaultArchive) {
            $response->header('Cache-Control', 'public, max-age=120, stale-while-revalidate=600');
        }

        return $response;
    }

    public function loadMore(Request $request)
    {
        $offset = (int) $request->input('offset', 0);
        $limit = $offset === 0 ? ProductCatalogService::PER_PAGE : 8;

        if ($this->catalogService->isDefaultUnfilteredShop($request)) {
            $slice = $this->catalogService->sliceShopDefault($offset, $limit);
        } else {
            $baseQuery = $this->catalogService->buildQuery($request);
            $slice = $this->catalogService->sliceDeferred($baseQuery, $offset, $limit);
        }
        $products = $slice['items'];

        $html = '';
        foreach ($products as $product) {
            $html .= view('clients.pages.shop.partials.product_card', compact('product'))->render();
        }

        $paginationHtml = '';
        if ($offset === 0) {
            $catSlug = trim((string) $request->input('category', ''), '/');
            $basePath = $catSlug !== '' ? "/{$catSlug}/" : '/shop/';

            $pagQuery = [];
            if ($request->filled('tim-kiem')) {
                $pagQuery['tim-kiem'] = $request->input('tim-kiem');
            } elseif ($request->filled('q')) {
                $pagQuery['q'] = $request->input('q');
            }
            $rawBrand = $request->filled('brand') ? $request->input('brand') : $request->input('brands');
            if (!empty($rawBrand)) {
                $pagQuery['brand'] = is_array($rawBrand) ? implode(',', $rawBrand) : (string) $rawBrand;
            }
            if ($request->filled('price_ranges')) {
                $rawPr = $request->input('price_ranges');
                $pagQuery['price_ranges'] = is_array($rawPr) ? implode(',', $rawPr) : (string) $rawPr;
            }
            $sortVal = (string) $request->input('sort', 'featured');
            if ($sortVal !== '' && $sortVal !== 'featured') {
                $pagQuery['sort'] = $sortVal;
            }

            $paginator = new \App\Support\WpLengthAwarePaginator(
                $products,
                $slice['total'],
                ProductCatalogService::PER_PAGE,
                1,
                [
                    'path'  => rtrim($basePath, '/'),
                    'query' => $pagQuery,
                ]
            );
            $paginator->setWpBaseSlashedPath($basePath);
            if ($paginator->hasPages()) {
                $paginationHtml = view('clients.components.pagination', ['paginator' => $paginator])->render();
            }
        }

        return response()->json([
            'html'            => $html,
            'pagination_html' => $paginationHtml,
            'count'           => $products->count(),
            'total'           => $slice['total'],
        ]);
    }

    public function brands()
    {
        $brandsData = Cache::remember('all_brands_page', 3600, function () {
            return Brand::select(['id', 'name', 'slug', 'logo'])
                ->withCount(['products' => fn($q) => $q->published()])
                ->orderBy('name')
                ->get()
                ->toArray();
        });
        $brands = collect($brandsData)->map(fn($item) => (object) $item);

        return view('clients.pages.brands.index', compact('brands'));
    }

    public function cart()
    {
        $cartItems = session('cart_items', []);
        return view('clients.pages.cart.index', compact('cartItems'));
    }

    public function addCart(Request $request)
    {
        $productId = (int) $request->input('product_id', 0);
        $productSlug = trim((string) $request->input('product_slug', ''));
        $productName = trim((string) $request->input('product_name', ''));
        $quantity = max(1, min(1000, (int) $request->input('quantity', 1)));

        $product = null;
        if ($productId > 0) {
            $product = Product::published()->with('thumbnailMedia')->find($productId);
        }
        if (!$product && $productSlug !== '') {
            $product = Product::published()->with('thumbnailMedia')->where('slug', $productSlug)->first();
        }
        if (!$product && $productName !== '') {
            $product = Product::published()->with('thumbnailMedia')->where('name', $productName)->first();
        }

        if (!$product) {
            return response()->json([
                'success' => false,
                'message' => 'Không tìm thấy sản phẩm để thêm vào giỏ hàng.',
            ], 404);
        }

        $cartItems = session('cart_items', []);
        $effectivePrice = (float) ($product->sale_price > 0 ? $product->sale_price : ($product->price ?? 0));

        if (isset($cartItems[$product->id])) {
            $cartItems[$product->id]['quantity'] = min(1000, $cartItems[$product->id]['quantity'] + $quantity);
            $cartItems[$product->id]['price'] = $effectivePrice;
            $cartItems[$product->id]['sku'] = $product->sku ?? ($cartItems[$product->id]['sku'] ?? '');
        } else {
            $cartItems[$product->id] = [
                'id'            => $product->id,
                'name'          => $product->name,
                'sku'           => $product->sku ?? '',
                'slug'          => $product->slug,
                'price'         => $effectivePrice,
                'thumbnail_url' => $product->thumbnailMedia->first()?->url ?? asset('storage/clients/imgs/products/no-image.png'),
                'quantity'      => $quantity,
            ];
        }

        session(['cart_items' => $cartItems]);

        $cartCount = array_sum(array_column($cartItems, 'quantity'));
        session(['cart_count' => $cartCount]);

        $totalPrice = 0;
        foreach ($cartItems as $item) {
            $totalPrice += ((float) ($item['price'] ?? 0)) * ((int) ($item['quantity'] ?? 0));
        }

        return response()->json([
            'success'     => true,
            'message'     => 'Đã thêm “' . $product->name . '” vào giỏ hàng!',
            'cart_count'  => $cartCount,
            'total_price' => $totalPrice,
            'item'        => $cartItems[$product->id],
            'cart_items'  => array_values($cartItems),
        ]);
    }

    public function updateCart(Request $request)
    {
        $productId = $request->input('product_id');
        $quantity = (int) $request->input('quantity', 1);

        if ($quantity < 0) $quantity = 0;
        if ($quantity > 1000) $quantity = 1000;

        $cartItems = session('cart_items', []);

        if (isset($cartItems[$productId])) {
            if ($quantity === 0) {
                unset($cartItems[$productId]);
            } else {
                $cartItems[$productId]['quantity'] = $quantity;
            }
            session(['cart_items' => $cartItems]);
        }

        $cartCount = array_sum(array_column($cartItems, 'quantity'));
        session(['cart_count' => $cartCount]);

        $totalPrice = 0;
        foreach ($cartItems as $item) {
            $totalPrice += $item['price'] * $item['quantity'];
        }

        return response()->json([
            'success'     => true,
            'cart_count'  => $cartCount,
            'total_price' => $totalPrice,
            'item_total'  => isset($cartItems[$productId]) ? $cartItems[$productId]['price'] * $cartItems[$productId]['quantity'] : 0,
            'cart_items'  => array_values($cartItems),
        ]);
    }

    public function clearCart()
    {
        session()->forget(['cart_items', 'cart_count']);
        return response()->json([
            'success' => true,
            'message' => 'Đã xóa toàn bộ giỏ hàng',
        ]);
    }

    private function buildArchiveSeo(int $page, int $lastPage, bool $hasMorePages, ?Brand $brand, ?ProductTag $tag): array
    {
        if ($tag) {
            $baseTitle = $tag->meta_title ?: ($tag->name . ' Archives - Hải Phòng Tech');
            $paginationLinks = WpUrl::paginationLinks(
                $page,
                $hasMorePages,
                static fn (int $p): string => WpUrl::productTagUrl($tag->slug, $p)
            );
            return [
                'h1'              => $tag->name,
                'breadcrumb_name' => 'Thẻ sản phẩm: ' . $tag->name,
                'title'           => $page > 1 ? "{$tag->name} Archives - Trang {$page} trên {$lastPage} - Hải Phòng Tech" : $baseTitle,
                'description'     => $tag->meta_description ?: '',
                'robots'          => $tag->meta_robots ?: 'noindex, follow',
                'canonical'       => $paginationLinks['canonical'],
                'prev_url'        => $paginationLinks['prev'],
                'next_url'        => $paginationLinks['next'],
                'current_url'     => $paginationLinks['canonical'],
                'schema_json'     => null,
                'intro_content'   => $tag->description,
            ];
        }

        if ($brand) {
            $baseTitle = $brand->meta_title ?: ($brand->name . ' - Hải Phòng Tech');
            $paginationLinks = WpUrl::paginationLinks(
                $page,
                $hasMorePages,
                static fn (int $p): string => WpUrl::archivePathUrl("/{$brand->slug}/", $p)
            );
            return [
                'h1'              => $brand->name,
                'breadcrumb_name' => 'Thương hiệu: ' . $brand->name,
                'title'           => $page > 1 ? "{$brand->name} - Trang {$page} trên {$lastPage} - Hải Phòng Tech" : $baseTitle,
                'description'     => $brand->meta_description ?: "Thiết bị tự động hóa chính hãng thương hiệu {$brand->name} tại Hải Phòng Tech.",
                'robots'          => $page > 1 ? 'noindex, follow' : ($brand->meta_robots ?: 'follow, index, max-snippet:-1, max-video-preview:-1, max-image-preview:large'),
                'canonical'       => $paginationLinks['canonical'],
                'prev_url'        => $paginationLinks['prev'],
                'next_url'        => $paginationLinks['next'],
                'current_url'     => $paginationLinks['canonical'],
                'schema_json'     => $page > 1 ? null : WpUrl::adaptSchemaJson($brand->schema_json),
                'intro_content'   => $brand->content,
            ];
        }

        $shopPageArr = Cache::remember('shop_page_meta_v1', 3600, function () {
            $p = Page::where('slug', 'shop')->first();
            return $p ? $p->only(['meta_title', 'meta_description', 'meta_robots', 'schema_json']) : [];
        });
        $shopPage = !empty($shopPageArr) ? (object) $shopPageArr : null;
        $baseTitle = $shopPage?->meta_title ?: 'Shop - Hải Phòng Tech';
        $paginationLinks = WpUrl::paginationLinks(
            $page,
            $hasMorePages,
            static fn (int $p): string => WpUrl::shopUrl($p)
        );
        return [
            'h1'              => 'Cửa hàng',
            'breadcrumb_name' => 'Cửa hàng',
            'title'           => $page > 1 ? "Shop - Trang {$page} trên {$lastPage} - Hải Phòng Tech" : $baseTitle,
            'description'     => $shopPage?->meta_description ?: 'Cửa hàng thiết bị điện & tự động hóa công nghiệp chính hãng tại Hải Phòng Tech.',
            'robots'          => $page > 1 ? 'noindex, follow' : ($shopPage?->meta_robots ?: 'follow, index, max-snippet:-1, max-video-preview:-1, max-image-preview:large'),
            'canonical'       => $paginationLinks['canonical'],
            'prev_url'        => $paginationLinks['prev'],
            'next_url'        => $paginationLinks['next'],
            'current_url'     => $paginationLinks['canonical'],
            'schema_json'     => WpUrl::adaptSchemaJson($shopPage?->schema_json),
            'intro_content'   => null,
        ];
    }
}
