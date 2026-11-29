@extends('admins.layouts.master')

@section('title', 'Cấu hình Danh mục & Banner Trang chủ')

@section('styles')
<style>
    .hcs-header-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 18px 22px;
        margin-bottom: 20px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
    }
    .hcs-section-card {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        padding: 16px 18px;
        margin-bottom: 14px;
        display: grid;
        grid-template-columns: 44px 1fr 220px 140px;
        gap: 16px;
        align-items: center;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .hcs-section-card:hover {
        border-color: #93c5fd;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05);
    }
    .hcs-section-card.is-inactive {
        opacity: 0.62;
        background: #f8fafc;
    }
    .hcs-order-col {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
    }
    .hcs-order-btn {
        width: 28px;
        height: 26px;
        border: 1px solid #cbd5e1;
        background: #fff;
        border-radius: 4px;
        cursor: pointer;
        font-size: 12px;
        color: #334155;
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }
    .hcs-order-btn:hover:not(:disabled) {
        background: #003b70;
        color: #fff;
        border-color: #003b70;
    }
    .hcs-order-btn:disabled {
        opacity: 0.35;
        cursor: not-allowed;
    }
    .hcs-order-num {
        font-size: 12px;
        font-weight: 700;
        color: #64748b;
    }
    .hcs-title-row {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 6px;
    }
    .hcs-title-row h5 {
        margin: 0;
        font-size: 15.5px;
        font-weight: 700;
        color: #0f172a;
    }
    .hcs-prod-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
        margin-top: 8px;
    }
    .hcs-prod-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        background: #f1f5f9;
        border: 1px solid #e2e8f0;
        border-radius: 4px;
        padding: 3px 8px 3px 4px;
        font-size: 12px;
        color: #334155;
        max-width: 220px;
    }
    .hcs-prod-chip img {
        width: 22px;
        height: 22px;
        object-fit: cover;
        border-radius: 3px;
        flex-shrink: 0;
    }
    .hcs-prod-chip span {
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }
    .hcs-banner-preview-box {
        width: 100%;
        aspect-ratio: 19 / 6;
        border-radius: 6px;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #94a3b8;
        font-size: 12px;
        position: relative;
    }
    .hcs-banner-preview-box img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    .hcs-banner-badge {
        position: absolute;
        top: 6px;
        right: 6px;
        font-size: 10px;
        padding: 2px 6px;
        border-radius: 3px;
        font-weight: 700;
    }
    .hcs-actions-col {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    /* Product Picker inside Modal */
    .hcs-picker-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 14px;
    }
    .hcs-picker-box {
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        background: #fff;
        display: flex;
        flex-direction: column;
        height: 320px;
        overflow: hidden;
    }
    .hcs-picker-head {
        padding: 8px 10px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        font-size: 12.5px;
        font-weight: 700;
        color: #334155;
        display: flex;
        align-items: center;
        justify-content: space-between;
    }
    .hcs-picker-list {
        flex: 1;
        overflow-y: auto;
        padding: 6px;
    }
    .hcs-picker-item {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 6px 8px;
        border: 1px solid #e2e8f0;
        border-radius: 6px;
        margin-bottom: 6px;
        background: #fff;
        font-size: 12.5px;
    }
    .hcs-picker-item img {
        width: 36px;
        height: 36px;
        object-fit: cover;
        border-radius: 4px;
        flex-shrink: 0;
        border: 1px solid #f1f5f9;
    }
    .hcs-picker-item-info {
        flex: 1;
        min-width: 0;
    }
    .hcs-picker-item-name {
        font-weight: 600;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .hcs-picker-item-meta {
        font-size: 11px;
        color: #64748b;
    }
    .hcs-modal-banner-preview {
        width: 100%;
        aspect-ratio: 19 / 6;
        border: 2px dashed #cbd5e1;
        border-radius: 8px;
        background: #f8fafc;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #64748b;
        font-size: 13px;
        cursor: pointer;
    }
    .hcs-modal-banner-preview img {
        width: 100%;
        height: 100%;
        object-fit: cover;
        display: block;
    }
    /* Searchable Hierarchical Category Dropdown */
    .hcs-cat-select {
        position: relative;
    }
    .hcs-cat-trigger {
        width: 100%;
        min-height: 38px;
        padding: 6px 34px 6px 12px;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        text-align: left;
        cursor: pointer;
        display: flex;
        align-items: center;
        justify-content: space-between;
        position: relative;
        transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .hcs-cat-trigger:hover {
        border-color: #94a3b8;
    }
    .hcs-cat-select.is-open .hcs-cat-trigger {
        border-color: #1e73be;
        box-shadow: 0 0 0 3px rgba(30, 115, 190, 0.12);
    }
    .hcs-cat-trigger-text {
        display: flex;
        flex-direction: column;
        min-width: 0;
        flex: 1;
    }
    .hcs-cat-trigger-main {
        font-size: 13.5px;
        font-weight: 600;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .hcs-cat-trigger-main.is-placeholder {
        color: #94a3b8;
        font-weight: 400;
    }
    .hcs-cat-trigger-sub {
        font-size: 11px;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .hcs-cat-caret {
        position: absolute;
        right: 11px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 16px;
        pointer-events: none;
        transition: transform 0.15s ease;
    }
    .hcs-cat-select.is-open .hcs-cat-caret {
        transform: translateY(-50%) rotate(180deg);
        color: #1e73be;
    }
    .hcs-cat-dropdown {
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 8px;
        box-shadow: 0 12px 28px rgba(15, 23, 42, 0.14);
        z-index: 1090;
        display: none;
        overflow: hidden;
    }
    .hcs-cat-select.is-open .hcs-cat-dropdown {
        display: block;
    }
    .hcs-cat-search-wrap {
        padding: 8px 10px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        position: relative;
    }
    .hcs-cat-search-wrap i {
        position: absolute;
        left: 19px;
        top: 50%;
        transform: translateY(-50%);
        color: #64748b;
        font-size: 16px;
        pointer-events: none;
    }
    .hcs-cat-search-input {
        width: 100%;
        height: 34px;
        padding: 4px 10px 4px 32px;
        border: 1px solid #cbd5e1;
        border-radius: 6px;
        font-size: 13px;
        color: #0f172a;
        background: #ffffff;
        outline: none;
    }
    .hcs-cat-search-input:focus {
        border-color: #1e73be;
        box-shadow: 0 0 0 2px rgba(30, 115, 190, 0.12);
    }
    .hcs-cat-options {
        max-height: 290px;
        overflow-y: auto;
        padding: 6px;
    }
    .hcs-cat-option {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 7px 10px;
        border-radius: 5px;
        cursor: pointer;
        transition: background 0.12s ease;
        margin-bottom: 1px;
    }
    .hcs-cat-option:hover {
        background: #f1f5f9;
    }
    .hcs-cat-option.is-selected {
        background: #e8f2fc;
        color: #0b4f8a;
    }
    .hcs-cat-option-left {
        display: flex;
        align-items: flex-start;
        gap: 6px;
        min-width: 0;
        flex: 1;
    }
    .hcs-cat-branch {
        color: #94a3b8;
        font-family: monospace;
        font-size: 12px;
        line-height: 1.4;
        flex-shrink: 0;
        user-select: none;
    }
    .hcs-cat-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #1e73be;
        margin-top: 6px;
        flex-shrink: 0;
    }
    .hcs-cat-opt-body {
        min-width: 0;
        flex: 1;
    }
    .hcs-cat-opt-name {
        font-size: 13px;
        line-height: 1.35;
        color: #334155;
        word-break: break-word;
    }
    .hcs-cat-option.depth-0 {
        background: #fafcff;
        border-top: 1px solid #f1f5f9;
        margin-top: 3px;
    }
    .hcs-cat-option.depth-0:first-child {
        margin-top: 0;
        border-top: none;
    }
    .hcs-cat-option.depth-0 .hcs-cat-opt-name {
        font-weight: 700;
        color: #0f172a;
        font-size: 13.5px;
    }
    .hcs-cat-option.depth-1 .hcs-cat-opt-name {
        font-weight: 600;
        color: #1e293b;
    }
    .hcs-cat-option.depth-2 .hcs-cat-opt-name,
    .hcs-cat-option.depth-3 .hcs-cat-opt-name {
        font-weight: 400;
        color: #475569;
        font-size: 12.5px;
    }
    .hcs-cat-option.is-selected .hcs-cat-opt-name {
        color: #0b4f8a;
        font-weight: 700;
    }
    .hcs-cat-opt-path {
        font-size: 11px;
        color: #64748b;
        margin-top: 1px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .hcs-cat-check {
        color: #1e73be;
        font-weight: 700;
        font-size: 14px;
        flex-shrink: 0;
    }
    .hcs-cat-empty {
        text-align: center;
        padding: 20px 12px;
        color: #94a3b8;
        font-size: 13px;
    }

    @media (max-width: 991px) {
        .hcs-section-card {
            grid-template-columns: 1fr;
        }
        .hcs-order-col {
            flex-direction: row;
        }
        .hcs-picker-grid {
            grid-template-columns: 1fr;
        }
    }
</style>
@endsection

@section('content')
<div class="container-fluid">
    <div class="hcs-header-card">
        <div>
            <h4 class="mb-1 font-weight-bold text-dark">
                <i class="mdi mdi-view-quilt text-primary mr-1"></i> Cấu hình Danh mục & Banner Trang chủ
            </h4>
            <p class="mb-0 text-muted" style="font-size: 13px;">
                Chọn danh mục hiển thị, sắp xếp thứ tự, chọn đích danh sản phẩm xuất hiện và cài banner riêng tỷ lệ 19/6 full width dưới mỗi danh mục.
            </p>
        </div>
        <div class="d-flex align-items-center" style="gap: 8px;">
            <a href="{{ route('home.index') }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="mdi mdi-open-in-new mr-1"></i> Xem Trang chủ
            </a>
            <button type="button" class="btn btn-primary btn-sm" onclick="openSectionModal()">
                <i class="mdi mdi-plus mr-1"></i> Thêm khối danh mục
            </button>
        </div>
    </div>

    <div id="hcsListContainer">
        <div class="text-center py-5 text-muted">
            <i class="mdi mdi-loading mdi-spin" style="font-size: 28px;"></i>
            <p class="mt-2 mb-0">Đang tải cấu hình trang chủ...</p>
        </div>
    </div>
</div>

{{-- Modal Thêm / Sửa Khối Danh Mục --}}
<div class="modal fade" id="hcsModal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title text-white" id="hcsModalTitle">Thêm khối danh mục trang chủ</h5>
                <button type="button" class="close text-white" data-dismiss="modal"><span>&times;</span></button>
            </div>
            <form id="hcsForm" onsubmit="saveSection(event)">
                @csrf
                <input type="hidden" id="hcsId" name="id" value="">
                <input type="hidden" id="hcsRemoveBanner" name="remove_banner" value="0">

                <div class="modal-body" style="max-height: 76vh; overflow-y: auto;">
                    <div class="row">
                        <div class="col-md-6 form-group">
                            <label class="font-weight-bold">Danh mục sản phẩm <span class="text-danger">*</span></label>
                            <input type="hidden" id="hcsCategoryId" name="category_id" value="" required>
                            <div class="hcs-cat-select" id="hcsCatSelect">
                                <button type="button" class="hcs-cat-trigger" id="hcsCatTrigger" onclick="toggleCategoryDropdown()">
                                    <span class="hcs-cat-trigger-text">
                                        <span class="hcs-cat-trigger-main is-placeholder" id="hcsCatTriggerMain">-- Chọn danh mục sản phẩm --</span>
                                        <span class="hcs-cat-trigger-sub" id="hcsCatTriggerSub" style="display: none;"></span>
                                    </span>
                                    <i class="mdi mdi-chevron-down hcs-cat-caret"></i>
                                </button>
                                <div class="hcs-cat-dropdown" id="hcsCatDropdown">
                                    <div class="hcs-cat-search-wrap">
                                        <i class="mdi mdi-magnify"></i>
                                        <input type="text" id="hcsCatSearchInput" class="hcs-cat-search-input"
                                            placeholder="Tìm nhanh danh mục (có dấu hoặc không dấu)..."
                                            autocomplete="off"
                                            oninput="renderCategoryOptions(this.value)">
                                    </div>
                                    <div class="hcs-cat-options" id="hcsCatOptions"></div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4 form-group">
                            <label class="font-weight-bold">Tiêu đề hiển thị (tùy chọn)</label>
                            <input type="text" id="hcsTitle" name="title" class="form-control" placeholder="Để trống sẽ lấy tên danh mục">
                        </div>
                        <div class="col-md-2 form-group">
                            <label class="font-weight-bold">Số SP tự động</label>
                            <input type="number" id="hcsProductLimit" name="product_limit" class="form-control" value="10" min="1" max="50">
                        </div>
                    </div>

                    <div class="d-flex align-items-center mb-3" style="gap: 24px;">
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="hcsIsActive" checked>
                            <label class="custom-control-label font-weight-bold" for="hcsIsActive">Hiển thị khối này trên trang chủ</label>
                        </div>
                        <div class="custom-control custom-switch">
                            <input type="checkbox" class="custom-control-input" id="hcsShowBanner" checked>
                            <label class="custom-control-label font-weight-bold" for="hcsShowBanner">Hiển thị Banner 19/6 bên dưới</label>
                        </div>
                    </div>

                    <hr>

                    {{-- Chọn sản phẩm hiển thị --}}
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap mb-2" style="gap: 8px;">
                            <div>
                                <h6 class="font-weight-bold mb-0 text-dark">Chọn sản phẩm xuất hiện trong danh mục</h6>
                                <small class="text-muted">Nếu không chọn sản phẩm nào, trang chủ sẽ tự động lấy các sản phẩm mới nhất của danh mục.</small>
                            </div>
                            <div class="custom-control custom-checkbox">
                                <input type="checkbox" class="custom-control-input" id="hcsOnlyInCategory" checked onchange="searchProducts()">
                                <label class="custom-control-label" for="hcsOnlyInCategory" style="font-size: 13px;">Chỉ tìm trong danh mục đã chọn</label>
                            </div>
                        </div>

                        <div class="input-group mb-2">
                            <input type="text" id="hcsProductSearchInput" class="form-control form-control-sm" placeholder="Nhập tên sản phẩm hoặc mã SKU để tìm..." oninput="debouncedSearchProducts()">
                            <div class="input-group-append">
                                <button type="button" class="btn btn-sm btn-outline-primary" onclick="searchProducts()">Tìm kiếm</button>
                            </div>
                        </div>

                        <div class="hcs-picker-grid">
                            <div class="hcs-picker-box">
                                <div class="hcs-picker-head">
                                    <span>Kết quả tìm kiếm</span>
                                    <span id="hcsSearchCount" class="badge badge-light">0</span>
                                </div>
                                <div class="hcs-picker-list" id="hcsSearchResults">
                                    <div class="text-center text-muted py-4">Chọn danh mục hoặc nhập từ khóa để tìm sản phẩm</div>
                                </div>
                            </div>

                            <div class="hcs-picker-box">
                                <div class="hcs-picker-head">
                                    <span>Sản phẩm sẽ hiển thị (<span id="hcsSelectedCount">0</span>)</span>
                                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="clearSelectedProducts()">Xóa hết</button>
                                </div>
                                <div class="hcs-picker-list" id="hcsSelectedList">
                                    <div class="text-center text-muted py-4">Chưa chọn sản phẩm thủ công (đang dùng chế độ tự động)</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <hr>

                    {{-- Banner 19/6 Full Width --}}
                    <div>
                        <h6 class="font-weight-bold mb-2 text-dark">Banner riêng bên dưới danh mục (Tỷ lệ 19/6 - Full Width)</h6>
                        <div class="row align-items-start">
                            <div class="col-md-6 mb-2">
                                <div class="hcs-modal-banner-preview" id="hcsBannerPreview" onclick="document.getElementById('hcsBannerFile').click()">
                                    <span>Nhấn để chọn ảnh Banner (khuyên dùng tỷ lệ 19:6, VD: 1900x600)</span>
                                </div>
                                <input type="file" id="hcsBannerFile" name="banner_file" accept="image/*" style="display: none;" onchange="previewBannerFile(this)">
                                <div class="mt-2 d-flex" style="gap: 8px;">
                                    <button type="button" class="btn btn-xs btn-outline-primary" onclick="document.getElementById('hcsBannerFile').click()">
                                        <i class="mdi mdi-upload"></i> Tải ảnh lên
                                    </button>
                                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="removeBannerImage()">
                                        <i class="mdi mdi-delete"></i> Xóa banner
                                    </button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="form-group mb-2">
                                    <label class="font-weight-bold mb-1" style="font-size: 12.5px;">Hoặc dán URL ảnh Banner</label>
                                    <input type="text" id="hcsBannerImageUrl" name="banner_image_url" class="form-control form-control-sm" placeholder="https://... hoặc /wp-content/uploads/..." oninput="previewBannerUrl(this.value)">
                                </div>
                                <div class="form-group mb-2">
                                    <label class="font-weight-bold mb-1" style="font-size: 12.5px;">Link khi bấm vào Banner</label>
                                    <input type="text" id="hcsBannerLink" name="banner_link" class="form-control form-control-sm" placeholder="VD: /bien-tan/ hoặc https://...">
                                </div>
                                <div class="form-group mb-0">
                                    <label class="font-weight-bold mb-1" style="font-size: 12.5px;">Mô tả ảnh (Alt SEO)</label>
                                    <input type="text" id="hcsBannerAlt" name="banner_alt" class="form-control form-control-sm" placeholder="Mô tả ngắn nội dung banner">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-dismiss="modal">Đóng</button>
                    <button type="submit" class="btn btn-primary" id="hcsSubmitBtn">
                        <i class="mdi mdi-content-save mr-1"></i> Lưu cấu hình
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    const HCS_ROUTES = {
        list: "{{ route('admin.api.home_sections.list') }}",
        store: "{{ route('admin.api.home_sections.store') }}",
        reorder: "{{ route('admin.api.home_sections.reorder') }}",
        searchProducts: "{{ route('admin.api.home_sections.search_products') }}",
        base: "{{ url('admin/api/home-sections') }}"
    };
    const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

    const HCS_CATEGORY_OPTIONS = @json($categoryOptions->values());

    let sectionsCache = [];
    let selectedProducts = [];
    let searchTimer = null;

    function normalizeVi(str) {
        return String(str ?? '')
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .replace(/đ/g, 'd')
            .replace(/Đ/g, 'D')
            .toLowerCase()
            .trim();
    }

    function toggleCategoryDropdown(forceOpen = null) {
        const box = document.getElementById('hcsCatSelect');
        const shouldOpen = forceOpen !== null ? forceOpen : !box.classList.contains('is-open');
        box.classList.toggle('is-open', shouldOpen);
        if (shouldOpen) {
            const searchInput = document.getElementById('hcsCatSearchInput');
            searchInput.value = '';
            renderCategoryOptions('');
            setTimeout(() => searchInput.focus(), 30);
        }
    }

    function setCategorySelection(catId, triggerSearch = false) {
        const hiddenInput = document.getElementById('hcsCategoryId');
        const mainEl = document.getElementById('hcsCatTriggerMain');
        const subEl = document.getElementById('hcsCatTriggerSub');
        const found = HCS_CATEGORY_OPTIONS.find(c => Number(c.id) === Number(catId));

        if (found) {
            hiddenInput.value = found.id;
            mainEl.textContent = found.name;
            mainEl.classList.remove('is-placeholder');
            if (found.parent_path) {
                subEl.textContent = found.parent_path;
                subEl.style.display = 'block';
            } else {
                subEl.textContent = '';
                subEl.style.display = 'none';
            }
        } else {
            hiddenInput.value = '';
            mainEl.textContent = '-- Chọn danh mục sản phẩm --';
            mainEl.classList.add('is-placeholder');
            subEl.textContent = '';
            subEl.style.display = 'none';
        }

        toggleCategoryDropdown(false);
        if (triggerSearch) {
            onCategoryChanged();
        }
    }

    function renderCategoryOptions(keyword = '') {
        const container = document.getElementById('hcsCatOptions');
        const selectedId = Number(document.getElementById('hcsCategoryId').value || 0);
        const normKw = normalizeVi(keyword);

        const filtered = normKw
            ? HCS_CATEGORY_OPTIONS.filter(c => normalizeVi(c.name).includes(normKw) || normalizeVi(c.label).includes(normKw))
            : HCS_CATEGORY_OPTIONS;

        if (!filtered.length) {
            container.innerHTML = `<div class="hcs-cat-empty">Không tìm thấy danh mục phù hợp với "${escapeHtml(keyword)}"</div>`;
            return;
        }

        container.innerHTML = filtered.map(c => {
            const isSelected = Number(c.id) === selectedId;
            const depth = normKw ? 0 : Math.min(Number(c.depth || 0), 4);
            const indentPx = normKw ? 0 : depth * 18;
            const prefixHtml = normKw
                ? `<span class="hcs-cat-dot"></span>`
                : (depth === 0
                    ? `<span class="hcs-cat-dot"></span>`
                    : `<span class="hcs-cat-branch">└─</span>`);
            const pathHtml = (normKw && c.parent_path)
                ? `<div class="hcs-cat-opt-path">${escapeHtml(c.parent_path)}</div>`
                : '';

            return `
                <div class="hcs-cat-option depth-${normKw ? 1 : depth} ${isSelected ? 'is-selected' : ''}"
                    style="padding-left: ${10 + indentPx}px;"
                    onclick="setCategorySelection(${c.id}, true)">
                    <div class="hcs-cat-option-left">
                        ${prefixHtml}
                        <div class="hcs-cat-opt-body">
                            <div class="hcs-cat-opt-name">${escapeHtml(c.name)}</div>
                            ${pathHtml}
                        </div>
                    </div>
                    ${isSelected ? '<span class="hcs-cat-check">✓</span>' : ''}
                </div>
            `;
        }).join('');
    }

    document.addEventListener('click', (e) => {
        const box = document.getElementById('hcsCatSelect');
        if (box && !box.contains(e.target)) {
            box.classList.remove('is-open');
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const box = document.getElementById('hcsCatSelect');
            if (box) box.classList.remove('is-open');
        }
    });

    document.addEventListener('DOMContentLoaded', () => {
        loadSections();
        renderCategoryOptions('');
    });

    async function loadSections() {
        const container = document.getElementById('hcsListContainer');
        try {
            const res = await fetch(HCS_ROUTES.list);
            const json = await res.json();
            sectionsCache = json.data || [];
            renderSections();
        } catch (err) {
            container.innerHTML = `<div class="alert alert-danger">Lỗi tải danh sách: ${err.message}</div>`;
        }
    }

    function renderSections() {
        const container = document.getElementById('hcsListContainer');
        if (!sectionsCache.length) {
            container.innerHTML = `
                <div class="card">
                    <div class="card-body text-center py-5">
                        <i class="mdi mdi-view-quilt text-muted" style="font-size: 46px;"></i>
                        <h5 class="mt-2 font-weight-bold text-dark">Chưa có khối danh mục trang chủ nào được cấu hình</h5>
                        <p class="text-muted mb-3">Hiện tại trang chủ đang tự động hiển thị 5 danh mục có nhiều sản phẩm nhất. Hãy bấm nút bên dưới để tùy chỉnh theo ý muốn.</p>
                        <button type="button" class="btn btn-primary" onclick="openSectionModal()">
                            <i class="mdi mdi-plus mr-1"></i> Thêm khối danh mục đầu tiên
                        </button>
                    </div>
                </div>
            `;
            return;
        }

        container.innerHTML = sectionsCache.map((sec, idx) => {
            const prodBadge = sec.selected_products.length > 0
                ? `<span class="badge badge-info">Chọn tay: ${sec.selected_products.length} sản phẩm</span>`
                : `<span class="badge badge-secondary">Tự động: ${sec.product_limit} SP mới nhất</span>`;

            const statusBadge = sec.is_active
                ? `<span class="badge badge-success">Đang hiển thị</span>`
                : `<span class="badge badge-warning">Đang ẩn</span>`;

            const chipsHtml = sec.selected_products.length > 0
                ? `<div class="hcs-prod-chips">${sec.selected_products.slice(0, 6).map(p => `
                    <div class="hcs-prod-chip" title="${escapeHtml(p.name)}">
                        <img src="${escapeHtml(p.thumbnail_url)}" alt="">
                        <span>${escapeHtml(p.name)}</span>
                    </div>
                `).join('')}${sec.selected_products.length > 6 ? `<span class="badge badge-light align-self-center">+${sec.selected_products.length - 6} SP nữa</span>` : ''}</div>`
                : '';

            const bannerHtml = sec.banner_url
                ? `<img src="${escapeHtml(sec.banner_url)}" alt="">
                   <span class="hcs-banner-badge ${sec.show_banner ? 'badge-success' : 'badge-secondary'}">${sec.show_banner ? '19:6 Bật' : 'Đang ẩn'}</span>`
                : `<span>Chưa cài banner 19/6</span>`;

            return `
                <div class="hcs-section-card ${sec.is_active ? '' : 'is-inactive'}">
                    <div class="hcs-order-col">
                        <button type="button" class="hcs-order-btn" onclick="moveSection(${idx}, -1)" ${idx === 0 ? 'disabled' : ''} title="Lên trên">▲</button>
                        <span class="hcs-order-num">#${idx + 1}</span>
                        <button type="button" class="hcs-order-btn" onclick="moveSection(${idx}, 1)" ${idx === sectionsCache.length - 1 ? 'disabled' : ''} title="Xuống dưới">▼</button>
                    </div>

                    <div>
                        <div class="hcs-title-row">
                            <h5>${escapeHtml(sec.display_title)}</h5>
                            ${statusBadge}
                            ${prodBadge}
                        </div>
                        <div class="text-muted" style="font-size: 12.5px;">
                            Danh mục gốc: <strong>${escapeHtml(sec.category_name)}</strong>
                            ${sec.banner_link ? ` • Link banner: <span class="text-primary">${escapeHtml(sec.banner_link)}</span>` : ''}
                        </div>
                        ${chipsHtml}
                    </div>

                    <div>
                        <div class="hcs-banner-preview-box">${bannerHtml}</div>
                    </div>

                    <div class="hcs-actions-col">
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="editSection(${sec.id})">
                            <i class="mdi mdi-pencil"></i> Chỉnh sửa
                        </button>
                        <button type="button" class="btn btn-sm ${sec.is_active ? 'btn-outline-warning' : 'btn-outline-success'}" onclick="toggleSection(${sec.id})">
                            <i class="mdi ${sec.is_active ? 'mdi-eye-off' : 'mdi-eye'}"></i> ${sec.is_active ? 'Ẩn khối' : 'Bật khối'}
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="deleteSection(${sec.id})">
                            <i class="mdi mdi-delete"></i> Xóa
                        </button>
                    </div>
                </div>
            `;
        }).join('');
    }

    function openSectionModal() {
        document.getElementById('hcsForm').reset();
        document.getElementById('hcsId').value = '';
        setCategorySelection('', false);
        document.getElementById('hcsRemoveBanner').value = '0';
        document.getElementById('hcsModalTitle').textContent = 'Thêm khối danh mục trang chủ';
        document.getElementById('hcsIsActive').checked = true;
        document.getElementById('hcsShowBanner').checked = true;
        document.getElementById('hcsProductLimit').value = 10;
        document.getElementById('hcsOnlyInCategory').checked = true;
        document.getElementById('hcsBannerPreview').innerHTML = '<span>Nhấn để chọn ảnh Banner (khuyên dùng tỷ lệ 19:6, VD: 1900x600)</span>';
        selectedProducts = [];
        renderSelectedProducts();
        document.getElementById('hcsSearchResults').innerHTML = '<div class="text-center text-muted py-4">Chọn danh mục hoặc nhập từ khóa để tìm sản phẩm</div>';
        document.getElementById('hcsSearchCount').textContent = '0';
        $('#hcsModal').modal('show');
    }

    async function editSection(id) {
        try {
            const res = await fetch(`${HCS_ROUTES.base}/${id}`);
            const json = await res.json();
            const sec = json.data;

            document.getElementById('hcsForm').reset();
            document.getElementById('hcsId').value = sec.id;
            document.getElementById('hcsRemoveBanner').value = '0';
            document.getElementById('hcsModalTitle').textContent = 'Chỉnh sửa khối danh mục trang chủ';
            setCategorySelection(sec.category_id, false);
            document.getElementById('hcsTitle').value = sec.title || '';
            document.getElementById('hcsProductLimit').value = sec.product_limit || 10;
            document.getElementById('hcsIsActive').checked = !!sec.is_active;
            document.getElementById('hcsShowBanner').checked = !!sec.show_banner;
            document.getElementById('hcsBannerLink').value = sec.banner_link || '';
            document.getElementById('hcsBannerAlt').value = sec.banner_alt || '';
            document.getElementById('hcsBannerImageUrl').value = (sec.banner_image && (sec.banner_image.startsWith('http') || sec.banner_image.startsWith('/'))) ? sec.banner_image : '';

            if (sec.banner_url) {
                document.getElementById('hcsBannerPreview').innerHTML = `<img src="${escapeHtml(sec.banner_url)}" alt="">`;
            } else {
                document.getElementById('hcsBannerPreview').innerHTML = '<span>Nhấn để chọn ảnh Banner (khuyên dùng tỷ lệ 19:6, VD: 1900x600)</span>';
            }

            selectedProducts = sec.selected_products || [];
            renderSelectedProducts();
            $('#hcsModal').modal('show');
            searchProducts();
        } catch (err) {
            toastr.error('Không thể tải chi tiết khối danh mục');
        }
    }

    function onCategoryChanged() {
        searchProducts();
    }

    function debouncedSearchProducts() {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(searchProducts, 260);
    }

    async function searchProducts() {
        const q = document.getElementById('hcsProductSearchInput').value.trim();
        const categoryId = document.getElementById('hcsCategoryId').value;
        const onlyInCategory = document.getElementById('hcsOnlyInCategory').checked ? '1' : '0';
        const resultsEl = document.getElementById('hcsSearchResults');

        if (!categoryId && !q) {
            resultsEl.innerHTML = '<div class="text-center text-muted py-4">Chọn danh mục hoặc nhập từ khóa để tìm sản phẩm</div>';
            return;
        }

        resultsEl.innerHTML = '<div class="text-center text-muted py-4"><i class="mdi mdi-loading mdi-spin"></i> Đang tìm...</div>';
        try {
            const params = new URLSearchParams({ q, category_id: categoryId, only_in_category: onlyInCategory });
            const res = await fetch(`${HCS_ROUTES.searchProducts}?${params.toString()}`);
            const json = await res.json();
            const items = json.data || [];
            document.getElementById('hcsSearchCount').textContent = items.length;

            if (!items.length) {
                resultsEl.innerHTML = '<div class="text-center text-muted py-4">Không tìm thấy sản phẩm phù hợp</div>';
                return;
            }

            const selectedSet = new Set(selectedProducts.map(p => Number(p.id)));
            resultsEl.innerHTML = items.map(p => {
                const isAdded = selectedSet.has(Number(p.id));
                const priceText = Number(p.sale_price || p.price || 0).toLocaleString('vi-VN') + 'đ';
                return `
                    <div class="hcs-picker-item">
                        <img src="${escapeHtml(p.thumbnail_url)}" alt="">
                        <div class="hcs-picker-item-info">
                            <div class="hcs-picker-item-name" title="${escapeHtml(p.name)}">${escapeHtml(p.name)}</div>
                            <div class="hcs-picker-item-meta">${p.sku ? 'SKU: ' + escapeHtml(p.sku) + ' • ' : ''}${priceText}</div>
                        </div>
                        <button type="button" class="btn btn-xs ${isAdded ? 'btn-success' : 'btn-outline-primary'}"
                            ${isAdded ? 'disabled' : ''}
                            onclick='addSelectedProduct(${JSON.stringify(p).replace(/'/g, "&#39;")})'>
                            ${isAdded ? 'Đã chọn' : '+ Chọn'}
                        </button>
                    </div>
                `;
            }).join('');
        } catch (err) {
            resultsEl.innerHTML = '<div class="text-center text-danger py-4">Lỗi tìm kiếm sản phẩm</div>';
        }
    }

    function addSelectedProduct(product) {
        if (selectedProducts.some(p => Number(p.id) === Number(product.id))) return;
        selectedProducts.push(product);
        renderSelectedProducts();
        searchProducts();
    }

    function removeSelectedProduct(id) {
        selectedProducts = selectedProducts.filter(p => Number(p.id) !== Number(id));
        renderSelectedProducts();
        searchProducts();
    }

    function moveSelectedProduct(index, delta) {
        const target = index + delta;
        if (target < 0 || target >= selectedProducts.length) return;
        const temp = selectedProducts[index];
        selectedProducts[index] = selectedProducts[target];
        selectedProducts[target] = temp;
        renderSelectedProducts();
    }

    function clearSelectedProducts() {
        selectedProducts = [];
        renderSelectedProducts();
        searchProducts();
    }

    function renderSelectedProducts() {
        const listEl = document.getElementById('hcsSelectedList');
        document.getElementById('hcsSelectedCount').textContent = selectedProducts.length;
        if (!selectedProducts.length) {
            listEl.innerHTML = '<div class="text-center text-muted py-4">Chưa chọn sản phẩm thủ công (tự động lấy sản phẩm mới nhất)</div>';
            return;
        }
        listEl.innerHTML = selectedProducts.map((p, idx) => `
            <div class="hcs-picker-item">
                <span class="badge badge-light">${idx + 1}</span>
                <img src="${escapeHtml(p.thumbnail_url)}" alt="">
                <div class="hcs-picker-item-info">
                    <div class="hcs-picker-item-name" title="${escapeHtml(p.name)}">${escapeHtml(p.name)}</div>
                    <div class="hcs-picker-item-meta">${p.sku ? 'SKU: ' + escapeHtml(p.sku) : 'ID #' + p.id}</div>
                </div>
                <div class="d-flex" style="gap: 3px;">
                    <button type="button" class="btn btn-xs btn-light" onclick="moveSelectedProduct(${idx}, -1)" ${idx === 0 ? 'disabled' : ''}>▲</button>
                    <button type="button" class="btn btn-xs btn-light" onclick="moveSelectedProduct(${idx}, 1)" ${idx === selectedProducts.length - 1 ? 'disabled' : ''}>▼</button>
                    <button type="button" class="btn btn-xs btn-outline-danger" onclick="removeSelectedProduct(${p.id})">✕</button>
                </div>
            </div>
        `).join('');
    }

    function previewBannerFile(input) {
        if (input.files && input.files[0]) {
            document.getElementById('hcsRemoveBanner').value = '0';
            document.getElementById('hcsBannerImageUrl').value = '';
            const reader = new FileReader();
            reader.onload = e => {
                document.getElementById('hcsBannerPreview').innerHTML = `<img src="${e.target.result}" alt="">`;
            };
            reader.readAsDataURL(input.files[0]);
        }
    }

    function previewBannerUrl(url) {
        const trimmed = (url || '').trim();
        if (trimmed) {
            document.getElementById('hcsRemoveBanner').value = '0';
            document.getElementById('hcsBannerFile').value = '';
            document.getElementById('hcsBannerPreview').innerHTML = `<img src="${escapeHtml(trimmed)}" alt="">`;
        }
    }

    function removeBannerImage() {
        document.getElementById('hcsRemoveBanner').value = '1';
        document.getElementById('hcsBannerFile').value = '';
        document.getElementById('hcsBannerImageUrl').value = '';
        document.getElementById('hcsBannerPreview').innerHTML = '<span>Đã gỡ banner (bấm Lưu để áp dụng)</span>';
    }

    async function saveSection(e) {
        e.preventDefault();
        if (!document.getElementById('hcsCategoryId').value) {
            toastr.warning('Vui lòng chọn danh mục sản phẩm');
            toggleCategoryDropdown(true);
            return;
        }
        const btn = document.getElementById('hcsSubmitBtn');
        btn.disabled = true;

        try {
            const formData = new FormData(document.getElementById('hcsForm'));
            formData.set('is_active', document.getElementById('hcsIsActive').checked ? '1' : '0');
            formData.set('show_banner', document.getElementById('hcsShowBanner').checked ? '1' : '0');
            formData.set('product_ids', JSON.stringify(selectedProducts.map(p => Number(p.id))));

            const res = await fetch(HCS_ROUTES.store, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
                body: formData
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                throw new Error(json.message || 'Lưu thất bại');
            }
            toastr.success(json.message);
            $('#hcsModal').modal('hide');
            loadSections();
        } catch (err) {
            toastr.error(err.message || 'Có lỗi xảy ra khi lưu');
        } finally {
            btn.disabled = false;
        }
    }

    async function moveSection(index, delta) {
        const target = index + delta;
        if (target < 0 || target >= sectionsCache.length) return;
        const temp = sectionsCache[index];
        sectionsCache[index] = sectionsCache[target];
        sectionsCache[target] = temp;
        renderSections();

        try {
            const res = await fetch(HCS_ROUTES.reorder, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' },
                body: JSON.stringify({ ids: sectionsCache.map(s => s.id) })
            });
            const json = await res.json();
            if (json.success) toastr.success(json.message);
        } catch (err) {
            toastr.error('Lỗi cập nhật thứ tự');
            loadSections();
        }
    }

    async function toggleSection(id) {
        try {
            const res = await fetch(`${HCS_ROUTES.base}/${id}/toggle`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' }
            });
            const json = await res.json();
            if (json.success) {
                toastr.success(json.message);
                loadSections();
            }
        } catch (err) {
            toastr.error('Lỗi thay đổi trạng thái');
        }
    }

    function deleteSection(id) {
        Swal.fire({
            title: 'Xóa khối danh mục này?',
            text: 'Khối này sẽ bị gỡ khỏi trang chủ (danh mục và sản phẩm gốc không bị ảnh hưởng).',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Xóa ngay',
            cancelButtonText: 'Hủy'
        }).then(async (result) => {
            if (!result.value) return;
            try {
                const res = await fetch(`${HCS_ROUTES.base}/${id}`, {
                    method: 'DELETE',
                    headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, 'Accept': 'application/json' }
                });
                const json = await res.json();
                if (json.success) {
                    toastr.success(json.message);
                    loadSections();
                }
            } catch (err) {
                toastr.error('Lỗi khi xóa');
            }
        });
    }

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[m]));
    }
</script>
@endsection
