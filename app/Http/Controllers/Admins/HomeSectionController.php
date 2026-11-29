<?php

namespace App\Http\Controllers\Admins;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\HomeCategorySection;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class HomeSectionController extends Controller
{
    public function index()
    {
        $categories = Category::where('type', 'product')
            ->where('status', 'active')
            ->select(['id', 'name', 'slug', 'parent_id', 'position'])
            ->orderBy('position', 'asc')
            ->orderBy('name', 'asc')
            ->get();

        // Nhóm theo parent_id và duyệt DFS để giữ đúng thứ tự phân cấp cây cha -> con -> cháu
        $byParent = $categories->groupBy(fn ($c) => $c->parent_id ?: 0);
        $categoryOptions = collect();

        $traverse = function (int $parentId, int $depth, array $ancestors) use (&$traverse, &$byParent, &$categoryOptions) {
            if (!$byParent->has($parentId)) {
                return;
            }
            foreach ($byParent->get($parentId) as $cat) {
                $pathParts = array_merge($ancestors, [$cat->name]);
                $categoryOptions->push([
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'parent_id' => $cat->parent_id,
                    'depth' => $depth,
                    'parent_path' => implode(' › ', $ancestors),
                    'label' => implode(' › ', $pathParts),
                    'slug' => $cat->slug,
                ]);
                $traverse($cat->id, $depth + 1, $pathParts);
            }
        };

        $traverse(0, 0, []);

        // Đảm bảo không sót danh mục mồ côi (nếu parent bị inactive/xóa)
        $visitedIds = $categoryOptions->pluck('id')->flip();
        foreach ($categories as $cat) {
            if (!$visitedIds->has($cat->id)) {
                $categoryOptions->push([
                    'id' => $cat->id,
                    'name' => $cat->name,
                    'parent_id' => $cat->parent_id,
                    'depth' => 0,
                    'parent_path' => '',
                    'label' => $cat->name,
                    'slug' => $cat->slug,
                ]);
            }
        }

        return view('admins.pages.home_sections.index', compact('categoryOptions'));
    }

