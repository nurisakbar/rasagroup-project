<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', [App\Http\Controllers\HomeController::class, 'index'])->name('home');
Route::get('/menus', [App\Http\Controllers\MenuPublicController::class, 'index'])->name('menus.index');
Route::get('/menu/{slug}', [App\Http\Controllers\MenuPublicController::class, 'show'])->name('menus.show');
Route::post('/menu/{slug}/add-composition-to-cart', [App\Http\Controllers\MenuPublicController::class, 'addCompositionToCart'])->name('menus.add-composition-to-cart');
Route::get('/about', [App\Http\Controllers\PageController::class, 'about'])->name('about');
Route::get('/contact', [App\Http\Controllers\PageController::class, 'contact'])->name('contact');
Route::get('/kebijakan-privasi', [App\Http\Controllers\PageController::class, 'privacy'])->name('privacy');
Route::get('/p/{slug}', [App\Http\Controllers\PageController::class, 'show'])->name('pages.show');
Route::get('/saluran-informasi', [App\Http\Controllers\InformationChannelController::class, 'index'])->name('information-channels.index');
Route::get('/saluran-informasi/{slug}', [App\Http\Controllers\InformationChannelController::class, 'show'])->name('information-channels.show');
Route::post('/saluran-informasi/{slug}/comment', [App\Http\Controllers\InformationChannelController::class, 'storeComment'])->name('information-channels.comment')->middleware('auth');

// Xendit & Faspay Webhook (no CSRF protection needed)
Route::post('/webhooks/faspay', [App\Http\Controllers\FaspayWebhookController::class, 'handle'])->name('webhooks.faspay');
Route::post('/webhooks/faspay/ewallet', [App\Http\Controllers\FaspayWebhookController::class, 'handle'])->name('webhooks.faspay.ewallet');

// Landing Page Faspay E-Wallet & PG (ShopeePay, DANA, OVO, LinkAja, QRIS, dll) - Tanpa kata 'return'
Route::match(['get', 'post'], '/faspay/ewallet', [App\Http\Controllers\FaspayWebhookController::class, 'returnUrl'])->name('faspay.ewallet');
Route::match(['get', 'post'], '/faspay/ewallet/landing', [App\Http\Controllers\FaspayWebhookController::class, 'returnUrl'])->name('faspay.ewallet.landing');
Route::match(['get', 'post'], '/faspay/ewallet/finish', [App\Http\Controllers\FaspayWebhookController::class, 'returnUrl'])->name('faspay.ewallet.finish');

// Alias Return URL Umum
Route::match(['get', 'post'], '/faspay/return', [App\Http\Controllers\FaspayWebhookController::class, 'returnUrl'])->name('faspay.return');
Route::match(['get', 'post'], '/faspay/finish', [App\Http\Controllers\FaspayWebhookController::class, 'returnUrl'])->name('faspay.finish');

// Standard SNAP BI (V1.0) untuk Faspay jika Base URL Merchant di Faspay diset ke: https://dev.rasaconnect.com
Route::prefix('v1.0/transfer-va')->group(function () {
    Route::post('/inquiry', [\App\Http\Controllers\Api\FaspaySnapController::class, 'inquiry'])->name('web.faspay.v1.inquiry');
    Route::post('/payment', [\App\Http\Controllers\Api\FaspaySnapController::class, 'payment'])->name('web.faspay.v1.payment');
});

// Faspay SNAP BI (V1.0) QRIS Webhook
Route::prefix('v1.0/qr')->group(function () {
    Route::post('/qr-mpm-notify', [\App\Http\Controllers\Api\FaspaySnapController::class, 'qrMpmNotify'])->name('web.faspay.v1.qr.notify');
});


