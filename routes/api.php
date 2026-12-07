<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\WarehouseApiController;
use App\Http\Controllers\Api\CartApiController;
use App\Http\Controllers\Api\AddressApiController;
use App\Http\Controllers\Api\OrderApiController;
use App\Http\Controllers\Api\ProductApiController;
use App\Http\Controllers\Api\UserApiController;
use App\Http\Controllers\Api\OngkirApiController;

// Public routes (no authentication required)
Route::prefix('warehouses')->group(function () {
    Route::get('/', [WarehouseApiController::class, 'index'])->name('api.warehouses.index');
    Route::get('/all-with-products', [WarehouseApiController::class, 'getAllWithProducts'])->name('api.warehouses.all-with-products');
    Route::get('/{warehouse}/products', [WarehouseApiController::class, 'getProducts'])->name('api.warehouses.products');
});

// Products routes (public for chatbot knowledge base)
Route::prefix('products')->group(function () {
    Route::get('/', [ProductApiController::class, 'index'])->name('api.products.index');
    Route::get('/all', [ProductApiController::class, 'getAll'])->name('api.products.all');
});

// User routes (public - no authentication required)
Route::prefix('users')->group(function () {
    Route::get('/current', [UserApiController::class, 'getCurrentUser'])->name('api.users.current');
    Route::get('/search', [UserApiController::class, 'getUser'])->name('api.users.search');
});

// Cart routes (public - no authentication required)
Route::prefix('cart')->group(function () {
    Route::get('/', [CartApiController::class, 'index'])->name('api.cart.index');
    Route::post('/', [CartApiController::class, 'store'])->name('api.cart.store');
    Route::put('/{id}', [CartApiController::class, 'update'])->name('api.cart.update');
    Route::delete('/{id}', [CartApiController::class, 'destroy'])->name('api.cart.destroy');
    Route::delete('/', [CartApiController::class, 'clear'])->name('api.cart.clear');
});

// Address routes (public - no authentication required)
Route::prefix('addresses')->group(function () {
    Route::get('/', [AddressApiController::class, 'index'])->name('api.addresses.index');
    Route::post('/', [AddressApiController::class, 'store'])->name('api.addresses.store');
    Route::put('/{id}', [AddressApiController::class, 'update'])->name('api.addresses.update');
    Route::delete('/{id}', [AddressApiController::class, 'destroy'])->name('api.addresses.destroy');
    
    // Address helper routes
    Route::get('/provinces', [AddressApiController::class, 'getProvinces'])->name('api.addresses.provinces');
    Route::get('/regencies', [AddressApiController::class, 'getRegencies'])->name('api.addresses.regencies');
    Route::get('/districts', [AddressApiController::class, 'getDistricts'])->name('api.addresses.districts');
    Route::get('/villages', [AddressApiController::class, 'getVillages'])->name('api.addresses.villages');
});

// Order routes (public - no authentication required)
Route::prefix('orders')->group(function () {
    Route::get('/', [OrderApiController::class, 'index'])->name('api.orders.index');
    Route::get('/expeditions', [OrderApiController::class, 'getExpeditions'])->name('api.orders.expeditions');
    Route::post('/expeditions/services', [OrderApiController::class, 'getExpeditionServices'])->name('api.orders.expedition-services');
    Route::post('/finance-approval', [OrderApiController::class, 'updateFinanceApproval'])->name('api.orders.finance-approval');
    Route::post('/', [OrderApiController::class, 'store'])->name('api.orders.store');
    Route::get('/{id}', [OrderApiController::class, 'show'])->name('api.orders.show');
    Route::put('/{id}/status', [OrderApiController::class, 'updateStatus'])->name('api.orders.update-status');
    Route::post('/{id}/edms-approval', [OrderApiController::class, 'requestEdmsApproval'])->name('api.orders.edms-approval');
});

// Ongkir route
Route::get('/ongkir', [OngkirApiController::class, 'index'])->name('api.ongkir');

// Webhook routes
Route::prefix('webhooks')->group(function () {
    Route::get('/meta', [\App\Http\Controllers\Api\MetaWebhookController::class, 'verify'])->name('api.webhooks.meta.verify');
    Route::post('/meta', [\App\Http\Controllers\Api\MetaWebhookController::class, 'handle'])->name('api.webhooks.meta.handle');
    Route::get('/lalamove', [\App\Http\Controllers\Api\LalamoveWebhookController::class, 'verify'])->name('api.webhooks.lalamove.verify');
    Route::post('/lalamove', [\App\Http\Controllers\Api\LalamoveWebhookController::class, 'handle'])->name('api.webhooks.lalamove.handle');
    Route::post('/lion-parcel', [\App\Http\Controllers\Api\LionParcelWebhookController::class, 'handle'])->name('api.webhooks.lion-parcel.handle');
    // WMS: batch sales order berubah (mis. diubah manual di QAD) → update allocated_batches
    Route::post('/wms/sales-orders/batches', [\App\Http\Controllers\Api\WmsBatchUpdateController::class, 'update'])->name('api.webhooks.wms.batches');
});

