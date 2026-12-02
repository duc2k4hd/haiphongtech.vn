<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Clients\ShopController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

Route::prefix('v1')->group(function () {
    Route::get('/products/load-more', [ShopController::class, 'loadMore'])
        ->middleware('throttle:120,1')
        ->name('api.products.load-more');

    Route::get('/products/count', [ShopController::class, 'countProducts'])
        ->middleware('throttle:120,1')
        ->name('api.products.count');

    Route::get('/products/suggest', [ShopController::class, 'suggestProducts'])
        ->middleware('throttle:60,1')
        ->name('api.products.suggest');
        
    // Session-backed cart endpoints (view & contact only, no online checkout)
    Route::post('/cart/add', [ShopController::class, 'addCart'])
        ->middleware('web')
        ->middleware('throttle:60,1')
        ->name('api.cart.add');
        
    Route::post('/cart/update', [ShopController::class, 'updateCart'])
        ->middleware('web')
        ->name('api.cart.update');
        
    Route::post('/cart/clear', [ShopController::class, 'clearCart'])
        ->middleware('web')
        ->name('api.cart.clear');
});

// Staff Tracking Public & Tracker APIs
Route::prefix('tracking/v1')->group(function () {
    Route::get('/challenge', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'challenge']);
    Route::post('/check-mission', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'checkMission']);
    Route::post('/log', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'log']);
    Route::post('/verify-gear-password', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'verifyGearPassword']);
    Route::post('/verify-staff', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'verifyStaff']);
    Route::match(['get', 'post'], '/member-dashboard', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'memberDashboard']);
    Route::match(['get', 'post'], '/member-history', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'memberHistory']);
});

// Staff Tracking Payment Webhooks & Locked Member Withdrawal Endpoint
Route::prefix('staff-tracking/v1')->group(function () {
    Route::post('/sepay-webhook', [\App\Http\Controllers\Api\StaffTrackingWebhookController::class, 'sepayWebhook']);
    Route::post('/momo-ipn', [\App\Http\Controllers\Api\StaffTrackingWebhookController::class, 'momoIpn']);
    Route::match(['get', 'post'], '/vnpay-ipn', [\App\Http\Controllers\Api\StaffTrackingWebhookController::class, 'vnpayIpn']);
    Route::post('/withdrawals', [\App\Http\Controllers\Api\StaffTrackingPublicController::class, 'createWithdrawalDisabled']);
});