// Redirect old dashboard based on user role
Route::get('/dashboard', function () {
    $user = auth()->user();
    
    if (in_array($user->role, ['agent', 'super_admin', 'ecommerce', 'brand_marketing', 'sales', 'finance'])) {
        return redirect()->route('admin.dashboard');
    }
    
    if ($user->role === 'warehouse' && $user->warehouse_id) {
        return redirect()->route('warehouse.dashboard');
    }
    
    if ($user->role === 'driippreneur') {
        return redirect()->route('driippreneur.dashboard');
    }
    
    if ($user->role === 'distributor') {
        return redirect()->route('buyer.dashboard');
    }
    
    return redirect()->route('buyer.dashboard');
})->middleware(['auth', 'wa.verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Affiliator Auth Routes
Route::middleware('guest')->group(function () {
    Route::get('/register/affiliator', [App\Http\Controllers\Affiliator\Auth\AffiliatorRegisterController::class, 'create'])->name('affiliator.register');
    Route::post('/register/affiliator', [App\Http\Controllers\Affiliator\Auth\AffiliatorRegisterController::class, 'store']);
});

require __DIR__.'/auth.php';

// Public Routes
Route::get('/products', [App\Http\Controllers\ProductController::class, 'index'])->name('products.index');
Route::get('/products/search-suggestions', [App\Http\Controllers\ProductController::class, 'searchSuggestions'])->name('products.search-suggestions');
Route::get('/products/quick-view/{product}', [App\Http\Controllers\ProductController::class, 'quickView'])->name('products.quick-view');
Route::get('/products/{product}', [App\Http\Controllers\ProductController::class, 'show'])->name('products.show');
Route::get('/promo', [App\Http\Controllers\PromoController::class, 'index'])->name('promo.index');
Route::get('/promo/bonus/{bonusRule}', [App\Http\Controllers\PromoController::class, 'bonus'])->name('promo.bonus.show');
Route::get('/promo/{slug}', [App\Http\Controllers\PromoController::class, 'show'])->name('promo.show');

// Hub & Distributor Routes
// Route::get('/hubs', [App\Http\Controllers\HubController::class, 'index'])->name('hubs.index');
Route::get('/hubs/search-ajax', [App\Http\Controllers\HubController::class, 'searchAjax'])->name('hubs.search-ajax');
Route::get('/hubs/get-regencies', [App\Http\Controllers\HubController::class, 'getRegencies'])->name('hubs.get-regencies');
Route::get('/hubs/nearby', [App\Http\Controllers\HubController::class, 'getNearbyHubs'])->name('hubs.nearby');
Route::get('/hubs/check-stock', [App\Http\Controllers\HubController::class, 'checkStock'])->name('hubs.check-stock');
Route::post('/hubs/detect-nearest', [App\Http\Controllers\HubController::class, 'detectNearestHub'])->name('hubs.detect-nearest');
Route::post('/hubs/select', [App\Http\Controllers\HubController::class, 'select'])->name('hubs.select');
Route::get('/hubs/{warehouse}', [App\Http\Controllers\HubController::class, 'show'])->name('hubs.show');

// Cart Routes
Route::get('/cart/product-stock/{product}', [App\Http\Controllers\CartController::class, 'getProductStock'])->name('cart.product-stock');
Route::get('/cart/{product}', function (\App\Models\Product $product) {
    return redirect()->route('products.show', $product);
})->name('cart.product-redirect');

Route::middleware(['auth', 'wa.verified', \App\Http\Middleware\PreventSuperAdminFromBuyer::class])->group(function () {
    Route::get('/cart', [App\Http\Controllers\CartController::class, 'index'])->name('cart.index');
    Route::get('/bonus-pembelian', [App\Http\Controllers\CartController::class, 'bonus'])->name('cart.bonus');
    Route::post('/bonus-pembelian/pilih', [App\Http\Controllers\CartController::class, 'chooseBonus'])->name('cart.bonus.choose');
    Route::post('/cart/bulk-delete', [App\Http\Controllers\CartController::class, 'bulkDelete'])->name('cart.bulk-delete');
    Route::post('/cart/{product}', [App\Http\Controllers\CartController::class, 'store'])->name('cart.store');
    Route::delete('/cart/clear', [App\Http\Controllers\CartController::class, 'clear'])->name('cart.clear');
    Route::delete('/cart/remove-out-of-stock', [App\Http\Controllers\CartController::class, 'removeOutOfStock'])->name('cart.remove-out-of-stock');
    Route::post('/cart/update-quantity/{product}', [App\Http\Controllers\CartController::class, 'updateQuantityByProduct'])->name('cart.update-quantity');
    Route::put('/cart/{cart}', [App\Http\Controllers\CartController::class, 'update'])->name('cart.update');
    Route::delete('/cart/{cart}', [App\Http\Controllers\CartController::class, 'destroy'])->name('cart.destroy');
});

Route::middleware('auth')->group(function () {
    // Other auth routes...
});

// Checkout Routes
Route::middleware(['auth', 'wa.verified', \App\Http\Middleware\PreventSuperAdminFromBuyer::class])->group(function () {
    Route::get('/checkout', [App\Http\Controllers\CheckoutController::class, 'index'])->name('checkout.index');
    Route::post('/checkout', [App\Http\Controllers\CheckoutController::class, 'store'])->name('checkout.store');
    Route::get('/checkout/calculate-shipping', [App\Http\Controllers\CheckoutController::class, 'calculateShipping'])->name('checkout.calculate-shipping');
    Route::get('/checkout/check-stock', [App\Http\Controllers\CheckoutController::class, 'checkStock'])->name('checkout.check-stock');
    Route::get('/checkout/expedition-services', [App\Http\Controllers\CheckoutController::class, 'getExpeditionServices'])->name('checkout.expedition-services');
    Route::get('/checkout/success/{order}', [App\Http\Controllers\CheckoutController::class, 'success'])->name('checkout.success');
    Route::get('/checkout/success/{order}/payment-status', [App\Http\Controllers\CheckoutController::class, 'successPaymentStatus'])->name('checkout.success.payment-status');
});

// Buyer Routes
Route::prefix('buyer')->name('buyer.')->middleware(['auth', 'wa.verified', \App\Http\Middleware\PreventSuperAdminFromBuyer::class])->group(function () {
    Route::get('/dashboard', [App\Http\Controllers\Buyer\DashboardController::class, 'index'])->name('dashboard');
    Route::post('/subdist/warehouse', [App\Http\Controllers\Buyer\SubdistWarehouseController::class, 'select'])->name('subdist.warehouse.select');
    Route::get('/orders', [App\Http\Controllers\Buyer\OrderController::class, 'index'])->name('orders.index');
    Route::get('/orders/{order}', [App\Http\Controllers\Buyer\OrderController::class, 'show'])->name('orders.show');
    Route::get('/orders/{order}/invoice', [App\Http\Controllers\Buyer\OrderController::class, 'downloadInvoice'])->name('orders.invoice');
    Route::get('/orders/{order}/track', [App\Http\Controllers\Buyer\OrderController::class, 'trackOrder'])->name('orders.track');
    Route::get('/orders/{order}/confirm-payment', [App\Http\Controllers\Buyer\OrderController::class, 'confirmPaymentForm'])->name('orders.confirm-payment');
    Route::post('/orders/{order}/confirm-payment', [App\Http\Controllers\Buyer\OrderController::class, 'storePaymentConfirmation'])->name('orders.confirm-payment.store');
    Route::post('/orders/{order}/change-payment', [App\Http\Controllers\Buyer\OrderController::class, 'changePaymentMethod'])->name('orders.change-payment');
    Route::post('/orders/{order}/confirm-receipt', [App\Http\Controllers\Buyer\OrderController::class, 'confirmReceipt'])->name('orders.confirm-receipt');
    Route::post('/orders/{order}/reviews', [App\Http\Controllers\Buyer\OrderController::class, 'storeReview'])->name('orders.reviews.store');
    Route::get('/profile', [App\Http\Controllers\Buyer\ProfileController::class, 'show'])->name('profile');
    Route::get('/profile/edit', [App\Http\Controllers\Buyer\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [App\Http\Controllers\Buyer\ProfileController::class, 'update'])->name('profile.update');
    Route::get('/profile/password', [App\Http\Controllers\Buyer\ProfileController::class, 'editPassword'])->name('profile.password.edit');
    Route::put('/profile/password', [App\Http\Controllers\Buyer\ProfileController::class, 'updatePassword'])->name('profile.password');
    Route::get('/profile/operational-hours', [App\Http\Controllers\Buyer\ProfileController::class, 'operationalHours'])->name('profile.operational-hours');
    Route::put('/profile/operational-hours', [App\Http\Controllers\Buyer\ProfileController::class, 'updateOperationalHours'])->name('profile.operational-hours.update');
    Route::get('/account/menu', [App\Http\Controllers\Buyer\ProfileController::class, 'mobileMenu'])->name('account.menu');
    
    // Address Management
    Route::get('/addresses', [App\Http\Controllers\Buyer\AddressController::class, 'index'])->name('addresses.index');
    Route::get('/addresses/create', [App\Http\Controllers\Buyer\AddressController::class, 'create'])->name('addresses.create');
    Route::post('/addresses', [App\Http\Controllers\Buyer\AddressController::class, 'store'])->name('addresses.store');
    Route::get('/addresses/{address}/edit', [App\Http\Controllers\Buyer\AddressController::class, 'edit'])->name('addresses.edit');
    Route::put('/addresses/{address}', [App\Http\Controllers\Buyer\AddressController::class, 'update'])->name('addresses.update');
    Route::delete('/addresses/{address}', [App\Http\Controllers\Buyer\AddressController::class, 'destroy'])->name('addresses.destroy');
    Route::put('/addresses/{address}/set-default', [App\Http\Controllers\Buyer\AddressController::class, 'setDefault'])->name('addresses.set-default');
    Route::post('/addresses/select-for-shopping', [App\Http\Controllers\Buyer\AddressController::class, 'selectForShopping'])->name('addresses.select-for-shopping');
    Route::get('/addresses/get-regencies', [App\Http\Controllers\Buyer\AddressController::class, 'getRegencies'])->name('addresses.get-regencies');
    Route::get('/addresses/get-districts', [App\Http\Controllers\Buyer\AddressController::class, 'getDistricts'])->name('addresses.get-districts');
    Route::get('/addresses/get-villages', [App\Http\Controllers\Buyer\AddressController::class, 'getVillages'])->name('addresses.get-villages');
    Route::post('/addresses/match-location', [App\Http\Controllers\Buyer\AddressController::class, 'matchLocation'])->name('addresses.match-location');
    
    // Distributor Application
    Route::get('/distributor/apply', [App\Http\Controllers\Buyer\DistributorApplicationController::class, 'create'])->name('distributor.apply');
    Route::post('/distributor/apply', [App\Http\Controllers\Buyer\DistributorApplicationController::class, 'store']);
    Route::get('/distributor/status', [App\Http\Controllers\Buyer\DistributorApplicationController::class, 'status'])->name('distributor.status');
    Route::get('/distributor/get-regencies', [App\Http\Controllers\Buyer\DistributorApplicationController::class, 'getRegencies'])->name('distributor.get-regencies');
    
    // DRiiPPreneur Application
    Route::get('/driippreneur/apply', [App\Http\Controllers\Buyer\DriippreneurApplicationController::class, 'create'])->name('driippreneur.apply');
    Route::post('/driippreneur/apply', [App\Http\Controllers\Buyer\DriippreneurApplicationController::class, 'store']);
    Route::get('/driippreneur/status', [App\Http\Controllers\Buyer\DriippreneurApplicationController::class, 'status'])->name('driippreneur.status');
    
    // Point Withdrawals
    Route::get('/point-withdrawals', [App\Http\Controllers\Buyer\PointWithdrawalController::class, 'index'])->name('point-withdrawals.index');
    Route::get('/point-withdrawals/create', [App\Http\Controllers\Buyer\PointWithdrawalController::class, 'create'])->name('point-withdrawals.create');
    Route::post('/point-withdrawals', [App\Http\Controllers\Buyer\PointWithdrawalController::class, 'store'])->name('point-withdrawals.store');
    Route::get('/point-withdrawals/{pointWithdrawal}', [App\Http\Controllers\Buyer\PointWithdrawalController::class, 'show'])->name('point-withdrawals.show');

    // Affiliate
    Route::get('/affiliate', [App\Http\Controllers\Buyer\AffiliateController::class, 'index'])->name('affiliate.index');
    Route::put('/affiliate/bank', [App\Http\Controllers\Buyer\AffiliateController::class, 'updateBank'])->name('affiliate.bank.update');
    Route::get('/outlet-referral', [App\Http\Controllers\Buyer\OutletReferralController::class, 'index'])->name('outlet-referral.index');

    // Data sales milik distributor
    Route::resource('sales', App\Http\Controllers\Buyer\DistributorSalesController::class)->except(['show']);

    // Forecast kebutuhan distributor per produk & bulan
    Route::get('/forecast', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'index'])->name('forecast.index');
    Route::post('/forecast/lines', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'store'])->name('forecast.store');
    Route::put('/forecast', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'update'])->name('forecast.update');
    Route::delete('/forecast/lines/{line}', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'destroy'])->name('forecast.destroy');
    Route::post('/forecast/kirim-wms', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'resendToWms'])->name('forecast.resend');
    Route::get('/forecast/export', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'export'])->name('forecast.export');
    Route::post('/forecast/import', [App\Http\Controllers\Buyer\DistributorForecastController::class, 'import'])->name('forecast.import');
});

