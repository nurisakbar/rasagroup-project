<?php

namespace App\Http\Controllers;

use App\Support\Pricing\PricingContext;
use App\Models\Address;
use App\Models\Cart;
use App\Models\Expedition;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Jobs\ProcessCheckoutSuccessJob;
use App\Services\FaspayService;
use App\Support\QadWsOrderNumberGenerator;
use App\Support\ShopFulfillment;
use App\Support\TaxAwarePrice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class CheckoutController extends Controller
{
    protected $ekspedisiku;

    public function __construct(\App\Services\EkspedisiKuService $ekspedisiku)
    {
        $this->ekspedisiku = $ekspedisiku;
    }

    public function index()
    {
        if (!Auth::check()) {
            return redirect()->route('login')->with('error', 'Silakan login terlebih dahulu.');
        }

        if ($denied = \App\Http\Middleware\PreventSuperAdminFromBuyer::deny(request())) {
            return $denied;
        }

        if ($problem = Auth::user()->subdistFulfillmentProblem()) {
            return redirect()->route('cart.index')->with('error', $problem);
        }

        Auth::user()->loadMissing('priceLevel');

        $query = Cart::with(['product', 'warehouse.wilayah'])
            ->where('user_id', Auth::id())
            ->where('cart_type', 'regular');

        if (request()->has('cart_ids') && is_array(request('cart_ids'))) {
            $query->whereIn('id', request('cart_ids'));
        }

        $carts = $query->get();

        if ($carts->isEmpty()) {
            return redirect()->route('cart.index');
        }

        // Get the source warehouse from cart (all items should be from same warehouse)
        $sourceWarehouse = $carts->first()->warehouse;
        
        // Verify all items are from same warehouse
        $differentWarehouse = $carts->first(function ($cart) use ($sourceWarehouse) {
            return $cart->warehouse_id !== $sourceWarehouse?->id;
        });
        
        if ($differentWarehouse) {
            return redirect()->route('cart.index')
                ->with('error', 'Keranjang memiliki produk dari hub yang berbeda. Silakan kosongkan keranjang dan pilih produk dari hub yang sama.');
        }

        if (!$sourceWarehouse) {
            return redirect()->route('cart.index')
                ->with('error', 'Hub pengirim tidak ditemukan. Silakan tambahkan produk ke keranjang kembali.');
        }

        // Check if warehouse has complete location data
        if (!$sourceWarehouse->district_id) {
            return redirect()->route('cart.index')
                ->with('error', 'Data lokasi hub pengirim belum lengkap. Silakan hubungi administrator untuk melengkapi data lokasi hub (Provinsi, Kota, dan Kecamatan).');
        }

        $addresses = Auth::user()->addresses()
            ->with(['wilayah'])
            ->orderByDesc('is_default')
            ->get();

        if ($addresses->isEmpty()) {
            session(['checkout_return_after_address' => true]);

            return redirect()->route('buyer.addresses.create', ['origin' => 'checkout'])
                ->with('info', 'Tambahkan alamat pengiriman terlebih dahulu untuk melanjutkan checkout.');
        }

        $defaultAddress = $addresses->where('id', request('address_id'))->first()
            ?? $addresses->firstWhere('is_default', true) 
            ?? $addresses->first();

        // Only show expeditions that are active in DB AND active in EkspedisiKu API
        $apiCourierCodes = $this->activeApiCourierCodes($sourceWarehouse);

        $expeditions = Expedition::where('is_active', true)
            ->whereIn('code', $apiCourierCodes)
            ->get();
        $defaultExpedition = ((request()->filled('sales_code') || (Auth::user()?->isReseller() ?? false) || (Auth::user()?->isSubdist() ?? false))
            ? ($expeditions->firstWhere('code', 'kurir_toko') ?? $expeditions->firstWhere('code', 'self_pickup'))
            : $expeditions->firstWhere('code', 'lion_parcel')) ?? $expeditions->first();

        $stockWarnings = [];
        // Re-detect best Hub based on default address
        if ($defaultAddress) {
            $syncResult = $this->syncWarehouseByAddress($defaultAddress);
            if ($syncResult && $syncResult['hub_changed']) {
                $sourceWarehouse = $syncResult['warehouse'];
                // Refresh carts
                $carts = Cart::with(['product', 'warehouse.wilayah'])
                    ->where('user_id', Auth::id())
                    ->where('cart_type', 'regular')
                    ->get();
            }
            if ($syncResult && isset($syncResult['stock_warnings'])) {
                $stockWarnings = $syncResult['stock_warnings'];
            }
        }

        $totalWeight = $carts->sum(function ($cart) {
            return ($cart->product->weight ?? 500) * $cart->quantity;
        });

        $pricing = $this->cartPricingBreakdown(Auth::user(), $carts);
        $catalogSubtotal = $pricing['catalog_subtotal'];
        $retailSubtotal = $pricing['retail_subtotal'];
        $distributorPriceDiscount = $pricing['distributor_price_discount'];
        $tieredDiscountAmount = $pricing['tiered_discount_amount'];
        $tieredDiscountDetails = $pricing['tiered_discount_details'];
        $showTieredDiscount = $pricing['show_tiered_discount'];
        $subdistHints = app(\App\Services\DiscountService::class)->subdistHints($carts, Auth::user());
        $subtotal = $pricing['subtotal_after_distributor'];
        $priceLevelName = $pricing['price_level_name'];
        $showDistributorPricing = $pricing['show_distributor_pricing'];
        $ppn = $pricing['ppn'];
        $ppnLabel = $pricing['ppn_label'];
        $showPpn = $pricing['tax_percent'] > 0;

        // Check if default address has district_id
        if ($defaultAddress && !$defaultAddress->district_id) {
            return redirect()->route('buyer.addresses.index')
                ->with('error', 'Alamat pengiriman belum memiliki data kecamatan. Silakan lengkapi data alamat Anda terlebih dahulu.');
        }
    
    // Calculate shipping cost based on default address and expedition
    $shippingCost = 0;
    $allShippingServices = [];
    $defaultService = null;

    // Debug logging
    /*
    \Log::info('=== CHECKOUT DEBUG ===');
    \Log::info('Source Warehouse:', [
        'id' => $sourceWarehouse->id,
        'name' => $sourceWarehouse->name,
        'district_id' => $sourceWarehouse->district_id,
        'province_id' => $sourceWarehouse->province_id,
        'regency_id' => $sourceWarehouse->regency_id,
    ]);
    
    if ($defaultAddress) {
        \Log::info('Default Address:', [
            'id' => $defaultAddress->id,
            'recipient' => $defaultAddress->recipient_name,
            'district_id' => $defaultAddress->district_id,
            'province_id' => $defaultAddress->province_id,
            'regency_id' => $defaultAddress->regency_id,
        ]);
    } else {
        \Log::warning('No default address found');
    }
    
    \Log::info('Total Weight:', ['weight' => $totalWeight]);
    \Log::info('Expeditions:', ['count' => $expeditions->count(), 'codes' => $expeditions->pluck('code')->toArray()]);
    */

    if ($defaultAddress && $sourceWarehouse && $sourceWarehouse->district_id && $expeditions->count() > 0) {
        $courierCodes = $expeditions->pluck('code')->implode(':');
        
        \Log::info('Calling Shipping Service API:', [
            'origin' => $sourceWarehouse->district_id,
            'destination' => $defaultAddress->district_id,
            'weight' => $totalWeight,
            'courier' => $defaultExpedition->code,
        ]);
        
        $costResult = $this->resolveShippingCost(
            $defaultExpedition,
            $sourceWarehouse,
            $defaultAddress,
            $totalWeight
        );

        \Log::info('Shipping Response:', [
            'courier' => $defaultExpedition->code,
            'has_data' => isset($costResult['data']),
            'data_count' => isset($costResult['data']) ? count($costResult['data']) : 0,
            'full_response' => $costResult,
        ]);

        if ($costResult && isset($costResult['data']) && !empty($costResult['data'])) {
            // RajaOngkir returns flat array of services, filter by first expedition code
            $firstExpCode = $defaultExpedition->code;
            \Log::info('Looking for services for expedition:', ['code' => $firstExpCode]);
            
            $matchCount = 0;
            foreach ($costResult['data'] as $service) {
                \Log::info('Checking service:', [
                    'code' => $service['code'],
                    'name' => $service['name'] ?? 'N/A',
                    'service' => $service['service'] ?? 'N/A',
                    'cost' => $service['cost'] ?? 'N/A',
                ]);
                
                // Match by courier code
                if ($service['code'] === $firstExpCode) {
                    \Log::info('Found matching service for expedition');
                    
                    $originalCost = $service['cost'];
                    $cost = $originalCost;
                    $isDiscounted = false;
                    
                    if ($firstExpCode === 'jne') {
                        $weightKg = max(1, ceil($totalWeight / 1000));
                        $isDiscounted = true;
                        $originalCost = $originalCost * $weightKg;
                        $cost = $originalCost * 0.8;
                    }

                    $item = [
                        'code' => $service['service'],
                        'name' => $service['description'],
                        'cost' => $cost,
                        'original_cost' => $originalCost,
                        'is_discounted' => $isDiscounted,
                        'cost_formatted' => 'Rp ' . number_format($cost, 0, ',', '.'),
                        'original_cost_formatted' => 'Rp ' . number_format($originalCost, 0, ',', '.'),
                        'estimated_days' => $this->formatEstimatedDelivery($service['etd'] ?? null, $firstExpCode)
                    ];
                    $allShippingServices[] = $item;
                    
                    \Log::info('Added service:', $item);
                    
                    // Set first matching service as default
                    if ($matchCount === 0) {
                        $defaultService = $item;
                        $shippingCost = $item['cost'];
                        \Log::info('Set as default service');
                    }
                    $matchCount++;
                }
            }
            
            \Log::info('Total services found:', ['count' => count($allShippingServices)]);
        } else {
            \Log::warning('No cost data returned from RajaOngkir');
        }
    } else {
        \Log::warning('Skipping shipping calculation:', [
            'has_address' => (bool)$defaultAddress,
            'has_warehouse' => (bool)$sourceWarehouse,
            'warehouse_has_district' => $sourceWarehouse ? (bool)$sourceWarehouse->district_id : false,
            'expeditions_count' => $expeditions->count(),
        ]);
    }

    // \Log::info('=== END CHECKOUT DEBUG ===');
    
    // Disable old DiscountTier logic as per new category-based discount rule
    $discountAmount = 0;
    $discountPercent = 0;

    $total = $subtotal - $discountAmount + $ppn + $shippingCost;

    // Track affiliate
    $affiliate = null;
    $affiliateId = session('affiliate_id');
    if ($affiliateId && $affiliateId !== Auth::id()) {
        $affiliate = User::find($affiliateId);
    }

    $cart_ids = request('cart_ids', []);

    $originalShippingCost = $shippingCost;
    $isShippingDiscounted = false;
    if ($defaultExpedition && $defaultExpedition->code === 'jne' && $shippingCost > 0) {
        $isShippingDiscounted = true;
        $originalShippingCost = $shippingCost / 0.8;
    }
    
    $paymentFees = [
        'faspay_bca_va' => (float) \App\Models\Setting::get('fee_faspay_bca_va', 0),
        'faspay_mandiri_va' => (float) \App\Models\Setting::get('fee_faspay_mandiri_va', 0),
        'faspay_bri_va' => (float) \App\Models\Setting::get('fee_faspay_bri_va', 0),
        'faspay_bni_va' => (float) \App\Models\Setting::get('fee_faspay_bni_va', 0),
        'faspay_cimb_va' => (float) \App\Models\Setting::get('fee_faspay_cimb_va', 0),
        'faspay_permata_va' => (float) \App\Models\Setting::get('fee_faspay_permata_va', 0),
        'faspay_sinarmas_va' => (float) \App\Models\Setting::get('fee_faspay_sinarmas_va', 0),
        'faspay_maybank_va' => (float) \App\Models\Setting::get('fee_faspay_maybank_va', 0),
        'faspay_danamon_va' => (float) \App\Models\Setting::get('fee_faspay_danamon_va', 0),
        'faspay_bsi_va' => (float) \App\Models\Setting::get('fee_faspay_bsi_va', 0),
        'faspay_qris' => (float) \App\Models\Setting::get('fee_faspay_qris', 0),
    ];

    $faspayActive = [
        'faspay_bca_va' => (bool) \App\Models\Setting::get('active_faspay_bca_va', 1),
        'faspay_mandiri_va' => (bool) \App\Models\Setting::get('active_faspay_mandiri_va', 1),
        'faspay_bri_va' => (bool) \App\Models\Setting::get('active_faspay_bri_va', 1),
        'faspay_bni_va' => (bool) \App\Models\Setting::get('active_faspay_bni_va', 1),
        'faspay_cimb_va' => (bool) \App\Models\Setting::get('active_faspay_cimb_va', 1),
        'faspay_permata_va' => (bool) \App\Models\Setting::get('active_faspay_permata_va', 1),
        'faspay_sinarmas_va' => (bool) \App\Models\Setting::get('active_faspay_sinarmas_va', 1),
        'faspay_maybank_va' => (bool) \App\Models\Setting::get('active_faspay_maybank_va', 1),
        'faspay_danamon_va' => (bool) \App\Models\Setting::get('active_faspay_danamon_va', 1),
        'faspay_bsi_va' => (bool) \App\Models\Setting::get('active_faspay_bsi_va', 1),
        'faspay_qris' => (bool) \App\Models\Setting::get('active_faspay_qris', 1),
    ];
    $faspayActive = \App\Services\FaspayConfig::filterChannels($faspayActive, \App\Services\FaspayConfig::companyForWarehouse($sourceWarehouse));

 // Rekening distributor (subdist & outlet milik distributor). Subdist milik distributor hanya bisa transfer.
    $paymentDistributor = Auth::user()->paymentDistributor();
    $distributorAccounts = $paymentDistributor
        ? $paymentDistributor->bankAccounts()->where('is_active', true)->get()
        : collect();
    $distributorTransferOnly = Auth::user()->isSubdist() && $paymentDistributor !== null;
    $distributorTopTerms = $paymentDistributor ? Order::DISTRIBUTOR_TOP_TERMS : [];

    return view('checkout.index', compact(
        'paymentDistributor',
        'distributorAccounts',
        'distributorTransferOnly',
        'distributorTopTerms',
        'carts', 
        'subtotal', 
        'catalogSubtotal',
        'retailSubtotal',
        'distributorPriceDiscount',
        'tieredDiscountAmount',
        'tieredDiscountDetails',
        'showTieredDiscount',
        'subdistHints',
        'priceLevelName',
        'showDistributorPricing',
        'ppn',
        'ppnLabel',
        'showPpn',
        'shippingCost', 
        'originalShippingCost',
        'isShippingDiscounted',
        'discountAmount',
        'discountPercent',
        'total', 
        'addresses', 
        'defaultAddress',
        'totalWeight',
        'expeditions',
        'defaultExpedition',
        'defaultService',
        'allShippingServices',
        'sourceWarehouse',
        'affiliate',
        'cart_ids',
        'paymentFees',
        'faspayActive',
        'stockWarnings'
    ));
}

    public function calculateShipping(Request $request)
    {
        $startTime = microtime(true);
        $address = Address::with(['wilayah'])->find($request->address_id);
        $t1 = microtime(true);
        
        if (!$address || $address->user_id !== Auth::id()) {
            return response()->json(['error' => 'Alamat tidak valid'], 400);
        }

        $carts = Cart::with(['product', 'warehouse.wilayah'])
            ->where('user_id', Auth::id())
            ->where('cart_type', 'regular')
            ->get();
        $t2 = microtime(true);

        // Re-detect best Hub based on selected address
        $syncResult = $this->syncWarehouseByAddress($address) ?? [];
        $t3 = microtime(true);

        if (!empty($syncResult['hub_changed'])) {
            $carts = Cart::with(['product', 'warehouse.wilayah'])
                ->where('user_id', Auth::id())
                ->where('cart_type', 'regular')
                ->get();
        }

        $totalWeight = $carts->sum(function ($cart) {
            return ($cart->product->weight ?? 500) * $cart->quantity;
        });

        Auth::user()->loadMissing('priceLevel');
        $pricing = $this->cartPricingBreakdown(Auth::user(), $carts);
        $t4 = microtime(true);
        $retailSubtotal = $pricing['retail_subtotal'];
        $distributorPriceDiscount = $pricing['distributor_price_discount'];
        $subtotal = $pricing['subtotal_after_distributor'];
        $showDistributorPricing = $pricing['show_distributor_pricing'];
        $priceLevelName = $pricing['price_level_name'];
        $ppn = $pricing['ppn'];

        $sourceWarehouse = $syncResult['warehouse'] ?? $carts->first()?->warehouse;
        $hubChanged = $syncResult['hub_changed'] ?? false;
        $stockWarnings = $syncResult['stock_warnings'] ?? [];

        if (!$sourceWarehouse || !$sourceWarehouse->district_id) {
            return response()->json(['error' => 'Data hub pengirim tidak lengkap'], 400);
        }

        $expedition = $this->findAvailableExpedition($request->expedition_id, $sourceWarehouse, $address);
        $t5 = microtime(true);

        if (!$expedition) {
            return response()->json(['error' => 'Ekspedisi tidak ditemukan atau tidak tersedia'], 400);
        }

        $costResult = $this->resolveShippingCost(
            $expedition,
            $sourceWarehouse,
            $address,
            $totalWeight,
            $request->service_code
        );
        $t6 = microtime(true);

        $shippingCost = 0;
        $serviceName = $request->service_code;
        $estimatedDelivery = '-';

        // \Log::info('=== CALCULATE SHIPPING DEBUG ===');
        \Log::info('Request params:', [
            'expedition_id' => $request->expedition_id,
            'expedition_code' => $expedition->code,
            'service_code' => $request->service_code,
        ]);
        \Log::info('Shipping response:', [
            'expedition' => $expedition->code,
            'has_data' => isset($costResult['data']),
            'data_count' => isset($costResult['data']) ? count($costResult['data']) : 0,
            'data' => $costResult['data'] ?? [],
        ]);

        if ($costResult && isset($costResult['data']) && !empty($costResult['data'])) {
            // RajaOngkir returns flat array, find matching service
            foreach ($costResult['data'] as $service) {
                \Log::info('Checking service:', [
                    'service_code' => $service['service'] ?? null,
                    'service_name' => $service['description'] ?? null,
                    'matches_expedition' => ($service['code'] ?? '') === $expedition->code,
                    'matches_service' => ($service['service'] ?? '') === $request->service_code,
                ]);
                
                if (($service['code'] ?? '') === $expedition->code && ($service['service'] ?? '') === $request->service_code) {
                    $originalShippingCost = $service['cost'];
                    $shippingCost = $originalShippingCost;
                    
                    if ($expedition->code === 'jne') {
                        $weightKg = max(1, ceil($totalWeight / 1000));
                        $originalShippingCost = $originalShippingCost * $weightKg;
                        $shippingCost = $originalShippingCost * 0.8;
                    }

                    $serviceName = $service['description'];
                    $estimatedDelivery = $this->formatEstimatedDelivery($service['etd'] ?? null, $expedition->code);
                    \Log::info('MATCH FOUND!', [
                        'cost' => $shippingCost,
                        'original_cost' => $originalShippingCost,
                        'name' => $serviceName,
                        'etd' => $estimatedDelivery,
                    ]);
                    break;
                }
            }
        }

        if ($expedition->code === 'lalamove' && $shippingCost <= 0) {
            return response()->json([
                'error' => 'Gagal mendapatkan ongkir Lalamove untuk layanan ' . ($request->service_code ?? '') . '. Pastikan alamat penjemputan dan tujuan terjangkau oleh armada Lalamove.'
            ], 400);
        }

        // No fallback for shipping cost anymore, we want real API data
        
        \Log::info('Final shipping cost:', ['cost' => $shippingCost]);

        // Aturan DiscountTier lama dinonaktifkan (sama seperti halaman checkout dan proses pesanan);
        // diskon MOQ dihitung per kategori di cartPricingBreakdown. Jangan dipakai lagi di sini, kalau tidak
        // total di layar berbeda dengan yang ditagih.
        $discountAmount = 0;
        $discountPercent = 0;

        $total = $subtotal - $discountAmount + $ppn + $shippingCost;

        $isShippingDiscounted = false;
        $originalShippingCost = $shippingCost;
        if ($expedition->code === 'jne') {
            $isShippingDiscounted = true;
            $originalShippingCost = $shippingCost / 0.8;
        }
        
        $paymentFees = [
            'faspay_bca_va' => (float) \App\Models\Setting::get('fee_faspay_bca_va', 0),
            'faspay_mandiri_va' => (float) \App\Models\Setting::get('fee_faspay_mandiri_va', 0),
            'faspay_bri_va' => (float) \App\Models\Setting::get('fee_faspay_bri_va', 0),
            'faspay_bni_va' => (float) \App\Models\Setting::get('fee_faspay_bni_va', 0),
            'faspay_cimb_va' => (float) \App\Models\Setting::get('fee_faspay_cimb_va', 0),
            'faspay_permata_va' => (float) \App\Models\Setting::get('fee_faspay_permata_va', 0),
            'faspay_sinarmas_va' => (float) \App\Models\Setting::get('fee_faspay_sinarmas_va', 0),
            'faspay_maybank_va' => (float) \App\Models\Setting::get('fee_faspay_maybank_va', 0),
            'faspay_danamon_va' => (float) \App\Models\Setting::get('fee_faspay_danamon_va', 0),
            'faspay_bsi_va' => (float) \App\Models\Setting::get('fee_faspay_bsi_va', 0),
            'faspay_qris' => (float) \App\Models\Setting::get('fee_faspay_qris', 0),
        ];

        $faspayActive = [
            'faspay_bca_va' => (bool) \App\Models\Setting::get('active_faspay_bca_va', 1),
            'faspay_mandiri_va' => (bool) \App\Models\Setting::get('active_faspay_mandiri_va', 1),
            'faspay_bri_va' => (bool) \App\Models\Setting::get('active_faspay_bri_va', 1),
            'faspay_bni_va' => (bool) \App\Models\Setting::get('active_faspay_bni_va', 1),
            'faspay_cimb_va' => (bool) \App\Models\Setting::get('active_faspay_cimb_va', 1),
            'faspay_permata_va' => (bool) \App\Models\Setting::get('active_faspay_permata_va', 1),
            'faspay_sinarmas_va' => (bool) \App\Models\Setting::get('active_faspay_sinarmas_va', 1),
            'faspay_maybank_va' => (bool) \App\Models\Setting::get('active_faspay_maybank_va', 1),
            'faspay_danamon_va' => (bool) \App\Models\Setting::get('active_faspay_danamon_va', 1),
            'faspay_bsi_va' => (bool) \App\Models\Setting::get('active_faspay_bsi_va', 1),
            'faspay_qris' => (bool) \App\Models\Setting::get('active_faspay_qris', 1),
        ];
        $faspayActive = \App\Services\FaspayConfig::filterChannels($faspayActive, \App\Services\FaspayConfig::companyForWarehouse($sourceWarehouse));

        $endTime = microtime(true);
        Log::info('[checkout.calculate-shipping] PERFORMANCE_METRICS', [
            'total_time_ms' => round(($endTime - $startTime) * 1000, 2),
            'expedition_code' => $expedition->code ?? null,
            'service_code' => $serviceName ?? null,
        ]);

        $endTime = microtime(true);
        Log::info('[checkout.calculate-shipping] PERFORMANCE_METRICS', [
            'total_time_ms' => round(($endTime - $startTime) * 1000, 2),
            't1_address' => round(($t1 - $startTime) * 1000, 2),
            't2_carts' => round(($t2 - $t1) * 1000, 2),
            't3_syncHub' => round(($t3 - $t2) * 1000, 2),
            't4_pricing' => round(($t4 - $t3) * 1000, 2),
            't5_expedition' => round(($t5 - $t4) * 1000, 2),
            't6_resolveCost' => round(($t6 - $t5) * 1000, 2),
            't7_remaining' => round(($endTime - $t6) * 1000, 2),
            'expedition_code' => $expedition->code ?? null,
            'service_code' => $serviceName ?? null,
        ]);

        return response()->json([
            'payment_fees' => $paymentFees,
            'faspay_active' => $faspayActive,
            'total_weight' => $totalWeight,
            'shipping_cost' => $shippingCost,
            'original_shipping_cost' => $originalShippingCost,
            'shipping_cost_formatted' => 'Rp ' . number_format($shippingCost, 0, ',', '.'),
            'original_shipping_cost_formatted' => 'Rp ' . number_format($originalShippingCost, 0, ',', '.'),
            'is_shipping_discounted' => $isShippingDiscounted,
            'subtotal' => $subtotal,
            'subtotal_formatted' => 'Rp ' . number_format($subtotal, 0, ',', '.'),
            'ppn' => $ppn,
            'ppn_formatted' => 'Rp ' . number_format($ppn, 0, ',', '.'),
            'ppn_label' => $pricing['ppn_label'],
            'tax_percent' => $pricing['tax_percent'],
            'goods_total' => $subtotal - $discountAmount + $ppn,
            'catalog_subtotal' => $pricing['catalog_subtotal'] ?? $retailSubtotal,
            'catalog_subtotal_formatted' => 'Rp ' . number_format($pricing['catalog_subtotal'] ?? $retailSubtotal, 0, ',', '.'),
            'retail_subtotal' => $retailSubtotal,
            'retail_subtotal_formatted' => 'Rp ' . number_format($retailSubtotal, 0, ',', '.'),
            'distributor_price_discount' => $distributorPriceDiscount,
            'distributor_price_discount_formatted' => 'Rp ' . number_format($distributorPriceDiscount, 0, ',', '.'),
            'show_distributor_pricing' => $showDistributorPricing,
            'tiered_discount_amount' => $pricing['tiered_discount_amount'] ?? 0,
            'tiered_discount_amount_formatted' => 'Rp ' . number_format($pricing['tiered_discount_amount'] ?? 0, 0, ',', '.'),
            'show_tiered_discount' => $pricing['show_tiered_discount'] ?? false,
            'price_level_name' => $priceLevelName,
            'discount_amount' => $discountAmount,
            'discount_amount_formatted' => 'Rp ' . number_format($discountAmount, 0, ',', '.'),
            'discount_percent' => $discountPercent,
            'total' => $total,
            'total_formatted' => 'Rp ' . number_format($total, 0, ',', '.'),
            'total_weight' => $totalWeight,
            'total_weight_formatted' => number_format($totalWeight / 1000, 1) . ' kg',
            'service_name' => $serviceName,
            'estimated_delivery' => $estimatedDelivery,
            'hub_changed' => $hubChanged,
            'stock_warnings' => $stockWarnings,
            'address' => [
                'id' => $address->id,
                'recipient_name' => $address->recipient_name,
                'phone' => $address->phone,
                'full_address' => $address->full_address,
            ],
            'warehouse' => $sourceWarehouse ? [
                'id' => $sourceWarehouse->id,
                'name' => $sourceWarehouse->name,
                'location' => $sourceWarehouse->full_location,
            ] : null,
        ]);
    }

    public function getExpeditionServices(Request $request)
    {
        $startTime = microtime(true);
        Log::debug('[checkout.expedition-services] request', [
            'user_id' => Auth::id(),
            'expedition_id' => $request->expedition_id,
            'address_id' => $request->address_id,
            'query' => $request->query(),
        ]);

        $address = Address::with(['wilayah'])->find($request->address_id);
        if (!$address) {
            Log::debug('[checkout.expedition-services] address not found', [
                'address_id' => $request->address_id,
            ]);

            return response()->json(['error' => 'Alamat tidak ditemukan'], 400);
        }

        $carts = Cart::with(['product', 'warehouse.wilayah'])
            ->where('user_id', Auth::id())
            ->where('cart_type', 'regular')
            ->get();
        
        $totalWeight = $carts->sum(function ($cart) {
            return ($cart->product->weight ?? 500) * $cart->quantity;
        });

        // Re-detect best Hub based on selected address
        $syncResult = $this->syncWarehouseByAddress($address);
        // We update $sourceWarehouse to the newly synced one
        $sourceWarehouse = $syncResult['warehouse'] ?? $carts->first()?->warehouse;
        
        $expedition = $this->findAvailableExpedition($request->expedition_id, $sourceWarehouse, $address);

        if (!$expedition) {
            Log::debug('[checkout.expedition-services] expedition not found', [
                'expedition_id' => $request->expedition_id,
                'active_api_couriers' => $this->activeApiCourierCodes($sourceWarehouse),
            ]);

            return response()->json(['error' => 'Ekspedisi tidak valid atau tidak tersedia'], 400);
        }

        Log::debug('[checkout.expedition-services] context', [
            'expedition' => [
                'id' => $expedition->id,
                'code' => $expedition->code,
                'name' => $expedition->name,
            ],
            'address' => [
                'id' => $address->id,
                'district_id' => $address->district_id,
                'regency_id' => $address->regency_id,
                'province_id' => $address->province_id,
                'district' => $address->district?->name,
                'regency' => $address->regency?->name,
            ],
            'warehouse' => $sourceWarehouse ? [
                'id' => $sourceWarehouse->id,
                'name' => $sourceWarehouse->name,
                'district_id' => $sourceWarehouse->district_id,
                'regency_id' => $sourceWarehouse->regency_id,
                'province_id' => $sourceWarehouse->province_id,
            ] : null,
            'total_weight_grams' => $totalWeight,
            'total_weight_kg' => round($totalWeight / 1000, 3),
            'cart_items' => $carts->count(),
            'uses_ekspedisiku' => $this->usesEkspedisiKuRates($expedition->code),
        ]);

        if (!$sourceWarehouse || !$sourceWarehouse->district_id) {
            Log::debug('[checkout.expedition-services] warehouse incomplete', [
                'warehouse_id' => $sourceWarehouse?->id,
                'district_id' => $sourceWarehouse?->district_id,
            ]);

             return response()->json(['error' => 'Data hub pengirim tidak lengkap'], 400);
        }
        
        $services = [];
        if ($expedition->code === 'lalamove') {
            // Khusus Lalamove: Jangan hit API ongkir di muka, tampilkan opsi layanan tanpa nominal ongkir
            $services = [
                [
                    'code' => 'MOTORCYCLE',
                    'name' => 'Sepeda Motor (Motorcycle)',
                    'cost' => null,
                    'original_cost' => null,
                    'is_discounted' => false,
                    'cost_formatted' => '',
                    'original_cost_formatted' => '',
                    'estimated_days' => 'Hari yang sama',
                ],
                [
                    'code' => 'MPV',
                    'name' => 'Mobil MPV',
                    'cost' => null,
                    'original_cost' => null,
                    'is_discounted' => false,
                    'cost_formatted' => '',
                    'original_cost_formatted' => '',
                    'estimated_days' => 'Hari yang sama',
                ],
            ];
        } else {
            $costStart = microtime(true);
            $costResult = $this->resolveShippingCost(
                $expedition,
                $sourceWarehouse,
                $address,
                $totalWeight
            );
            $costEnd = microtime(true);

            if ($costResult && isset($costResult['data']) && !empty($costResult['data'])) {
                // RajaOngkir returns flat array, filter by expedition code
                foreach ($costResult['data'] as $service) {
                    Log::debug('[checkout.expedition-services] checking service row', [
                        'service_code' => $service['code'] ?? null,
                        'service' => $service['service'] ?? null,
                        'description' => $service['description'] ?? null,
                        'cost' => $service['cost'] ?? null,
                        'matches_expedition' => ($service['code'] ?? '') === $expedition->code,
                    ]);

                    if (($service['code'] ?? '') === $expedition->code) {
                        $originalCost = $service['cost'];
                        $cost = $originalCost;
                        $isDiscounted = false;

                        if ($expedition->code === 'jne') {
                            $isDiscounted = true;
                            $cost = $originalCost * 0.8;
                        }

                        $services[] = [
                            'code' => $service['service'],
                            'name' => $service['description'],
                            'cost' => $cost,
                            'original_cost' => $originalCost,
                            'is_discounted' => $isDiscounted,
                            'cost_formatted' => 'Rp ' . number_format($cost, 0, ',', '.'),
                            'original_cost_formatted' => 'Rp ' . number_format($originalCost, 0, ',', '.'),
                            'estimated_days' => $this->formatEstimatedDelivery($service['etd'] ?? null, $expedition->code),
                        ];
                    }
                }
            }
        }

        $responsePayload = [
            'expedition' => [
                'id' => $expedition->id,
                'code' => $expedition->code,
                'name' => $expedition->name,
            ],
            'services' => $services,
            'hub_changed' => $syncResult['hub_changed'] ?? false,
            'stock_warnings' => $syncResult['stock_warnings'] ?? [],
            'warehouse' => $sourceWarehouse ? [
                'id' => $sourceWarehouse->id,
                'name' => $sourceWarehouse->name,
                'location' => $sourceWarehouse->full_location,
            ] : null,
        ];

        Log::debug('[checkout.expedition-services] response', [
            'services_count' => count($services),
            'services' => $services,
            'hub_changed' => $responsePayload['hub_changed'],
            'stock_warnings' => $responsePayload['stock_warnings'],
        ]);

        // Removed dummy services fallback to ensure API data is the only source

        $endTime = microtime(true);
        Log::info('[checkout.expedition-services] PERFORMANCE_METRICS', [
            'total_time_ms' => round(($endTime - $startTime) * 1000, 2),
            'resolve_cost_time_ms' => isset($costStart) && isset($costEnd) ? round(($costEnd - $costStart) * 1000, 2) : 0,
            'expedition_code' => $expedition->code ?? null,
            'services_count' => count($services),
        ]);

        return response()->json($responsePayload);
    }

    public function checkStock(Request $request)
    {
        $address = Address::find($request->address_id);
        if (!$address) {
            return response()->json(['error' => 'Alamat tidak ditemukan'], 400);
        }

        $syncResult = $this->syncWarehouseByAddress($address);

        return response()->json([
            'stock_warnings' => $syncResult['stock_warnings'] ?? [],
            'hub_changed' => $syncResult['hub_changed'] ?? false,
        ]);
    }

    // Hardcoded logic removed in favor of RajaOngkirService

    public function store(Request $request)
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        if ($denied = \App\Http\Middleware\PreventSuperAdminFromBuyer::deny($request)) {
            return $denied;
        }

        Log::info('--- CHECKOUT STORE START ---', [
            'user_id' => Auth::id(),
            'payment_method' => $request->payment_method,
            'expedition_id' => $request->expedition_id,
            'expedition_service' => $request->expedition_service,
            'cart_ids' => $request->cart_ids,
        ]);

        $user = Auth::user();

        if ($problem = $user->subdistFulfillmentProblem()) {
            return redirect()->route('cart.index')->with('error', $problem);
        }

        $allowedPayments = [
            'faspay', 'manual_transfer', 'faspay_qris', 'faspay_direct_debit', 
            'faspay_permata_va', 'faspay_mandiri_va', 'faspay_bri_va', 'faspay_cimb_va', 'faspay_bni_va',
            'faspay_sinarmas_va', 'faspay_maybank_va', 'faspay_danamon_va', 'faspay_bsi_va', 'faspay_bca_va'
        ];
        if ($user->isDistributor() && (int) ($user->term_of_payment ?? 0) > 0) {
            $allowedPayments[] = 'term_of_payment';
        }
        // Pembayaran ke distributor (subdist & outlet milik distributor):
        // - Transfer ke rekening distributor (butuh minimal satu rekening aktif);
        // - Bayar tempo (TOP) ke distributor 7/14/30 hari, bebas dipilih pembeli.
        // Subdist milik distributor HANYA metode ke distributor; outlet milik distributor mendapatnya sebagai tambahan.
        $paymentDistributor = $user->paymentDistributor();
        $hasDistributorAccounts = $paymentDistributor && $paymentDistributor->bankAccounts()->where('is_active', true)->exists();
        $distributorPayments = $paymentDistributor
            ? array_values(array_filter([$hasDistributorAccounts ? Order::PAYMENT_DISTRIBUTOR_TRANSFER : null, Order::PAYMENT_DISTRIBUTOR_TOP]))
            : [];
        if ($user->isSubdist() && $paymentDistributor) {
            $allowedPayments = $distributorPayments;
        } elseif ($user->isSubdist()) {
            // Subdist lain: hanya channel Faspay (tanpa TOP dan tanpa transfer manual).
            $allowedPayments = array_values(array_filter($allowedPayments, fn ($m) => str_starts_with($m, 'faspay')));
        } else {
            $allowedPayments = array_merge($allowedPayments, $distributorPayments);
        }
        $isDistributorTransfer = $request->input('payment_method') === Order::PAYMENT_DISTRIBUTOR_TRANSFER;
        $isDistributorTop = $request->input('payment_method') === Order::PAYMENT_DISTRIBUTOR_TOP;
        $paidToDistributor = $isDistributorTransfer || $isDistributorTop;

        $request->validate([
            'address_id' => 'required|exists:addresses,id',
            'expedition_id' => 'required|exists:expeditions,id',
            'expedition_service' => 'required|string',
            'payment_method' => ['required', 'string', Rule::in($allowedPayments)],
            'top_days' => ['nullable', 'required_if:payment_method,' . Order::PAYMENT_DISTRIBUTOR_TOP, 'integer', Rule::in(Order::DISTRIBUTOR_TOP_TERMS)],
            'sales_code' => ['nullable', 'string', 'max:255'],
            'destination_account_id' => ['nullable', 'required_if:payment_method,' . Order::PAYMENT_DISTRIBUTOR_TRANSFER, 'string'],
        ], [
            'destination_account_id.required_if' => 'Pilih rekening distributor tujuan transfer.',
        ]);

        // Rekening tujuan harus milik distributor pembayaran dan aktif.
        $destinationAccount = null;
        if ($isDistributorTransfer) {
            $destinationAccount = $paymentDistributor->bankAccounts()
                ->where('is_active', true)
                ->whereKey($request->destination_account_id)
                ->first();
            if (! $destinationAccount) {
                return back()->withInput()->with('error', 'Rekening tujuan tidak valid. Pilih rekening distributor yang tersedia.');
            }
        }

        // Verify address belongs to user
        $address = Address::where('id', $request->address_id)
            ->where('user_id', Auth::id())
            ->with(['wilayah'])
            ->first();

        if (!$address) {
            return back()->with('error', 'Alamat tidak valid.');
        }

        // Final sync of hub before order
        $this->syncWarehouseByAddress($address);

        $query = Cart::with(['product', 'warehouse.wilayah'])
            ->where('user_id', Auth::id())
            ->where('cart_type', 'regular');

        if ($request->has('cart_ids') && is_array($request->cart_ids)) {
            $query->whereIn('id', $request->cart_ids);
        }

        $carts = $query->get();

        if ($carts->isEmpty()) {
            return redirect()->route('cart.index');
        }

        // Bonus pembelian: hadiah masuk sebagai item harga Rp0 (stok & batch diproses seperti item biasa).
        $bonusService = app(\App\Services\BonusService::class);
        if ($bonusService->pendingChoices($carts, $user) !== []) {
            return redirect()->route('cart.index')->with('error', 'Pilih produk bonus Anda di keranjang sebelum checkout.');
        }
        $bonusLines = $bonusService->giftLines($carts, $user);

        // Get source warehouse from cart
        $sourceWarehouse = $carts->first()->warehouse;

        $expedition = $this->findAvailableExpedition($request->expedition_id, $sourceWarehouse, $address);
        if (!$expedition) {
            return back()->with('error', 'Ekspedisi tidak valid atau sudah tidak tersedia.');
        }
        
        if (!$sourceWarehouse) {
            return back()->with('error', 'Hub pengirim tidak ditemukan.');
        }

        // Verify all items are from same warehouse
        $differentWarehouse = $carts->first(function ($cart) use ($sourceWarehouse) {
            return $cart->warehouse_id !== $sourceWarehouse->id;
        });
        
        if ($differentWarehouse) {
            return back()->with('error', 'Keranjang memiliki produk dari hub yang berbeda.');
        }

        if (! \App\Services\FaspayConfig::isChannelAvailable((string) $request->payment_method, \App\Services\FaspayConfig::companyForWarehouse($sourceWarehouse))) {
            return back()->withInput()->with('error', 'Bank Virtual Account ini belum tersedia untuk pesanan Anda. Silakan pilih metode pembayaran lain.');
        }

        // Semua harga order ini mengikuti harga master hub pengirim.
        PricingContext::current()->useWarehouse($sourceWarehouse->id);

        // Check stock availability
        if (! ShopFulfillment::assumeStockReady()) {
            $stockErrors = [];
            
            $isDistributor = $user && $user->isDistributor();
            $salesCode = request('sales_code') ?: session('sales_code');
            $isSubdist = $user?->isSubdist() ?? false;
            // Subdist: stok manual gudang distributor (WarehouseStock), tanpa WMS dan Jubelio.
            $usesWms = ! $isSubdist && ($isDistributor || !empty($salesCode) || ($user?->isReseller() ?? false));
            $usesJubelio = ! $isSubdist && !$usesWms && is_array($sourceWarehouse->sync_sources) && in_array('jubelio', $sourceWarehouse->sync_sources);
            $jubelioItems = null;

            if ($usesJubelio && $sourceWarehouse->kode_hub) {
                try {
                    $jubelio = app(\App\Services\JubelioService::class);
                    $token = $jubelio->token();
                    $locationId = $jubelio->findLocationIdByCode($token, $sourceWarehouse->kode_hub);
                    if ($locationId) {
                        $jubelioItems = collect($jubelio->fetchItemsToSell($token, $locationId));
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::warning('Checkout stock validation fallback to local', ['error' => $e->getMessage()]);
                }
            }
            
            $wmsLocationCode = \App\Services\WmsService::locationCode($sourceWarehouse);
            $wmsStock = null;
            if (($usesWms || $usesJubelio) && $wmsLocationCode) {
                $wmsStock = app(\App\Services\WmsService::class)->qtyByItemCode(
                    $sourceWarehouse,
                    $user ? $user->shelfLifeMonths() : 0
                );
            }

            // Hadiah ikut dicek stoknya; bila produknya sama dengan item yang dibeli, jumlahnya digabung.
            $bonusQtyByProduct = $bonusLines->groupBy('product_id')->map(fn ($g) => (int) $g->sum('quantity'));
            $paidProductIds = $carts->pluck('product_id');
            $stockCarts = $carts->concat($bonusLines->reject(fn ($b) => $paidProductIds->contains($b->product_id)));

            foreach ($stockCarts as $cart) {
                $productName = $cart->product->display_name . ($cart->getAttribute('is_bonus') ? ' (bonus)' : '');
                $qty = $cart->quantity + ($cart->getAttribute('is_bonus') ? 0 : (int) ($bonusQtyByProduct[$cart->product_id] ?? 0));
                $productCode = $cart->product->code;
                
                $stock = \App\Models\WarehouseStock::where('warehouse_id', $sourceWarehouse->id)
                    ->where('product_id', $cart->product_id)
                    ->first();
                $dbStock = $stock ? $stock->stock : 0;

                if ($sourceWarehouse->usesZohoStock($user)) {
                    $availableStock = $sourceWarehouse->zohoStockFor((string) $cart->product_id);
                    if ($qty > $availableStock) {
                        $stockErrors[] = "{$productName}: Dipesan {$qty}, tersedia {$availableStock}.";
                    }
                    continue;
                }

                if ($usesJubelio && $jubelioItems !== null) {
                    $productCodes = $cart->product->getAllCodes();
                    $availableStock = 0;
                    $checkedKeys = [];
                    foreach ($productCodes as $code) {
                        $needle = strtoupper(trim((string) $code));
                        if (isset($checkedKeys[$needle])) continue;
                        $checkedKeys[$needle] = true;
                        
                        $jItem = $jubelioItems->first(function ($item) use ($needle) {
                            return strtoupper(trim((string) ($item['item_code'] ?? ''))) === $needle;
                        });
                        if ($jItem) {
                            $availableStock += (int) ($jItem['available_qty'] ?? 0);
                        }
                    }

                    // Pengecekan stock dari WMS juga jika tersedia
                    $actualWmsStock = 0;
                    if ($wmsLocationCode && $wmsStock !== null) {
                        foreach ($productCodes as $code) {
                            $key = strtoupper(trim((string) $code));
                            $actualWmsStock += (int) ($wmsStock[$key] ?? 0);
                        }
                    }

                    $finalAvailableStock = max($availableStock, $actualWmsStock);
                    if ($finalAvailableStock === 0 && $dbStock > 0) {
                        $finalAvailableStock = $dbStock;
                    }

                    if ($qty > $finalAvailableStock) {
                        $stockErrors[] = "{$productName}: Dipesan {$qty}, tersedia {$finalAvailableStock} (Jubelio: {$availableStock}, WMS: {$actualWmsStock}).";
                    }
                } else if ($wmsLocationCode && $wmsStock !== null) {
                    $productCodes = $cart->product->getAllCodes();
                    $actualWmsStock = 0;
                    $checkedKeys = [];
                    foreach ($productCodes as $code) {
                        $key = strtoupper(trim((string) $code));
                        if (!isset($checkedKeys[$key])) {
                            $actualWmsStock += $wmsStock[$key] ?? 0;
                            $checkedKeys[$key] = true;
                        }
                    }
                    
                    $availableStock = $isDistributor || $actualWmsStock > 0
                        ? $actualWmsStock
                        : $dbStock;
                    
                    if ($qty > $availableStock) {
                        $stockErrors[] = "{$productName}: Dipesan {$qty}, tersedia {$availableStock} (WMS).";
                    }
                } else {
                    if ($qty > $dbStock) {
                        $stockErrors[] = "{$productName}: Dipesan {$qty}, tersedia {$dbStock}.";
                    }
                }
            }

            if (! empty($stockErrors)) {
                return back()->with('error', 'Stock tidak mencukupi di hub ' . $sourceWarehouse->name . ":\n" . implode("\n", $stockErrors));
            }
        }

        DB::beginTransaction();
        try {
            $orderNumber = $this->generateOrderNumber();
            $user->loadMissing('priceLevel');
            $pricing = $this->cartPricingBreakdown($user, $carts);
            $subtotal = $pricing['subtotal_after_distributor'];
            $ppn = $pricing['ppn'];

            $totalWeight = $carts->concat($bonusLines)->sum(function ($cart) {
                return ($cart->product->weight ?? 500) * $cart->quantity;
            });

            $shippingCost = 0;
            \Log::info('Store: calculating shipping cost', [
                'origin' => $sourceWarehouse->district_id,
                'destination' => $address->district_id,
                'weight' => $totalWeight,
                'courier_code' => $expedition->code,
                'service_requested' => $request->expedition_service
            ]);
            $costResult = $this->resolveShippingCost(
                $expedition,
                $sourceWarehouse,
                $address,
                $totalWeight,
                $request->expedition_service
            );

            $shippingCost = -1;
            $availableServices = [];
            if ($costResult && isset($costResult['data']) && !empty($costResult['data'])) {
                foreach ($costResult['data'] as $service) {
                    if (($service['code'] ?? '') === $expedition->code) {
                        $availableServices[] = $service['service'];
                        if (($service['service'] ?? '') === $request->expedition_service) {
                            $originalShippingCost = (float) $service['cost'];
                            $shippingCost = $originalShippingCost;
                            if ($expedition->code === 'jne') {
                                $shippingCost = $originalShippingCost * 0.8;
                            }
                        }
                    }
                }
            }

            // Auto-resolve if service mismatch happens on self_pickup or single available service
            if ($shippingCost < 0 && !empty($availableServices)) {
                if (in_array($expedition->code, ['self_pickup', 'kurir_toko']) || count($availableServices) === 1) {
                    $autoService = $availableServices[0];
                    \Log::info("Store: Auto-resolving expedition service mismatch for {$expedition->code} (requested: {$request->expedition_service}). Using service: {$autoService}");
                    $request->merge(['expedition_service' => $autoService]);
                    foreach ($costResult['data'] as $service) {
                        if (($service['code'] ?? '') === $expedition->code && ($service['service'] ?? '') === $autoService) {
                            $originalShippingCost = (float) $service['cost'];
                            $shippingCost = $originalShippingCost;
                            if ($expedition->code === 'jne') {
                                $shippingCost = $originalShippingCost * 0.8;
                            }
                            break;
                        }
                    }
                }
            }

            if ($shippingCost < 0) {
                \Log::error('Store: Gagal menghitung ongkos kirim.', [
                    'expedition' => $expedition->code,
                    'service_requested' => $request->expedition_service,
                    'available_services' => $availableServices,
                ]);

                DB::rollBack();

                $message = 'Gagal menghitung ongkos kirim. Silakan pilih ekspedisi dan layanan pengiriman kembali.';
                if ($availableServices !== []) {
                    $message .= ' Layanan tersedia untuk ' . $expedition->name . ': ' . implode(', ', $availableServices) . '.';
                }

                return back()->withInput()->with('error', $message);
            }
            
            // Calculate discount
            // Disable old DiscountTier logic as per new category-based discount rule
            $discountAmount = 0;
            $discountPercent = 0;

            $total = round((float) ($subtotal - $discountAmount + $ppn + $shippingCost));

            // Build full shipping address string for record
            $shippingAddressText = $address->recipient_name . "\n" .
                ($address->store_name ? $address->store_name . "\n" : '') .
                $address->phone . "\n" .
                $address->address_detail . "\n" .
                ($address->district_name ? 'Kec. ' . $address->district_name . ', ' : '') .
                ($address->regency_name ? $address->regency_name . ', ' : '') .
                ($address->province_name ?? '') .
                ($address->postal_code ? ' ' . $address->postal_code : '');

            // Calculate points for DRiiPPreneur based on product reseller_point
            $pointsEarned = 0;
            if ($user->isDriippreneurApproved()) {
                foreach ($carts as $cart) {
                    $pointsEarned += ($cart->product->reseller_point ?? 0) * $cart->quantity;
                }
            }

            // Track affiliate referral
            $affiliateId = session('affiliate_id');
            $affiliatePoints = 0;
            
            if ($affiliateId && $affiliateId !== Auth::id()) {
                $affiliateExists = User::where('id', $affiliateId)->exists();
                
                if ($affiliateExists) {
                    // Calculate 1 point per item purchased
                    $totalItems = $carts->sum('quantity');
                    $affiliatePoints = $totalItems;
                }
            }



            $orderNotes = $request->notes;
            if ($request->payment_method === 'term_of_payment' && $user->term_of_payment) {
                $totPrefix = 'TOT: pembayaran tempo ' . (int) $user->term_of_payment . ' hari.';
                $orderNotes = trim($totPrefix . (filled($orderNotes) ? ' | ' . $orderNotes : ''));
            }

            $orderType = $user->isDistributor() ? Order::TYPE_DISTRIBUTOR : Order::TYPE_REGULAR;

            $paymentFee = 0;
            if (str_starts_with($request->payment_method, 'faspay_')) {
                $paymentFee = (float) \App\Models\Setting::get('fee_' . $request->payment_method, 0);
                $total += $paymentFee;
            }

            $wms = app(\App\Services\WmsService::class);
            $wmsLocationCode = \App\Services\WmsService::locationCode($sourceWarehouse) ?? ($sourceWarehouse->qad_location_code ?? $sourceWarehouse->kode_hub);
            $wmsBatches = [];

            // Batch mengikuti Sumber Stok hub: Zoho → batch Zoho Inventory, selain itu → batch WMS.
            $batchFromZoho = $sourceWarehouse->batchSource() === 'zoho';
            if ($batchFromZoho) {
                $wmsLocationCode = trim((string) $sourceWarehouse->zoho_inventory_location_id) ?: null;
                if ($wmsLocationCode) {
                    try {
                        $wmsBatches = app(\App\Services\ZohoService::class)->batchesForProducts(
                            $wmsLocationCode,
                            $carts->concat($bonusLines)->pluck('product')->filter()->unique('id'),
                            $user->shelfLifeMonths()
                        );
                    } catch (\Throwable $e) {
                        Log::error('Zoho batch fetch failed at checkout: ' . $e->getMessage());
                    }
                }
            } elseif ($wmsLocationCode) {
                try {
                    $cartItemCodes = [];
                    foreach ($carts as $cart) {
                        if ($cart->product) {
                            $cartItemCodes = array_merge($cartItemCodes, $cart->product->getAllCodes());
                        }
                    }
                    $cartItemCodes = array_values(array_unique(array_filter($cartItemCodes)));

                    if (! empty($cartItemCodes) && $wms->isConfigured()) {
                        $wmsBatches = $wms->batchesForItemCodes(
                            $wmsLocationCode,
                            $cartItemCodes,
                            $user->shelfLifeMonths()
                        ) ?? [];
                    }

                    if (empty($wmsBatches)) {
                        $wmsBatches = $wms->batchesByItemCode(
                            $wmsLocationCode,
                            $user->shelfLifeMonths()
                        ) ?? [];
                    }
                } catch (\Exception $e) {
                    Log::error('WMS batch fetch failed at checkout: ' . $e->getMessage());
                    $wmsBatches = $wms->batchesByItemCode(
                        $wmsLocationCode,
                        $user->shelfLifeMonths()
                    ) ?? [];
                }
            }

            $isFinanceApproved = false;
            $financeApprovedAt = null;

            if ($request->payment_method === 'term_of_payment') {
                $arOutstanding = (float) ($user->ar_outstanding ?? 0);
                $creditLimit = (float) ($user->credit_limit ?? 0);
                
                // Jika total pesanan + AR Outstanding <= Limit Credit, maka otomatis approve
                if (($arOutstanding + $total) <= $creditLimit) {
                    $isFinanceApproved = true;
                    $financeApprovedAt = now();
                }
            }

            $order = Order::create([
                'order_type' => $orderType, // Determine by role
                'order_number' => $orderNumber,
                'qid_sales_order_number' => $orderNumber,
                'user_id' => Auth::id(),
                'address_id' => $address->id,
                'expedition_id' => $expedition->id,
                'expedition_service' => $request->expedition_service,
                'source_warehouse_id' => $sourceWarehouse->id,
                'fulfilled_by_distributor' => $user->isSubdist(),
                'source_qad_location_code' => $wmsLocationCode,
                'subtotal' => $subtotal,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'shipping_cost' => $shippingCost,
                'pakai_ppn' => $user->usesPpn(),
                'payment_fee' => $paymentFee,
                'total_amount' => $total,
                'shipping_address' => $shippingAddressText,
                'payment_method' => $request->payment_method,
                'payment_distributor_id' => $paidToDistributor ? $paymentDistributor->id : null,
                'payment_destination_account_id' => $destinationAccount?->id,
                'payment_destination_account' => $destinationAccount?->label(),
                'payment_term_days' => $isDistributorTop ? (int) $request->top_days : null,
                'payment_due_at' => $isDistributorTop ? now()->addDays((int) $request->top_days)->toDateString() : null,
                'company' => \App\Services\FaspayConfig::companyForWarehouse($sourceWarehouse),
                'payment_status' => (($request->payment_method === 'term_of_payment' && $isFinanceApproved) || $isDistributorTop) ? 'term_of_payment' : 'pending',
                'order_status' => 'pending',
                'notes' => $orderNotes,
                'points_earned' => $pointsEarned,
                'points_credited' => false,
                'affiliate_id' => $affiliateId,
                'affiliate_points' => $affiliatePoints,
                'sales_code' => $request->sales_code ?: ($user?->sales_code ?? null),
                // Subdist bayar langsung ke distributor yang memenuhi pesanan: tidak perlu persetujuan finance,
                // pesanan langsung masuk Pesanan Masuk distributor dan distributor yang mengonfirmasi pembayaran.
                // TOP ke distributor: piutang ditanggung distributor, pesanan langsung diproses.
                'finance_approved' => $isFinanceApproved || ($isDistributorTransfer && $user->isSubdist()) || $isDistributorTop,
                'finance_approved_at' => $financeApprovedAt ?? ((($isDistributorTransfer && $user->isSubdist()) || $isDistributorTop) ? now() : null),
            ]);
            
            Log::info('--- CHECKOUT DEBUG: ORDER CREATED ---', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'total_amount' => $total,
                'payment_method' => $request->payment_method,
                'company' => $order->company,
                'expedition_service' => $request->expedition_service,
            ]);

            // Load relationships for notification
            $order->load('address');

            $discountService = new \App\Services\DiscountService();
            // Diskon berjenjang (MOQ) dicatat per item agar invoice & QAD/Zoho sama dengan yang dibayar.
            $tierLinePercents = $user->isDistributor() ? [] : $discountService->linePercentages($carts, $user, $request->sales_code);

            foreach ($carts->concat($bonusLines) as $cart) {
                $isBonusLine = (bool) $cart->getAttribute('is_bonus');
                $tierPercent = (float) ($tierLinePercents[(string) $cart->id] ?? 0);
                $lineUnit = $isBonusLine ? 0.0 : round($user->getProductPrice($cart->product) * (1 - $tierPercent / 100), 2);

                $allocatedBatches = [];
                $productCodes = $cart->product->getAllCodes();
                $qtyNeeded = $cart->quantity;
                
                // Find all matching batches across all valid codes for this product
                $availableProductBatches = [];
                foreach ($productCodes as $code) {
                    $key1 = $code;
                    $key2 = strtoupper(trim((string) $code));
                    
                    if (isset($wmsBatches[$key1]) && is_array($wmsBatches[$key1])) {
                        foreach ($wmsBatches[$key1] as &$batchRef) {
                            $batchRef['_item_code'] = $key1;
                            $availableProductBatches[] = &$batchRef;
                        }
                    } elseif (isset($wmsBatches[$key2]) && is_array($wmsBatches[$key2])) {
                        foreach ($wmsBatches[$key2] as &$batchRef) {
                            $batchRef['_item_code'] = $key2;
                            $availableProductBatches[] = &$batchRef;
                        }
                    }
                }
                
                // Distributor: hanya batch dengan qty tersedia minimal satu satuan terbesar (mis. 1 karton) yang boleh dialokasikan.
                if ($user->isDistributor()) {
                    $minBatchQty = $cart->product->unitsPerLargeEffective();
                    $availableProductBatches = array_values(array_filter(
                        $availableProductBatches,
                        fn ($b) => (float) ($b['qty'] ?? 0) >= $minBatchQty
                    ));
                }

                // FEFO sort the aggregated batches
                usort($availableProductBatches, function ($a, $b) {
                    return strtotime($a['expired'] ?? '2099-12-31') <=> strtotime($b['expired'] ?? '2099-12-31');
                });
                
                foreach ($availableProductBatches as &$batch) {
                    if ($qtyNeeded <= 0) break;
                    
                    if ($batch['qty'] > 0) {
                        $take = min($qtyNeeded, $batch['qty']);
                        $allocatedBatches[] = [
                            'lot_serial' => $batch['lot_serial'],
                            'qty' => $take,
                            'expired' => $batch['expired'],
                            'item_code' => $batch['_item_code'] ?? null,
                            'zoho_batch_id' => $batch['batch_id'] ?? null,
                        ];
                        $batch['qty'] -= $take;
                        $qtyNeeded -= $take;
                    }
                }

                if ($user->isDistributor() && $wmsLocationCode && $qtyNeeded > 0) {
                    throw new \RuntimeException(
                        "Stok batch {$cart->product->display_name} tidak mencukupi untuk distributor "
                        . "(batch harus minimal {$cart->product->unitsPerLargeEffective()} per batch, kurang {$qtyNeeded})."
                    );
                }

                $orderUom = $isBonusLine ? null : ($cart->showsLargeUnitInCart() ? ($cart->product->large_unit ?? 'CTN') : $cart->order_uom);
                $quantityOrdered = $isBonusLine ? null : ($cart->showsLargeUnitInCart() ? $cart->cartQuantityInputValue() : $cart->quantity_ordered);

                OrderItem::create([
                    'order_id' => $order->id,
                    'product_id' => $cart->product_id,
                    'quantity' => $cart->quantity,
                    'order_uom' => $orderUom,
                    'quantity_ordered' => $quantityOrdered,
                    'price' => $lineUnit,
                    'subtotal' => $lineUnit * $cart->quantity,
                    'allocated_batches' => !empty($allocatedBatches) ? $allocatedBatches : null,
                    'is_bonus' => $isBonusLine,
                    'bonus_rule_id' => $isBonusLine ? $cart->getAttribute('bonus_rule_id') : null,
                ]);

                if ($order->fulfilled_by_distributor) {
                    // Subdist: potong stok gudang distributor (dengan kunci baris dan riwayat stok).
                    app(\App\Services\SubdistStockService::class)->deduct(
                        $order,
                        (string) $cart->product_id,
                        (int) $cart->quantity,
                        (string) $cart->product->display_name
                    );
                } elseif (! ShopFulfillment::assumeStockReady()) {
                    $stock = WarehouseStock::where('warehouse_id', $sourceWarehouse->id)
                        ->where('product_id', $cart->product_id)
                        ->first();

                    if ($stock) {
                        $stock->decrement('stock', $cart->quantity);
                        // Kurangi juga stok Zoho lokal agar tidak terjual dua kali sebelum tarikan berikutnya.
                        if ($sourceWarehouse->usesZohoStock($user) && $stock->zoho_stock !== null) {
                            $stock->decrement('zoho_stock', $cart->quantity);
                        }
                    }
                }
            }

            $deleteQuery = Cart::where('user_id', Auth::id())->where('cart_type', 'regular');
            if ($request->has('cart_ids') && is_array($request->cart_ids)) {
                $deleteQuery->whereIn('id', $request->cart_ids);
            }
            $deletedCartCount = $deleteQuery->delete();
            $bonusService->clearChoices($user);

            // Handle Faspay payment (to get invoice URL)
            $faspayInvoiceUrl = null;
            
            Log::info('--- CHECKOUT DEBUG ---', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'request_payment_method' => $request->payment_method,
                'deleted_cart_count' => $deletedCartCount,
                'config_active_gateway' => config('services.active_payment_gateway')
            ]);

            if ($isDistributorTop && ! $order->fulfilled_by_distributor) {
                // TOP ke distributor untuk outlet (dikirim dari hub perusahaan): langsung diteruskan ke hub.
                $order->notifyHubAfterFinanceApproval();
            } elseif ($request->payment_method === 'term_of_payment') {
                // TOT/TOP: tidak membuat invoice Faspay; pesanan menunggu pembayaran sesuai tempo
                Log::info('Checkout Debug: TOP selected, skipping gateway.');
                
                if (!empty($order->auto_approved_at_creation) || $isFinanceApproved) {
                    Log::info('Checkout Debug: TOP order auto approved, triggering hub notification and sync jobs.', ['order_id' => $order->id]);
                    $order->notifyHubAfterFinanceApproval();
                }
            } elseif (str_starts_with($request->payment_method, 'faspay')) {
                $activeGateway = config('services.active_payment_gateway');
                
                Log::info('Checkout Debug: Entering Gateway block.', [
                    'active_gateway' => $activeGateway,
                    'method' => $request->payment_method,
                    'company' => $order->company
                ]);

                if (str_starts_with($request->payment_method, 'faspay_')) {
                    $orderCompany = $order->company ?: \App\Services\FaspayConfig::getDefaultCompany();

                    // Faspay SNAP Flow (Direct UI)
                    if ($request->payment_method === 'faspay_qris') {
                        $snapService = new \App\Services\FaspaySnapService($orderCompany);
                        $qrisData = $snapService->generateQris($order, $total);
                        if ($qrisData && (isset($qrisData['qrUrl']) || isset($qrisData['additionalInfo']['qrImageUrl']) || isset($qrisData['qrDirectImageUrl']))) {
                            $rawUrl = $qrisData['qrUrl'] ?? $qrisData['additionalInfo']['qrImageUrl'] ?? null;
                            $directImg = $qrisData['qrDirectImageUrl'] ?? null;
                            if (!$directImg && $rawUrl) {
                                $parts = parse_url($rawUrl);
                                if (!empty($parts['query'])) {
                                    parse_str($parts['query'], $query);
                                    if (!empty($query['merchant_id']) && !empty($query['trx_id'])) {
                                        $directImg = "https://web.faspay.co.id/__assets/qr/linkaja/{$query['merchant_id']}-{$query['trx_id']}.png";
                                    }
                                }
                            }
                            $order->virtual_account_no = $directImg ?: $rawUrl;
                            $order->faspay_redirect_url = $rawUrl;
                            $order->payment_method = 'faspay_qris';
                            $order->save();
                            Log::info('Faspay QRIS generated successfully', ['order_id' => $order->id, 'company' => $orderCompany]);
                        } else {
                            Log::error('Failed to generate Faspay QRIS', ['order_id' => $order->id, 'company' => $orderCompany]);
                        }
                    } elseif ($request->payment_method === 'faspay_direct_debit') {
                        $snapService = new \App\Services\FaspaySnapService($orderCompany);
                        $debitData = $snapService->directDebitPayment($order, $total, '812');
                        if ($debitData && isset($debitData['responseCode']) && $debitData['responseCode'] === '2005400') {
                            $order->payment_method = 'faspay_direct_debit';
                            $order->faspay_redirect_url = $debitData['webRedirectUrl'] ?? $debitData['redirectUrl'] ?? null;
                            $order->save();
                            $faspayInvoiceUrl = $order->faspay_redirect_url;
                            Log::info('Faspay Direct Debit generated successfully', ['order_id' => $order->id, 'url' => $faspayInvoiceUrl, 'company' => $orderCompany]);
                        } else {
                            Log::error('Failed to generate Faspay Direct Debit', ['order_id' => $order->id, 'company' => $orderCompany]);
                        }
                    } else {
                        // VA Static Flow using FaspayConfig (BCA, Mandiri, BRI, BNI, Permata, CIMB, Sinarmas, Maybank, Danamon, BSI)
                        $prefix = \App\Services\FaspayConfig::getVaPrefix($request->payment_method, $orderCompany);
                        $targetLength = 16;
                        $prefixLength = strlen($prefix);
                        $freeDigitsLength = $targetLength - $prefixLength;
                        
                        // Extract digits from order number (WS260729001 -> 260729001)
                        $numericOrder = preg_replace('/[^0-9]/', '', $order->order_number);
                        if (strlen($numericOrder) > $freeDigitsLength) {
                            $freeDigits = substr($numericOrder, -$freeDigitsLength);
                        } else {
                            $freeDigits = str_pad($numericOrder, $freeDigitsLength, '0', STR_PAD_LEFT);
                        }
                        
                        $vaNumber = $prefix . $freeDigits;
                        
                        $order->virtual_account_no = $vaNumber;
                        $order->payment_method = $request->payment_method;
                        $order->save();
                        
                        Log::info('Faspay Static VA generated', ['order_id' => $order->id, 'va' => $vaNumber, 'company' => $orderCompany]);
                    }
                } else {
                    $faspayService = new \App\Services\FaspayService($order->company);
                    
                    $invoice = $faspayService->createBill($order, $user);

                    if ($invoice && isset($invoice['redirect_url'])) {
                        // Update order with invoice information
                        $order->faspay_bill_no = $invoice['bill_no'] ?? $order->order_number;
                        $order->faspay_redirect_url = $invoice['redirect_url'];
                        $order->save();
                        
                        $faspayInvoiceUrl = $order->faspay_redirect_url;

                        // Log for debugging
                        Log::info('Faspay invoice saved to order', [
                            'order_id' => $order->id,
                            'bill_no' => $order->faspay_bill_no,
                            'redirect_url' => $order->faspay_redirect_url,
                            'virtual_account_no' => $order->virtual_account_no,
                        ]);
                    } else {
                        DB::rollBack();
                        Log::error('Failed to create Faspay invoice', ['order_id' => $order->id]);
                        return redirect()->back()->with('error', 'Gagal membuat invoice pembayaran. Silakan coba lagi atau pastikan kredensial Faspay valid.');
                    }
                }
            } 
            // QAD sync (customer + SO) should only run after payment is PAID/SETTLED.
            // For Faspay, this is handled by the webhook (and success-page backup).
            // This prevents creating QAD customers for users who haven't completed a purchase.

            DB::commit();
            Log::info('--- CHECKOUT DEBUG: DB COMMITTED SUCCESS ---', ['order_id' => $order->id]);

            // Load relationships for notification (after commit to ensure data is saved)
            if (!$order->relationLoaded('address') || !$order->relationLoaded('items') || !$order->relationLoaded('expedition')) {
                $order->refresh();
                $order->load([
                    'user',
                    'address.village',
                    'address.district',
                    'address.regency',
                    'address.province',
                    'items.product',
                    'expedition',
                    'sourceWarehouse',
                ]);
            } else {
                if ($order->address && (! $order->address->relationLoaded('village') || ! $order->address->relationLoaded('district') || ! $order->address->relationLoaded('regency') || ! $order->address->relationLoaded('province'))) {
                    $order->address->load(['village', 'district', 'regency', 'province']);
                }
                $order->loadMissing(['user', 'sourceWarehouse']);
            }
            Log::info('--- CHECKOUT DEBUG: RELATIONSHIPS LOADED SUCCESS ---', ['order_id' => $order->id]);

                // Dispatch background job to send payment notification
                try {
                    \App\Jobs\SendWhatsAppNotification::dispatch($order, 'payment');
                    
                    // TOP: notifikasi hub dikirim setelah finance approve (bukan saat checkout)
                    // Untuk selain term_of_payment, notifikasi gudang dikirim setelah pembayaran diterima
                } catch (\Exception $exNotification) {
                    Log::warning('Checkout Debug: Gagal dispatch WhatsApp notification (non-fatal)', [
                        'order_id' => $order->id,
                        'error' => $exNotification->getMessage(),
                    ]);
                }
            
            // Note: Thank you notification will be sent after payment is successful via Xendit webhook

            Log::info('Checkout Debug: Checking redirect URLs.', [
                'xenditInvoiceUrl' => $xenditInvoiceUrl ?? null,
                'faspayInvoiceUrl' => $faspayInvoiceUrl ?? null,
                'request_payment_method' => $request->payment_method
            ]);

            // Redirect based on generated invoice URL rather than request parameter 
            // (in case frontend sent outdated payment_method due to cached views)

            if (isset($faspayInvoiceUrl) && $faspayInvoiceUrl) {
                // Redirect to Faspay payment page
                Log::info('Checkout Debug: Redirecting to Faspay', ['url' => $faspayInvoiceUrl]);
                return redirect($faspayInvoiceUrl);
            }

            Log::info('Checkout Debug: No gateway URL found. Redirecting to success page.');
            return redirect()->route('checkout.success', $order);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('--- CHECKOUT STORE ERROR ---', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'input' => $request->except(['_token'])
            ]);
            return back()->with('error', 'Terjadi kesalahan saat membuat pesanan: ' . $e->getMessage());
        }
    }

    public function success(Order $order)
    {
        $order->load([
            'user',
            'items.product',
            'address.district',
            'address.regency',
            'address.province',
            'expedition',
            'sourceWarehouse.province',
            'sourceWarehouse.regency',
            'sourceWarehouse.district',
        ]);

        Log::info('Checkout success page accessed', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status,
            'payment_method' => $order->payment_method,
        ]);

        if ($order->payment_status === 'paid') {
            try {
                \App\Jobs\SyncOrderToJubelio::dispatchSync($order);
                \Illuminate\Support\Facades\Log::info('Synchronous Jubelio sync executed for paid order.', ['order_id' => $order->id]);
            } catch (\Exception $e) {
                \Illuminate\Support\Facades\Log::error('Synchronous Jubelio sync failed.', ['error' => $e->getMessage()]);
            }
        }

        // Verifikasi Xendit, sync customer/QAD SO, dan WA thank-you setelah response terkirim (tidak menahan loading halaman).
        ProcessCheckoutSuccessJob::dispatch((string) $order->id)->afterResponse();

        $faspayActive = [
            'faspay_bca_va' => filter_var(\App\Models\Setting::get('active_faspay_bca_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_mandiri_va' => filter_var(\App\Models\Setting::get('active_faspay_mandiri_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_bri_va' => filter_var(\App\Models\Setting::get('active_faspay_bri_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_bni_va' => filter_var(\App\Models\Setting::get('active_faspay_bni_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_cimb_va' => filter_var(\App\Models\Setting::get('active_faspay_cimb_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_permata_va' => filter_var(\App\Models\Setting::get('active_faspay_permata_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_sinarmas_va' => filter_var(\App\Models\Setting::get('active_faspay_sinarmas_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_maybank_va' => filter_var(\App\Models\Setting::get('active_faspay_maybank_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_danamon_va' => filter_var(\App\Models\Setting::get('active_faspay_danamon_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_bsi_va' => filter_var(\App\Models\Setting::get('active_faspay_bsi_va', 1), FILTER_VALIDATE_BOOLEAN),
            'faspay_qris' => filter_var(\App\Models\Setting::get('active_faspay_qris', 1), FILTER_VALIDATE_BOOLEAN),
        ];
        $faspayActive = \App\Services\FaspayConfig::filterChannels($faspayActive, ($order->company ?: \App\Services\FaspayConfig::getDefaultCompany()));

        return view('checkout.success', compact('order', 'faspayActive'));
    }

    /**
     * Status pembayaran untuk halaman checkout/success (polling realtime).
     */
    public function successPaymentStatus(Order $order)
    {
        abort_unless($order->user_id === Auth::id(), 403);

        $order->refresh();

        return response()->json([
            'payment_status' => $order->payment_status,
            'order_status' => $order->order_status,
            'payment_method' => $order->payment_method,
            'payment_url' => $order->faspay_redirect_url,
        ]);
    }

    private function generateOrderNumber(): string
    {
        return QadWsOrderNumberGenerator::generate();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, \App\Models\Cart>  $carts
     * @return array{
     *     retail_subtotal: float,
     *     distributor_price_discount: float,
     *     subtotal_after_distributor: float,
     *     price_level_name: ?string,
     *     show_distributor_pricing: bool
     * }
     */
    private function cartPricingBreakdown(User $user, $carts): array
    {
        $user->loadMissing(['priceLevel', 'categoryDiscounts']);

        // Harga mengikuti warehouse keranjang (= hub pengirim akhir setelah deteksi alamat).
        if ($carts->isNotEmpty()) {
            PricingContext::current()->useWarehouse($carts->first()->warehouse_id);
        }

        $retailSubtotal = (float) $carts->sum(function ($cart) use ($user) {
            return $user->getProductPrice($cart->product) * (int) $cart->quantity;
        });

        // Harga normal (retail) yang sudah TERMASUK PPN
        $catalogSubtotalWithPpn = (float) $carts->sum(function ($cart) {
            return (float) $cart->product->price * (int) $cart->quantity;
        });

        // Harga normal (retail) TANPA PPN (DPP) untuk perhitungan diskon
        $catalogSubtotalDpp = (float) $carts->sum(function ($cart) {
            return TaxAwarePrice::excludingTax((float) $cart->product->price)
                * (int) $cart->quantity;
        });

        $subtotalAfterDistributor = $retailSubtotal;
        $distributorPriceDiscount = 0.0;
        $priceLevelName = null;

        $discountService = new \App\Services\DiscountService();
        $tieredDiscountAmount = 0.0;
        $tieredDiscountDetails = [];

        if ($user->isDistributor()) {
            $distributorPriceDiscount = max(0.0, $catalogSubtotalDpp - $retailSubtotal);
            $subtotalAfterDistributor = $retailSubtotal;
            if ($distributorPriceDiscount > 0.5) {
                $priceLevelName = $user->categoryDiscounts->contains(fn ($d) => (float) $d->discount_percentage > 0)
                    ? 'Diskon Kategori'
                    : ($user->priceLevel->name ?? 'Diskon Distributor');
            }
        } else {
            // Diskon MOQ hanya bila pembeli menginput kode sales (query / form checkout).
            $discountData = $discountService->calculateCartDiscount($carts, $user, request('sales_code'));
            $tieredDiscountAmount = $discountData['total_discount_amount'];
            $tieredDiscountDetails = $discountData['discount_details'];
            $subtotalAfterDistributor = $retailSubtotal - $tieredDiscountAmount;
        }

        $taxPercent = TaxAwarePrice::percentIfEnabled($user->usesPpn());
        $ppn = TaxAwarePrice::ppnOnDpp($subtotalAfterDistributor, $taxPercent);
        
        $subtotalWithPpn = $subtotalAfterDistributor + $ppn;
        $distributorDiscountWithPpn = max(0.0, $catalogSubtotalWithPpn - $subtotalWithPpn);

        // Scale tiered discounts to include PPN so the UI math adds up
        $taxMultiplier = 1 + ($taxPercent / 100);
        $tieredDiscountAmountWithPpn = $tieredDiscountAmount * $taxMultiplier;
        foreach ($tieredDiscountDetails as &$detail) {
            $detail['discount_amount'] = $detail['discount_amount'] * $taxMultiplier;
        }

        return [
            'catalog_subtotal' => $catalogSubtotalWithPpn,
            'retail_subtotal' => $retailSubtotal,
            'distributor_price_discount' => $distributorDiscountWithPpn,
            'tiered_discount_amount' => $tieredDiscountAmountWithPpn,
            'tiered_discount_details' => $tieredDiscountDetails,
            'subtotal_after_distributor' => $subtotalWithPpn,
            'price_level_name' => $priceLevelName,
            'show_distributor_pricing' => $user->isDistributor()
                && $distributorDiscountWithPpn > 0.5,
            'show_tiered_discount' => $tieredDiscountAmount > 0,
            'tax_percent' => $taxPercent,
            'ppn' => 0, // Set PPN to 0 because it's already included in subtotal
            'ppn_label' => TaxAwarePrice::ppnLabel($taxPercent),
        ];
    }

    private function syncWarehouseByAddress(Address $address): ?array
    {
        $carts = Cart::with(['product'])->where('user_id', Auth::id())->where('cart_type', 'regular')->get();
        if ($carts->isEmpty()) {
            return null;
        }
        
        $pricing = $this->cartPricingBreakdown(Auth::user(), $carts);
        $totalAmount = $pricing['retail_subtotal'];

        $currentWarehouseId = $carts->first()->warehouse_id;
        $excludeOwnHubId = Auth::user()?->distributorShoppingExcludedWarehouseId();
        $hubChanged = false;
        $bestHub = null;

        if (ShopFulfillment::autoHubByAddress()) {
            $bestHub = ShopFulfillment::resolveNearestHub($address, $excludeOwnHubId, $totalAmount);
        }

        if ($bestHub && $bestHub->id !== $currentWarehouseId) {
            $hubChanged = true;
            // Harga ikut hub pengirim yang baru.
            PricingContext::current()->useWarehouse($bestHub->id);
            Cart::where('user_id', Auth::id())
                ->where('cart_type', 'regular')
                ->update(['warehouse_id' => $bestHub->id]);

            session([
                'selected_hub_id' => $bestHub->id,
                'selected_hub_name' => $bestHub->name,
                'selected_hub_slug' => $bestHub->slug,
            ]);
        }

        $currentHub = $bestHub ?: Warehouse::find($currentWarehouseId);

        $stockWarnings = [];
        if ($currentHub) {
            $user = \Illuminate\Support\Facades\Auth::user();
            $isDistributor = $user?->isDistributor() ?? false;
            $salesCode = request('sales_code') ?: session('sales_code');
            $isSubdist = $user?->isSubdist() ?? false;
            $usesWms = ! $isSubdist && ($isDistributor || !empty($salesCode) || ($user?->isReseller() ?? false));
            $usesJubelio = ! $isSubdist && !$usesWms && is_array($currentHub->sync_sources) && in_array('jubelio', $currentHub->sync_sources);
            
            $wmsLocationCode = \App\Services\WmsService::locationCode($currentHub);
            $wmsStock = null;
            
            if (($usesWms || $usesJubelio) && $wmsLocationCode) {
                $wmsStock = app(\App\Services\WmsService::class)->qtyByItemCode(
                    $currentHub,
                    $user?->shelfLifeMonths() ?? 0
                );
            }

            $jubelioItems = null;

            if ($usesJubelio && $currentHub->kode_hub) {
                try {
                    $jubelio = app(\App\Services\JubelioService::class);
                    $token = $jubelio->token();
                    $locationId = $jubelio->findLocationIdByCode($token, $currentHub->kode_hub);
                    if ($locationId) {
                        $jubelioItems = collect($jubelio->fetchItemsToSell($token, $locationId));
                    }
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::warning('syncWarehouseByAddress fallback to local', ['error' => $e->getMessage()]);
                }
            }

            foreach ($carts as $cart) {
                $dbStock = \App\Models\WarehouseStock::where('warehouse_id', $currentHub->id)
                    ->where('product_id', $cart->product_id)
                    ->sum('stock');

                if ($usesJubelio && $jubelioItems !== null) {
                    $productCodes = $cart->product->getAllCodes();
                    $availableStock = 0;
                    $checkedKeys = [];
                    foreach ($productCodes as $code) {
                        $needle = strtoupper(trim((string) $code));
                        if (isset($checkedKeys[$needle])) continue;
                        $checkedKeys[$needle] = true;
                        
                        $jItem = $jubelioItems->first(function ($item) use ($needle) {
                            return strtoupper(trim((string) ($item['item_code'] ?? ''))) === $needle;
                        });
                        if ($jItem) {
                            $availableStock += (int) ($jItem['available_qty'] ?? 0);
                        }
                    }

                    // Pengecekan stock dari WMS juga jika tersedia
                    $actualWmsStock = 0;
                    if ($wmsLocationCode && $wmsStock !== null) {
                        foreach ($productCodes as $code) {
                            $key = strtoupper(trim((string) $code));
                            $actualWmsStock += (int) ($wmsStock[$key] ?? 0);
                        }
                    }

                    $finalStock = max($availableStock, $actualWmsStock);
                    if ($finalStock === 0 && $dbStock > 0) {
                        $finalStock = $dbStock;
                    }
                } else if ($wmsLocationCode && $wmsStock !== null) {
                    $productCodes = $cart->product->getAllCodes();
                    $actualWmsStock = 0;
                    $checkedKeys = [];
                    foreach ($productCodes as $code) {
                        $key = strtoupper(trim((string) $code));
                        if (!isset($checkedKeys[$key])) {
                            $actualWmsStock += $wmsStock[$key] ?? 0;
                            $checkedKeys[$key] = true;
                        }
                    }
                    $finalStock = $isDistributor || $actualWmsStock > 0
                        ? $actualWmsStock
                        : $dbStock;
                } else {
                    $finalStock = $dbStock;
                }
                    
                if ($currentHub->usesZohoStock($user)) {
                    $finalStock = $currentHub->zohoStockFor((string) $cart->product_id);
                }

                if ($cart->quantity > $finalStock) {
                    $usesDistributorUnit = $cart->showsLargeUnitInCart();
                    $per = $usesDistributorUnit ? $cart->product->unitsPerLargeEffective() : 1;
                    $stockWarnings[] = [
                        'cart_id' => $cart->id,
                        'product_name' => $cart->product->name,
                        'requested_qty' => $usesDistributorUnit ? $cart->cartQuantityInputValue() : $cart->quantity,
                        'available_qty' => $per > 1 ? intdiv((int) $finalStock, $per) : (int) $finalStock,
                        'unit' => $usesDistributorUnit
                            ? $cart->cartQuantityUnitLabel()
                            : (string) ($cart->product->unit ?: 'unit'),
                    ];
                }
            }
        }

        return [
            'hub_changed' => $hubChanged,
            'warehouse' => $currentHub,
            'stock_warnings' => $stockWarnings,
        ];
    }

    /**
     * @return array{data: array<int, array<string, mixed>>}|null
     */
    private function resolveShippingCost(
        Expedition $expedition,
        Warehouse $sourceWarehouse,
        Address $address,
        float $totalWeightGrams,
        ?string $serviceCode = null
    ): ?array {
        if (in_array($expedition->code, ['self_pickup', 'kurir_toko'])) {
            $isKurirToko = $expedition->code === 'kurir_toko';
            

            return [
                'data' => [
                    [
                        'code' => $expedition->code,
                        'name' => $isKurirToko ? 'Diantar Ketempat' : 'Pengambilan Ditempat',
                        'service' => $isKurirToko ? 'Diantar Ketempat' : 'Pengambilan Ditempat',
                        'description' => $isKurirToko ? 'Diantar Ketempat' : 'Pengambilan Ditempat dari ' . ($sourceWarehouse?->name ?? 'Gudang Pusat'),
                        'cost' => 0,
                        'etd' => '-',
                    ]
                ]
            ];
        }

        $cacheKey = sprintf(
            'shipping_cost_%s_%s_%s_%s_%s',
            $expedition->code,
            $sourceWarehouse->id,
            $address->id,
            $totalWeightGrams,
            $serviceCode ?? 'all'
        );

        // Quotation Lalamove berumur pendek: selalu ambil tarif segar, jangan dari cache.
        $useCache = $expedition->code !== 'lalamove';

        if ($useCache && \Illuminate\Support\Facades\Cache::has($cacheKey)) {
            return \Illuminate\Support\Facades\Cache::get($cacheKey);
        }

        $weightKg = max(1, (float) ($totalWeightGrams / 1000));
        
        $options = [
            'warehouse' => $sourceWarehouse,
            'address' => $address,
        ];
        if (!empty($serviceCode)) {
            $options['service_type'] = $serviceCode;
        }

        $result = $this->ekspedisiku->calculateCost(
            $sourceWarehouse->district_id,
            $address->district_id,
            $weightKg,
            $expedition->code,
            $options
        );

        if ($useCache && $result && !empty($result['data'])) {
            \Illuminate\Support\Facades\Cache::put($cacheKey, $result, now()->addMinutes(10));
        }

        return $result;
    }

    private function formatEstimatedDelivery(?string $etd, string $expeditionCode): string
    {
        if ($etd !== null && $etd !== '') {
            return str_contains(strtolower($etd), 'hari') || str_contains(strtolower($etd), 'jam') ? $etd : $etd.' hari';
        }

        return $expeditionCode === 'lalamove' ? 'Hari yang sama' : '2-3 hari';
    }

    /**
     * Courier codes that are active in EkspedisiKu API (is_active=true).
     *
     * @return array<int, string>
     */
    private function activeApiCourierCodes(?Warehouse $sourceWarehouse = null, ?Address $address = null): array
    {
        $dbCodes = Expedition::where('is_active', true)
            ->pluck('code')
            ->filter()
            ->values()
            ->all();

        // Subdist: diantar distributor (tanpa batas wilayah) atau ambil di tempat, sama seperti hub.
        if (\Auth::user()?->isSubdist()) {
            return array_values(array_intersect($dbCodes, ['kurir_toko', 'self_pickup']));
        }

        // Jalur outlet (kode sales atau reseller): hanya kurir toko / ambil sendiri.
        if (request()->filled('sales_code') || (\Auth::user()?->isReseller() ?? false)) {
            $allowed = [];
            if ($address) {
                if ($address->isJabodetabek()) {
                    $allowed = ['kurir_toko', 'self_pickup'];
                } else {
                    $allowed = ['self_pickup'];
                }
            } else {
                $allowed = ['kurir_toko', 'self_pickup'];
            }
            return array_values(array_intersect($dbCodes, $allowed));
        }

        $courierRes = $this->ekspedisiku->getCouriers();
        if (! isset($courierRes['data']) || ! is_array($courierRes['data'])) {
            $activeCodes = $dbCodes;
        } else {
            $activeEkspedisiKuCodes = ['self_pickup', 'kurir_toko'];
            foreach ($courierRes['data'] as $courier) {
                if (($courier['is_active'] ?? false) === true && ! empty($courier['id'])) {
                    $activeEkspedisiKuCodes[] = $courier['id'];
                }
            }

            $activeCodes = array_values(array_intersect($dbCodes, $activeEkspedisiKuCodes));
        }

        if ($sourceWarehouse && in_array('ecommerce', (array) $sourceWarehouse->target_role)) {
            $activeCodes = array_diff($activeCodes, ['self_pickup']);
        }

        if (!\Auth::check() || \Auth::user()->role !== 'distributor') {
            $activeCodes = array_diff($activeCodes, ['self_pickup']);
        }

        if (\Auth::check() && \Auth::user()->role === 'distributor') {
            $activeCodes = array_intersect($activeCodes, ['kurir_toko', 'self_pickup']);
        }

        return array_values($activeCodes);
    }

    private function findAvailableExpedition(?string $expeditionId, ?Warehouse $sourceWarehouse = null, ?Address $address = null): ?Expedition
    {
        if (! $expeditionId) {
            return null;
        }

        return Expedition::whereIn('code', $this->activeApiCourierCodes($sourceWarehouse, $address))->find($expeditionId);
    }

    private function usesEkspedisiKuRates(string $code): bool
    {
        return true;
    }
}
