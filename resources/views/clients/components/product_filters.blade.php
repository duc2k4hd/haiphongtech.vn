@php
    $rawBrands = request('brands', request('brand', ''));
    $selectedBrands = is_array($rawBrands) ? $rawBrands : array_filter(explode(',', (string)$rawBrands));
    $rawPriceRanges = request('price_ranges', '');
    $selectedPriceRanges = is_array($rawPriceRanges) ? $rawPriceRanges : array_filter(explode(',', (string)$rawPriceRanges));
    $currentSort = request('sort', 'featured');
    $brandList = (isset($brands) ? $brands : collect([]))->values();
    $topBrands = $brandList->take(15);
    $remainingBrandsCount = max(0, $brandList->count() - 15);

    // Chỉ hiển thị các khoảng giá thực sự tồn tại sản phẩm (đã cache sẵn trong bundle)
    if (!isset($priceBrackets) || !is_array($priceBrackets)) {
        $priceBrackets = \App\Services\Catalog\ProductCatalogService::getShopSidebarBundle()['price_brackets'] ?? [];
    }

    $sortOptions = [
        'featured' => 'Nổi bật',
        'price-asc' => 'Giá tăng dần',
        'price-desc' => 'Giá giảm dần',
        'bestseller' => 'Bán chạy',
        'discount' => 'Giảm giá',
        'newest' => 'Mới nhất',
        'name' => 'Theo thứ tự A-Z',
    ];
@endphp