// Log Viewer Route (Access via /logs)
Route::get('logs', [\Rap2hpoutre\LaravelLogViewer\LogViewerController::class, 'index']);

// Admin Routes
Route::prefix('admin')->name('admin.')->group(function () {
    // Admin Login (Guest only)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [App\Http\Controllers\Admin\Auth\AdminLoginController::class, 'create'])->name('login');
        Route::post('/login', [App\Http\Controllers\Admin\Auth\AdminLoginController::class, 'store']);
    });

    // Admin Protected Routes
    Route::middleware(['auth:admin', 'agent', 'admin.module'])->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Admin\DashboardController::class, 'index'])->name('dashboard');

        // Hak akses modul panel admin (hanya super_admin): matriks per role dan kelola modul
        Route::prefix('access')->name('access.')->group(function () {
            Route::get('/', [App\Http\Controllers\Admin\AccessControlController::class, 'index'])->name('index');
            Route::get('/roles/{role}', [App\Http\Controllers\Admin\AccessControlController::class, 'editRole'])->name('roles.edit');
            Route::put('/roles/{role}', [App\Http\Controllers\Admin\AccessControlController::class, 'updateRole'])->name('roles.update');
            Route::post('/roles/{role}/reset', [App\Http\Controllers\Admin\AccessControlController::class, 'resetRole'])->name('roles.reset');
            Route::resource('modules', App\Http\Controllers\Admin\AdminModuleController::class)->except(['show']);
        });
        Route::post('/logout', [App\Http\Controllers\Admin\Auth\AdminLoginController::class, 'destroy'])->name('logout');

        // Admin Profile
        Route::get('/profile', [App\Http\Controllers\Admin\ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [App\Http\Controllers\Admin\ProfileController::class, 'update'])->name('profile.update');

        // Master Data - Brands
        Route::resource('brands', App\Http\Controllers\Admin\BrandController::class)->except(['show']);
        
        // Master Data - Price Levels
        Route::resource('price-levels', App\Http\Controllers\Admin\PriceLevelController::class);

        // Master harga per warehouse
        Route::prefix('warehouse-prices')->name('warehouse-prices.')->group(function () {
            Route::get('/', [App\Http\Controllers\Admin\WarehousePriceController::class, 'index'])->name('index');
            Route::post('/import', [App\Http\Controllers\Admin\WarehousePriceController::class, 'import'])->name('import');
            Route::get('/{warehouse:id}/datatable', [App\Http\Controllers\Admin\WarehousePriceController::class, 'datatable'])->name('datatable');
            Route::get('/{warehouse:id}/export', [App\Http\Controllers\Admin\WarehousePriceController::class, 'export'])->name('export');
            Route::post('/{warehouse:id}', [App\Http\Controllers\Admin\WarehousePriceController::class, 'store'])->name('store');
            Route::get('/{warehouse:id}/products/{product}/history', [App\Http\Controllers\Admin\WarehousePriceController::class, 'history'])->name('history');
            Route::delete('/{warehouse:id}/prices/{price}', [App\Http\Controllers\Admin\WarehousePriceController::class, 'destroy'])->name('destroy');
        });

        // Master Data - Categories
        Route::resource('categories', App\Http\Controllers\Admin\CategoryController::class)->except(['show']);

        // Products CRUD (Master Data)
        Route::get('/products/export-active', [App\Http\Controllers\Admin\ProductController::class, 'exportActive'])->name('products.export-active');
        Route::post('/products/import-active', [App\Http\Controllers\Admin\ProductController::class, 'importActive'])->name('products.import-active');
        Route::post('/products/import', [App\Http\Controllers\Admin\ProductController::class, 'import'])->name('products.import');
        Route::get('/products/import-status', [App\Http\Controllers\Admin\ProductController::class, 'importStatus'])->name('products.import-status');
        Route::get('/products/template', [App\Http\Controllers\Admin\ProductController::class, 'downloadTemplate'])->name('products.template');
        Route::post('/products/sync-qid', [App\Http\Controllers\Admin\ProductController::class, 'syncQid'])->name('products.sync-qid');
        Route::post('/products/sync-jubelio', [App\Http\Controllers\Admin\ProductController::class, 'syncJubelio'])->name('products.sync-jubelio');
        Route::post('/products/sync-jubelio-content', [App\Http\Controllers\Admin\ProductController::class, 'syncJubelioContent'])->name('products.sync-jubelio-content');
        Route::post('/master-sync/dispatch', [App\Http\Controllers\Admin\MasterSyncController::class, 'dispatch'])->name('master-sync.dispatch');
        Route::get('/master-sync/{syncId}/status', [App\Http\Controllers\Admin\MasterSyncController::class, 'status'])->name('master-sync.status');
        Route::delete('/products/all', [App\Http\Controllers\Admin\ProductController::class, 'destroyAll'])->name('products.destroy-all');
        Route::delete('/products/{product}/images/{image}', [App\Http\Controllers\Admin\ProductController::class, 'deleteImage'])->name('products.images.destroy');
        Route::resource('products', App\Http\Controllers\Admin\ProductController::class);

        // Sliders Management
        Route::resource('sliders', App\Http\Controllers\Admin\SliderController::class)->except(['show']);

        // Promos Management
        Route::get('/promos/search-products', [App\Http\Controllers\Admin\PromoController::class, 'searchProducts'])->name('promos.search-products');
        Route::resource('promos', App\Http\Controllers\Admin\PromoController::class)->except(['show']);

        // Website Pop-ups Management
        Route::resource('website-popups', App\Http\Controllers\Admin\WebsitePopupController::class)->except(['show']);

        // Pages Management
        Route::resource('pages', App\Http\Controllers\Admin\PageController::class);

        // Information Channels Management
        Route::resource('information-channels', App\Http\Controllers\Admin\InformationChannelController::class);

        // Discount Tiers Management (Pengaturan Diskon Outlet Hub, Subdist Hub, Outlet Distributor, Subdist Distributor & Reseller)
        Route::get('discount-tiers', [App\Http\Controllers\Admin\DiscountTierController::class, 'index'])->name('discount-tiers.index');
        Route::put('discount-tiers/bulk-update', [App\Http\Controllers\Admin\DiscountTierController::class, 'bulkUpdate'])->name('discount-tiers.bulk-update');
        Route::post('discount-tiers', [App\Http\Controllers\Admin\DiscountTierController::class, 'store'])->name('discount-tiers.store');
        Route::get('discount-tiers/{customerType}', [App\Http\Controllers\Admin\DiscountTierController::class, 'show'])->name('discount-tiers.show');
        Route::put('discount-tiers/{discountTier}', [App\Http\Controllers\Admin\DiscountTierController::class, 'update'])->name('discount-tiers.update');
        Route::delete('discount-tiers/{discountTier}', [App\Http\Controllers\Admin\DiscountTierController::class, 'destroy'])->name('discount-tiers.destroy');
        Route::get('/bonus-rules/search-products', [App\Http\Controllers\Admin\BonusRuleController::class, 'searchProducts'])->name('bonus-rules.search-products');
        Route::resource('bonus-rules', App\Http\Controllers\Admin\BonusRuleController::class)->except(['show']);

        // Warehouses CRUD
        Route::delete('/warehouses/all', [App\Http\Controllers\Admin\WarehouseController::class, 'destroyAll'])->name('warehouses.destroy-all');
        Route::post('/warehouses/sync-qid', [App\Http\Controllers\Admin\WarehouseController::class, 'syncQid'])->name('warehouses.sync-qid');
        Route::get('/warehouses/qad-locations', [App\Http\Controllers\Admin\WarehouseController::class, 'getQadLocations'])->name('warehouses.qad-locations');
        Route::get('/warehouses/jubelio-locations', [App\Http\Controllers\Admin\WarehouseController::class, 'getJubelioLocations'])->name('warehouses.jubelio-locations');
        Route::post('/warehouses/sync-jubelio', [App\Http\Controllers\Admin\WarehouseController::class, 'syncJubelio'])->name('warehouses.sync-jubelio');
        Route::get('/warehouses/sync-qad-batches/locations', [App\Http\Controllers\Admin\WarehouseController::class, 'qadBatchLocations'])->name('warehouses.sync-qad-batches.locations');
        Route::post('/warehouses/sync-qad-batches', [App\Http\Controllers\Admin\WarehouseController::class, 'syncQadBatchLocation'])->name('warehouses.sync-qad-batches');
        Route::post('/warehouses/sync-stock-jubelio', [App\Http\Controllers\Admin\WarehouseController::class, 'syncStockJubelio'])->name('warehouses.sync-stock-jubelio');
        Route::resource('warehouses', App\Http\Controllers\Admin\WarehouseController::class);
        Route::resource('armadas', App\Http\Controllers\Admin\ArmadaController::class);
        Route::get('/warehouses/{warehouse}/export-stock', [App\Http\Controllers\Admin\WarehouseController::class, 'exportStock'])->name('warehouses.export-stock');
        Route::post('/warehouses/{warehouse}/stock', [App\Http\Controllers\Admin\WarehouseController::class, 'addStock'])->name('warehouses.add-stock');
        Route::post('/warehouses/{warehouse}/sync-products', [App\Http\Controllers\Admin\WarehouseController::class, 'syncProducts'])->name('warehouses.sync-products');
        Route::post('/warehouses/{warehouse}/sync-stock-qid', [App\Http\Controllers\Admin\WarehouseController::class, 'syncStockQid'])->name('warehouses.sync-stock-qid');
        Route::post('/warehouses/{warehouse}/sync-stock-zoho', [App\Http\Controllers\Admin\WarehouseController::class, 'syncStockZoho'])->name('warehouses.sync-stock-zoho');
        Route::get('/warehouses/{warehouse}/sync-stock-zoho/progress', [App\Http\Controllers\Admin\WarehouseController::class, 'syncStockZohoProgress'])->name('warehouses.sync-stock-zoho-progress');
        Route::post('/warehouses/{warehouse}/sync-stock-wms', [App\Http\Controllers\Admin\WarehouseController::class, 'syncStockWms'])->name('warehouses.sync-stock-wms');
        Route::put('/warehouses/{warehouse}/stock/{stock}', [App\Http\Controllers\Admin\WarehouseController::class, 'updateStock'])->name('warehouses.update-stock');
        Route::delete('/warehouses/{warehouse}/stock/{stock}', [App\Http\Controllers\Admin\WarehouseController::class, 'removeStock'])->name('warehouses.remove-stock');
        Route::post('/warehouses/{warehouse}/users', [App\Http\Controllers\Admin\WarehouseController::class, 'addUser'])->name('warehouses.add-user');
        Route::put('/warehouses/{warehouse}/users/{user}', [App\Http\Controllers\Admin\WarehouseController::class, 'updateUser'])->name('warehouses.update-user');
        Route::delete('/warehouses/{warehouse}/users/{user}', [App\Http\Controllers\Admin\WarehouseController::class, 'removeUser'])->name('warehouses.remove-user');
        Route::post('/warehouses/{warehouse}/operational-hours/generate', [App\Http\Controllers\Admin\WarehouseController::class, 'generateOperationalHours'])->name('warehouses.operational-hours.generate');
        Route::get('/get-regencies', [App\Http\Controllers\Admin\WarehouseController::class, 'getRegencies'])->name('get-regencies');
        Route::get('/get-districts', [App\Http\Controllers\Admin\WarehouseController::class, 'getDistricts'])->name('get-districts');
        Route::get('/get-villages', [App\Http\Controllers\Admin\WarehouseController::class, 'getVillages'])->name('get-villages');
        Route::get('/debug-ekspedisiku', [App\Http\Controllers\Admin\WarehouseController::class, 'debugEkspedisiku'])->name('debug-ekspedisiku');

        // Users Management
        Route::resource('users', App\Http\Controllers\Admin\UserController::class);

        // Outlets Management
        Route::resource('outlets', App\Http\Controllers\Admin\OutletController::class);

        // Sales Management
        Route::get('sales/{sale}/orders', [App\Http\Controllers\Admin\SalesController::class, 'orders'])->name('sales.orders');
        Route::resource('sales', App\Http\Controllers\Admin\SalesController::class);

        // Orders Management
        Route::get('/orders', [App\Http\Controllers\Admin\OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [App\Http\Controllers\Admin\OrderController::class, 'export'])->name('orders.export');
        Route::get('/orders/create', [App\Http\Controllers\Admin\ManualOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [App\Http\Controllers\Admin\ManualOrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/ajax/customers', [App\Http\Controllers\Admin\ManualOrderController::class, 'searchCustomers'])->name('orders.search-customers');
        Route::get('/orders/ajax/sales', [App\Http\Controllers\Admin\ManualOrderController::class, 'searchSales'])->name('orders.search-sales');
        Route::get('/orders/ajax/products', [App\Http\Controllers\Admin\ManualOrderController::class, 'searchProducts'])->name('orders.search-products');
        Route::get('/orders/ajax/product-batches', [App\Http\Controllers\Admin\ManualOrderController::class, 'productBatches'])->name('orders.product-batches');
        Route::get('/orders/ajax/customers/{user}/addresses', [App\Http\Controllers\Admin\ManualOrderController::class, 'customerAddresses'])->name('orders.customer-addresses');
        Route::post('/orders/ajax/preview', [App\Http\Controllers\Admin\ManualOrderController::class, 'previewPricing'])->name('orders.preview-pricing');
        Route::get('/orders/{order}', [App\Http\Controllers\Admin\OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/invoice', [App\Http\Controllers\Admin\OrderController::class, 'downloadInvoice'])->name('orders.invoice');
        Route::get('/orders/{order}/surat-jalan', [App\Http\Controllers\Admin\OrderController::class, 'printSuratJalan'])->name('orders.surat-jalan');
        Route::put('/orders/{order}', [App\Http\Controllers\Admin\OrderController::class, 'update'])->name('orders.update');
        Route::put('/orders/{order}/status', [App\Http\Controllers\Admin\OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::put('/orders/{order}/tracking', [App\Http\Controllers\Admin\OrderController::class, 'updateTracking'])->name('orders.update-tracking');
        Route::put('/orders/{order}/payment', [App\Http\Controllers\Admin\OrderController::class, 'updatePayment'])->name('orders.update-payment');
        Route::put('/orders/{order}/approve-finance', [App\Http\Controllers\Admin\OrderController::class, 'approveFinance'])->name('orders.approve-finance');
        Route::post('/orders/{order}/notify-edms', [App\Http\Controllers\Admin\OrderController::class, 'notifyEdms'])->name('orders.notify-edms');
        Route::get('/orders/{order}/track', [App\Http\Controllers\Admin\OrderController::class, 'trackOrder'])->name('orders.track');
        Route::post('/orders/{order}/ekspedisiku-booking', [App\Http\Controllers\Admin\OrderController::class, 'createEkspedisikuBooking'])->name('orders.ekspedisiku-booking');
        Route::post('/orders/{order}/ekspedisiku-reset-booking', [App\Http\Controllers\Admin\OrderController::class, 'resetEkspedisikuBooking'])->name('orders.ekspedisiku-reset-booking');
        Route::post('/orders/{order}/lalamove/cancel', [App\Http\Controllers\Admin\OrderController::class, 'cancelLalamove'])->name('orders.lalamove-cancel');
        Route::post('/orders/{order}/lalamove/sync', [App\Http\Controllers\Admin\OrderController::class, 'syncLalamove'])->name('orders.lalamove-sync');
        Route::post('/orders/{order}/request-pickup', [App\Http\Controllers\Admin\OrderController::class, 'requestPickup'])->name('orders.request-pickup');
        Route::post('/orders/{order}/cancel-pickup', [App\Http\Controllers\Admin\OrderController::class, 'cancelPickup'])->name('orders.cancel-pickup');
        Route::post('/orders/{order}/sync-qad', [App\Http\Controllers\Admin\OrderController::class, 'syncQad'])->name('orders.sync-qad');
        Route::post('/orders/{order}/check-qad', [App\Http\Controllers\Admin\OrderController::class, 'checkQadStatus'])->name('orders.check-qad');
        Route::post('/orders/{order}/sync-jubelio', [App\Http\Controllers\Admin\OrderController::class, 'syncJubelio'])->name('orders.sync-jubelio');
        Route::post('/orders/{order}/sync-zoho', [App\Http\Controllers\Admin\OrderController::class, 'syncZoho'])->name('orders.sync-zoho');
        Route::post('/orders/{order}/check-wms', [App\Http\Controllers\Admin\OrderController::class, 'checkWmsStatus'])->name('orders.check-wms');
        Route::post('/orders/{order}/sync-wms', [App\Http\Controllers\Admin\OrderController::class, 'syncWms'])->name('orders.sync-wms');
        Route::get('/orders/{order}/items/{item}/batches', [App\Http\Controllers\Admin\OrderController::class, 'getItemBatches'])->name('orders.items.batches');
        Route::put('/orders/{order}/items/{item}/batches', [App\Http\Controllers\Admin\OrderController::class, 'updateItemBatches'])->name('orders.items.update-batches');

        // GMV Analytics & Reports
        Route::prefix('reports/gmv')->name('reports.gmv.')->group(function () {
            Route::get('/', [App\Http\Controllers\Admin\GmvReportController::class, 'index'])->name('index');
            Route::get('/datatable', [App\Http\Controllers\Admin\GmvReportController::class, 'datatable'])->name('datatable');
            Route::get('/export', [App\Http\Controllers\Admin\GmvReportController::class, 'export'])->name('export');
        });

        // Forecast kebutuhan dari distributor
        Route::get('reports/distributor-forecast', [App\Http\Controllers\Admin\DistributorForecastReportController::class, 'index'])->name('reports.distributor-forecast.index');
        Route::get('reports/distributor-forecast/export', [App\Http\Controllers\Admin\DistributorForecastReportController::class, 'export'])->name('reports.distributor-forecast.export');

        // Penjualan distributor dari sistem eksternal (hanya pencatatan)
        Route::prefix('reports/distributor-sales')->name('reports.distributor-sales.')->group(function () {
            Route::get('/', [App\Http\Controllers\Admin\DistributorExternalSalesController::class, 'index'])->name('index');
            Route::get('/datatable', [App\Http\Controllers\Admin\DistributorExternalSalesController::class, 'datatable'])->name('datatable');
            Route::get('/export', [App\Http\Controllers\Admin\DistributorExternalSalesController::class, 'export'])->name('export');
            Route::get('/dokumentasi-api', [App\Http\Controllers\Admin\DistributorExternalSalesController::class, 'docs'])->name('docs');
            Route::get('/dokumentasi-api/pdf', [App\Http\Controllers\Admin\DistributorExternalSalesController::class, 'docsPdf'])->name('docs.pdf');
            Route::get('/{sale}', [App\Http\Controllers\Admin\DistributorExternalSalesController::class, 'show'])->name('show');
        });

        // Menus Management
        Route::resource('menus', App\Http\Controllers\Admin\MenuController::class);

        // Settings
        Route::get('/settings', [App\Http\Controllers\Admin\SettingController::class, 'index'])->name('settings.index');
        Route::put('/settings/general', [App\Http\Controllers\Admin\SettingController::class, 'updateGeneral'])->name('settings.update-general');
        Route::put('/settings/driippreneur-point-rate', [App\Http\Controllers\Admin\SettingController::class, 'updateDriippreneurPointRate'])->name('settings.update-driippreneur-point-rate');
        Route::put('/settings/expeditions', [App\Http\Controllers\Admin\SettingController::class, 'updateExpeditions'])->name('settings.update-expeditions');
        
        // Payment Fees (Finance)
        Route::get('/payment-fees', [App\Http\Controllers\Admin\PaymentFeeController::class, 'index'])->name('payment-fees.index');
        Route::put('/payment-fees', [App\Http\Controllers\Admin\PaymentFeeController::class, 'update'])->name('payment-fees.update');

        // DRiiPPreneur Management
        Route::get('/driippreneurs', [App\Http\Controllers\Admin\DriippreneurController::class, 'index'])->name('driippreneurs.index');
        Route::get('/driippreneurs/{driippreneur}', [App\Http\Controllers\Admin\DriippreneurController::class, 'show'])->name('driippreneurs.show');
        Route::put('/driippreneurs/{driippreneur}/approve', [App\Http\Controllers\Admin\DriippreneurController::class, 'approve'])->name('driippreneurs.approve');
        Route::put('/driippreneurs/{driippreneur}/reject', [App\Http\Controllers\Admin\DriippreneurController::class, 'reject'])->name('driippreneurs.reject');
        Route::put('/driippreneurs/{driippreneur}/eligibility', [App\Http\Controllers\Admin\DriippreneurController::class, 'updateEligibility'])->name('driippreneurs.update-eligibility');

        // Point Withdrawals Management
        Route::get('/point-withdrawals', [App\Http\Controllers\Admin\PointWithdrawalController::class, 'index'])->name('point-withdrawals.index');
        Route::get('/point-withdrawals/{pointWithdrawal}', [App\Http\Controllers\Admin\PointWithdrawalController::class, 'show'])->name('point-withdrawals.show');
        Route::put('/point-withdrawals/{pointWithdrawal}/approve', [App\Http\Controllers\Admin\PointWithdrawalController::class, 'approve'])->name('point-withdrawals.approve');
        Route::put('/point-withdrawals/{pointWithdrawal}/reject', [App\Http\Controllers\Admin\PointWithdrawalController::class, 'reject'])->name('point-withdrawals.reject');
        Route::put('/point-withdrawals/{pointWithdrawal}/complete', [App\Http\Controllers\Admin\PointWithdrawalController::class, 'complete'])->name('point-withdrawals.complete');
        Route::put('/point-withdrawals/{pointWithdrawal}/status', [App\Http\Controllers\Admin\PointWithdrawalController::class, 'updateStatus'])->name('point-withdrawals.update-status');

        // Distributor Management
        Route::get('/distributors', [App\Http\Controllers\Admin\DistributorController::class, 'index'])->name('distributors.index');
        Route::get('/distributors/applications', [App\Http\Controllers\Admin\DistributorController::class, 'applications'])->name('distributors.applications');
        Route::get('/distributors/applications/{user}', [App\Http\Controllers\Admin\DistributorController::class, 'showApplication'])->name('distributors.application-detail');
        Route::post('/distributors/applications/{user}/approve', [App\Http\Controllers\Admin\DistributorController::class, 'approve'])->name('distributors.approve');
        Route::post('/distributors/applications/{user}/reject', [App\Http\Controllers\Admin\DistributorController::class, 'reject'])->name('distributors.reject');
        Route::get('/distributors/create', [App\Http\Controllers\Admin\DistributorController::class, 'create'])->name('distributors.create');
        Route::post('/distributors', [App\Http\Controllers\Admin\DistributorController::class, 'store'])->name('distributors.store');
        Route::get('/distributors/get-regencies', [App\Http\Controllers\Admin\DistributorController::class, 'getRegencies'])->name('distributors.get-regencies');
        Route::get('/distributors/get-districts', [App\Http\Controllers\Admin\DistributorController::class, 'getDistricts'])->name('distributors.get-districts');
        Route::get('/distributors/get-villages', [App\Http\Controllers\Admin\DistributorController::class, 'getVillages'])->name('distributors.get-villages');
        Route::get('/distributors/qad-customers', [App\Http\Controllers\Admin\DistributorController::class, 'searchQadCustomers'])->name('distributors.qad-customers');
        Route::get('/distributors/{distributor}', [App\Http\Controllers\Admin\DistributorController::class, 'show'])->name('distributors.show');
        Route::get('/distributors/{distributor}/edit', [App\Http\Controllers\Admin\DistributorController::class, 'edit'])->name('distributors.edit');
        Route::put('/distributors/{distributor}', [App\Http\Controllers\Admin\DistributorController::class, 'update'])->name('distributors.update');
        Route::post('/distributors/{distributor}/documents', [App\Http\Controllers\Admin\DistributorDocumentController::class, 'store'])->name('distributors.documents.store');
        Route::put('/distributors/{distributor}/documents/{document}', [App\Http\Controllers\Admin\DistributorDocumentController::class, 'update'])->name('distributors.documents.update');
        Route::delete('/distributors/{distributor}/documents/{document}', [App\Http\Controllers\Admin\DistributorDocumentController::class, 'destroy'])->name('distributors.documents.destroy');
        Route::post('/distributors/{distributor}/sync-products', [App\Http\Controllers\Admin\DistributorController::class, 'syncProducts'])->name('distributors.sync-products');
        Route::post('/distributors/{distributor}/api-clients', [App\Http\Controllers\Admin\DistributorApiClientController::class, 'store'])->name('distributors.api-clients.store');
        Route::delete('/distributors/{distributor}/api-clients/{client}', [App\Http\Controllers\Admin\DistributorApiClientController::class, 'destroy'])->name('distributors.api-clients.destroy');
        Route::post('/distributors/{distributor}/users', [App\Http\Controllers\Admin\DistributorController::class, 'addUser'])->name('distributors.add-user');
        Route::put('/distributors/{distributor}/users/{user}', [App\Http\Controllers\Admin\DistributorController::class, 'updateUser'])->name('distributors.update-user');
        Route::delete('/distributors/{distributor}/users/{user}', [App\Http\Controllers\Admin\DistributorController::class, 'removeUser'])->name('distributors.remove-user');
        Route::post('/distributors/{distributor}/target-belanja', [App\Http\Controllers\Admin\DistributorController::class, 'updateTargetBelanja'])->name('distributors.target-belanja.update');
        Route::post('/distributors/{distributor}/category-discounts', [App\Http\Controllers\Admin\DistributorController::class, 'updateCategoryDiscounts'])->name('distributors.category-discounts.update');
        Route::delete('/distributors/{distributor}', [App\Http\Controllers\Admin\DistributorController::class, 'destroy'])->name('distributors.destroy');
        Route::post('/distributors/sync-qad', [App\Http\Controllers\Admin\DistributorController::class, 'syncQadCustomers'])->name('distributors.sync-qad');
    });
});

// Warehouse Panel Routes
Route::prefix('warehouse')->name('warehouse.')->group(function () {
    // Warehouse Login (Guest only)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [App\Http\Controllers\Warehouse\Auth\WarehouseLoginController::class, 'create'])->name('login');
        Route::post('/login', [App\Http\Controllers\Warehouse\Auth\WarehouseLoginController::class, 'store']);
    });

    // Warehouse Logout
    Route::post('/logout', [App\Http\Controllers\Warehouse\Auth\WarehouseLoginController::class, 'destroy'])
        ->middleware('auth')
        ->name('logout');

    // Warehouse Protected Routes
    Route::middleware(['auth', 'warehouse'])->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Warehouse\DashboardController::class, 'index'])->name('dashboard');
        
        // Stock Management
        Route::get('/stock', [App\Http\Controllers\Warehouse\StockController::class, 'index'])->name('stock.index');
        Route::get('/stock/export', [App\Http\Controllers\Warehouse\StockController::class, 'export'])->name('stock.export');
        Route::post('/stock/export-job', [App\Http\Controllers\Warehouse\StockController::class, 'dispatchExportJob'])->name('stock.export-job');
        Route::get('/stock/export-progress/{progressId}', [App\Http\Controllers\Warehouse\StockController::class, 'exportProgress'])->name('stock.export-progress');
        Route::get('/stock/export-download', [App\Http\Controllers\Warehouse\StockController::class, 'downloadExport'])->name('stock.export-download');
        Route::post('/stock/sync-qad', [App\Http\Controllers\Warehouse\StockController::class, 'syncQad'])->name('stock.sync-qad');
        Route::post('/stock/sync-jubelio', [App\Http\Controllers\Warehouse\StockController::class, 'syncJubelio'])->name('stock.sync-jubelio');
        Route::put('/stock/{stock}', [App\Http\Controllers\Warehouse\StockController::class, 'update'])->name('stock.update');
        Route::post('/stock/sync', [App\Http\Controllers\Warehouse\StockController::class, 'sync'])->name('stock.sync');
        
        // Orders Management
        Route::get('/orders', [App\Http\Controllers\Warehouse\OrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/export', [App\Http\Controllers\Warehouse\OrderController::class, 'export'])->name('orders.export');
        Route::get('/orders/create', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'create'])->name('orders.create');
        Route::post('/orders', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'store'])->name('orders.store');
        Route::get('/orders/ajax/customers', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'searchCustomers'])->name('orders.search-customers');
        Route::get('/orders/ajax/sales', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'searchSales'])->name('orders.search-sales');
        Route::get('/orders/ajax/products', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'searchProducts'])->name('orders.search-products');
        Route::get('/orders/ajax/product-batches', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'productBatches'])->name('orders.product-batches');
        Route::get('/orders/ajax/customers/{user}/addresses', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'customerAddresses'])->name('orders.customer-addresses');
        Route::post('/orders/ajax/preview', [App\Http\Controllers\Warehouse\ManualOrderController::class, 'previewPricing'])->name('orders.preview-pricing');
        Route::get('/orders/{order}', [App\Http\Controllers\Warehouse\OrderController::class, 'show'])->name('orders.show');
        Route::put('/orders/{order}', [App\Http\Controllers\Warehouse\OrderController::class, 'update'])->name('orders.update');
        Route::put('/orders/{order}/status', [App\Http\Controllers\Warehouse\OrderController::class, 'updateStatus'])->name('orders.update-status');
        Route::put('/orders/{order}/tracking', [App\Http\Controllers\Warehouse\OrderController::class, 'updateTracking'])->name('orders.update-tracking');
        Route::put('/orders/{order}/approve-finance', [App\Http\Controllers\Warehouse\OrderController::class, 'approveFinance'])->name('orders.approve-finance');
        Route::post('/orders/{order}/notify-edms', [App\Http\Controllers\Warehouse\OrderController::class, 'notifyEdms'])->name('orders.notify-edms');
        Route::get('/orders/{order}/track', [App\Http\Controllers\Warehouse\OrderController::class, 'trackOrder'])->name('orders.track');
        Route::get('/orders/{order}/surat-jalan', [App\Http\Controllers\Warehouse\OrderController::class, 'suratJalanPdf'])->name('orders.surat-jalan');
        Route::get('/orders/{order}/surat-jalan-pdf', [App\Http\Controllers\Warehouse\OrderController::class, 'suratJalanPdf'])->name('orders.surat-jalan-pdf');
        Route::get('/orders/{order}/invoice', [App\Http\Controllers\Warehouse\OrderController::class, 'downloadInvoice'])->name('orders.invoice');
        Route::post('/orders/{order}/ekspedisiku-booking', [App\Http\Controllers\Warehouse\OrderController::class, 'createEkspedisikuBooking'])->name('orders.ekspedisiku-booking');
        Route::post('/orders/{order}/ekspedisiku-reset-booking', [App\Http\Controllers\Warehouse\OrderController::class, 'resetEkspedisikuBooking'])->name('orders.ekspedisiku-reset-booking');
        Route::post('/orders/{order}/lalamove/cancel', [App\Http\Controllers\Warehouse\OrderController::class, 'cancelLalamove'])->name('orders.lalamove-cancel');
        Route::post('/orders/{order}/lalamove/sync', [App\Http\Controllers\Warehouse\OrderController::class, 'syncLalamove'])->name('orders.lalamove-sync');
        Route::post('/orders/{order}/request-pickup', [App\Http\Controllers\Warehouse\OrderController::class, 'requestPickup'])->name('orders.request-pickup');
        Route::post('/orders/{order}/cancel-pickup', [App\Http\Controllers\Warehouse\OrderController::class, 'cancelPickup'])->name('orders.cancel-pickup');
        Route::post('/orders/{order}/sync-qad', [App\Http\Controllers\Warehouse\OrderController::class, 'syncQad'])->name('orders.sync-qad');
        Route::post('/orders/{order}/check-qad', [App\Http\Controllers\Warehouse\OrderController::class, 'checkQadStatus'])->name('orders.check-qad');
        Route::post('/orders/{order}/sync-jubelio', [App\Http\Controllers\Warehouse\OrderController::class, 'syncJubelio'])->name('orders.sync-jubelio');
        Route::post('/orders/{order}/sync-zoho', [App\Http\Controllers\Warehouse\OrderController::class, 'syncZoho'])->name('orders.sync-zoho');
        Route::post('/orders/{order}/check-wms', [App\Http\Controllers\Warehouse\OrderController::class, 'checkWmsStatus'])->name('orders.check-wms');
        Route::post('/orders/{order}/sync-wms', [App\Http\Controllers\Warehouse\OrderController::class, 'syncWms'])->name('orders.sync-wms');
        Route::get('/orders/{order}/items/{item}/batches', [App\Http\Controllers\Warehouse\OrderController::class, 'getItemBatches'])->name('orders.items.batches');
        Route::put('/orders/{order}/items/{item}/batches', [App\Http\Controllers\Warehouse\OrderController::class, 'updateItemBatches'])->name('orders.items.update-batches');
        Route::post('/orders/{order}/debug-qid-sales-order', [App\Http\Controllers\Warehouse\OrderController::class, 'debugQidSalesOrder'])->name('orders.debug-qid-sales-order');
        Route::post('/orders/{order}/debug-request-pickup', [App\Http\Controllers\Warehouse\OrderController::class, 'debugRequestPickup'])->name('orders.debug-request-pickup');

        // Affiliator (DRiiPPreneur) Management for Admin Hub
        Route::prefix('driippreneurs')->name('driippreneurs.')->group(function () {
            Route::get('/', [App\Http\Controllers\Warehouse\DriippreneurController::class, 'index'])->name('index');
            Route::get('/{driippreneur}', [App\Http\Controllers\Warehouse\DriippreneurController::class, 'show'])->name('show');
            Route::put('/{driippreneur}/approve', [App\Http\Controllers\Warehouse\DriippreneurController::class, 'approve'])->name('approve');
            Route::put('/{driippreneur}/reject', [App\Http\Controllers\Warehouse\DriippreneurController::class, 'reject'])->name('reject');
            Route::put('/{driippreneur}/eligibility', [App\Http\Controllers\Warehouse\DriippreneurController::class, 'updateEligibility'])->name('update-eligibility');
        });

        // Outlet dan Reseller (khusus Admin Hub; tanpa tab ECOM & tanpa hapus)
        Route::resource('outlets', App\Http\Controllers\Warehouse\OutletController::class)
            ->except(['show', 'destroy'])
            ->parameters(['outlets' => 'outlet']);
        // Hub Profile/Settings
        Route::get('/profile', [App\Http\Controllers\Warehouse\ProfileController::class, 'edit'])->name('profile');
        Route::put('/profile', [App\Http\Controllers\Warehouse\ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/account', [App\Http\Controllers\Warehouse\ProfileController::class, 'updateAccount'])->name('profile.account.update');
        Route::get('/profile/operational-hours', [App\Http\Controllers\Warehouse\ProfileController::class, 'operationalHours'])->name('profile.operational-hours');
        Route::put('/profile/operational-hours', [App\Http\Controllers\Warehouse\ProfileController::class, 'updateOperationalHours'])->name('profile.operational-hours.update');
    });
});