    public function apiList()
    {
        $sections = HomeCategorySection::with('category:id,name,slug')
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        // Batch fetch all manually selected products to show previews
        $allProductIds = [];
        foreach ($sections as $sec) {
            if (is_array($sec->product_ids)) {
                $allProductIds = array_merge($allProductIds, $sec->product_ids);
            }
        }
        $allProductIds = array_values(array_unique(array_filter($allProductIds)));

        $productsMap = !empty($allProductIds)
            ? Product::whereIn('id', $allProductIds)
                ->select(['id', 'name', 'sku', 'slug', 'price', 'sale_price', 'status'])
                ->with('thumbnailMedia')
                ->get()
                ->keyBy('id')
            : collect();

        $data = $sections->map(function ($sec) use ($productsMap) {
            $selectedProducts = [];
            foreach ((array) ($sec->product_ids ?? []) as $pid) {
                if (isset($productsMap[$pid])) {
                    $p = $productsMap[$pid];
                    $selectedProducts[] = [
                        'id' => $p->id,
                        'name' => $p->name,
                        'sku' => $p->sku,
                        'price' => $p->price,
                        'sale_price' => $p->sale_price,
                        'status' => $p->status,
                        'thumbnail_url' => $p->thumbnailMedia->first()?->url ?? asset('clients/imgs/no-image.webp'),
                    ];
                }
            }

            return [
                'id' => $sec->id,
                'category_id' => $sec->category_id,
                'category_name' => $sec->category?->name ?? '(Danh mục đã xóa)',
                'category_slug' => $sec->category?->slug,
                'title' => $sec->title,
                'display_title' => $sec->title ?: ($sec->category?->name ?? ''),
                'product_ids' => array_values(array_map('intval', (array) ($sec->product_ids ?? []))),
                'selected_products' => $selectedProducts,
                'product_limit' => $sec->product_limit,
                'banner_image' => $sec->banner_image,
                'banner_url' => $sec->banner_url,
                'banner_link' => $sec->banner_link,
                'banner_alt' => $sec->banner_alt,
                'show_banner' => (bool) $sec->show_banner,
                'sort_order' => $sec->sort_order,
                'is_active' => (bool) $sec->is_active,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    public function apiShow($id)
    {
        $sec = HomeCategorySection::with('category:id,name,slug')->findOrFail($id);

        $pIds = array_values(array_unique(array_filter(array_map('intval', (array) ($sec->product_ids ?? [])))));
        $productsMap = !empty($pIds)
            ? Product::whereIn('id', $pIds)
                ->select(['id', 'name', 'sku', 'slug', 'price', 'sale_price', 'status'])
                ->with('thumbnailMedia')
                ->get()
                ->keyBy('id')
            : collect();

        $selectedProducts = [];
        foreach ($pIds as $pid) {
            if (isset($productsMap[$pid])) {
                $p = $productsMap[$pid];
                $selectedProducts[] = [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'price' => $p->price,
                    'sale_price' => $p->sale_price,
                    'status' => $p->status,
                    'thumbnail_url' => $p->thumbnailMedia->first()?->url ?? asset('clients/imgs/no-image.webp'),
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $sec->id,
                'category_id' => $sec->category_id,
                'title' => $sec->title,
                'product_ids' => $pIds,
                'selected_products' => $selectedProducts,
                'product_limit' => $sec->product_limit,
                'banner_image' => $sec->banner_image,
                'banner_url' => $sec->banner_url,
                'banner_link' => $sec->banner_link,
                'banner_alt' => $sec->banner_alt,
                'show_banner' => (bool) $sec->show_banner,
                'sort_order' => $sec->sort_order,
                'is_active' => (bool) $sec->is_active,
            ],
        ]);
    }

    public function apiSearchProducts(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $categoryId = (int) $request->input('category_id', 0);
        $onlyInCategory = filter_var($request->input('only_in_category', true), FILTER_VALIDATE_BOOLEAN);

        $query = Product::published()
            ->select(['id', 'name', 'sku', 'slug', 'price', 'sale_price', 'category_id'])
            ->with('thumbnailMedia');

        if ($onlyInCategory && $categoryId > 0) {
            $category = Category::find($categoryId);
            if ($category) {
                $catIds = $category->getAllChildrenIds();
                $query->where(function ($sub) use ($catIds) {
                    $sub->whereIn('category_id', $catIds)
                        ->orWhereExists(function ($pivot) use ($catIds) {
                            $pivot->selectRaw('1')
                                ->from('category_product')
                                ->whereColumn('category_product.product_id', 'products.id')
                                ->whereIn('category_product.category_id', $catIds);
                        });
                });
            }
        }

        if ($q !== '') {
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('sku', 'like', "%{$q}%");
                if (is_numeric($q)) {
                    $sub->orWhere('id', (int) $q);
                }
            });
        }

        $products = $query->latest('published_at')
            ->limit(30)
            ->get()
            ->map(function ($p) {
                return [
                    'id' => $p->id,
                    'name' => $p->name,
                    'sku' => $p->sku,
                    'price' => $p->price,
                    'sale_price' => $p->sale_price,
                    'thumbnail_url' => $p->thumbnailMedia->first()?->url ?? asset('clients/imgs/no-image.webp'),
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function apiStore(Request $request)
    {
        $request->validate([
            'id' => 'nullable|integer|exists:home_category_sections,id',
            'category_id' => 'required|integer|exists:categories,id',
            'title' => 'nullable|string|max:255',
            'product_limit' => 'nullable|integer|min:1|max:50',
            'banner_link' => 'nullable|string|max:500',
            'banner_alt' => 'nullable|string|max:255',
            'banner_image_url' => 'nullable|string|max:500',
            'sort_order' => 'nullable|integer',
        ], [
            'category_id.required' => 'Vui lòng chọn danh mục hiển thị',
        ]);

        $section = $request->filled('id')
            ? HomeCategorySection::findOrFail($request->id)
            : new HomeCategorySection();

        $bannerImage = $section->banner_image;

        // Xóa banner nếu người dùng bấm xóa
        if ($request->boolean('remove_banner')) {
            $this->deleteLocalBanner($bannerImage);
            $bannerImage = null;
        }

        // Upload ảnh banner mới
        if ($request->hasFile('banner_file')) {
            $request->validate([
                'banner_file' => 'image|mimes:jpeg,png,jpg,gif,webp,svg|max:8192',
            ], [
                'banner_file.image' => 'File tải lên phải là hình ảnh hợp lệ',
                'banner_file.max' => 'Kích thước ảnh banner tối đa 8MB',
            ]);

            $file = $request->file('banner_file');
            $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
            $filename = Str::slug($originalName ?: 'home-banner') . '-' . time() . '.' . $file->getClientOriginalExtension();
            $destinationPath = public_path('storage/clients/imgs/home-banners');

            if (!File::isDirectory($destinationPath)) {
                File::makeDirectory($destinationPath, 0755, true, true);
            }

            $file->move($destinationPath, $filename);
            $this->deleteLocalBanner($bannerImage);
            $bannerImage = $filename;
        } elseif ($request->filled('banner_image_url')) {
            $newUrl = trim((string) $request->input('banner_image_url'));
            if ($newUrl !== $bannerImage) {
                $this->deleteLocalBanner($bannerImage);
                $bannerImage = $newUrl;
            }
        }

        // Parse product_ids (nhận dạng JSON string hoặc array)
        $rawProductIds = $request->input('product_ids', []);
        if (is_string($rawProductIds)) {
            $decoded = json_decode($rawProductIds, true);
            $rawProductIds = is_array($decoded) ? $decoded : [];
        }
        $productIds = array_values(array_unique(array_filter(array_map('intval', (array) $rawProductIds))));

        $section->category_id = (int) $request->category_id;
        $section->title = $request->filled('title') ? trim((string) $request->title) : null;
        $section->product_ids = !empty($productIds) ? $productIds : null;
        $section->product_limit = $request->filled('product_limit') ? (int) $request->product_limit : 10;
        $section->banner_image = $bannerImage;
        $section->banner_link = $request->filled('banner_link') ? trim((string) $request->banner_link) : null;
        $section->banner_alt = $request->filled('banner_alt') ? trim((string) $request->banner_alt) : null;
        $section->show_banner = $request->has('show_banner') ? filter_var($request->input('show_banner'), FILTER_VALIDATE_BOOLEAN) : true;
        $section->is_active = $request->has('is_active') ? filter_var($request->input('is_active'), FILTER_VALIDATE_BOOLEAN) : true;

        if ($request->filled('sort_order')) {
            $section->sort_order = (int) $request->sort_order;
        } elseif (!$section->exists) {
            $section->sort_order = ((int) HomeCategorySection::max('sort_order')) + 1;
        }

        $section->save();

        $this->clearHomeCaches();

        return response()->json([
            'success' => true,
            'message' => $request->filled('id') ? 'Cập nhật khối danh mục trang chủ thành công!' : 'Thêm khối danh mục trang chủ thành công!',
            'data' => $section,
        ]);
    }

    public function apiReorder(Request $request)
    {
        $ids = $request->input('ids', []);
        if (!is_array($ids)) {
            return response()->json(['success' => false, 'message' => 'Dữ liệu không hợp lệ'], 422);
        }

        foreach (array_values($ids) as $index => $id) {
            HomeCategorySection::where('id', (int) $id)->update(['sort_order' => $index + 1]);
        }

        $this->clearHomeCaches();

        return response()->json([
            'success' => true,
            'message' => 'Đã cập nhật thứ tự hiển thị trang chủ!',
        ]);
    }

    public function apiToggle($id)
    {
        $section = HomeCategorySection::findOrFail($id);
        $section->is_active = !$section->is_active;
        $section->save();

        $this->clearHomeCaches();

        return response()->json([
            'success' => true,
            'is_active' => $section->is_active,
            'message' => $section->is_active ? 'Đã bật hiển thị khối danh mục!' : 'Đã ẩn khối danh mục!',
        ]);
    }

    public function apiDestroy($id)
    {
        $section = HomeCategorySection::findOrFail($id);
        $this->deleteLocalBanner($section->banner_image);
        $section->delete();

        $this->clearHomeCaches();

        return response()->json([
            'success' => true,
            'message' => 'Đã xóa khối danh mục khỏi trang chủ!',
        ]);
    }

    private function deleteLocalBanner(?string $bannerImage): void
    {
        if (empty($bannerImage) || Str::startsWith($bannerImage, ['http://', 'https://', '/'])) {
            return;
        }

        $path = public_path('storage/clients/imgs/home-banners/' . $bannerImage);
        if (File::exists($path)) {
            @File::delete($path);
        }
    }

    private function clearHomeCaches(): void
    {
        Cache::forget('home_category_sections_map');
        Cache::forget('home_category_sections_map_v2');
        Cache::forget('home_category_sections_payload_v3');
    }
}
