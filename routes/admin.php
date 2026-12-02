<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Admins\AuthController;
use App\Http\Controllers\Admins\DashboardController;

Route::get('/', function () {
    return redirect()->route('admin.dashboard');
});

Route::middleware('guest:admin')->group(function () {
    Route::get('login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->name('login.post');
});

Route::middleware('auth:admin')->group(function () {
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('logout', [AuthController::class, 'logout'])->name('logout.get');
    Route::post('api/clear-cache', [AuthController::class, 'clearCache'])->name('clear_cache');
    Route::post('api/change-password', [AuthController::class, 'changePassword'])->name('change_password');
    Route::get('api/global-search', [DashboardController::class, 'globalSearch'])->name('global_search');
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Settings (Cấu hình hệ thống)
    Route::get('settings', [\App\Http\Controllers\Admins\SettingController::class, 'index'])->name('settings.index');
    Route::match(['get', 'post'], 'api/settings-list', [\App\Http\Controllers\Admins\SettingController::class, 'apiList'])->name('api.settings.list');
    Route::get('api/settings', [\App\Http\Controllers\Admins\SettingController::class, 'apiList']);
    Route::post('api/settings-save-all', [\App\Http\Controllers\Admins\SettingController::class, 'apiSaveAll'])->name('api.settings.save_all');
    Route::post('api/settings-test-mail', [\App\Http\Controllers\Admins\SettingController::class, 'apiTestMail'])->name('api.settings.test_mail');
    Route::post('api/settings', [\App\Http\Controllers\Admins\SettingController::class, 'apiStore'])->name('api.settings.store');
    Route::get('api/settings/{id}', [\App\Http\Controllers\Admins\SettingController::class, 'apiShow'])->name('api.settings.show');
    Route::delete('api/settings/{id}', [\App\Http\Controllers\Admins\SettingController::class, 'apiDestroy'])->name('api.settings.destroy');

    // Sitemap Management & Auto Generator
    Route::get('sitemaps', [\App\Http\Controllers\Admins\SitemapController::class, 'index'])->name('sitemaps.index');
    Route::get('api/sitemaps', [\App\Http\Controllers\Admins\SitemapController::class, 'apiGetInfo'])->name('api.sitemaps.info');
    Route::post('api/sitemaps/settings', [\App\Http\Controllers\Admins\SitemapController::class, 'apiSaveSettings'])->name('api.sitemaps.settings');
    Route::post('api/sitemaps/generate', [\App\Http\Controllers\Admins\SitemapController::class, 'apiGenerate'])->name('api.sitemaps.generate');

    // Banners
    Route::get('banners', [\App\Http\Controllers\Admins\BannerController::class, 'index'])->name('banners.index');
    Route::match(['get', 'post'], 'api/banners-list', [\App\Http\Controllers\Admins\BannerController::class, 'apiList'])->name('api.banners.list');
    Route::get('api/banners', [\App\Http\Controllers\Admins\BannerController::class, 'apiList']);
    Route::post('api/banners', [\App\Http\Controllers\Admins\BannerController::class, 'apiStore'])->name('api.banners.store');
    Route::get('api/banners/{id}', [\App\Http\Controllers\Admins\BannerController::class, 'apiShow'])->name('api.banners.show');
    Route::delete('api/banners/{id}', [\App\Http\Controllers\Admins\BannerController::class, 'apiDestroy'])->name('api.banners.destroy');
    Route::post('api/banners/toggle-status/{id}', [\App\Http\Controllers\Admins\BannerController::class, 'apiToggleStatus'])->name('api.banners.toggle');

    // Home Page Sections (Cấu hình danh mục, sản phẩm & banner 16/9 trang chủ)
    Route::get('home-sections', [\App\Http\Controllers\Admins\HomeSectionController::class, 'index'])->name('home_sections.index');
    Route::get('api/home-sections', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiList'])->name('api.home_sections.list');
    Route::get('api/home-sections/search-products', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiSearchProducts'])->name('api.home_sections.search_products');
    Route::post('api/home-sections', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiStore'])->name('api.home_sections.store');
    Route::post('api/home-sections/reorder', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiReorder'])->name('api.home_sections.reorder');
    Route::get('api/home-sections/{id}', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiShow'])->name('api.home_sections.show');
    Route::post('api/home-sections/{id}/toggle', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiToggle'])->name('api.home_sections.toggle');
    Route::delete('api/home-sections/{id}', [\App\Http\Controllers\Admins\HomeSectionController::class, 'apiDestroy'])->name('api.home_sections.destroy');
    
    // Support & Hotline Contacts (Sale, Warranty, Custom Departments)
    Route::get('support-contacts', [\App\Http\Controllers\Admins\SupportContactController::class, 'index'])->name('support_contacts.index');
    Route::match(['get', 'post'], 'api/support-contacts-list', [\App\Http\Controllers\Admins\SupportContactController::class, 'apiList'])->name('api.support_contacts.list');
    Route::get('api/support-contacts', [\App\Http\Controllers\Admins\SupportContactController::class, 'apiList']);
    Route::post('api/support-contacts', [\App\Http\Controllers\Admins\SupportContactController::class, 'apiStore'])->name('api.support_contacts.store');
    Route::get('api/support-contacts/{id}', [\App\Http\Controllers\Admins\SupportContactController::class, 'apiShow'])->name('api.support_contacts.show');
    Route::delete('api/support-contacts/{id}', [\App\Http\Controllers\Admins\SupportContactController::class, 'apiDestroy'])->name('api.support_contacts.destroy');
    Route::post('api/support-contacts/toggle-status/{id}', [\App\Http\Controllers\Admins\SupportContactController::class, 'apiToggleStatus'])->name('api.support_contacts.toggle');

    // Quotes Management (Báo giá dự án & sản phẩm)
    Route::get('quotes', [\App\Http\Controllers\Admins\QuoteController::class, 'index'])->name('quotes.index');
    Route::match(['get', 'post'], 'api/quotes', [\App\Http\Controllers\Admins\QuoteController::class, 'apiList'])->name('api.quotes.list');
    Route::get('api/quotes/{id}', [\App\Http\Controllers\Admins\QuoteController::class, 'apiShow'])->name('api.quotes.show');
    Route::post('api/quotes/send-email', [\App\Http\Controllers\Admins\QuoteController::class, 'apiSendEmail'])->name('api.quotes.send_email');
    Route::put('api/quotes/{id}/status', [\App\Http\Controllers\Admins\QuoteController::class, 'apiUpdateStatus'])->name('api.quotes.status');
    Route::delete('api/quotes/{id}', [\App\Http\Controllers\Admins\QuoteController::class, 'apiDestroy'])->name('api.quotes.destroy');
    Route::post('api/quotes-bulk-delete', [\App\Http\Controllers\Admins\QuoteController::class, 'apiBulkDestroy'])->name('api.quotes.bulk.destroy');

    // Contacts Management (Yêu cầu liên hệ & Tư vấn)
    Route::get('contacts', [\App\Http\Controllers\Admins\ContactController::class, 'index'])->name('contacts.index');
    Route::match(['get', 'post'], 'api/contacts', [\App\Http\Controllers\Admins\ContactController::class, 'apiList'])->name('api.contacts.list');
    Route::get('api/contacts/{id}', [\App\Http\Controllers\Admins\ContactController::class, 'apiShow'])->name('api.contacts.show');
    Route::put('api/contacts/{id}/status', [\App\Http\Controllers\Admins\ContactController::class, 'apiUpdateStatus'])->name('api.contacts.status');
    Route::delete('api/contacts/{id}', [\App\Http\Controllers\Admins\ContactController::class, 'apiDestroy'])->name('api.contacts.destroy');
    Route::post('api/contacts-bulk-delete', [\App\Http\Controllers\Admins\ContactController::class, 'apiBulkDestroy'])->name('api.contacts.bulk.destroy');

    // Products
    Route::get('products', [\App\Http\Controllers\Admins\ProductController::class, 'index'])->name('products.index');
    Route::match(['get', 'post'], 'api/products-list', [\App\Http\Controllers\Admins\ProductController::class, 'apiList'])->name('api.products.list');
    Route::get('api/products', [\App\Http\Controllers\Admins\ProductController::class, 'apiList']);
    Route::post('api/products', [\App\Http\Controllers\Admins\ProductController::class, 'apiStore'])->name('api.products.store');
    Route::post('api/products/store', [\App\Http\Controllers\Admins\ProductController::class, 'apiStore']);
    Route::get('api/products/{id}', [\App\Http\Controllers\Admins\ProductController::class, 'apiShow'])->name('api.products.show');
    Route::put('api/products/{id}', [\App\Http\Controllers\Admins\ProductController::class, 'apiUpdate'])->name('api.products.update');
    Route::delete('api/products/{id}', [\App\Http\Controllers\Admins\ProductController::class, 'apiDestroy'])->name('api.products.destroy');
    Route::post('api/products-bulk-delete', [\App\Http\Controllers\Admins\ProductController::class, 'apiBulkDestroy'])->name('api.products.bulk.destroy');
    Route::post('api/products/{id}/restore', [\App\Http\Controllers\Admins\ProductController::class, 'apiRestore'])->name('api.products.restore');
    Route::delete('api/products/{id}/force-delete', [\App\Http\Controllers\Admins\ProductController::class, 'apiForceDelete'])->name('api.products.force.destroy');
    Route::post('api/products-bulk-restore', [\App\Http\Controllers\Admins\ProductController::class, 'apiBulkRestore'])->name('api.products.bulk.restore');
    Route::post('api/products-bulk-force-delete', [\App\Http\Controllers\Admins\ProductController::class, 'apiBulkForceDelete'])->name('api.products.bulk.force.destroy');
    
    // Import / Export Products
    Route::get('api/products-export', [\App\Http\Controllers\Admins\ProductController::class, 'apiExport'])->name('api.products.export');
    Route::post('api/products-import-batch', [\App\Http\Controllers\Admins\ProductController::class, 'apiImportBatch'])->name('api.products.import.batch');

    // Brands (Thương hiệu / Hãng sản xuất)
    Route::get('brands', [\App\Http\Controllers\Admins\BrandController::class, 'index'])->name('brands.index');
    Route::match(['get', 'post'], 'api/brands-list', [\App\Http\Controllers\Admins\BrandController::class, 'apiList'])->name('api.brands.list');
    Route::get('api/brands', [\App\Http\Controllers\Admins\BrandController::class, 'apiList']);
    Route::post('api/brands', [\App\Http\Controllers\Admins\BrandController::class, 'apiStore'])->name('api.brands.store');
    Route::get('api/brands/{id}', [\App\Http\Controllers\Admins\BrandController::class, 'apiShow'])->name('api.brands.show');
    Route::put('api/brands/{id}', [\App\Http\Controllers\Admins\BrandController::class, 'apiUpdate'])->name('api.brands.update');
    Route::patch('api/brands/{id}/position', [\App\Http\Controllers\Admins\BrandController::class, 'apiUpdatePosition'])->name('api.brands.position');
    Route::delete('api/brands/{id}', [\App\Http\Controllers\Admins\BrandController::class, 'apiDestroy'])->name('api.brands.destroy');

    // Series (Dòng sản phẩm)
    Route::get('series', [\App\Http\Controllers\Admins\SeriesController::class, 'index'])->name('series.index');
    Route::match(['get', 'post'], 'api/series-list', [\App\Http\Controllers\Admins\SeriesController::class, 'apiList'])->name('api.series.list');
    Route::match(['get', 'post'], 'api/series', [\App\Http\Controllers\Admins\SeriesController::class, 'apiList']);
    Route::post('api/series', [\App\Http\Controllers\Admins\SeriesController::class, 'apiStore'])->name('api.series.store');
    Route::get('api/series/{id}', [\App\Http\Controllers\Admins\SeriesController::class, 'apiShow'])->name('api.series.show');
    Route::put('api/series/{id}', [\App\Http\Controllers\Admins\SeriesController::class, 'apiUpdate'])->name('api.series.update');
    Route::delete('api/series/{id}', [\App\Http\Controllers\Admins\SeriesController::class, 'apiDestroy'])->name('api.series.destroy');
    
    // Categories
    Route::get('categories', [\App\Http\Controllers\Admins\CategoryController::class, 'index'])->name('categories.index');
    Route::get('api/categories', [\App\Http\Controllers\Admins\CategoryController::class, 'apiList'])->name('categories.api.list');
    Route::post('api/categories', [\App\Http\Controllers\Admins\CategoryController::class, 'apiStore'])->name('categories.api.store');
    Route::get('api/categories/{id}', [\App\Http\Controllers\Admins\CategoryController::class, 'apiShow'])->name('categories.api.show');
    Route::delete('api/categories/{id}', [\App\Http\Controllers\Admins\CategoryController::class, 'apiDestroy'])->name('categories.api.destroy');
    Route::get('api/categories-export', [\App\Http\Controllers\Admins\CategoryController::class, 'apiExport'])->name('api.categories.export');
    Route::post('api/categories-import-batch', [\App\Http\Controllers\Admins\CategoryController::class, 'apiImportBatch'])->name('api.categories.import.batch');

    // Posts
    Route::get('posts', [\App\Http\Controllers\Admins\PostController::class, 'index'])->name('posts.index');
    Route::get('api/posts', [\App\Http\Controllers\Admins\PostController::class, 'apiList'])->name('api.posts.list');
    Route::post('api/posts', [\App\Http\Controllers\Admins\PostController::class, 'apiStore'])->name('api.posts.store');
    Route::get('api/posts/{id}', [\App\Http\Controllers\Admins\PostController::class, 'apiShow'])->name('api.posts.show');
    Route::put('api/posts/{id}', [\App\Http\Controllers\Admins\PostController::class, 'apiUpdate'])->name('api.posts.update');
    Route::delete('api/posts/{id}', [\App\Http\Controllers\Admins\PostController::class, 'apiDestroy'])->name('api.posts.destroy');
    Route::post('api/posts-bulk-delete', [\App\Http\Controllers\Admins\PostController::class, 'apiBulkDestroy'])->name('api.posts.bulk.destroy');
    Route::post('api/posts/{id}/restore', [\App\Http\Controllers\Admins\PostController::class, 'apiRestore'])->name('api.posts.restore');
    Route::delete('api/posts/{id}/force-delete', [\App\Http\Controllers\Admins\PostController::class, 'apiForceDelete'])->name('api.posts.force.destroy');
    Route::post('api/posts-bulk-restore', [\App\Http\Controllers\Admins\PostController::class, 'apiBulkRestore'])->name('api.posts.bulk.restore');
    Route::post('api/posts-bulk-force-delete', [\App\Http\Controllers\Admins\PostController::class, 'apiBulkForceDelete'])->name('api.posts.bulk.force.destroy');
    Route::get('api/posts-export', [\App\Http\Controllers\Admins\PostController::class, 'apiExport'])->name('api.posts.export');
    Route::post('api/posts-import-batch', [\App\Http\Controllers\Admins\PostController::class, 'apiImportBatch'])->name('api.posts.import.batch');

    // Media Manager
    Route::get('media', [\App\Http\Controllers\Admins\MediaController::class, 'index'])->name('media.index');

    // Browse & tree
    Route::get('api/media',          [\App\Http\Controllers\Admins\MediaController::class, 'apiBrowse'])->name('api.media.browse');
    Route::get('api/media/tree',     [\App\Http\Controllers\Admins\MediaController::class, 'apiFolderTree'])->name('api.media.tree');

    // Upload
    Route::post('api/media/upload',  [\App\Http\Controllers\Admins\MediaController::class, 'apiUpload'])->name('api.media.upload');

    // File operations
    Route::put('api/media/{id}',            [\App\Http\Controllers\Admins\MediaController::class, 'apiUpdate'])->name('api.media.update');
    Route::post('api/media/{id}/rename',    [\App\Http\Controllers\Admins\MediaController::class, 'apiRename'])->name('api.media.rename');
    Route::post('api/media/{id}/move',      [\App\Http\Controllers\Admins\MediaController::class, 'apiMove'])->name('api.media.move');
    Route::post('api/media/delete',         [\App\Http\Controllers\Admins\MediaController::class, 'apiDelete'])->name('api.media.delete');

    // Folder operations
    Route::post('api/media/folders',        [\App\Http\Controllers\Admins\MediaController::class, 'apiFolderCreate'])->name('api.media.folder.create');
    Route::put('api/media/folders',         [\App\Http\Controllers\Admins\MediaController::class, 'apiFolderRename'])->name('api.media.folder.rename');
    Route::delete('api/media/folders',      [\App\Http\Controllers\Admins\MediaController::class, 'apiFolderDelete'])->name('api.media.folder.delete');

    // Sync
    Route::post('api/media/sync',           [\App\Http\Controllers\Admins\MediaController::class, 'apiSync'])->name('api.media.sync');

    // =========================================================================
    // Staff Tracking & KPI Management (2-Layer Admin Permission)
    // =========================================================================
    Route::middleware('staff_tracking.admin')->group(function () {
        Route::prefix('staff-tracking')->name('staff_tracking.')->group(function () {
            Route::get('dashboard', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'index'])->name('dashboard');
            Route::get('logs', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'logsIndex'])->name('logs');
            Route::get('logs/export-csv', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'exportCsv'])->name('logs.export_csv');
            Route::get('personnel', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'index'])->name('personnel');
            Route::get('personnel/export-csv', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'exportCsv'])->name('personnel.export_csv');
            Route::get('assignments', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'index'])->name('assignments');
            Route::get('assignments/{id}/export-csv', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'exportAssignmentCsv'])->name('assignments.export_csv');
            Route::get('payouts', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'index'])->name('payouts');
            Route::get('settings', [\App\Http\Controllers\Admins\StaffTracking\SettingController::class, 'index'])->name('settings');
        });

        Route::prefix('api/staff-tracking')->name('api.staff_tracking.')->group(function () {
            // Dashboard & Logs
            Route::get('kpi', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'apiKpiStats'])->name('kpi');
            Route::get('logs', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'apiLogs'])->name('logs');
            Route::get('logs/{id}/behavior', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'apiLogBehavior'])->name('logs.behavior');
            Route::delete('logs/{id}', [\App\Http\Controllers\Admins\StaffTracking\DashboardController::class, 'apiDeleteLog'])->name('logs.destroy');

            // Personnel
            Route::get('personnel', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiList'])->name('personnel.list');
            Route::get('personnel/bank-by-phone', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiBankByPhone'])->name('personnel.bank_by_phone');
            Route::post('personnel', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiStore'])->name('personnel.store');
            Route::put('personnel/{id}', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiUpdate'])->name('personnel.update');
            Route::delete('personnel/{id}', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiDestroy'])->name('personnel.destroy');
            Route::delete('personnel-class', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiDestroyClass'])->name('personnel.destroy_class');
            Route::post('personnel/bulk-action', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiBulkAction'])->name('personnel.bulk');
            Route::post('personnel/import', [\App\Http\Controllers\Admins\StaffTracking\PersonnelController::class, 'apiImport'])->name('personnel.import');

            // Assignments & Round-Robin
            Route::get('products/search', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiSearchProducts'])->name('products.search');
            Route::get('assignments', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiList'])->name('assignments.list');
            Route::post('assignments', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiStore'])->name('assignments.store');
            Route::post('assignments/sync', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiSync'])->name('assignments.sync');
            Route::put('assignments/{id}', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiUpdate'])->name('assignments.update');
            Route::delete('assignments/{id}', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiDestroy'])->name('assignments.destroy');
            Route::get('assignments/{id}/details', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiDetails'])->name('assignments.details');
            Route::get('assignments/{id}/staff/{empCode}/details', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiStaffDetails'])->name('assignments.staff_details');
            Route::post('assignments/{id}/staff/{empCode}/toggle-manual-day', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiToggleManualDay'])->name('assignments.toggle_manual');
            Route::post('assignments/{id}/staff-setting', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiStaffSetting'])->name('assignments.staff_setting');
            Route::get('assignments/{id}/export-data', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiExportData'])->name('assignments.export_data');
            Route::get('assignments/{id}/round-robin-status', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiRoundRobinStatus'])->name('assignments.rr_status');
            Route::post('assignments/{id}/round-robin-reset', [\App\Http\Controllers\Admins\StaffTracking\AssignmentController::class, 'apiRoundRobinReset'])->name('assignments.rr_reset');

            // Payouts & Withdrawals
            Route::get('payouts', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiList'])->name('payouts.list');
            Route::post('payouts/recalculate', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiRecalculate'])->name('payouts.recalculate');
            Route::post('payouts/{id}/pay', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiPay'])->name('payouts.pay');
            Route::post('payouts/{id}/qr', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiGenerateQr'])->name('payouts.qr');
            Route::post('payouts/{id}/expire-qr', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiExpireQr'])->name('payouts.expire_qr');
            Route::get('payouts/{id}/status', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiStatus'])->name('payouts.status');
            Route::post('assignments/{id}/pay-all', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiPayAll'])->name('assignments.pay_all');
            Route::post('assignments/{id}/pay-phone-group', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiPayPhoneGroup'])->name('assignments.pay_phone_group');
            Route::get('withdrawals', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiWithdrawalsList'])->name('withdrawals.list');
            Route::post('withdrawals/{id}/transition', [\App\Http\Controllers\Admins\StaffTracking\PayoutController::class, 'apiWithdrawalTransition'])->name('withdrawals.transition');

            // Settings
            Route::get('settings', [\App\Http\Controllers\Admins\StaffTracking\SettingController::class, 'apiGet'])->name('settings.get');
            Route::post('settings', [\App\Http\Controllers\Admins\StaffTracking\SettingController::class, 'apiSave'])->name('settings.save');
            Route::post('settings/test/{gateway}', [\App\Http\Controllers\Admins\StaffTracking\SettingController::class, 'apiTestConnection'])->name('settings.test');
        });
    });
});