{{-- ========================================================================= --}}
{{-- 1. DESKTOP SIDEBAR FILTER (BÊN TRÁI MÀN HÌNH TO) --}}
{{-- ========================================================================= --}}
<aside class="misutech_home_filters misutech_desktop_sidebar_filters" aria-label="Bộ lọc sản phẩm">
    <h2 class="misutech_home_filter_title">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right: 4px; vertical-align: -2px;">
            <polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"></polygon>
        </svg>
        LỌC THEO
    </h2>
    <button class="misutech_home_clear_filters" id="desktop_clear_filters_btn" type="button">
        <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="margin-right: 4px; vertical-align: -2px;">
            <polyline points="1 4 1 10 7 10"></polyline>
            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
        </svg>
        XÓA TẤT CẢ
    </button>

    {{-- Nhóm Danh Mục Sản Phẩm (hiển thị dạng cây xổ xuống) --}}
    @if(isset($allCategories) && $allCategories->isNotEmpty())
    @php
        $activeCatId = isset($category) ? (int) $category->id : 0;
    @endphp
    <section class="misutech_home_filter_group">
        <div class="misutech_home_filter_group_header">
            <h3 class="misutech_home_filter_group_title">
                <button type="button" class="misutech_home_filter_group_toggle" aria-expanded="true">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="color: #1e73be; flex-shrink: 0;">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                    <span>DANH MỤC SẢN PHẨM</span>
                </button>
            </h3>
        </div>

        <div class="misutech_home_filter_group_body">
            <ul class="misutech_sidebar_cat_list">
                @foreach ($allCategories as $cat)
                    @php
                        $childrenLvl2 = $cat->children ?? collect();
                        $hasChildren2 = $childrenLvl2->isNotEmpty();
                        $isCatActive = $activeCatId === (int) $cat->id;
                        $isChild2Active = $hasChildren2 && $childrenLvl2->contains(function ($c2) use ($activeCatId) {
                            if ((int) $c2->id === $activeCatId) return true;
                            return ($c2->children ?? collect())->contains(fn ($c3) => (int) $c3->id === $activeCatId);
                        });
                        $isOpen1 = $isCatActive || $isChild2Active;
                    @endphp
                    <li class="misutech_sidebar_cat_item {{ $isOpen1 ? 'is_open' : '' }}">
                        <div class="misutech_sidebar_cat_row {{ $hasChildren2 ? 'has_children' : '' }} {{ $isCatActive ? 'is_active' : '' }}">
                            <a href="{{ \App\Support\WpUrl::categoryUrl($cat->slug) }}" class="misutech_sidebar_cat_link">
                                {{ $cat->name }}
                            </a>
                            @if ($hasChildren2)
                                <button type="button" class="misutech_sidebar_cat_toggle"
                                    aria-expanded="{{ $isOpen1 ? 'true' : 'false' }}"
                                    aria-label="Mở danh mục con {{ $cat->name }}">
                                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <polyline points="9 18 15 12 9 6"></polyline>
                                    </svg>
                                </button>
                            @endif
                        </div>

                        @if ($hasChildren2)
                            <ul class="misutech_sidebar_cat_children">
                                @foreach ($childrenLvl2 as $cat2)
                                    @php
                                        $childrenLvl3 = $cat2->children ?? collect();
                                        $hasChildren3 = $childrenLvl3->isNotEmpty();
                                        $isCat2Active = $activeCatId === (int) $cat2->id;
                                        $isChild3Active = $hasChildren3 && $childrenLvl3->contains(fn ($c3) => (int) $c3->id === $activeCatId);
                                        $isOpen2 = $isCat2Active || $isChild3Active;
                                    @endphp
                                    <li class="misutech_sidebar_cat_item {{ $isOpen2 ? 'is_open' : '' }}">
                                        <div class="misutech_sidebar_cat_row {{ $hasChildren3 ? 'has_children' : '' }} {{ $isCat2Active ? 'is_active' : '' }}">
                                            <a href="{{ \App\Support\WpUrl::categoryUrl($cat2->slug) }}" class="misutech_sidebar_cat_link">
                                                {{ $cat2->name }}
                                            </a>
                                            @if ($hasChildren3)
                                                <button type="button" class="misutech_sidebar_cat_toggle"
                                                    aria-expanded="{{ $isOpen2 ? 'true' : 'false' }}"
                                                    aria-label="Mở danh mục con {{ $cat2->name }}">
                                                    <svg viewBox="0 0 24 24" width="13" height="13" fill="none" stroke="currentColor" stroke-width="2.3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                        <polyline points="9 18 15 12 9 6"></polyline>
                                                    </svg>
                                                </button>
                                            @endif
                                        </div>

                                        @if ($hasChildren3)
                                            <ul class="misutech_sidebar_cat_children">
                                                @foreach ($childrenLvl3 as $cat3)
                                                    <li class="misutech_sidebar_cat_item">
                                                        <div class="misutech_sidebar_cat_row {{ $activeCatId === (int) $cat3->id ? 'is_active' : '' }}">
                                                            <a href="{{ \App\Support\WpUrl::categoryUrl($cat3->slug) }}" class="misutech_sidebar_cat_link">
                                                                {{ $cat3->name }}
                                                            </a>
                                                        </div>
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
    @endif

    {{-- Nhóm Lọc Giá (chỉ hiển thị những khoảng giá thực sự có sản phẩm, mặc định đóng nếu chưa chọn) --}}
    @if(!empty($priceBrackets))
    @php $isPriceCollapsed = empty($selectedPriceRanges); @endphp
    <section class="misutech_home_filter_group {{ $isPriceCollapsed ? 'is_collapsed' : '' }}">
        <div class="misutech_home_filter_group_header">
            <h3 class="misutech_home_filter_group_title">
                <button type="button" class="misutech_home_filter_group_toggle" aria-expanded="{{ $isPriceCollapsed ? 'false' : 'true' }}">
                    <svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="color: #1e73be; flex-shrink: 0;">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                    <span>KHOẢNG GIÁ</span>
                </button>
            </h3>
            <button class="misutech_home_filter_reset" type="button" data-reset-modal="price">ĐẶT LẠI</button>
        </div>
        <div class="misutech_home_filter_group_body">
            <div class="misutech_desktop_price_list">
                @foreach($priceBrackets as $bracket)
                    @php
                        $isPriceSelected = in_array($bracket['range'], $selectedPriceRanges);
                    @endphp
                    <label class="misutech_filter_check_item">
                        <input type="checkbox" 
                               class="misutech_price_cb" 
                               name="price_range[]" 
                               value="{{ $bracket['range'] }}" 
                               {{ $isPriceSelected ? 'checked' : '' }}>
                        <span class="misutech_custom_box"></span>
                        <span class="misutech_check_text">{{ $bracket['label'] }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </section>
    @endif
</aside>

{{-- ========================================================================= --}}
{{-- MODALS BACKDROP OVERLAY & SLIDE-UP POPUPS --}}
{{-- ========================================================================= --}}
<div class="misutech_filter_backdrop" id="misutech_filter_backdrop"></div>

{{-- MODAL 1: BỘ LỌC THEO GIÁ (Ảnh 2) --}}
<div class="misutech_filter_modal" id="modal-price" role="dialog" aria-modal="true" aria-labelledby="modal_price_title">
    <div class="misutech_modal_header">
        <h3 class="misutech_modal_title" id="modal_price_title">Bộ lọc theo giá</h3>
        <button type="button" class="misutech_modal_close" data-close-modal aria-label="Đóng popup">✕</button>
    </div>

    <div class="misutech_modal_body">
        <div class="misutech_modal_section">
            <h4 class="misutech_modal_section_title">Sắp xếp theo</h4>
            <div class="misutech_sort_chips_grid">
                @foreach($sortOptions as $key => $label)
                    <button type="button" 
                            class="misutech_sort_chip {{ $currentSort === $key ? 'is_active' : '' }}" 
                            data-sort-value="{{ $key }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="misutech_modal_section">
            <h4 class="misutech_modal_section_title">Giá</h4>
            <div class="misutech_price_checkbox_grid">
                @foreach($priceBrackets as $bracket)
                    @php
                        $isPriceSelected = in_array($bracket['range'], $selectedPriceRanges);
                    @endphp
                    <label class="misutech_filter_check_item">
                        <input type="checkbox" 
                               class="misutech_price_cb" 
                               name="price_range[]" 
                               value="{{ $bracket['range'] }}" 
                               {{ $isPriceSelected ? 'checked' : '' }}>
                        <span class="misutech_custom_box"></span>
                        <span class="misutech_check_text">{{ $bracket['label'] }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    </div>

    <div class="misutech_modal_footer">
        <button type="button" class="misutech_btn_modal_reset" data-reset-modal="price">Bỏ chọn</button>
        <button type="button" class="misutech_btn_modal_apply" data-apply-modal>
            Áp dụng bộ lọc
        </button>
    </div>
</div>

{{-- MODAL 2: BỘ LỌC NÂNG CAO (Ảnh 3) --}}
<div class="misutech_filter_modal" id="modal-all-filters" role="dialog" aria-modal="true" aria-labelledby="modal_all_title">
    <div class="misutech_modal_header">
        <h3 class="misutech_modal_title" id="modal_all_title">Bộ lọc nâng cao</h3>
        <button type="button" class="misutech_modal_close" data-close-modal aria-label="Đóng popup">✕</button>
    </div>

    <div class="misutech_modal_body">
        <div class="misutech_modal_section">
            <h4 class="misutech_modal_section_title">Thương hiệu</h4>
            <div class="misutech_modal_search_box">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                <input type="text" 
                       class="misutech_brand_search_input" 
                       placeholder="Tìm thương hiệu" 
                       aria-label="Tìm thương hiệu trong bộ lọc">
            </div>

            <div class="misutech_brand_checkbox_grid" data-searchable-brand-grid>
                @foreach($brandList as $b)
                    @php
                        $isSelected = in_array($b->slug, $selectedBrands);
                    @endphp
                    <label class="misutech_filter_check_item misutech_brand_check_item" data-brand-name="{{ Str::lower($b->name) }}">
                        <input type="checkbox" 
                               class="misutech_brand_cb" 
                               name="brand[]" 
                               value="{{ $b->slug }}" 
                               {{ $isSelected ? 'checked' : '' }}>
                        <span class="misutech_custom_box"></span>
                        <span class="misutech_check_text">{{ $b->name }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="misutech_modal_section">
            <h4 class="misutech_modal_section_title">Giá</h4>
            <div class="misutech_price_checkbox_grid">
                @foreach($priceBrackets as $bracket)
                    @php
                        $isPriceSelected = in_array($bracket['range'], $selectedPriceRanges);
                    @endphp
                    <label class="misutech_filter_check_item">
                        <input type="checkbox" 
                               class="misutech_price_cb" 
                               name="price_range[]" 
                               value="{{ $bracket['range'] }}" 
                               {{ $isPriceSelected ? 'checked' : '' }}>
                        <span class="misutech_custom_box"></span>
                        <span class="misutech_check_text">{{ $bracket['label'] }}</span>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="misutech_modal_section">
            <h4 class="misutech_modal_section_title">Sắp xếp theo</h4>
            <div class="misutech_sort_chips_grid">
                @foreach($sortOptions as $key => $label)
                    <button type="button" 
                            class="misutech_sort_chip {{ $currentSort === $key ? 'is_active' : '' }}" 
                            data-sort-value="{{ $key }}">
                        {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>
    </div>

    <div class="misutech_modal_footer">
        <button type="button" class="misutech_btn_modal_reset" data-reset-modal="all">Bỏ chọn</button>
        <button type="button" class="misutech_btn_modal_apply" data-apply-modal>
            Áp dụng bộ lọc
        </button>
    </div>
</div>

{{-- MODAL 3: BỘ LỌC THƯƠNG HIỆU (Ảnh 5) --}}
<div class="misutech_filter_modal" id="modal-brands" role="dialog" aria-modal="true" aria-labelledby="modal_brands_title">
    <div class="misutech_modal_header">
        <h3 class="misutech_modal_title" id="modal_brands_title">Bộ lọc Thương hiệu</h3>
        <button type="button" class="misutech_modal_close" data-close-modal aria-label="Đóng popup">✕</button>
    </div>

    <div class="misutech_modal_body">
        <div class="misutech_modal_search_box" style="margin-bottom: 16px;">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
            <input type="text" 
                   class="misutech_brand_search_input" 
                   placeholder="Tìm thương hiệu" 
                   aria-label="Tìm thương hiệu">
        </div>

        <div class="misutech_modal_brand_tiles_grid" data-searchable-brand-grid>
            @foreach($brandList as $b)
                @php
                    $isSelected = in_array($b->slug, $selectedBrands);
                    $modalLogoUrl = '';
                    $rawModalLogo = trim((string) ($b->logo ?? ''));
                    if ($rawModalLogo !== '') {
                        if (Str::startsWith($rawModalLogo, ['http://', 'https://', '/'])) {
                            $modalLogoUrl = $rawModalLogo;
                        } elseif (Str::startsWith($rawModalLogo, ['wp-content/', 'storage/'])) {
                            $modalLogoUrl = '/' . ltrim($rawModalLogo, '/');
                        } elseif (Str::startsWith($rawModalLogo, 'clients/imgs/brands/')) {
                            $modalLogoUrl = '/storage/' . ltrim($rawModalLogo, '/');
                        } else {
                            $modalLogoUrl = '/storage/clients/imgs/brands/' . ltrim($rawModalLogo, '/');
                        }
                    }
                @endphp
                <label class="misutech_modal_brand_tile misutech_brand_check_item {{ $isSelected ? 'is_active' : '' }}"
                       data-brand-name="{{ Str::lower($b->name) }}"
                       title="{{ $b->name }}">
                    <input type="checkbox"
                           class="misutech_brand_cb"
                           name="brand[]"
                           value="{{ $b->slug }}"
                           {{ $isSelected ? 'checked' : '' }}>
                    @if($modalLogoUrl !== '')
                        <img src="{{ $modalLogoUrl }}"
                             alt="{{ $b->name }}"
                             loading="lazy"
                             decoding="async"
                             class="misutech_modal_brand_logo"
                             onerror="this.dataset.fallbackApplied='1';this.style.display='none';if(this.nextElementSibling){this.nextElementSibling.style.display='inline-block';}">
                        <span class="misutech_modal_brand_text" style="display: none;">{{ $b->name }}</span>
                    @else
                        <span class="misutech_modal_brand_text">{{ $b->name }}</span>
                    @endif
                    <span class="misutech_modal_brand_check">✓</span>
                </label>
            @endforeach
        </div>
    </div>

    <div class="misutech_modal_footer">
        <button type="button" class="misutech_btn_modal_reset" data-reset-modal="brands">Bỏ chọn</button>
        <button type="button" class="misutech_btn_modal_apply" data-apply-modal>
            Áp dụng bộ lọc
        </button>
    </div>
</div>

{{-- MODAL 4: SẮP XẾP SẢN PHẨM NHANH --}}
<div class="misutech_filter_modal misutech_modal_small" id="modal-sort" role="dialog" aria-modal="true" aria-labelledby="modal_sort_title">
    <div class="misutech_modal_header">
        <h3 class="misutech_modal_title" id="modal_sort_title">Sắp xếp theo</h3>
        <button type="button" class="misutech_modal_close" data-close-modal aria-label="Đóng popup">✕</button>
    </div>

    <div class="misutech_modal_body">
        <div class="misutech_sort_list">
            @foreach($sortOptions as $key => $label)
                <button type="button" 
                        class="misutech_sort_list_item {{ $currentSort === $key ? 'is_active' : '' }}" 
                        data-sort-value="{{ $key }}">
                    <span>{{ $label }}</span>
                    @if($currentSort === $key)
                        <span class="misutech_sort_check">✓</span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>
</div>