// Faspay SNAP VA & Payment Notification routes
Route::prefix('faspay')->group(function () {
    Route::post('/snap/inquiry', [\App\Http\Controllers\Api\FaspaySnapController::class, 'inquiry'])->name('api.faspay.snap.inquiry');
    Route::post('/snap/payment', [\App\Http\Controllers\Api\FaspaySnapController::class, 'payment'])->name('api.faspay.snap.payment');
    Route::post('/payment-inquiry', [\App\Http\Controllers\Api\FaspaySnapController::class, 'inquiry'])->name('api.faspay.payment-inquiry');
    Route::post('/payment-notification', [\App\Http\Controllers\Api\FaspaySnapController::class, 'paymentNotification'])->name('api.faspay.payment-notification');

    // Standar SNAP BI (V1.0) jika Base URL Merchant di Faspay diset: https://dev.rasaconnect.com/api/faspay
    Route::prefix('v1.0/transfer-va')->group(function () {
        Route::post('/inquiry', [\App\Http\Controllers\Api\FaspaySnapController::class, 'inquiry'])->name('api.faspay.v1.inquiry');
        Route::post('/payment', [\App\Http\Controllers\Api\FaspaySnapController::class, 'payment'])->name('api.faspay.v1.payment');
    });
});

// Standar SNAP BI (V1.0) jika Base URL Merchant di Faspay diset: https://dev.rasaconnect.com/api
Route::prefix('v1.0/transfer-va')->group(function () {
    Route::post('/inquiry', [\App\Http\Controllers\Api\FaspaySnapController::class, 'inquiry'])->name('api.v1.inquiry');
    Route::post('/payment', [\App\Http\Controllers\Api\FaspaySnapController::class, 'payment'])->name('api.v1.payment');
});

Route::prefix('v1.0/qr')->group(function () {
    Route::post('/qr-mpm-notify', [\App\Http\Controllers\Api\FaspaySnapController::class, 'qrMpmNotify'])->name('api.v1.qr.notify');
});

Route::prefix('v1.0/debit')->group(function () {
    Route::post('/notify', [\App\Http\Controllers\Api\FaspaySnapController::class, 'debitNotify'])->name('api.v1.debit.notify');
});

// Pencatatan penjualan dari sistem eksternal distributor (key per distributor)
Route::prefix('v1/distributor')->middleware(['distributor.api.key', 'throttle:distributor-api'])->group(function () {
    Route::post('/sales', [\App\Http\Controllers\Api\DistributorExternalSaleController::class, 'store'])->name('api.distributor.sales.store');
    // Nomor SO sistem eksternal boleh mengandung garis miring, mis. SO/2026/001
    Route::get('/sales/{externalOrderNumber}', [\App\Http\Controllers\Api\DistributorExternalSaleController::class, 'show'])->where('externalOrderNumber', '.*')->name('api.distributor.sales.show');
    Route::get('/products', [\App\Http\Controllers\Api\DistributorExternalSaleController::class, 'products'])->name('api.distributor.products');
    Route::get('/categories', [\App\Http\Controllers\Api\DistributorExternalSaleController::class, 'categories'])->name('api.distributor.categories');
    Route::get('/brands', [\App\Http\Controllers\Api\DistributorExternalSaleController::class, 'brands'])->name('api.distributor.brands');
});

// External Application API - QRIS Service (Protected by X-API-KEY)
Route::prefix('v1/external/qris')->middleware('external.api.key')->group(function () {
    Route::post('/rdi/generate', [\App\Http\Controllers\Api\ExternalQrisController::class, 'generateRdi'])->name('api.external.qris.rdi.generate');
    Route::post('/generate', [\App\Http\Controllers\Api\ExternalQrisController::class, 'generate'])->name('api.external.qris.generate');
    Route::get('/status/{referenceNo}', [\App\Http\Controllers\Api\ExternalQrisController::class, 'status'])->name('api.external.qris.status');
    Route::post('/resend-webhook/{referenceNo}', [\App\Http\Controllers\Api\ExternalQrisController::class, 'resendWebhook'])->name('api.external.qris.resend-webhook');
});

// API GMV (read-only, dilindungi X-API-KEY = RASACONNECT_API_KEY)
Route::prefix('v1/gmv')->middleware(['gmv.api.key', 'throttle:60,1'])->group(function () {
    Route::get('/', [\App\Http\Controllers\Api\GmvApiController::class, 'summary'])->name('api.gmv.summary');
    Route::get('/daily', [\App\Http\Controllers\Api\GmvApiController::class, 'daily'])->name('api.gmv.daily');
});

// API laporan forecast distributor (read-only, X-API-KEY = FORECAST_API_KEY)
Route::get('v1/forecast/distributors', [\App\Http\Controllers\Api\DistributorForecastApiController::class, 'index'])
    ->middleware([\App\Http\Middleware\VerifyForecastApiKey::class, 'throttle:60,1'])
    ->name('api.forecast.distributors');