// DRiiPPreneur Panel Routes
Route::prefix('driippreneur')->name('driippreneur.')->group(function () {
    // DRiiPPreneur Auth (Guest only)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [App\Http\Controllers\Driippreneur\Auth\DriippreneurLoginController::class, 'create'])->name('login');
        Route::post('/login', [App\Http\Controllers\Driippreneur\Auth\DriippreneurLoginController::class, 'store']);
        Route::get('/register', [App\Http\Controllers\Driippreneur\Auth\DriippreneurRegisterController::class, 'create'])->name('register');
        Route::post('/register', [App\Http\Controllers\Driippreneur\Auth\DriippreneurRegisterController::class, 'store']);
    });
    
    // DRiiPPreneur Logout
    Route::post('/logout', [App\Http\Controllers\Driippreneur\Auth\DriippreneurLoginController::class, 'destroy'])
        ->middleware('auth')
        ->name('logout');

    // DRiiPPreneur Protected Routes
    Route::middleware(['auth', 'driippreneur'])->group(function () {
        Route::get('/dashboard', [App\Http\Controllers\Driippreneur\DashboardController::class, 'index'])->name('dashboard');
        
        // Stock Management
        Route::get('/stock', [App\Http\Controllers\Driippreneur\StockController::class, 'index'])->name('stock.index');
        Route::put('/stock/{stock}', [App\Http\Controllers\Driippreneur\StockController::class, 'updateStock'])->name('stock.update');
        Route::post('/stock/sync', [App\Http\Controllers\Driippreneur\StockController::class, 'syncProducts'])->name('stock.sync');
    });
});

