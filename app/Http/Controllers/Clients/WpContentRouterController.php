<?php

namespace App\Http\Controllers\Clients;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Brand;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\ProductTag;
use App\Models\SourceUrlRoute;
use App\Models\Tag;
use App\Support\WpUrl;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Symfony\Component\HttpFoundation\Response;

class WpContentRouterController extends Controller
{
    public const POSTS_PER_PAGE = 12;

    /**
     * Blog archive index: /tu-dong-hoa/ and /tu-dong-hoa/page/{page}/
     */
    public function blogIndex(Request $request, int $page = 1): Response
    {
        $expectedPath = $page <= 1 ? '/tu-dong-hoa/' : "/tu-dong-hoa/page/{$page}/";
        if ($page === 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
            return $this->redirectPreservingQuery($request, '/tu-dong-hoa/', 301);
        }
        if ($redirect = $this->enforceTrailingSlash($request, $expectedPath)) {
            return $redirect;
        }

        $search = trim((string) $request->input('q', ''));
        $blogPage = Page::whereIn('slug', ['tu-dong-hoa', 'tin-blog'])->first();

        $query = Post::where('status', 'published')
            ->select([
                'id', 'title', 'slug', 'summary', 'published_at', 'source_modified_at',
                'category_id', 'author_id', 'author_display_name', 'views_count', 'created_at'
            ])
            ->with(['category:id,name,slug', 'thumbnailMedia', 'categories:id,name,slug']);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('summary', 'like', "%{$search}%")
                  ->orWhere('content', 'like', "%{$search}%");
            });
        }

        $posts = $this->paginateWithWpPaths(
            $query->orderByDesc('published_at')->orderByDesc('id'),
            self::POSTS_PER_PAGE,
            $page,
            '/tu-dong-hoa/',
            $request->query()
        );

        if ($page > 1 && $posts->isEmpty()) {
            abort(404);
        }

        $totalPages = max(1, $posts->lastPage());
        $paginationLinks = WpUrl::paginationLinks(
            $page,
            $posts->hasMorePages(),
            static fn (int $p): string => WpUrl::archivePathUrl('/tu-dong-hoa/', $p)
        );
        $seoMeta = [
            'title'       => $page > 1
                ? "Tự động hóa - Trang {$page} trên {$totalPages} - Hải Phòng Tech"
                : ($blogPage?->meta_title ?: 'Tự động hóa - Tin tức & Kiến thức kỹ thuật - Hải Phòng Tech'),
            'description' => $blogPage?->meta_description ?: 'Tổng hợp bài viết kỹ thuật, hướng dẫn cài đặt PLC, HMI, cảm biến, biến tần và giải pháp tự động hóa công nghiệp.',
            'robots'      => $blogPage?->meta_robots ?: 'follow, index, max-snippet:-1, max-video-preview:-1, max-image-preview:large',
            'canonical'   => $paginationLinks['canonical'],
            'prev_url'    => $paginationLinks['prev'],
            'next_url'    => $paginationLinks['next'],
            'og_type'     => 'website',
            'schema_json' => WpUrl::adaptSchemaJson($blogPage?->schema_json),
        ];

        $categories = BlogController::getSidebarCategories();
        $popularPosts = BlogController::getPopularPosts();
        $featuredPost = null;
        $catSlug = null;
        $selectedCategory = null;
        $selectedTag = null;

        return response()->view('clients.pages.blogs.index', compact(
            'posts',
            'featuredPost',
            'categories',
            'popularPosts',
            'search',
            'catSlug',
            'selectedCategory',
            'selectedTag',
            'seoMeta'
        ));
    }

    /**
     * Tag archive: /tag/{slug}/ and /tag/{slug}/page/{page}/
     */
    public function tagArchive(Request $request, string $slug, int $page = 1): Response
    {
        $decodedLower = mb_strtolower(rawurldecode($slug), 'UTF-8');
        $wpEncodedLower = strtolower(rawurlencode($decodedLower));
        $tag = Tag::whereIn('slug', array_values(array_unique([$slug, strtolower($slug), $decodedLower, $wpEncodedLower])))
            ->where('status', 'active')
            ->first();
        if (!$tag) {
            abort(404);
        }

        $expectedPath = $page <= 1 ? "/tag/{$tag->slug}/" : "/tag/{$tag->slug}/page/{$page}/";
        if ($page === 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
            return $this->redirectPreservingQuery($request, "/tag/{$tag->slug}/", 301);
        }
        if ($redirect = $this->enforceTrailingSlash($request, $expectedPath)) {
            return $redirect;
        }

        $query = $tag->posts()
            ->where('posts.status', 'published')
            ->select([
                'posts.id', 'posts.title', 'posts.slug', 'posts.summary', 'posts.published_at',
                'posts.category_id', 'posts.author_id', 'posts.author_display_name', 'posts.views_count', 'posts.created_at'
            ])
            ->with(['category:id,name,slug', 'thumbnailMedia']);

        $posts = $this->paginateWithWpPaths(
            $query->orderByDesc('posts.published_at')->orderByDesc('posts.id'),
            self::POSTS_PER_PAGE,
            $page,
            "/tag/{$tag->slug}/",
            $request->query()
        );

        if ($page > 1 && $posts->isEmpty()) {
            abort(404);
        }

        $seoMeta = [
            'title'       => $tag->meta_title ?: ($tag->name . ' Archives - Hải Phòng Tech'),
            'description' => $tag->meta_description ?: '',
            'robots'      => $tag->meta_robots ?: 'noindex, follow',
            'canonical'   => '', // Intentional: RankMath omits canonical on noindex tag archives
            'og_type'     => 'object',
            'schema_json' => WpUrl::adaptSchemaJson($tag->schema_json),
        ];

        $categories = BlogController::getSidebarCategories();
        $popularPosts = BlogController::getPopularPosts();
        $featuredPost = null;
        $search = '';
        $catSlug = null;
        $selectedCategory = null;
        $selectedTag = $tag;

        return response()->view('clients.pages.blogs.index', compact(
            'posts',
            'featuredPost',
            'categories',
            'popularPosts',
            'search',
            'catSlug',
            'selectedCategory',
            'selectedTag',
            'seoMeta'
        ));
    }

    /**
     * Paginated Root Category Archive: /{slug}/page/{page}/
     * Also catches /shop/page/{page}/ as reserved Phase 2 boundary.
     */
    public function rootPaginatedArchive(Request $request, string $slug, int $page): Response
    {
        $cleanSlug = mb_strtolower(rawurldecode($slug), 'UTF-8');
        if ($cleanSlug === 'shop') {
            return $this->shopShow($request, $page);
        }

        // Các trang thương hiệu riêng (/omron/page/2, /abb/page/2...) không tồn tại -> 301 về /thuong-hieu
        $brand = Brand::where('slug', $cleanSlug)->first();
        if ($brand) {
            return new \Symfony\Component\HttpFoundation\RedirectResponse(
                WpUrl::absolute('/thuong-hieu'),
                301
            );
        }

        // Các danh mục cũ theo hãng (/hmi-proface/page/2, /cam-bien-omron/page/2...) -> 301 về danh mục gốc
        if ($catBrandTarget = $this->resolveCategoryBrandRedirectTarget($cleanSlug)) {
            return $this->redirectPreservingQuery($request, $catBrandTarget, 301);
        }

        // Check if slug is a product category (via SourceUrlRoute or direct Category lookup)
        $normRoot = SourceUrlRoute::normalizePath($cleanSlug);
        $routeEntry = SourceUrlRoute::where('path_hash', hash('sha256', $normRoot))->first();
        if ($routeEntry && $routeEntry->entity_type === 'redirect' && !empty($routeEntry->redirect_target)) {
            return new \Symfony\Component\HttpFoundation\RedirectResponse(
                WpUrl::absolute($routeEntry->redirect_target),
                (int) ($routeEntry->http_status ?: 301)
            );
        }
        if ($routeEntry && $routeEntry->entity_type === 'product_category') {
            if ($page <= 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
                return $this->redirectPreservingQuery($request, "/{$cleanSlug}/", 301);
            }
            if ($redirect = $this->enforceTrailingSlash($request, "/{$cleanSlug}/page/{$page}/")) {
                return $redirect;
            }

            return $this->toResponse(app(CategoryController::class)->show($request, $cleanSlug, $page));
        }
        if ($routeEntry && str_starts_with($routeEntry->entity_type, 'reserved_')) {
            return $this->reservedBoundaryForExpectedPath($request, "/{$cleanSlug}/page/{$page}/");
        }

        $productCategory = Category::where('type', 'product')
            ->where('status', 'active')
            ->where('slug', $cleanSlug)
            ->first();
        if ($productCategory) {
            if ($page <= 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
                return $this->redirectPreservingQuery($request, "/{$cleanSlug}/", 301);
            }

            return $this->toResponse(app(CategoryController::class)->show($request, $cleanSlug, $page));
        }

        $category = Category::where('type', 'post')
            ->where('status', 'active')
            ->where('slug', $cleanSlug)
            ->first();

        if (!$category) {
            abort(404);
        }

        return $this->renderPostCategoryArchive($request, $category, $page);
    }

    /**
     * Phase 2 Product Single Page handler with trailing-slash enforcement.
     */
    public function productShow(Request $request, string $slug): Response
    {
        $cleanSlug = trim(mb_strtolower(rawurldecode($slug), 'UTF-8'), '/');
        $expectedPath = "/product/{$cleanSlug}/";
        if ($redirect = $this->enforceTrailingSlash($request, $expectedPath)) {
            return $redirect;
        }

        $product = Product::where('slug', $cleanSlug)->where('status', 'active')->first();
        if ($product) {
            return $this->toResponse(app(ProductController::class)->show($request, $cleanSlug));
        }

        return $this->reservedBoundaryForExpectedPath($request, $expectedPath);
    }

    /**
     * Phase 2 Shop Page handler with trailing-slash and pagination enforcement.
     */
    public function shopShow(Request $request, int $page = 1): Response
    {
        $expectedPath = $page <= 1 ? '/shop/' : "/shop/page/{$page}/";
        if ($page === 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
            return $this->redirectPreservingQuery($request, '/shop/', 301);
        }
        if ($redirect = $this->enforceTrailingSlash($request, $expectedPath)) {
            return $redirect;
        }

        if (Product::where('status', 'active')->exists()) {
            return $this->toResponse(app(ShopController::class)->index($request, $page));
        }

        return $this->reservedBoundaryForExpectedPath($request, $expectedPath);
    }

    /**
     * Brand Archive handler:
     * Không tồn tại trang thương hiệu riêng (/omron, /abb, /thuong_hieu/{slug}...) -> 301 về /thuong-hieu.
     */
    public function brandShow(Request $request, string $slug, int $page = 1): Response
    {
        return new \Symfony\Component\HttpFoundation\RedirectResponse(
            WpUrl::absolute('/thuong-hieu'),
            301
        );
    }

    /**
     * Phase 2 Product Tag Archive (/tag-san-pham/{slug}/ & /tag-san-pham/{slug}/page/{page}/)
     * Serves migrated active ProductTags with noindex,follow + omitted canonical; otherwise holds 404 cutover blocker.
     */
    public function productTagShow(Request $request, string $slug, int $page = 1): Response
    {
        $decodedLower = mb_strtolower(rawurldecode($slug), 'UTF-8');
        $wpEncodedLower = strtolower(rawurlencode($decodedLower));
        $candidates = array_values(array_unique([trim($slug, '/'), strtolower(trim($slug, '/')), $decodedLower, $wpEncodedLower]));

        $tag = ProductTag::whereIn('slug', $candidates)
            ->where('status', 'active')
            ->first();

        $activeSlug = $tag ? $tag->slug : trim($slug, '/');
        $expectedPath = $page <= 1 ? "/tag-san-pham/{$activeSlug}/" : "/tag-san-pham/{$activeSlug}/page/{$page}/";

        if ($page === 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
            return $this->redirectPreservingQuery($request, "/tag-san-pham/{$activeSlug}/", 301);
        }
        if ($redirect = $this->enforceTrailingSlash($request, $expectedPath)) {
            return $redirect;
        }

        if ($tag) {
            return $this->toResponse(app(ShopController::class)->index($request, $page, activeProductTag: $tag));
        }

        return $this->reservedBoundaryForExpectedPath($request, $expectedPath);
    }

    /**
     * Reserved Phase 2 Product / Shop / Brand boundary handler (safe for routes with {slug} or {page} params).
     */
    public function reservedProductBoundary(Request $request): Response
    {
        $rawPath = WpUrl::rawRequestPath($request);
        $expected = SourceUrlRoute::normalizePath($rawPath);
        return $this->reservedBoundaryForExpectedPath($request, $expected);
    }

    private function reservedBoundaryForExpectedPath(Request $request, string $expectedSlashedPath): Response
    {
        if ($redirect = $this->enforceTrailingSlash($request, $expectedSlashedPath)) {
            return $redirect;
        }

        return response()
            ->view('errors.404', [], 404)
            ->header('X-Migration-Route-Status', 'RESERVED_PHASE2_PRODUCT_BLOCKER')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * Exact Known URL Resolver for /{path} (Pages, Posts, Post Categories, Redirects, Reserved Product Cats).
     */
    public function resolvePath(Request $request, string $path): Response
    {
        $normPath = SourceUrlRoute::normalizePath($path);
        $pathHash = hash('sha256', $normPath);
        $cleanRootSlug = trim(mb_strtolower(rawurldecode($path), 'UTF-8'), '/');

        // 0. Root Category, Brand Redirect & Post Detail: /{slug}
        if ($cleanRootSlug !== '' && !str_contains($cleanRootSlug, '/')) {
            // Chuyển hướng 301 cấu trúc danh mục theo hãng cũ (/hmi-proface -> /hmi/, /cam-bien-omron -> /cam-bien/, ...)
            if ($catBrandTarget = $this->resolveCategoryBrandRedirectTarget($cleanRootSlug)) {
                return $this->redirectPreservingQuery($request, $catBrandTarget, 301);
            }

            $cat = Category::where('slug', $cleanRootSlug)->where('status', 'active')->first();
            if ($cat) {
                if ($redirect = $this->enforceTrailingSlash($request, "/{$cat->slug}/")) {
                    return $redirect;
                }
                if ($cat->type === 'post') {
                    return $this->renderPostCategoryArchive($request, $cat, 1);
                }
                return $this->toResponse(app(CategoryController::class)->show($request, $cat->slug));
            }

            // Không tồn tại trang thương hiệu riêng (/omron, /abb...) -> 301 về /thuong-hieu
            $brand = Brand::where('slug', $cleanRootSlug)->first();
            if ($brand) {
                return new \Symfony\Component\HttpFoundation\RedirectResponse(
                    WpUrl::absolute('/thuong-hieu'),
                    301
                );
            }

            // 0c. Root Blog Post Detail
            $post = Post::with([
                'category:id,name,slug,parent_id',
                'categories:id,name,slug',
                'tags:id,name,slug',
                'thumbnailMedia',
                'author:id,name',
            ])
            ->where('slug', $cleanRootSlug)
            ->whereIn('status', ['published', 'active'])
            ->first();

            if ($post) {
                if ($redirect = $this->enforceTrailingSlash($request, "/{$cleanRootSlug}/")) {
                    return $redirect;
                }
                return $this->renderPostDetail($post);
            }
        }

        // 0b. Nếu người dùng truy cập URL danh mục hoặc bài viết lồng nhiều cấp (/cha/con) -> 301 về /{con} hoặc đích redirect 301 mới
        if ($cleanRootSlug !== '' && str_contains($cleanRootSlug, '/')) {
            $segments = array_values(array_filter(explode('/', $cleanRootSlug)));
            $lastSeg = end($segments);
            if ($lastSeg && !in_array($segments[0], ['product', 'tag', 'tag-san-pham', 'thuong_hieu', 'series', 'documents'], true)) {
                if ($catBrandTarget = $this->resolveCategoryBrandRedirectTarget($lastSeg)) {
                    return $this->redirectPreservingQuery($request, $catBrandTarget, 301);
                }
                $nestedCat = Category::where('slug', $lastSeg)->where('status', 'active')->first();
                if ($nestedCat) {
                    return $this->redirectPreservingQuery($request, '/' . $nestedCat->slug, 301);
                }
                $nestedPost = Post::where('slug', $lastSeg)->whereIn('status', ['published', 'active'])->first();
                if ($nestedPost) {
                    return $this->redirectPreservingQuery($request, '/' . $nestedPost->slug . '/', 301);
                }
                $lastNorm = SourceUrlRoute::normalizePath($lastSeg);
                $lastRedirect = SourceUrlRoute::where('path_hash', hash('sha256', $lastNorm))
                    ->where('entity_type', 'redirect')
                    ->first();
                if ($lastRedirect && !empty($lastRedirect->redirect_target)) {
                    return $this->redirectPreservingQuery($request, $lastRedirect->redirect_target, (int) ($lastRedirect->http_status ?: 301));
                }
            }
        }

        $routeEntry = SourceUrlRoute::where('path_hash', $pathHash)->first();
        if (!$routeEntry) {
            abort(404);
        }

        // 1. Source Redirects (301 / 302)
        if ($routeEntry->entity_type === 'redirect' && !empty($routeEntry->redirect_target)) {
            return new \Symfony\Component\HttpFoundation\RedirectResponse(
                WpUrl::absolute($routeEntry->redirect_target),
                (int) $routeEntry->http_status
            );
        }

        // 2. Canonical trailing-slash normalization (301 /abc -> /abc/)
        if ($routeEntry->trailing_slash_policy === 'require_slash') {
            if ($redirect = $this->enforceTrailingSlash($request, $routeEntry->normalized_path)) {
                return $redirect;
            }
        }

        // 3. Reserved Phase 2 Product / Shop / Brand boundaries (including the 6 colliding product_cat slugs!)
        if ($routeEntry->entity_type === 'reserved_product_brand') {
            return new \Symfony\Component\HttpFoundation\RedirectResponse(
                WpUrl::absolute('/thuong-hieu'),
                301
            );
        }

        if (in_array($routeEntry->entity_type, [
            'reserved_product_cat',
            'reserved_product',
            'reserved_shop',
        ], true)) {
            return response()
                ->view('errors.404', [], 404)
                ->header('X-Migration-Route-Status', 'RESERVED_PHASE2_PRODUCT_BLOCKER')
                ->header('X-Robots-Tag', 'noindex, nofollow');
        }

        // 4. Blog Index
        if ($routeEntry->entity_type === 'blog_index') {
            return $this->blogIndex($request, 1);
        }

        // 5. WordPress Page
        if ($routeEntry->entity_type === 'page') {
            $page = $routeEntry->entity_id
                ? Page::find($routeEntry->entity_id)
                : Page::where('full_path_hash', $pathHash)->first();

            if (!$page || $page->status !== 'published') {
                abort(404);
            }

            if ($page->slug === 'lien-he') {
                $formToken = Crypt::encryptString((string) time());
                return response()->view('clients.pages.contact.index', compact('page', 'formToken'));
            }

            return response()->view('clients.pages.static.show', compact('page'));
        }

        // 6. Post Category Archive
        if ($routeEntry->entity_type === 'post_category') {
            $category = $routeEntry->entity_id
                ? Category::find($routeEntry->entity_id)
                : Category::where('type', 'post')->where('slug', trim($normPath, '/'))->first();

            if (!$category || $category->status !== 'active') {
                abort(404);
            }

            return $this->renderPostCategoryArchive($request, $category, 1);
        }

        // 7. Blog Post Detail
        if ($routeEntry->entity_type === 'post') {
            $post = $routeEntry->entity_id
                ? Post::with(['category:id,name,slug,parent_id', 'categories:id,name,slug', 'tags:id,name,slug', 'thumbnailMedia', 'author:id,name'])->find($routeEntry->entity_id)
                : Post::with(['category:id,name,slug,parent_id', 'categories:id,name,slug', 'tags:id,name,slug', 'thumbnailMedia', 'author:id,name'])->where('slug', trim($normPath, '/'))->first();

            if (!$post || !in_array($post->status, ['published', 'active'], true)) {
                abort(404);
            }

            return $this->renderPostDetail($post);
        }

        // 8. Product Category Archive (Phase 2)
        if ($routeEntry->entity_type === 'product_category') {
            $catSlug = trim($normPath, '/');
            return $this->toResponse(app(CategoryController::class)->show($request, $catSlug));
        }

        // 9. Product Brand Archive (Phase 2)
        if ($routeEntry->entity_type === 'product_brand') {
            $brandSlug = trim(preg_replace('#^/?thuong_hieu/#', '', $normPath), '/');
            return $this->brandShow($request, $brandSlug, 1);
        }

        // 9b. Product Tag Archive (Phase 2)
        if ($routeEntry->entity_type === 'product_tag') {
            $tagSlug = trim(preg_replace('#^/?tag-san-pham/#', '', $normPath), '/');
            return $this->productTagShow($request, $tagSlug, 1);
        }

        // 10. Single Product (Phase 2)
        if ($routeEntry->entity_type === 'product') {
            $prodSlug = trim(preg_replace('#^/?product/#', '', $normPath), '/');
            return $this->productShow($request, $prodSlug);
        }

        // 11. Shop Index (Phase 2)
        if ($routeEntry->entity_type === 'shop_index') {
            return $this->shopShow($request, 1);
        }

        abort(404);
    }

    private function toResponse(mixed $result): Response
    {
        return $result instanceof Response ? $result : response($result);
    }

    private function renderPostCategoryArchive(Request $request, Category $category, int $page = 1): Response
    {
        $expectedPath = $page <= 1 ? "/{$category->slug}/" : "/{$category->slug}/page/{$page}/";
        if ($page === 1 && str_contains(WpUrl::rawRequestPath($request), '/page/1')) {
            return $this->redirectPreservingQuery($request, "/{$category->slug}/", 301);
        }
        if ($redirect = $this->enforceTrailingSlash($request, $expectedPath)) {
            return $redirect;
        }

        $descIds = $category->getAllChildrenIds();
        $query = Post::where('status', 'published')
            ->where(function ($q) use ($descIds) {
                $q->whereIn('category_id', $descIds)
                  ->orWhereHas('categories', fn($cq) => $cq->whereIn('categories.id', $descIds));
            })
            ->select([
                'id', 'title', 'slug', 'summary', 'published_at',
                'category_id', 'author_id', 'author_display_name', 'views_count', 'created_at'
            ])
            ->with(['category:id,name,slug', 'thumbnailMedia']);

        $posts = $this->paginateWithWpPaths(
            $query->orderByDesc('published_at')->orderByDesc('id'),
            self::POSTS_PER_PAGE,
            $page,
            "/{$category->slug}/",
            $request->query()
        );

        if ($page > 1 && $posts->isEmpty()) {
            abort(404);
        }

        $totalPages = max(1, $posts->lastPage());
        $baseTitle = $category->meta_title ?: ($category->name . ' - Hải Phòng Tech');
        $paginationLinks = WpUrl::paginationLinks(
            $page,
            $posts->hasMorePages(),
            static fn (int $p): string => WpUrl::archivePathUrl("/{$category->slug}/", $p)
        );
        $seoMeta = [
            'title'       => $page > 1 ? "{$category->name} - Trang {$page} trên {$totalPages} - Hải Phòng Tech" : $baseTitle,
            'description' => $category->meta_description ?: ($category->description ?: ''),
            'robots'      => $category->meta_robots ?: 'follow, index, max-snippet:-1, max-video-preview:-1, max-image-preview:large',
            'canonical'   => $paginationLinks['canonical'],
            'prev_url'    => $paginationLinks['prev'],
            'next_url'    => $paginationLinks['next'],
            'og_type'     => 'article',
            'schema_json' => WpUrl::adaptSchemaJson($category->schema_json),
        ];

        $categories = BlogController::getSidebarCategories();
        $popularPosts = BlogController::getPopularPosts();
        $featuredPost = null;
        $search = '';
        $catSlug = $category->slug;
        $selectedCategory = $category;
        $selectedTag = null;

        return response()->view('clients.pages.blogs.index', compact(
            'posts',
            'featuredPost',
            'categories',
            'popularPosts',
            'search',
            'catSlug',
            'selectedCategory',
            'selectedTag',
            'seoMeta'
        ));
    }

    private function renderPostDetail(Post $post): Response
    {
        $relatedCategoryIds = $post->categories->pluck('id')->toArray();
        if (empty($relatedCategoryIds) && $post->category_id) {
            $relatedCategoryIds = [$post->category_id];
        }

        $relatedPosts = Post::where('status', 'published')
            ->select(BlogController::POST_CARD_COLUMNS)
            ->where('id', '!=', $post->id)
            ->when(!empty($relatedCategoryIds), function ($q) use ($relatedCategoryIds) {
                $q->whereIn('category_id', $relatedCategoryIds);
            })
            ->with(['thumbnailMedia', 'category:id,name,slug'])
            ->latest('published_at')
            ->limit(4)
            ->get();

        if ($relatedPosts->count() < 4) {
            $needed = 4 - $relatedPosts->count();
            $excludeIds = $relatedPosts->pluck('id')->push($post->id)->toArray();
            $fallback = Post::where('status', 'published')
                ->select(BlogController::POST_CARD_COLUMNS)
                ->whereNotIn('id', $excludeIds)
                ->with(['thumbnailMedia', 'category:id,name,slug'])
                ->latest('published_at')
                ->limit($needed)
                ->get();
            $relatedPosts = $relatedPosts->concat($fallback);
        }

        $recentPosts = BlogController::getRecentPosts($post->id);
        $categories = BlogController::getSidebarCategories();

        return response()->view('clients.pages.blogs.show', compact(
            'post',
            'relatedPosts',
            'recentPosts',
            'categories'
        ));
    }

    private function enforceTrailingSlash(Request $request, string $expectedSlashedPath): ?Response
    {
        if (!$request->isMethod('GET') && !$request->isMethod('HEAD')) {
            return null;
        }
        $rawPath = rawurldecode(WpUrl::rawRequestPath($request));
        $hasQuery = ($qs = $request->getQueryString()) !== null && $qs !== '';

        // Khi có query string (?...) -> không được có "/" trước dấu "?" (trừ trang chủ "/")
        if ($hasQuery) {
            if ($rawPath !== '/' && str_ends_with($rawPath, '/')) {
                $noSlashPath = rtrim($expectedSlashedPath, '/');
                return $this->redirectPreservingQuery($request, $noSlashPath !== '' ? $noSlashPath : '/', 301);
            }
            return null;
        }

        if ($rawPath !== '/' && !str_ends_with($rawPath, '/')) {
            return $this->redirectPreservingQuery($request, $expectedSlashedPath, 301);
        }
        return null;
    }

    private function redirectPreservingQuery(Request $request, string $targetPath, int $status = 301): Response
    {
        $qs = $request->getQueryString();
        $absTarget = WpUrl::absolute($targetPath);
        $dest = $qs ? "{$absTarget}?{$qs}" : $absTarget;
        return new \Symfony\Component\HttpFoundation\RedirectResponse($dest, $status);
    }

    /**
     * Nhận diện slug danh mục theo hãng cấu trúc cũ (vd: hmi-proface -> /hmi/, cam-bien-omron -> /cam-bien/)
     * để chuyển hướng 301 về danh mục gốc.
     */
    private function resolveCategoryBrandRedirectTarget(string $slug): ?string
    {
        $clean = trim(mb_strtolower($slug, 'UTF-8'), '/');
        if ($clean === '' || !str_contains($clean, '-')) {
            return null;
        }

        $map = Cache::remember('wp_router_cat_brand_redirect_map', 3600, function () {
            $catSlugs = Category::where('type', 'product')
                ->where('status', 'active')
                ->pluck('slug')
                ->map(fn ($s) => trim(mb_strtolower((string) $s, 'UTF-8'), '/'))
                ->filter()
                ->values()
                ->all();

            $cats = array_fill_keys($catSlugs, true);

            $brandVariants = [];
            foreach (Brand::pluck('slug') as $bSlug) {
                $b = trim(mb_strtolower((string) $bSlug, 'UTF-8'), '/');
                if ($b === '') {
                    continue;
                }
                $brandVariants[$b] = true;
                $noHyphen = str_replace('-', '', $b);
                if ($noHyphen !== '') {
                    $brandVariants[$noHyphen] = true;
                }
            }

            $suffixes = array_keys($brandVariants);
            usort($suffixes, fn ($a, $b) => strlen($b) <=> strlen($a));

            return [
                'cats' => $cats,
                'suffixes' => $suffixes,
            ];
        });

        $cats = $map['cats'] ?? [];
        $suffixes = $map['suffixes'] ?? [];

        foreach ($suffixes as $suffix) {
            $needle = '-' . $suffix;
            if (str_ends_with($clean, $needle)) {
                $base = substr($clean, 0, -strlen($needle));
                if ($base !== '' && isset($cats[$base])) {
                    return "/{$base}/";
                }
            }
        }

        return null;
    }

    /**
     * Build a Paginator whose page URLs follow WordPress /.../page/{n}/ format instead of ?page={n}.
     */
    private function paginateWithWpPaths(
        $builder,
        int $perPage,
        int $currentPage,
        string $baseSlashedPath,
        array $queryParams = []
    ): LengthAwarePaginator {
        $total = (clone $builder)->count();
        $items = $builder->forPage($currentPage, $perPage)->get();

        unset($queryParams['page']);
        $paginator = new \App\Support\WpLengthAwarePaginator($items, $total, $perPage, $currentPage, [
            'path'  => rtrim($baseSlashedPath, '/'),
            'query' => $queryParams,
        ]);
        $paginator->setWpBaseSlashedPath($baseSlashedPath);

        return $paginator;
    }
}
