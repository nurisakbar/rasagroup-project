<?php

namespace App\Http\Controllers\Admin;

use App\Support\Pricing\WarehousePriceResolver;
use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\OperationalHour;
use App\Models\Product;
use App\Models\User;
use App\Models\WilayahAdministratif;
use App\Models\Warehouse;
use App\Models\QadInventory;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Yajra\DataTables\Facades\DataTables;
use App\Services\EkspedisiKuService;
use App\Services\JubelioStockSyncService;
use App\Services\WmsService;
use App\Exports\WarehouseStockExport;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WarehouseController extends Controller
{
    /**
     * Sync with QID API (QAD) — dinonaktifkan.
     */
    public function syncQid()
    {
        return back()->with('error', 'Sinkronisasi Hub & Stock dengan QID/QAD dinonaktifkan.');
    }

    /**
     * Lokasi QAD yang sudah di-mapping pada hub.
     */
    public function qadBatchLocations()
    {
        $locations = [];
        $seen = [];

        $rows = Warehouse::query()
            ->whereNotNull('qad_location_code')
            ->orderBy('name')
            ->get(['name', 'qad_location_code']);

        foreach ($rows as $row) {
            $code = trim((string) $row->qad_location_code);
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $locations[] = [
                'code' => $code,
                'name' => (string) $row->name,
            ];
        }

        return response()->json([
            'success' => true,
            'locations' => $locations,
            'total' => count($locations),
        ]);
    }

    /**
     * Tarik stock batch satu lokasi QAD (semua produk) lalu simpan.
     */
    public function syncQadBatchLocation(Request $request)
    {
        set_time_limit(180);

        $locationCode = trim((string) $request->input('location_code'));
        $mapped = $locationCode !== '' && Warehouse::query()
            ->where('qad_location_code', $locationCode)
            ->exists();

        if (! $mapped) {
            return response()->json([
                'success' => false,
                'message' => 'Lokasi tidak termasuk yang sudah di-mapping.',
            ], 422);
        }

        $wms = app(WmsService::class);
        if (! $wms->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'API batch belum dikonfigurasi.',
            ], 422);
        }

        try {
            $synced = $wms->syncLocationBatches($locationCode);
        } catch (\Exception $e) {
            Log::error('QAD batch sync failed', [
                'location' => $locationCode,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menarik batch lokasi '.$locationCode.'.',
            ], 500);
        }

        $products = QadInventory::query()
            ->where('qad_location_code', $locationCode)
            ->where('qty', '>', 0)
            ->distinct()
            ->count('item_code');

        return response()->json([
            'success' => true,
            'location' => $locationCode,
            'synced' => $synced,
            'products' => $products,
            'message' => $synced > 0
                ? $synced.' batch dari '.$products.' produk.'
                : 'Tidak ada batch untuk lokasi ini.',
        ]);
    }

    /**
     * Sync with Jubelio API.
     */
    public function syncJubelio()
    {
        set_time_limit(0);
        try {
            Log::info('Starting Jubelio Locations Synchronization...');
            
            $email = env('JUBELIO_EMAIL');
            $password = env('JUBELIO_PASSWORD');

            if (!$email || !$password) {
                return back()->with('error', 'Kredensial Jubelio tidak ditemukan di file .env');
            }

            // 1. Login to get Token
            $loginResponse = Http::post('https://api2.jubelio.com/login', [
                'email' => $email,
                'password' => $password,
            ]);

            if (!$loginResponse->successful()) {
                return back()->with('error', 'Gagal login ke Jubelio. Periksa kembali email dan password di .env');
            }

            $token = $loginResponse->json()['token'] ?? null;
            if (!$token) {
                return back()->with('error', 'Token Jubelio tidak ditemukan dalam response.');
            }

            // 2. Fetch all locations (paginated)
            $this->ekspedisiku->getProvinces();

            $locations = [];
            $page = 1;
            do {
                $response = Http::withToken($token)
                    ->get('https://api2.jubelio.com/locations/', [
                        'page' => $page,
                        'pageSize' => 200,
                    ]);

                if (!$response->successful()) {
                    Log::error('Jubelio API Failed', ['status' => $response->status(), 'body' => $response->body()]);
                    return back()->with('error', 'Gagal menghubungi server Jubelio: ' . $response->status());
                }

                $data = $response->json();
                $batch = $data['data'] ?? [];
                $locations = array_merge($locations, $batch);
                $totalCount = (int) ($data['totalCount'] ?? count($locations));
                $page++;
            } while (count($locations) < $totalCount && count($batch) > 0);

            Log::info('Jubelio Locations API Response received', ['count' => count($locations)]);
            Log::debug('Jubelio Raw Locations Data', ['data' => $locations]);

            $synchronizedCount = 0;

            foreach ($locations as $index => $loc) {
                $locationCode = $loc['location_code'] ?? null;
                $locationName = $loc['location_name'] ?? null;

                if (!$locationCode || !$locationName) {
                    Log::warning("Skipping location at index {$index} due to missing data", ['item' => $loc]);
                    continue;
                }

                $regionIds = $this->ensureRajaOngkirRegionIds(
                    $loc['province_id'] ?? null,
                    $loc['city_id'] ?? null,
                    $loc['district_id'] ?? null
                );
                $coords = $this->parseJubelioCoordinate($loc['coordinate'] ?? null);
                $villageId = $this->resolveJubelioVillageId($loc['subdistrict_id'] ?? null);

                $warehouse = Warehouse::updateOrCreate(
                    ['kode_hub' => $locationCode],
                    array_merge([
                        'name' => $locationName,
                        'slug' => Str::slug($locationName) . '-' . strtolower($locationCode),
                        'address' => $loc['address'] ?? null,
                        'postal_code' => $loc['post_code'] ?? null,
                        'phone' => $loc['phone'] ?? null,
                        'description' => 'Synced from Jubelio',
                        'is_active' => (bool) ($loc['is_active'] ?? true),
                        'village_id' => $villageId,
                        'latitude' => $coords['latitude'],
                        'longitude' => $coords['longitude'],
                    ], $regionIds)
                );
                $warehouse->markSyncSource('jubelio')->save();

                $synchronizedCount++;
            }

            Log::info("Jubelio Locations Synchronization finished. Total synced: {$synchronizedCount}");
            return back()->with('success', "Berhasil mensinkronisasi {$synchronizedCount} Lokasi dari Jubelio.");
        } catch (\Exception $e) {
            Log::error('Jubelio Sync Exception', ['message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return back()->with('error', 'Terjadi kesalahan saat sinkronisasi: ' . $e->getMessage());
        }
    }

    /**
     * Get QAD Locations.
     */
    public function getQadLocations()
    {
        try {
            $qad = app(\App\Services\QadService::class);
            $response = $qad->getInventoryLocation([]);
            $locations = $response['data'] ?? [];
            return response()->json(['success' => true, 'data' => $locations]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('QAD Locations Fetch Exception', ['message' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Get Jubelio Locations.
     */
    public function getJubelioLocations()
    {
        try {
            $jubelio = app(\App\Services\JubelioService::class);
            $token = $jubelio->token();
            $locations = $jubelio->fetchAllLocations($token);
            
            $formatted = array_map(function($loc) {
                return [
                    'location' => $loc['location_code'] ?? $loc['location_id'] ?? '',
                    'description' => $loc['location_name'] ?? ''
                ];
            }, $locations);
            
            // Filter out empty location codes
            $formatted = array_filter($formatted, function($loc) {
                return !empty($loc['location']);
            });

            return response()->json(['success' => true, 'data' => array_values($formatted)]);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Jubelio Locations Fetch Exception', ['message' => $e->getMessage()]);
            return response()->json(['success' => false, 'message' => $e->getMessage()]);
        }
    }

    /**
     * Sync warehouse stocks from Jubelio all-stocks API.
     */
    public function syncStockJubelio(JubelioStockSyncService $stockSync)
    {
        set_time_limit(0);

        try {
            Log::info('Starting Jubelio Stock Synchronization...');

            $stats = $stockSync->sync();

            return back()->with(
                'success',
                "Berhasil mensinkronisasi stok Jubelio: {$stats['stock_rows']} baris stok, "
                . "{$stats['products']} produk. "
                . "({$stats['skipped_products']} produk & {$stats['skipped_locations']} lokasi dilewati — belum ada di website/hub lokal)"
            );
        } catch (\Throwable $e) {
            Log::error('Jubelio Stock Sync Exception', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return back()->with('error', 'Gagal sinkronisasi stok Jubelio: ' . $e->getMessage());
        }
    }

    protected $ekspedisiku;

    public function __construct(EkspedisiKuService $ekspedisiku)
    {
        $this->ekspedisiku = $ekspedisiku;
    }
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = Warehouse::with(['wilayah'])
                ->withCount(['stocks as products_count' => function ($q) {
                    $q->whereHas('product');
                }])
                ->withSum(['stocks as stocks_sum_stock' => function ($q) {
                    $q->whereHas('product');
                }], 'stock')
                ->where(function ($q) {
                    $q->whereJsonContains('sync_sources', 'qad')
                      ->orWhereJsonContains('sync_sources', 'jubelio');
                });

            // Filter by province
            if ($request->filled('province_id') && $request->province_id != '') {
                $query->where('province_id', $request->province_id);
            }

            // Filter by regency
            if ($request->filled('regency_id') && $request->regency_id != '') {
                $query->where('regency_id', $request->regency_id);
            }

            // Filter by status
            if ($request->filled('status') && $request->status != '') {
                $query->where('is_active', $request->status == '1');
            }

            // Filter by sync source
            if ($request->filled('sync_source') && $request->sync_source != '') {
                $query->whereJsonContains('sync_sources', $request->sync_source);
            }

            // Filter by active_only toggle
            if ($request->filled('active_only') && $request->active_only == '1') {
                $query->where('is_active', true);
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('name_info', function ($warehouse) {
                    $html = '<strong>' . e($warehouse->name) . '</strong>';
                    $roles = $warehouse->target_role;
                    if (! is_array($roles)) {
                        $roles = filled($roles) ? [$roles] : [];
                    }
                    $roleLabels = [
                        'umum' => 'Umum',
                        'ecommerce' => 'eCommerce',
                        'distributor' => 'Distributor',
                        'outlet' => 'Outlet',
                    ];
                    $gudangOrder = collect($roles)
                        ->map(fn ($role) => $roleLabels[$role] ?? ucfirst((string) $role))
                        ->filter()
                        ->map(fn ($label) => '<span class="label label-warning">'.e($label).'</span>')
                        ->implode(' ');
                    if ($gudangOrder !== '') {
                        $html .= '<br><span style="display:inline-block;margin-top:4px;">'.$gudangOrder.'</span>';
                    }
                    return $html;
                })
                ->addColumn('location_info', function ($warehouse) {
                    $jalan = $warehouse->address ? e($warehouse->address) : '-';
                    $desa = $warehouse->village_name ? e($warehouse->village_name) : '-';
                    $kecamatan = $warehouse->district_name ? e($warehouse->district_name) : '-';
                    $kabupaten = $warehouse->regency_name ? e($warehouse->regency_name) : '-';
                    $provinsi = $warehouse->province_name ? e($warehouse->province_name) : '-';

                    $baris1 = $jalan . ', ' . $desa;
                    $baris2 = $kecamatan . ', ' . $kabupaten . ', ' . $provinsi;

                    return '<i class="fa fa-map-marker text-red"></i> ' . $baris1 . '<br><small class="text-muted">' . $baris2 . '</small>';
                })
                ->addColumn('phone_display', function ($warehouse) {
                    $html = $warehouse->phone ?? '-';
                    $defaultHubId = \App\Models\Setting::get('distributor_default_hub');
                    if ($warehouse->id === $defaultHubId) {
                        $html .= '<br><span class="label label-warning" style="margin-top: 5px; display: inline-block;">Gudang Order</span>';
                    }
                    return $html;
                })
                ->addColumn('products_info', function ($warehouse) {
                    return '<span class="badge bg-blue">' . ($warehouse->products_count ?? 0) . ' produk</span>';
                })
                ->addColumn('stock_info', function ($warehouse) {
                    return '<span class="badge bg-green">' . number_format($warehouse->stocks_sum_stock ?? 0) . ' unit</span>';
                })
                ->addColumn('status_info', function ($warehouse) {
                    if ($warehouse->is_active) {
                        return '<span class="label label-success">Aktif</span>';
                    }
                    return '<span class="label label-danger">Nonaktif</span>';
                })
                ->addColumn('action', function ($warehouse) {
                    $showUrl = route('admin.warehouses.show', $warehouse);
                    $editUrl = route('admin.warehouses.edit', $warehouse);
                    $deleteUrl = route('admin.warehouses.destroy', $warehouse);
                    
                    return '
                        <a href="' . $showUrl . '" class="btn btn-info btn-xs" title="Detail & Stock">
                            <i class="fa fa-eye"></i>
                        </a>
                        <a href="' . $editUrl . '" class="btn btn-warning btn-xs" title="Edit">
                            <i class="fa fa-edit"></i>
                        </a>
                    ';
                })
                ->rawColumns(['name_info', 'location_info', 'phone_display', 'products_info', 'stock_info', 'status_info', 'action'])
                ->make(true);
        }

        $provinces = WilayahAdministratif::select('province_id as id', 'province_name as name')->distinct()->orderBy('province_name')->get();

        return view('admin.warehouses.index', compact('provinces'));
    }

    /**
     * Pilihan sumber stok hanya berlaku untuk gudang order outlet; selain itu selalu QAD.
     */
    private function stockSource(array $validated): string
    {
        return in_array('outlet', $validated['target_role'] ?? [], true)
            ? ($validated['stock_source'] ?? 'qad')
            : 'qad';
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $result = $this->ekspedisiku->getProvinces();
        $provinces = isset($result['data']) ? $result['data'] : [];
        $qadLocations = $this->qadLocationsForForm();
        $zohoLocations = app(\App\Services\ZohoService::class)->getBranchesForForm();
        $zohoInventoryLocations = app(\App\Services\ZohoService::class)->getInventoryLocations();

        return view('admin.warehouses.create', compact('provinces', 'qadLocations', 'zohoLocations', 'zohoInventoryLocations'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // Warehouse data
            'name' => 'required|string|max:255|unique:warehouses,name',
            'address' => 'nullable|string|max:500',
            'postal_code' => 'nullable|string|max:10|regex:/^[0-9]{0,10}$/',
            'phone' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:1000',
            'province_id' => 'nullable',
            'regency_id' => 'nullable',
            'district_id' => 'nullable',
            'village_id' => 'nullable',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'qad_location_code' => 'nullable|string|max:50',
            'qad_customer_code' => 'nullable|string|max:50',
            'zoho_location_id' => 'nullable|string|max:100',
            'zoho_inventory_location_id' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'target_role' => 'required|array',
            'target_role.*' => 'string|in:ecommerce,distributor,outlet,umum',
            'stock_source' => 'nullable|in:qad,zoho',
            // User data
            'user_name' => 'required|string|max:255',
            'user_email' => 'required|email|unique:users,email',
            'user_phone' => 'nullable|string|max:20',
            'user_password' => 'required|string|min:8|confirmed',
        ]);

        // Create warehouse
        $warehouse = Warehouse::create([
            'name' => $validated['name'],
            'address' => $validated['address'] ?? null,
            'postal_code' => $validated['postal_code'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'description' => $validated['description'] ?? null,
            'province_id' => $validated['province_id'] ?? null,
            'regency_id' => $validated['regency_id'] ?? null,
            'district_id' => $validated['district_id'] ?? null,
            'village_id' => $validated['village_id'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'qad_location_code' => filled($validated['qad_location_code'] ?? null)
                ? trim((string) $validated['qad_location_code'])
                : null,
            'qad_customer_code' => filled($validated['qad_customer_code'] ?? null)
                ? strtoupper(trim((string) $validated['qad_customer_code']))
                : null,
            'zoho_location_id' => filled($validated['zoho_location_id'] ?? null)
                ? trim((string) $validated['zoho_location_id'])
                : null,
            'zoho_inventory_location_id' => $validated['zoho_inventory_location_id'] ?? null,
            'stock_source' => $this->stockSource($validated),
            'is_active' => $request->has('is_active'),
            'send_to_jubelio' => $request->boolean('send_to_jubelio'),
            'gudang_order_distributor' => $request->boolean('gudang_order_distributor'),
        ]);

        // Create user for this warehouse
        User::create([
            'name' => $validated['user_name'],
            'email' => $validated['user_email'],
            'phone' => $validated['user_phone'] ?? null,
            'password' => Hash::make($validated['user_password']),
            'role' => 'warehouse',
            'warehouse_id' => $warehouse->id,
        ]);

        return redirect()->route('admin.warehouses.index')
            ->with('success', 'Warehouse dan akun pengelola berhasil dibuat. Login di: ' . url('/warehouse/login'));
    }

    /**
     * Display the specified resource.
     */
    public function show(Request $request, Warehouse $warehouse)
    {
        $warehouse->load(['wilayah', 'regency', 'users']);

        // Get stocks with product information
        $query = WarehouseStock::with('product')
            ->whereHas('product', function($q) {
                $q->where('status', 'active');
            })
            ->where('warehouse_id', $warehouse->id);
        
        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('product', function($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('code', 'like', '%' . $search . '%');
            });
        }
        
        $stocks = $query->orderBy('updated_at', 'desc')->paginate(10);

        // Harga master yang berlaku di hub ini untuk produk di halaman (kosong = pakai harga global).
        $masterPrices = app(WarehousePriceResolver::class)->masterPricesFor(
            $warehouse->id,
            $stocks->getCollection()->pluck('product_id')->filter()->values()->all()
        );
        $canManagePrices = \App\Support\AdminAccess\AdminAccess::canUser(auth('admin')->user(), 'warehouse_prices', 'view');

        // Get products not yet in this warehouse for adding
        $existingProductIds = $warehouse->stocks()->pluck('product_id')->toArray();
        $availableProducts = Product::where('status', 'active')
            ->whereNotIn('id', $existingProductIds)
            ->orderBy('name')
            ->get();
            
        $wmsBatches = [];
        $wmsLocationCode = WmsService::locationCode($warehouse);
        $wmsLastSyncAt = null;
        if ($request->tab == 'stock') {
            // Sinkronisasi Jubelio secara realtime dengan cooldown 60 detik
            if (! empty($warehouse->kode_hub)) {
                $cacheKeyJubelio = 'warehouse_realtime_jubelio_' . $warehouse->id;
                if (! \Illuminate\Support\Facades\Cache::has($cacheKeyJubelio)) {
                    try {
                        app(\App\Services\JubelioStockSyncService::class)->syncWarehouse($warehouse);
                        \Illuminate\Support\Facades\Cache::put($cacheKeyJubelio, true, 60);
                    } catch (\Throwable $e) {
                        \Illuminate\Support\Facades\Log::warning('Realtime Jubelio sync failed on show warehouse page', [
                            'warehouse_id' => $warehouse->id,
                            'error' => $e->getMessage()
                        ]);
                    }
                }
            }

            if ($wmsLocationCode) {
                try {
                    // Sync data dari WMS secara realtime sebelum menampilkan data
                    app(WmsService::class)->syncLocationBatches($wmsLocationCode);
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::error('Realtime WMS sync failed on show warehouse page', [
                        'location' => $wmsLocationCode,
                        'error' => $e->getMessage()
                    ]);
                }

                $wmsBatches = app(WmsService::class)->storedBatchesByItemCode($wmsLocationCode);
                $wmsLastSyncAt = QadInventory::query()
                    ->where('qad_location_code', $wmsLocationCode)
                    ->max('last_sync_at');
            }
        }

        return view('admin.warehouses.show', compact('warehouse', 'stocks', 'availableProducts', 'wmsBatches', 'wmsLocationCode', 'wmsLastSyncAt', 'masterPrices', 'canManagePrices'));
    }

    /**
     * Export stock and batches of warehouse to Excel.
     */
    public function exportStock(Request $request, Warehouse $warehouse)
    {
        $warehouse->load(['wilayah', 'regency']);

        $wmsLocationCode = WmsService::locationCode($warehouse);
        if ($wmsLocationCode) {
            try {
                // Sync data dari WMS secara realtime sebelum export jika memungkinkan
                app(WmsService::class)->syncLocationBatches($wmsLocationCode);
            } catch (\Exception $e) {
                Log::warning('Realtime WMS sync failed during stock export', [
                    'location' => $wmsLocationCode,
                    'error' => $e->getMessage()
                ]);
            }
        }

        $query = WarehouseStock::with('product')
            ->whereHas('product', function($q) {
                $q->where('status', 'active');
            })
            ->where('warehouse_id', $warehouse->id);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->whereHas('product', function($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                  ->orWhere('code', 'like', '%' . $search . '%');
            });
        }

        $stocks = $query->orderBy('updated_at', 'desc')->get();

        $wmsBatches = [];
        if ($wmsLocationCode) {
            $wmsBatches = app(WmsService::class)->storedBatchesByItemCode($wmsLocationCode);
        }

        $hubIdentifier = $warehouse->kode_hub ?: Str::slug($warehouse->name);
        $filename = 'stok-batch-' . $hubIdentifier . '-' . now()->timezone('Asia/Jakarta')->format('Ymd-His') . '.xlsx';

        return Excel::download(new WarehouseStockExport($warehouse, $stocks, $wmsBatches), $filename);
    }

    public function edit(Warehouse $warehouse)
    {
        $provinceRes = $this->ekspedisiku->getProvinces();
        $provinces = isset($provinceRes['data']) ? $provinceRes['data'] : [];
        
        $regencyRes = $warehouse->province_id 
            ? $this->ekspedisiku->getRegencies($warehouse->province_id)
            : null;
        $regencies = isset($regencyRes['data']) ? $regencyRes['data'] : [];
            
        $districtRes = $warehouse->regency_id
            ? $this->ekspedisiku->getDistricts($warehouse->regency_id)
            : null;
        $districts = isset($districtRes['data']) ? $districtRes['data'] : [];

        $villageRes = $warehouse->district_id
            ? $this->ekspedisiku->getVillages($warehouse->district_id)
            : null;
        $villages = isset($villageRes['data']) ? $villageRes['data'] : [];

        $qadLocations = $this->qadLocationsForForm($warehouse);
        $zohoLocations = app(\App\Services\ZohoService::class)->getBranchesForForm();
        $zohoInventoryLocations = app(\App\Services\ZohoService::class)->getInventoryLocations();

        return view('admin.warehouses.edit', compact('warehouse', 'provinces', 'regencies', 'districts', 'villages', 'qadLocations', 'zohoLocations', 'zohoInventoryLocations'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Warehouse $warehouse)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255|unique:warehouses,name,' . $warehouse->id,
            'address' => 'nullable|string|max:500',
            'postal_code' => 'nullable|string|max:10|regex:/^[0-9]{0,10}$/',
            'phone' => 'nullable|string|max:20',
            'description' => 'nullable|string|max:1000',
            'signature' => 'nullable|image|mimes:jpeg,png,jpg,gif,svg,webp|max:2048',
            'province_id' => 'nullable',
            'regency_id' => 'nullable',
            'district_id' => 'nullable',
            'village_id' => 'nullable',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'qad_location_code' => 'nullable|string|max:50',
            'qad_customer_code' => 'nullable|string|max:50',
            'zoho_location_id' => 'nullable|string|max:100',
            'zoho_inventory_location_id' => 'nullable|string|max:100',
            'is_active' => 'boolean',
            'target_role' => 'required|array',
            'target_role.*' => 'string|in:ecommerce,distributor,outlet,umum',
            'stock_source' => 'nullable|in:qad,zoho',
        ]);

        $validated['qad_location_code'] = filled($validated['qad_location_code'] ?? null)
            ? trim((string) $validated['qad_location_code'])
            : null;
        $validated['qad_customer_code'] = filled($validated['qad_customer_code'] ?? null)
            ? strtoupper(trim((string) $validated['qad_customer_code']))
            : null;
        $validated['zoho_location_id'] = filled($validated['zoho_location_id'] ?? null)
            ? trim((string) $validated['zoho_location_id'])
            : null;
        $validated['stock_source'] = $this->stockSource($validated);
        $validated['is_active'] = $request->has('is_active');
        $validated['send_to_jubelio'] = $request->boolean('send_to_jubelio');
        $validated['gudang_order_distributor'] = $request->boolean('gudang_order_distributor');

        if ($request->hasFile('signature')) {
            if ($warehouse->signature) {
                Storage::disk('public')->delete($warehouse->signature);
            }
            $validated['signature'] = $request->file('signature')->store('warehouses/signatures', 'public');
        } else {
            unset($validated['signature']);
        }

        $warehouse->update($validated);

        return redirect()->route('admin.warehouses.edit', $warehouse)
            ->with('success', 'Warehouse berhasil diperbarui.');
    }

    /**
     * Opsi kode lokasi QAD untuk form.
     * Tidak memanggil API QAD live: endpoint inventory/location sering hang (~30s) sampai timeout.
     *
     * @return list<array{location: string, description: string}>
     */
    protected function qadLocationsForForm(?Warehouse $current = null): array
    {
        $locations = [];
        $seen = [];

        $rows = Warehouse::query()
            ->orderBy('name')
            ->get(['name', 'qad_location_code', 'kode_hub']);

        foreach ($rows as $row) {
            $code = trim((string) ($row->qad_location_code ?: $row->kode_hub));
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;
            $locations[] = [
                'location' => $code,
                'description' => (string) $row->name,
            ];
        }

        if ($current) {
            $code = trim((string) ($current->qad_location_code ?: $current->kode_hub));
            if ($code !== '' && ! isset($seen[$code])) {
                array_unshift($locations, [
                    'location' => $code,
                    'description' => (string) $current->name,
                ]);
            }
        }

        return $locations;
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Warehouse $warehouse)
    {
        // Delete all stocks first
        $warehouse->stocks()->delete();
        $warehouse->operationalHours()->delete();
        $warehouse->delete();

        return redirect()->route('admin.warehouses.index')
            ->with('success', 'Warehouse berhasil dihapus.');
    }

    /**
     * Hapus semua hub beserta seluruh data terkait — hanya untuk APP_ENV=local (testing).
     */
    public function destroyAll(Request $request)
    {
        abort_unless(app()->environment('local'), 403);

        $request->validate([
            'confirm' => 'required|in:HAPUS SEMUA',
        ]);

        $warehouseCount = Warehouse::count();

        $deletedRelated = [];

        DB::transaction(function () use (&$deletedRelated) {
            $deletedRelated = [
                'jadwal_operasional' => OperationalHour::query()
                    ->where('operatable_type', Warehouse::class)
                    ->delete(),
                'staff_hub' => User::query()->where('role', User::ROLE_WAREHOUSE)->delete(),
                'riwayat_stok' => WarehouseStockHistory::query()->delete(),
                'stok_gudang' => WarehouseStock::query()->delete(),
                'keranjang_hub' => Cart::query()->whereNotNull('warehouse_id')->delete(),
                'hub' => Warehouse::query()->delete(),
            ];
        });

        $summary = collect($deletedRelated)
            ->map(fn ($count, $label) => "{$label}: {$count}")
            ->implode(', ');

        return redirect()->route('admin.warehouses.index')
            ->with('success', "Data hub & relasinya dihapus ({$warehouseCount} hub). {$summary}");
    }

    /**
     * Add product to warehouse stock.
     */
    public function addStock(Request $request, Warehouse $warehouse)
    {
        $validated = $request->validate([
            'product_id' => 'required|exists:products,id',
            'stock' => 'required|integer|min:0',
        ]);

        // Check if already exists
        $existingStock = WarehouseStock::where('warehouse_id', $warehouse->id)
            ->where('product_id', $validated['product_id'])
            ->first();

        if ($existingStock) {
            return back()->with('error', 'Produk sudah ada di warehouse ini.');
        }

        WarehouseStock::create([
            'warehouse_id' => $warehouse->id,
            'product_id' => $validated['product_id'],
            'stock' => $validated['stock'],
        ]);

        return back()->with('success', 'Produk berhasil ditambahkan ke warehouse.');
    }

    /**
     * Update stock for a product in warehouse.
     */
    public function updateStock(Request $request, Warehouse $warehouse, WarehouseStock $stock)
    {
        $validated = $request->validate([
            'stock' => 'required|integer|min:0',
        ]);

        $stock->update(['stock' => $validated['stock']]);

        return back()->with('success', 'Stock berhasil diperbarui.');
    }

    /**
     * Remove product from warehouse.
     */
    public function removeStock(Warehouse $warehouse, WarehouseStock $stock)
    {
        $stock->delete();

        return back()->with('success', 'Produk berhasil dihapus dari warehouse.');
    }

    /**
     * Sync all products to warehouse with stock 0.
     */
    public function syncProducts(Warehouse $warehouse)
    {
        // Get all active products
        $products = Product::where('status', 'active')->get();
        
        // Get existing product IDs in this warehouse
        $existingProductIds = $warehouse->stocks()->pluck('product_id')->toArray();
        
        $addedCount = 0;
        
        foreach ($products as $product) {
            // Skip if product already exists in warehouse
            if (in_array($product->id, $existingProductIds)) {
                continue;
            }
            
            WarehouseStock::create([
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'stock' => 0,
            ]);
            
            $addedCount++;
        }
        
        if ($addedCount > 0) {
            return back()->with('success', "Berhasil menambahkan {$addedCount} produk ke warehouse dengan stock 0.");
        }
        
        return back()->with('info', 'Semua produk sudah ada di warehouse ini.');
    }

    /**
     * Get regencies by province (AJAX).
     */
    public function getRegencies(Request $request)
    {
        $result = $this->ekspedisiku->getRegencies($request->province_id);
        return response()->json(isset($result['data']) ? $result['data'] : []);
    }

    /**
     * Get districts by regency (AJAX).
     */
    public function getDistricts(Request $request)
    {
        $result = $this->ekspedisiku->getDistricts($request->regency_id);
        return response()->json(isset($result['data']) ? $result['data'] : []);
    }

    /**
     * Get villages by district (AJAX).
     */
    public function getVillages(Request $request)
    {
        $result = $this->ekspedisiku->getVillages($request->district_id);
        return response()->json(isset($result['data']) ? $result['data'] : []);
    }

    /**
     * Add user to warehouse.
     */
    public function addUser(Request $request, Warehouse $warehouse)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8',
            'phone' => 'nullable|string|max:20',
            'sub_role' => 'required|in:admin,staff',
        ]);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'phone' => $validated['phone'] ?? null,
            'role' => 'warehouse',
            'sub_role' => $validated['sub_role'],
            'warehouse_id' => $warehouse->id,
            'wa_verified_at' => now(), // Managers/Staff usually don't need verification if created by admin
        ]);

        return back()->with('success', 'User warehouse berhasil ditambahkan.');
    }

    /**
     * Tarik stock batch satu hub dari WMS lalu simpan ke qad_inventories.
     */
    public function syncStockZoho(Warehouse $warehouse)
    {
        set_time_limit(180);
        $back = redirect()->route('admin.warehouses.show', [$warehouse, 'tab' => 'stock']);

        if (! $warehouse->zoho_inventory_location_id) {
            return $back->with('error', 'Lokasi Zoho Inventory pada hub ini belum dipilih.');
        }

        $stocks = WarehouseStock::with('product:id,code')->where('warehouse_id', $warehouse->id)->get();

        try {
            $zohoBatches = [];
            $zohoStock = app(\App\Services\ZohoService::class)->getLocationStockBySku(
                (string) $warehouse->zoho_inventory_location_id,
                $stocks->pluck('product.code')->filter()->all(),
                $zohoBatches
            );
        } catch (\Throwable $e) {
            Log::error('Warehouse Zoho stock sync failed', ['warehouse_id' => $warehouse->id, 'error' => $e->getMessage()]);

            return $back->with('error', 'Gagal menarik stok dari Zoho Inventory.');
        }

        $reserved = WarehouseStock::reservedNotInZoho((string) $warehouse->id);
        $now = now();
        $matched = 0;
        foreach ($stocks as $stock) {
            $sku = strtoupper(trim((string) $stock->product?->code));
            $qty = $zohoStock[$sku] ?? null;
            $matched += $qty === null ? 0 : 1;
            $qty = $qty === null ? null : $qty - ($reserved[$stock->product_id] ?? 0);
            // toBase(): updated_at tidak berubah, urutan daftar stok tetap.
            WarehouseStock::whereKey($stock->id)->toBase()->update([
                'zoho_stock' => $qty,
                'zoho_synced_at' => $now,
                'zoho_batches' => isset($zohoBatches[$sku]) ? json_encode($zohoBatches[$sku]) : null,
            ]);
        }

        return $back->with('success', "Stok Zoho ditarik: {$matched} produk cocok, ".($stocks->count() - $matched).' tidak ditemukan di Zoho.');
    }

    public function syncStockWms(Warehouse $warehouse)
    {
        set_time_limit(180);

        $locationCode = WmsService::locationCode($warehouse);
        if (! $locationCode) {
            return response()->json([
                'success' => false,
                'message' => 'Lokasi WMS pada hub ini belum diisi.',
            ], 422);
        }

        $wms = app(WmsService::class);
        if (! $wms->isConfigured()) {
            return response()->json([
                'success' => false,
                'message' => 'WMS API belum dikonfigurasi.',
            ], 422);
        }

        try {
            $synced = $wms->syncLocationBatches($locationCode);
        } catch (\Exception $e) {
            Log::error('Warehouse WMS stock sync failed', [
                'warehouse_id' => $warehouse->id,
                'location' => $locationCode,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Gagal menarik stock batch dari WMS.',
            ], 500);
        }

        if ($synced === 0) {
            return response()->json([
                'success' => false,
                'message' => 'WMS tidak mengembalikan stock batch untuk lokasi '.$locationCode.'.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'synced' => $synced,
            'message' => 'Stock batch WMS berhasil ditarik ('.$synced.' batch).',
        ]);
    }

    /**
     * Sinkronisasi stok QID secara manual — dinonaktifkan.
     */
    public function syncStockQid(Warehouse $warehouse)
    {
        return back()->with('error', 'Sinkronisasi stok dengan QID/QAD dinonaktifkan.');
    }

    /**
     * Remove user from warehouse.
     */
    public function updateUser(Request $request, Warehouse $warehouse, User $user)
    {
        if ($user->warehouse_id !== $warehouse->id) {
            return back()->with('error', 'User tidak terdaftar di warehouse ini.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:8',
            'phone' => 'nullable|string|max:20',
            'sub_role' => 'required|in:admin,staff',
        ]);

        $data = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'sub_role' => $validated['sub_role'],
        ];

        if (!empty($validated['password'])) {
            $data['password'] = Hash::make($validated['password']);
        }

        $user->update($data);

        return back()->with('success', 'User warehouse berhasil diperbarui.');
    }

    public function removeUser(Warehouse $warehouse, User $user)
    {
        if ($user->warehouse_id !== $warehouse->id) {
            return back()->with('error', 'User tidak terdaftar di warehouse ini.');
        }

        $user->delete();

        return back()->with('success', 'User warehouse berhasil dihapus.');
    }

    /**
     * Generate default operational hours for warehouse.
     */
    public function generateOperationalHours(Warehouse $warehouse)
    {
        $warehouse->generateDefaultOperationalHours();
        return back()->with('success', 'Jadwal operasional default berhasil dibuat.');
    }

    /**
     * Pastikan ID wilayah Jubelio ada di tabel Raja Ongkir sebelum disimpan ke warehouse.
     */
    private function ensureRajaOngkirRegionIds($provinceId, $cityId, $districtId): array
    {
        $result = [
            'province_id' => null,
            'regency_id' => null,
            'district_id' => null,
        ];

        $provinceId = $provinceId !== null && $provinceId !== '' ? (string) $provinceId : null;
        $cityId = $cityId !== null && $cityId !== '' ? (string) $cityId : null;
        $districtId = $districtId !== null && $districtId !== '' ? (string) $districtId : null;

        if ($provinceId) {
            $this->ekspedisiku->getProvinces();
            if (WilayahAdministratif::where('province_id', $provinceId)->exists()) {
                $result['province_id'] = $provinceId;
            }
        }

        if ($result['province_id'] && $cityId) {
            $this->ekspedisiku->getRegencies($result['province_id']);
            if (WilayahAdministratif::where('regency_id', $cityId)->where('province_id', $result['province_id'])->exists()) {
                $result['regency_id'] = $cityId;
            }
        }

        if ($result['regency_id'] && $districtId) {
            $this->ekspedisiku->getDistricts($result['regency_id']);
            if (WilayahAdministratif::where('district_id', $districtId)->where('regency_id', $result['regency_id'])->exists()) {
                $result['district_id'] = $districtId;
            }
        }

        return $result;
    }

    private function resolveJubelioVillageId($subdistrictId): ?string
    {
        if ($subdistrictId === null || $subdistrictId === '') {
            return null;
        }

        $subdistrictId = (string) $subdistrictId;

        return WilayahAdministratif::where('village_id', $subdistrictId)->exists() ? $subdistrictId : null;
    }

    /**
     * Parse format Jubelio: "(-6.3167126,107.10949704999999)"
     */
    private function parseJubelioCoordinate(?string $coordinate): array
    {
        if (!$coordinate || !preg_match('/\(?\s*([-\d.]+)\s*,\s*([-\d.]+)\s*\)?/', $coordinate, $matches)) {
            return ['latitude' => null, 'longitude' => null];
        }

        return [
            'latitude' => (float) $matches[1],
            'longitude' => (float) $matches[2],
        ];
    }

    /**
     * Debug EkspedisiKu API Connectivity
     */
    public function debugEkspedisiku()
    {
        $baseUrl = config('services.ekspedisiku.base_url');
        $token = config('services.ekspedisiku.token');
        
        $results = [
            'config' => [
                'base_url' => $baseUrl,
                'token_length' => strlen($token),
                'token_prefix' => substr($token, 0, 10) . '...',
            ],
            'tests' => []
        ];

        // Test Provinces
        try {
            $start = microtime(true);
            $response = Http::withToken($token)->timeout(10)->get("{$baseUrl}/provinces");
            $end = microtime(true);
            
            $results['tests']['provinces'] = [
                'status' => $response->status(),
                'duration' => round($end - $start, 2) . 's',
                'success' => $response->successful(),
                'data_count' => isset($response->json()['data']) ? count($response->json()['data']) : 0,
                'raw_response' => $response->successful() ? 'OK' : $response->body(),
            ];
        } catch (\Exception $e) {
            $results['tests']['provinces'] = [
                'error' => $e->getMessage(),
                'type' => get_class($e)
            ];
        }

        // Test connectivity to QID API (jika kredensial terisi)
        if (\App\Support\QadIntegration::isConfigured()) {
            $qidBaseUrl = config('qidapi.base_url');
            $qidApi = app(\App\Services\QidApiService::class);
            $qidToken = $qidApi->getToken();

            try {
                $start = microtime(true);
                $response = Http::timeout(5)->get($qidBaseUrl);
                $end = microtime(true);
                $results['tests']['qid_connectivity'] = [
                    'base_url' => $qidBaseUrl,
                    'status' => $response->status(),
                    'duration' => round($end - $start, 2) . 's',
                    'reachable' => true,
                    'token_valid' => ! empty($qidToken),
                    'token_preview' => $qidToken ? substr($qidToken, 0, 15) . '...' : 'NONE',
                ];

                if ($qidToken) {
                    $itemStart = microtime(true);
                    $itemRes = Http::withToken($qidToken)->post("{$qidBaseUrl}/api/master/item/list", [
                        'prodLine' => 'FG',
                        'length' => 1,
                    ]);
                    $itemEnd = microtime(true);
                    $results['tests']['qid_master_data'] = [
                        'endpoint' => '/api/master/item/list',
                        'status' => $itemRes->status(),
                        'duration' => round($itemEnd - $itemStart, 2) . 's',
                        'success' => $itemRes->successful(),
                    ];
                }
            } catch (\Exception $e) {
                $results['tests']['qid_connectivity'] = [
                    'base_url' => $qidBaseUrl,
                    'reachable' => false,
                    'error' => $e->getMessage(),
                ];
            }
        } else {
            $results['tests']['qid_connectivity'] = [
                'skipped' => true,
                'reason' => 'QIDAPI belum dikonfigurasi (QIDAPI_* di .env)',
            ];
        }

        $results['env'] = [
            'php_version' => PHP_VERSION,
            'server_ip' => $_SERVER['SERVER_ADDR'] ?? 'unknown',
            'remote_ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown',
        ];

        return response()->json($results);
    }
}