// Distributor Panel Routes
Route::prefix('distributor')->name('distributor.')->group(function () {
    // Distributor Login (Guest only)
    Route::middleware('guest')->group(function () {
        Route::get('/login', [App\Http\Controllers\Distributor\Auth\DistributorLoginController::class, 'create'])->name('login');
        Route::post('/login', [App\Http\Controllers\Distributor\Auth\DistributorLoginController::class, 'store']);
    });

    // Distributor Logout
    Route::post('/logout', [App\Http\Controllers\Distributor\Auth\DistributorLoginController::class, 'destroy'])
        ->middleware('auth')
        ->name('logout');

    // Distributor Protected Routes
    Route::middleware(['auth', 'distributor'])->group(function () {
        // Dashboard panel dinonaktifkan: distributor memakai toko online + buyer dashboard
        Route::get('/dashboard', function () {
            return redirect()->route('buyer.dashboard');
        })->name('dashboard');

        Route::get('/profile', [App\Http\Controllers\Distributor\ProfileController::class, 'index'])->name('profile');

        // Rekening distributor untuk pembayaran subdist & outlet milik distributor
        Route::resource('bank-accounts', App\Http\Controllers\Distributor\BankAccountController::class)->except(['show']);

        // Lokasi gudang (sumber kirim & titik ambil subdist), diatur distributor sendiri; boleh lebih dari satu
        Route::get('/warehouse-location', [App\Http\Controllers\Distributor\WarehouseLocationController::class, 'index'])->name('warehouse-location.index');
        Route::get('/warehouse-location/create', [App\Http\Controllers\Distributor\WarehouseLocationController::class, 'create'])->name('warehouse-location.create');
        Route::post('/warehouse-location', [App\Http\Controllers\Distributor\WarehouseLocationController::class, 'store'])->name('warehouse-location.store');
        Route::get('/warehouse-location/{id}/edit', [App\Http\Controllers\Distributor\WarehouseLocationController::class, 'edit'])->name('warehouse-location.edit');
        Route::put('/warehouse-location/{id}', [App\Http\Controllers\Distributor\WarehouseLocationController::class, 'update'])->name('warehouse-location.update');
        Route::post('/warehouse-location/{id}/toggle', [App\Http\Controllers\Distributor\WarehouseLocationController::class, 'toggle'])->name('warehouse-location.toggle');
        
        // Stock Management
        Route::get('/stock', [App\Http\Controllers\Distributor\StockController::class, 'index'])->name('stock.index');
        Route::get('/stock/riwayat', [App\Http\Controllers\Distributor\StockController::class, 'histories'])->name('stock.histories');
        Route::get('/stock/{stock}/history', [App\Http\Controllers\Distributor\StockController::class, 'history'])->name('stock.history');
        Route::put('/stock/{stock}', [App\Http\Controllers\Distributor\StockController::class, 'update'])->name('stock.update');
        Route::post('/stock/sync', [App\Http\Controllers\Distributor\StockController::class, 'sync'])->name('stock.sync');

        // Point of Sales (POS)
        Route::get('/pos', [App\Http\Controllers\Distributor\PosController::class, 'index'])->name('pos.index');
        Route::get('/pos/search-products', [App\Http\Controllers\Distributor\PosController::class, 'searchProducts'])->name('pos.search-products');
        Route::post('/pos/add-to-cart', [App\Http\Controllers\Distributor\PosController::class, 'addToCart'])->name('pos.add-to-cart');
        Route::get('/pos/get-cart', [App\Http\Controllers\Distributor\PosController::class, 'getCart'])->name('pos.get-cart');
        Route::post('/pos/update-cart/{productId}', [App\Http\Controllers\Distributor\PosController::class, 'updateCart'])->name('pos.update-cart');
        Route::post('/pos/remove-from-cart/{productId}', [App\Http\Controllers\Distributor\PosController::class, 'removeFromCart'])->name('pos.remove-from-cart');
        Route::post('/pos/clear-cart', [App\Http\Controllers\Distributor\PosController::class, 'clearCart'])->name('pos.clear-cart');
        Route::post('/pos/checkout', [App\Http\Controllers\Distributor\PosController::class, 'checkout'])->name('pos.checkout');

        // Manage Orders (Orders masuk ke warehouse distributor)
        Route::get('/manage-orders', [App\Http\Controllers\Distributor\ManageOrderController::class, 'index'])->name('manage-orders.index');
        Route::get('/manage-orders/{order}', [App\Http\Controllers\Distributor\ManageOrderController::class, 'show'])->name('manage-orders.show');
        Route::get('/manage-orders/{order}/surat-jalan', [App\Http\Controllers\Distributor\ManageOrderController::class, 'suratJalanPdf'])->name('manage-orders.surat-jalan-pdf');
        Route::put('/manage-orders/{order}', [App\Http\Controllers\Distributor\ManageOrderController::class, 'update'])->name('manage-orders.update');

        // Order Management
        Route::get('/orders/products', [App\Http\Controllers\Distributor\OrderController::class, 'products'])->name('orders.products');
        Route::get('/orders/download-template', [App\Http\Controllers\Distributor\OrderController::class, 'downloadTemplate'])->name('orders.download-template');
        Route::post('/orders/import-excel', [App\Http\Controllers\Distributor\OrderController::class, 'processExcelOrder'])->name('orders.import-excel');
        Route::get('/orders/cart', [App\Http\Controllers\Distributor\OrderController::class, 'cart'])->name('orders.cart');
        Route::post('/orders/add-to-cart', [App\Http\Controllers\Distributor\OrderController::class, 'addToCart'])->name('orders.add-to-cart');
        Route::put('/orders/cart/{cart}', [App\Http\Controllers\Distributor\OrderController::class, 'updateCart'])->name('orders.update-cart');
        Route::delete('/orders/cart/{cart}', [App\Http\Controllers\Distributor\OrderController::class, 'removeFromCart'])->name('orders.remove-from-cart');
        Route::get('/orders/checkout', [App\Http\Controllers\Distributor\OrderController::class, 'checkout'])->name('orders.checkout');
        Route::post('/orders/checkout', [App\Http\Controllers\Distributor\OrderController::class, 'store'])->name('orders.store');
        Route::post('/orders/calculate-shipping', [App\Http\Controllers\Distributor\OrderController::class, 'calculateShipping'])->name('orders.calculate-shipping');
        Route::post('/orders/shipping-services', [App\Http\Controllers\Distributor\OrderController::class, 'getExpeditionServices'])->name('orders.shipping-services');
        Route::get('/orders/expedition-services', [App\Http\Controllers\Distributor\OrderController::class, 'getExpeditionServices'])->name('orders.expedition-services');
        Route::get('/orders/success/{order}', [App\Http\Controllers\Distributor\OrderController::class, 'success'])->name('orders.success');
        Route::get('/orders/history', [App\Http\Controllers\Distributor\OrderController::class, 'history'])->name('orders.history');
        Route::get('/orders/{order}', [App\Http\Controllers\Distributor\OrderController::class, 'show'])->name('orders.show');
        Route::get('/orders/{order}/invoice', [App\Http\Controllers\Distributor\OrderController::class, 'downloadInvoice'])->name('orders.invoice');
        Route::get('/orders/{order}/confirm-payment', [App\Http\Controllers\Distributor\OrderController::class, 'confirmPaymentForm'])->name('orders.confirm-payment');
        Route::post('/orders/{order}/confirm-receipt', [App\Http\Controllers\Distributor\OrderController::class, 'confirmReceipt'])->name('orders.confirm-receipt');
        Route::post('/orders/{order}/confirm-payment', [App\Http\Controllers\Distributor\OrderController::class, 'storePaymentConfirmation'])->name('orders.confirm-payment.store');
        Route::post('/orders/{order}/change-payment', [App\Http\Controllers\Distributor\OrderController::class, 'changePaymentMethod'])->name('orders.change-payment');
        Route::post('/orders/{order}/convert-to-stock', [App\Http\Controllers\Distributor\OrderController::class, 'convertToStock'])->name('orders.convert-to-stock');
    });
});

// Faspay UAT Simulator (Development)
Route::get('/faspay/simulate-uat', [\App\Http\Controllers\FaspayUatSimulatorController::class, 'simulate']);

Route::get('/test-print-label', function () { return view('admin.orders.print_label'); });
