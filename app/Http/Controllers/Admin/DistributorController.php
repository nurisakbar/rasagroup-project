<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DistributorDocument;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Yajra\DataTables\Facades\DataTables;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use App\Services\QidApiService;
use App\Services\EkspedisiKuService;
use App\Models\WilayahAdministratif;
use App\Support\QadCreditTerms;
use App\Support\QadExistingCustomer;
use Illuminate\Validation\Rule;

class DistributorController extends Controller
{
    protected $ekspedisiku;

    public function __construct(EkspedisiKuService $ekspedisiku)
    {
        $this->ekspedisiku = $ekspedisiku;
    }
    /**
     * Display a listing of Distributors.
     */
    public function index(Request $request)
    {
        if ($request->ajax()) {
            $query = User::where('role', User::ROLE_DISTRIBUTOR)
                ->with(['warehouse.wilayah']);

            // Filter by province
            if ($request->filled('province_id') && $request->province_id != '') {
                $query->whereHas('warehouse', function ($q) use ($request) {
                    $q->where('province_id', $request->province_id);
                });
            }

            // Filter by regency
            if ($request->filled('regency_id') && $request->regency_id != '') {
                $query->whereHas('warehouse', function ($q) use ($request) {
                    $q->where('regency_id', $request->regency_id);
                });
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('name_info', function ($dist) {
                    $html = '<strong>' . e($dist->name) . '</strong>';
                    $html .= '<br><small>Email : ' . e($dist->email ?? '-') . '</small>';
                    $html .= '<br><small>Nomor HP : ' . e($dist->phone ?? '-') . '</small>';
                    return $html;
                })
                ->addColumn('status_info', function ($dist) {
                    $qadCode = $dist->qad_customer_code ? '<strong>' . e($dist->qad_customer_code) . '</strong><br>' : '<span class="text-muted">-</span><br>';
                    if ($dist->warehouse && $dist->warehouse->is_active) {
                        return $qadCode . '<span class="label label-success">Aktif</span>';
                    }
                    return $qadCode . '<span class="label label-danger">Non Aktif</span>';
                })
                ->addColumn('location_info', function ($dist) {
                    if ($dist->warehouse) {
                        $location = '';
                        if ($dist->warehouse->regency) {
                            $location .= $dist->warehouse->regency->name;
                        }
                        if ($dist->warehouse->province) {
                            $location .= ($location ? ', ' : '') . $dist->warehouse->province->name;
                        }
                        return '<small>' . ($location ?: '-') . '</small>';
                    }
                    return '<span class="text-muted">-</span>';
                })

                ->addColumn('credit_limit_info', function ($dist) {
                    return 'Rp ' . number_format($dist->credit_limit ?? 0, 0, ',', '.');
                })
                ->addColumn('ar_outstanding_info', function ($dist) {
                    return 'Rp ' . number_format($dist->ar_outstanding ?? 0, 0, ',', '.');
                })
                ->addColumn('ar_balance_last_sync_info', function ($dist) {
                    if ($dist->ar_balance_last_sync_at) {
                        return \Carbon\Carbon::parse($dist->ar_balance_last_sync_at)->format('d/m/y H:i');
                    }
                    return '<span class="text-muted">-</span>';
                })
                ->addColumn('action', function ($dist) {
                    $showUrl = route('admin.distributors.show', $dist);
                    $editUrl = route('admin.distributors.edit', $dist);
                    $deleteUrl = route('admin.distributors.destroy', $dist);
                    
                    return '
                        <a href="' . $showUrl . '" class="btn btn-info btn-xs" title="Detail">
                            <i class="fa fa-eye"></i>
                        </a>
                        <a href="' . $editUrl . '" class="btn btn-warning btn-xs" title="Edit">
                            <i class="fa fa-edit"></i>
                        </a>
                        <form action="' . $deleteUrl . '" method="POST" style="display: inline-block;" class="delete-form">
                            ' . csrf_field() . method_field('DELETE') . '
                            <button type="submit" class="btn btn-danger btn-xs" title="Hapus">
                                <i class="fa fa-trash"></i>
                            </button>
                        </form>
                    ';
                })
                ->rawColumns(['name_info', 'status_info', 'location_info', 'ar_balance_last_sync_info', 'action'])
                ->make(true);
        }

        $provinces = WilayahAdministratif::select('province_id as id', 'province_name as name')->distinct()->orderBy('province_name')->get();
        $pendingCount = User::where('distributor_status', 'pending')->count();

        return view('admin.distributors.index', compact('provinces', 'pendingCount'));
    }

    /**
     * Display pending distributor applications.
     */
    public function applications(Request $request)
    {
        $query = User::where('distributor_status', 'pending');

        // Search filter
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('no_ktp', 'like', "%{$search}%")
                  ->orWhere('no_npwp', 'like', "%{$search}%");
            });
        }

        $applications = $query->orderBy('distributor_applied_at', 'asc')->paginate(20);
        $provinces = WilayahAdministratif::select('province_id as id', 'province_name as name')->distinct()->orderBy('province_name')->get();

        return view('admin.distributors.applications', compact('applications', 'provinces'));
    }

    /**
     * Show application details.
     */
    public function showApplication(User $user)
    {
        if ($user->distributor_status !== 'pending') {
            return redirect()->route('admin.distributors.applications')
                ->with('error', 'Pengajuan tidak ditemukan atau sudah diproses.');
        }

        $user->load(['distributorProvince', 'distributorRegency']);
        
        $provinceRes = $this->ekspedisiku->getProvinces();
        $provinces = isset($provinceRes['data']) ? $provinceRes['data'] : [];
        
        return view('admin.distributors.application-detail', compact('user', 'provinces'));
    }

    /**
     * Approve distributor application.
     */
    public function approve(Request $request, User $user)
    {
        if ($user->distributor_status !== 'pending') {
            return redirect()->route('admin.distributors.applications')
                ->with('error', 'Pengajuan tidak ditemukan atau sudah diproses.');
        }


        if ($request->has('credit_limit')) {
            $request->merge(['credit_limit' => str_replace('.', '', $request->credit_limit)]);
        }

        $validated = $request->validate([
            'hub_name' => ['required', 'string', 'max:255'],
            'province_id' => ['required'],
            'regency_id' => ['required'],
            'district_id' => ['required'],
            'village_id' => ['nullable'],
            'address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'hub_phone' => ['nullable', 'string', 'max:20'],

            'payment_method' => ['nullable', 'string', 'in:TOP,CIA'],
            'credit_terms_code' => [
                'nullable',
                'required_if:payment_method,TOP',
                Rule::in(QadCreditTerms::topCodes()),
            ],
        ]);

        // Create the warehouse/hub
        $warehouse = Warehouse::create([
            'id' => (string) Str::uuid(),
            'name' => $validated['hub_name'],
            'province_id' => $validated['province_id'],
            'regency_id' => $validated['regency_id'],
            'district_id' => $validated['district_id'],
            'village_id' => $validated['village_id'] ?? null,
            'address' => $validated['address'],
            'postal_code' => $validated['postal_code'] ?? null,
            'phone' => $validated['hub_phone'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'is_active' => true,
        ]);

        // Update user to distributor role
        $user->update([
            'role' => User::ROLE_DISTRIBUTOR,
            'warehouse_id' => $warehouse->id,
            'distributor_status' => 'approved',
            'distributor_approved_at' => now(),
            'payment_method' => $validated['payment_method'] ?? null,
            'term_of_payment' => $this->termOfPaymentFromRequest($validated),
        ]);

        // Sync all active products to warehouse stock
        $this->syncProductsToWarehouse($warehouse);

        return redirect()->route('admin.distributors.applications')
            ->with('success', "Pengajuan {$user->name} berhasil disetujui sebagai Distributor. Semua produk aktif telah di-sync ke warehouse.");
    }

    /**
     * Reject distributor application.
     */
    public function reject(Request $request, User $user)
    {
        if ($user->distributor_status !== 'pending') {
            return redirect()->route('admin.distributors.applications')
                ->with('error', 'Pengajuan tidak ditemukan atau sudah diproses.');
        }

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:500'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi.',
        ]);

        $user->update([
            'distributor_status' => 'rejected',
            'distributor_rejection_reason' => $validated['rejection_reason'],
        ]);

        return redirect()->route('admin.distributors.applications')
            ->with('success', "Pengajuan {$user->name} telah ditolak.");
    }

    /**
     * Show the form for creating a new Distributor.
     */
    public function create()
    {
        $result = $this->ekspedisiku->getProvinces();
        $provinces = isset($result['data']) ? $result['data'] : [];
        $salesList = User::companySales()->orderBy('name')->get();
        return view('admin.distributors.create', compact('provinces', 'salesList'));
    }

    /**
     * Store a newly created Distributor.
     */
    public function store(Request $request)
    {

        if ($request->has('credit_limit')) {
            $request->merge(['credit_limit' => str_replace('.', '', $request->credit_limit)]);
        }
        if ($request->has('ar_outstanding')) {
            $request->merge(['ar_outstanding' => str_replace('.', '', $request->ar_outstanding)]);
        }
        $validated = $request->validate([
            // Hub data
            'hub_name' => ['required', 'string', 'max:255'],
            'province_id' => ['required'],
            'regency_id' => ['required'],
            'district_id' => ['required'],
            'village_id' => ['nullable'],
            'address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'hub_phone' => ['nullable', 'string', 'max:20'],

            // User data
            'user_name' => ['required', 'string', 'max:255'],
            'sales_code' => ['nullable', 'string', 'max:50'],
            'payment_method' => ['nullable', 'string', 'in:TOP,CIA'],
            'credit_terms_code' => [
                'nullable',
                'required_if:payment_method,TOP',
                Rule::in(QadCreditTerms::topCodes()),
            ],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'ar_outstanding' => ['nullable', 'numeric', 'min:0'],
            'aturan_minimal_masa_berlaku' => ['nullable', 'integer', 'min:0'],
            'pakai_ppn' => ['required', 'in:0,1'],
        ]);

        // Create the warehouse/hub first
        $warehouse = Warehouse::create([
            'id' => (string) Str::uuid(),
            'name' => $validated['hub_name'],
            'province_id' => $validated['province_id'],
            'regency_id' => $validated['regency_id'],
            'district_id' => $validated['district_id'],
            'village_id' => $validated['village_id'] ?? null,
            'address' => $validated['address'],
            'postal_code' => $validated['postal_code'] ?? null,
            'phone' => $validated['hub_phone'],
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'is_active' => true,
        ]);

        // Create the user (main distributor profile)
        $uuid = (string) Str::uuid();
        User::create([
            'name' => $validated['user_name'],
            'email' => 'distributor_' . substr($warehouse->id, 0, 8) . '@system.local',
            'phone' => $validated['hub_phone'],
            'password' => Hash::make(Str::random(16)),
            'role' => User::ROLE_DISTRIBUTOR,
            'warehouse_id' => $warehouse->id,
            'sales_code' => !empty($validated['sales_code']) ? trim($validated['sales_code']) : null,
            'distributor_status' => 'approved',
            'distributor_approved_at' => now(),
            'payment_method' => $validated['payment_method'] ?? null,
            'term_of_payment' => $this->termOfPaymentFromRequest($validated),
            'credit_limit' => $validated['credit_limit'] ?? null,
            'ar_outstanding' => $validated['ar_outstanding'] ?? null,
            'aturan_minimal_masa_berlaku' => $validated['aturan_minimal_masa_berlaku'] ?? User::DEFAULT_SHELF_LIFE_MONTHS,
            'pakai_ppn' => (bool) (int) ($validated['pakai_ppn'] ?? 1),
        ]);

        // Sync all active products to warehouse stock
        $this->syncProductsToWarehouse($warehouse);

        return redirect()->route('admin.distributors.index')
            ->with('success', 'Distributor berhasil ditambahkan. Semua produk aktif telah di-sync ke warehouse.');
    }

    /**
     * Show Distributor details.
     */
    public function show(Request $request, User $distributor)
    {
        if (!$distributor->isDistributor()) {
            abort(404);
        }

        $distributor->load('warehouse');

        // Handle AJAX request for stock DataTable
        if ($request->ajax() && $request->get('type') === 'stock' && $distributor->warehouse) {
            $query = WarehouseStock::with(['product.brand', 'product.category'])
                ->whereHas('product', function ($q) {
                    $q->where('status', 'active');
                })
                ->where('warehouse_id', $distributor->warehouse->id);

            // Filter by product search
            if ($request->filled('search') && $request->search['value']) {
                $search = $request->search['value'];
                $query->whereHas('product', function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                      ->orWhere('code', 'like', "%{$search}%");
                });
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('product_image', function ($stock) {
                    if ($stock->product->image_url) {
                        return '<img src="' . asset($stock->product->image_url) . '" alt="' . $stock->product->display_name . '" style="width: 40px; height: 40px; object-fit: cover; border-radius: 3px;">';
                    }
                    return '<img src="' . asset('adminlte/img/default-50x50.gif') . '" alt="No Image" style="width: 40px; height: 40px;">';
                })
                ->addColumn('product_code', function ($stock) {
                    return $stock->product->code ?? '-';
                })
                ->addColumn('product_name', function ($stock) {
                    // Use display_name (which uses commercial_name as primary)
                    $html = '<strong>' . $stock->product->display_name . '</strong>';
                    // Show original name as secondary info if commercial_name exists
                    if ($stock->product->commercial_name && $stock->product->commercial_name !== $stock->product->name) {
                        $html .= '<br><small class="text-muted">' . $stock->product->name . '</small>';
                    }
                    return $html;
                })
                ->addColumn('product_info', function ($stock) {
                    $html = '';
                    if ($stock->product->brand) {
                        $html .= '<span class="label label-primary">' . $stock->product->brand->name . '</span> ';
                    }
                    if ($stock->product->category) {
                        $html .= '<span class="label label-default">' . $stock->product->category->name . '</span>';
                    }
                    return $html ?: '<span class="text-muted">-</span>';
                })
                ->addColumn('stock_badge', function ($stock) {
                    if ($stock->stock <= 0) {
                        return '<span class="label label-danger">Kosong (0)</span>';
                    } elseif ($stock->stock <= 10) {
                        return '<span class="label label-warning">' . number_format($stock->stock, 0, ',', '.') . '</span>';
                    } else {
                        return '<span class="label label-success">' . number_format($stock->stock, 0, ',', '.') . '</span>';
                    }
                })
                ->addColumn('product_price', function ($stock) {
                    return 'Rp ' . number_format($stock->product->price, 0, ',', '.');
                })
                ->rawColumns(['product_image', 'product_name', 'product_info', 'stock_badge'])
                ->make(true);
        }

        // Handle AJAX request for orders DataTable
        if ($request->ajax() && $request->get('type') === 'orders') {
            $query = Order::with(['user', 'expedition', 'sourceWarehouse'])
                ->where('user_id', $distributor->id);

            // Filter by status
            if ($request->filled('status') && $request->status != '') {
                $query->where('order_status', $request->status);
            }

            // Filter by payment status
            if ($request->filled('payment_status') && $request->payment_status != '') {
                $query->where('payment_status', $request->payment_status);
            }

            // Filter by date range
            if ($request->filled('start_date')) {
                try {
                    $startDate = \Carbon\Carbon::createFromFormat('d-m-Y', $request->start_date)->format('Y-m-d');
                    $query->whereDate('created_at', '>=', $startDate);
                } catch (\Exception $e) {
                    // Fallback or ignore invalid format
                }
            }
            if ($request->filled('end_date')) {
                try {
                    $endDate = \Carbon\Carbon::createFromFormat('d-m-Y', $request->end_date)->format('Y-m-d');
                    $query->whereDate('created_at', '<=', $endDate);
                } catch (\Exception $e) {
                    // Fallback or ignore invalid format
                }
            }

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('order_number_display', function ($order) {
                    $html = '<strong>' . $order->order_number . '</strong>';
                    if ($order->order_type === 'distributor') {
                        $html .= '<br><span class="label label-warning" style="font-size: 10px;">Distributor</span>';
                    } else {
                        $html .= '<br><span class="label label-default" style="font-size: 10px;">Regular</span>';
                    }
                    return $html;
                })
                ->addColumn('order_date', function ($order) {
                    return $order->created_at->format('d-m-Y');
                })
                ->addColumn('customer_info', function ($order) {
                    $html = '<strong>' . $order->user->name . '</strong>';
                    if ($order->user->phone) {
                        $html .= '<br><small class="text-muted"><i class="fa fa-phone"></i> ' . $order->user->phone . '</small>';
                    }
                    return $html;
                })
                ->addColumn('total_amount_formatted', function ($order) {
                    return 'Rp ' . number_format($order->total_amount, 0, ',', '.');
                })
                ->addColumn('order_status_badge', function ($order) {
                    $colors = [
                        'pending' => 'warning',
                        'processing' => 'info',
                        'shipped' => 'primary',
                        'delivered' => 'success',
                        'completed' => 'success',
                        'cancelled' => 'danger',
                    ];
                    $color = $colors[$order->order_status] ?? 'default';
                    $statusText = ucfirst($order->order_status);
                    return '<span class="label label-' . $color . '">' . $statusText . '</span>';
                })
                ->addColumn('payment_status_badge', function ($order) {
                    $colors = [
                        'pending' => 'warning',
                        'paid' => 'success',
                        'failed' => 'danger',
                        'refunded' => 'info',
                    ];
                    $color = $colors[$order->payment_status] ?? 'default';
                    $statusText = ucfirst($order->payment_status);
                    return '<span class="label label-' . $color . '">' . $statusText . '</span>';
                })
                ->addColumn('action', function ($order) {
                    $showUrl = route('admin.orders.show', $order);
                    return '<a href="' . $showUrl . '" class="btn btn-info btn-xs" title="Detail">
                        <i class="fa fa-eye"></i> Detail
                    </a>';
                })
                ->rawColumns(['order_number_display', 'customer_info', 'order_status_badge', 'payment_status_badge', 'action'])
                ->make(true);
        }

        if ($request->ajax() && $request->get('type') === 'addresses') {
            $query = \App\Models\Address::with(['province', 'regency', 'district', 'village'])
                ->where('user_id', $distributor->id);

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('store_name_display', function ($address) {
                    $html = '<strong>' . e($address->store_name) . '</strong>';
                    if ($address->label) {
                        $html .= '<br><span class="label label-info" style="font-size: 10px;">' . e($address->label) . '</span>';
                    }
                    if ($address->is_default) {
                        $html .= ' <span class="label label-success" style="font-size: 10px;">Utama</span>';
                    }
                    return $html;
                })
                ->addColumn('recipient_info', function ($address) {
                    $html = e($address->recipient_name);
                    if ($address->phone) {
                        $html .= '<br><small class="text-muted"><i class="fa fa-phone"></i> ' . e($address->phone) . '</small>';
                    }
                    return $html;
                })
                ->addColumn('full_address_display', function ($address) {
                    return e($address->full_address);
                })
                ->addColumn('notes_display', function ($address) {
                    if ($address->notes) {
                        return '<span class="text-muted small">' . e($address->notes) . '</span>';
                    }
                    return '-';
                })
                ->rawColumns(['store_name_display', 'recipient_info', 'notes_display'])
                ->make(true);
        }

        if ($request->ajax() && $request->get('type') === 'documents') {
            if (! $distributor->isDistributor()) {
                abort(404);
            }

            $query = DistributorDocument::query()
                ->where('user_id', $distributor->id);

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('nama_display', function (DistributorDocument $doc) {
                    return '<strong>'.e($doc->nama_dokumen).'</strong>';
                })
                ->addColumn('keterangan_display', function (DistributorDocument $doc) {
                    $t = $doc->keterangan ?? '';

                    return '<span class="text-muted">'.e(Str::limit(strip_tags($t), 100)).'</span>';
                })
                ->addColumn('updated_display', function (DistributorDocument $doc) {
                    return $doc->updated_at->format('d/m/Y H:i');
                })
                ->addColumn('action', function (DistributorDocument $doc) use ($distributor) {
                    $fileUrl = $doc->file_url ?? '#';
                    $viewBtn = '<a href="'.e($fileUrl).'" target="_blank" rel="noopener" class="btn btn-info btn-xs" title="Lihat berkas"><i class="fa fa-eye"></i></a>';
                    $updateUrl = route('admin.distributors.documents.update', [$distributor, $doc]);
                    $namaEsc = htmlspecialchars($doc->nama_dokumen, ENT_QUOTES, 'UTF-8');
                    $ketPlain = preg_replace('/\s+/u', ' ', trim((string) ($doc->keterangan ?? '')));
                    $ketEsc = htmlspecialchars($ketPlain, ENT_QUOTES, 'UTF-8');
                    $editBtn = '<button type="button" class="btn btn-warning btn-xs btn-edit-distributor-doc" '
                        .'data-update-url="'.e($updateUrl).'" '
                        .'data-nama="'.$namaEsc.'" '
                        .'data-keterangan="'.$ketEsc.'" '
                        .'title="Ubah"><i class="fa fa-edit"></i></button>';
                    $delForm = '<form action="'.e(route('admin.distributors.documents.destroy', [$distributor, $doc])).'" method="POST" style="display:inline-block;margin-left:4px;" onsubmit="return confirm(\'Hapus dokumen ini? (soft delete)\');">'
                        .csrf_field().method_field('DELETE')
                        .'<button type="submit" class="btn btn-danger btn-xs" title="Hapus"><i class="fa fa-trash"></i></button></form>';

                    return $viewBtn.' '.$editBtn.' '.$delForm;
                })
                ->rawColumns(['nama_display', 'keterangan_display', 'action'])
                ->make(true);
        }

        // Calculate stock statistics
        $stockStats = null;
        if ($distributor->warehouse) {
            $stockStats = WarehouseStock::where('warehouse_id', $distributor->warehouse->id)
                ->leftJoin('products', 'warehouse_stocks.product_id', '=', 'products.id')
                ->selectRaw('
                    COUNT(warehouse_stocks.id) as total_products,
                    SUM(CASE WHEN warehouse_stocks.stock > 0 THEN 1 ELSE 0 END) as products_in_stock,
                    SUM(CASE WHEN warehouse_stocks.stock = 0 THEN 1 ELSE 0 END) as products_out_of_stock,
                    SUM(CASE WHEN warehouse_stocks.stock <= 10 AND warehouse_stocks.stock > 0 THEN 1 ELSE 0 END) as products_low_stock,
                    COALESCE(SUM(warehouse_stocks.stock), 0) as total_stock,
                    COALESCE(SUM(CASE WHEN warehouse_stocks.stock > 0 THEN warehouse_stocks.stock * products.price ELSE 0 END), 0) as total_value
                ')
                ->first();
            
            // Ensure stockStats is not null even if no stocks exist
            if (!$stockStats) {
                $stockStats = (object) [
                    'total_products' => 0,
                    'products_in_stock' => 0,
                    'products_out_of_stock' => 0,
                    'products_low_stock' => 0,
                    'total_stock' => 0,
                    'total_value' => 0,
                ];
            } else {
                // Ensure all values are set (handle null values from SUM)
                $stockStats->total_products = $stockStats->total_products ?? 0;
                $stockStats->products_in_stock = $stockStats->products_in_stock ?? 0;
                $stockStats->products_out_of_stock = $stockStats->products_out_of_stock ?? 0;
                $stockStats->products_low_stock = $stockStats->products_low_stock ?? 0;
                $stockStats->total_stock = $stockStats->total_stock ?? 0;
                $stockStats->total_value = $stockStats->total_value ?? 0;
            }
        }

        $targetBelanjaRaw = \App\Models\TargetBelanja::where('distributor_id', $distributor->id)
            ->orderBy('bulan_tahun')
            ->get();
            
        $targetBelanjaData = [];
        foreach ($targetBelanjaRaw as $tb) {
            $year = substr($tb->bulan_tahun, 0, 4);
            $month = substr($tb->bulan_tahun, 5, 2);
            $brandId = $tb->brand_id ?? 'null';
            $targetBelanjaData[$year][$brandId][$month] = $tb->jumlah_target;
        }

        $brands = \App\Models\Brand::with('categories')->active()->orderBy('name')->get();
        $categories = \App\Models\Category::active()->orderBy('name')->get();
        
        $distributor->load('categoryDiscounts');

        $downline = $this->downlineOutlets($distributor);

        return view('admin.distributors.show', compact('distributor', 'stockStats', 'targetBelanjaData', 'brands', 'categories', 'downline'));
    }

    /**
     * Outlet & subdist di bawah distributor: yang memakai kode sales distributor (subdist) atau kode sales
     * milik distributor ini (outlet), diurutkan terbaru.
     */
    private function downlineOutlets(User $distributor)
    {
        $codes = $distributor->distributorSales()->whereNotNull('sales_code')->where('sales_code', '!=', '')->pluck('sales_code')->all();
        if (filled($distributor->distributor_sales_code)) {
            $codes[] = $distributor->distributor_sales_code;
        }
        if ($codes === []) {
            return collect();
        }

        return User::whereIn('role', [User::ROLE_OUTLET, User::ROLE_SUBDIST])
            ->whereIn('sales_code', array_unique($codes))
            ->with(['hub:id,name', 'salesPerson:id,name,sales_code'])
            ->orderByDesc('created_at')
            ->limit(1000)
            ->get(['id', 'name', 'email', 'phone', 'role', 'sales_code', 'hub_id', 'created_at']);
    }

    /**
     * Update target belanja for a distributor.
     */
    public function updateTargetBelanja(Request $request, User $distributor)
    {
        if (!$distributor->isDistributor()) {
            abort(404);
        }

        if ($request->has('targets') && is_array($request->targets)) {
            $cleanedTargets = [];
            foreach ($request->targets as $month => $amount) {
                $cleanedTargets[$month] = str_replace('.', '', (string)$amount);
            }
            $request->merge(['targets' => $cleanedTargets]);
        }

        $validated = $request->validate([
            'year' => 'required|digits:4',
            'brand_id' => 'required|string',
            'targets' => 'required|array',
            'targets.*' => 'nullable|numeric|min:0',
        ]);

        $year = $validated['year'];
        // Note: brand_id from JS can be 'null' (string) for General/Unbranded
        $brandId = $validated['brand_id'] === 'null' ? null : $validated['brand_id'];
        $targets = $validated['targets'];

        foreach ($targets as $month => $amount) {
            $monthFormatted = str_pad($month, 2, '0', STR_PAD_LEFT);
            $bulanTahun = $year . '-' . $monthFormatted;
            
            // if amount is empty, maybe set to 0 or leave existing? We will set to 0.
            $amount = $amount ?: 0;

            if ($amount > 0) {
                \App\Models\TargetBelanja::updateOrCreate(
                    [
                        'distributor_id' => $distributor->id,
                        'brand_id' => $brandId,
                        'bulan_tahun' => $bulanTahun,
                    ],
                    [
                        'jumlah_target' => $amount,
                    ]
                );
            } else {
                // if 0, maybe remove it?
                $query = \App\Models\TargetBelanja::where('distributor_id', $distributor->id)
                    ->where('bulan_tahun', $bulanTahun);
                    
                if ($brandId) {
                    $query->where('brand_id', $brandId);
                } else {
                    $query->whereNull('brand_id');
                }
                
                $query->delete();
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Target belanja berhasil disimpan.'
            ]);
        }

        return redirect()->route('admin.distributors.show', $distributor)
            ->with('success', 'Target belanja tahun ' . $year . ' berhasil diperbarui.');
    }

    /**
     * Update category discounts for a distributor.
     */
    public function updateCategoryDiscounts(Request $request, User $distributor)
    {
        if (!$distributor->isDistributor()) {
            abort(404);
        }

        $validated = $request->validate([
            'discounts' => 'nullable|array',
            'discounts.*' => 'nullable|array',
            'discounts.*.*' => 'nullable|numeric|min:0|max:100',
        ]);

        $discounts = $validated['discounts'] ?? [];

        foreach ($discounts as $brandId => $categoryDiscounts) {
            foreach ($categoryDiscounts as $categoryId => $percentage) {
                $percentage = $percentage ?: 0;

                if ($percentage > 0) {
                    \App\Models\DistributorCategoryDiscount::updateOrCreate(
                        [
                            'distributor_id' => $distributor->id,
                            'brand_id' => $brandId,
                            'category_id' => $categoryId,
                        ],
                        [
                            'discount_percentage' => $percentage,
                        ]
                    );
                } else {
                    \App\Models\DistributorCategoryDiscount::where('distributor_id', $distributor->id)
                        ->where('brand_id', $brandId)
                        ->where('category_id', $categoryId)
                        ->delete();
                }
            }
        }

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Diskon berhasil disimpan.'
            ]);
        }

        return redirect()->route('admin.distributors.show', ['distributor' => $distributor, 'tab' => 'diskon_kategori'])
            ->with('success', 'Diskon kategori berhasil diperbarui.');
    }

    /**
     * Show the form for editing a Distributor.
     */
    public function edit(User $distributor)
    {
        if (!$distributor->isDistributor()) {
            abort(404);
        }

        $distributor->load('warehouse');
        
        $provinceRes = $this->ekspedisiku->getProvinces();
        $provinces = isset($provinceRes['data']) ? $provinceRes['data'] : [];
        
        $regencies = ($distributor->warehouse && $distributor->warehouse->province_id)
            ? ($this->ekspedisiku->getRegencies($distributor->warehouse->province_id)['data'] ?? [])
            : [];
            
        $districts = ($distributor->warehouse && $distributor->warehouse->regency_id)
            ? ($this->ekspedisiku->getDistricts($distributor->warehouse->regency_id)['data'] ?? [])
            : [];

        $villages = [];
        if ($distributor->warehouse && $distributor->warehouse->district_id) {
            $villages = $this->getVillagesInternal($distributor->warehouse->district_id);
        }

        // Ambil data AR Outstanding dan Credit Limit dari n8n webhook jika qad_customer_code (debtorcode) tersedia
        if ($distributor->qad_customer_code) {
            $webhookUrl = config('services.n8n.cis_ar_balance_url') ?: env('N8N_CIS_AR_BALANCE_URL');
            if ($webhookUrl) {
                try {
                    $response = Http::timeout(5)->get($webhookUrl, [
                        'debtorcode' => $distributor->qad_customer_code
                    ]);
                    if ($response->successful() && $response->json('success')) {
                        $data = $response->json('data');
                        $isUpdated = false;
                        
                        if (isset($data['outstanding'])) {
                            $distributor->ar_outstanding = $data['outstanding'];
                            $isUpdated = true;
                        }
                        if (isset($data['credit_limit'])) {
                            $distributor->credit_limit = $data['credit_limit'];
                            $isUpdated = true;
                        }
                        if (isset($data['top'])) {
                            $distributor->term_of_payment = \App\Support\QadCreditTerms::daysFromCode($data['top']);
                            $isUpdated = true;
                        } elseif (isset($data['term_of_payment'])) {
                            $distributor->term_of_payment = \App\Support\QadCreditTerms::daysFromCode($data['term_of_payment']);
                            $isUpdated = true;
                        }
                        
                        if ($isUpdated) {
                            $distributor->ar_balance_last_sync_at = now();
                            $distributor->save();
                        }
                    }
                } catch (\Exception $e) {
                    Log::error('Failed to fetch AR balance from webhook', [
                        'debtorcode' => $distributor->qad_customer_code,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }

        $salesList = User::companySales()->orderBy('name')->get();

        return view('admin.distributors.edit', compact('distributor', 'provinces', 'regencies', 'districts', 'villages', 'salesList'));
    }

    /**
     * Update the specified distributor.
     */
    public function update(Request $request, User $distributor)
    {
        if (!$distributor->isDistributor()) {
            abort(404);
        }


        if ($request->has('credit_limit')) {
            $request->merge(['credit_limit' => str_replace('.', '', $request->credit_limit)]);
        }
        if ($request->has('ar_outstanding')) {
            $request->merge(['ar_outstanding' => str_replace('.', '', $request->ar_outstanding)]);
        }

        $qadCustomerCode = strtoupper(trim((string) $request->input('qad_customer_code', '')));
        $request->merge(['qad_customer_code' => $qadCustomerCode !== '' ? $qadCustomerCode : null]);

        $salesCode = trim((string) $request->input('sales_code', ''));
        $request->merge(['sales_code' => $salesCode !== '' ? $salesCode : null]);

        $validated = $request->validate([
            // Hub data
            'hub_name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'province_id' => ['required'],
            'regency_id' => ['required'],
            'district_id' => ['required'],
            'village_id' => ['nullable'],
            'address' => ['nullable', 'string'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'hub_phone' => ['nullable', 'string', 'max:20'],

            // User data
            'user_name' => ['required', 'string', 'max:255'],
            'sales_code' => ['nullable', 'string', 'max:50'],
            'qad_customer_code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('users', 'qad_customer_code')->ignore($distributor->id),
            ],
            'payment_method' => ['nullable', 'string', 'in:TOP,CIA'],
            'credit_terms_code' => [
                'nullable',
                'required_if:payment_method,TOP',
                Rule::in(QadCreditTerms::topCodes()),
            ],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
            'ar_outstanding' => ['nullable', 'numeric', 'min:0'],
            'aturan_minimal_masa_berlaku' => ['nullable', 'integer', 'min:0'],
            'pakai_ppn' => ['required', 'in:0,1'],
        ]);

        // Update hub
        if ($distributor->warehouse) {
            $distributor->warehouse->update([
                'name' => $validated['hub_name'],
                'is_active' => $validated['is_active'],
                'province_id' => $validated['province_id'],
                'regency_id' => $validated['regency_id'],
                'district_id' => $validated['district_id'],
                'village_id' => $validated['village_id'] ?? null,
                'address' => $validated['address'],
                'postal_code' => $validated['postal_code'] ?? null,
                'phone' => $validated['hub_phone'],
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
            ]);
        }

        // Update user
        $userData = [
            'name' => $validated['user_name'],
            'qad_customer_code' => $validated['qad_customer_code'] ?? null,
            'sales_code' => $validated['sales_code'] ?? null,
            'phone' => $validated['hub_phone'],
            'payment_method' => $validated['payment_method'] ?? null,
            'term_of_payment' => $this->termOfPaymentFromRequest($validated),
            'credit_limit' => $validated['credit_limit'] ?? null,
            'ar_outstanding' => $validated['ar_outstanding'] ?? null,
            'aturan_minimal_masa_berlaku' => $validated['aturan_minimal_masa_berlaku'] ?? User::DEFAULT_SHELF_LIFE_MONTHS,
            'pakai_ppn' => (bool) (int) ($validated['pakai_ppn'] ?? 1),
        ];

        $distributor->update($userData);

        return redirect()->route('admin.distributors.edit', $distributor)
            ->with('success', 'Distributor berhasil diperbarui.');
    }

    /**
     * Delete a Distributor.
     */
    public function destroy(User $distributor)
    {
        if (!$distributor->isDistributor()) {
            abort(404);
        }

        // Optionally delete the warehouse if only this user is assigned
        $warehouse = $distributor->warehouse;
        
        $distributor->delete();

        // If warehouse has no other users, delete it too
        if ($warehouse && $warehouse->users()->count() === 0) {
            $warehouse->delete();
        }

        return redirect()->route('admin.distributors.index')
            ->with('success', 'Distributor berhasil dihapus.');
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

    public function searchQadCustomers(Request $request, QidApiService $qid)
    {
        $q = trim((string) $request->get('q', ''));

        return response()->json([
            'results' => QadExistingCustomer::searchOptions($qid, $q),
        ]);
    }

    /**
     * Internal helper to get villages for initial form load.
     */
    private function getVillagesInternal($districtId)
    {
        $result = $this->ekspedisiku->getVillages($districtId);
        return isset($result['data']) ? $result['data'] : [];
    }

    /**
     * Sync all products to distributor warehouse.
     */
    public function syncProducts(User $distributor)
    {
        if (!$distributor->isDistributor() || !$distributor->warehouse) {
            return back()->with('error', 'Distributor atau warehouse tidak ditemukan.');
        }

        $addedCount = $this->syncProductsToWarehouse($distributor->warehouse);

        return back()->with('success', "Sinkronisasi produk berhasil. {$addedCount} produk baru ditambahkan ke stock warehouse.");
    }

    /**
     * Helper method to sync products to warehouse.
     */
    private function syncProductsToWarehouse(Warehouse $warehouse): int
    {
        // Get all active products
        $products = Product::where('status', 'active')->get();
        
        // Get existing product IDs in this warehouse
        $existingProductIds = WarehouseStock::where('warehouse_id', $warehouse->id)
            ->pluck('product_id')
            ->toArray();
        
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
        
        return $addedCount;
    }

    /**
     * Add staff user to distributor.
     */
    public function addUser(Request $request, User $distributor)
    {
        if (!$distributor->isDistributor() || !$distributor->warehouse) {
            return back()->with('error', 'Distributor atau warehouse tidak ditemukan.');
        }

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
            'role' => User::ROLE_DISTRIBUTOR,
            'sub_role' => $validated['sub_role'],
            'warehouse_id' => $distributor->warehouse_id,
            'wa_verified_at' => now(),
        ]);

        return back()->with('success', 'Staff distributor berhasil ditambahkan.');
    }

    public function updateUser(Request $request, User $distributor, User $user)
    {
        if ($user->warehouse_id !== $distributor->warehouse_id) {
            return back()->with('error', 'User tidak terdaftar di distributor ini.');
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email,' . $user->id,
            'password' => 'nullable|string|min:8',
            'phone' => 'nullable|string|max:20',
            'sub_role' => 'required|in:admin,staff',
        ]);

        $updateData = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
            'sub_role' => $validated['sub_role'],
        ];

        if (!empty($validated['password'])) {
            $updateData['password'] = \Illuminate\Support\Facades\Hash::make($validated['password']);
        }

        $user->update($updateData);

        return back()->with('success', 'Staff distributor berhasil diubah.');
    }

    /**
     * Remove staff user from distributor.
     */
    public function removeUser(User $distributor, User $user)
    {
        if ($user->warehouse_id !== $distributor->warehouse_id) {
            return back()->with('error', 'User tidak terdaftar di distributor ini.');
        }

        // Don't allow deleting the main distributor account if needed? 
        // For now just delete.
        $user->delete();

        return back()->with('success', 'Staff distributor berhasil dihapus.');
    }

    /**
     * Sync QAD Customers as Distributors.
     */
    public function syncQadCustomers(Request $request)
    {
        \App\Jobs\SyncQadCustomersJob::dispatch();

        return response()->json([
            'success' => true,
            'message' => 'Proses sinkronisasi data dari QAD telah dijalankan di background (antrean).'
        ]);
    }

    public function processQadSync(QidApiService $qid)
    {
        try {
            $result = $qid->get('/api/master/customer/list');

            if (! is_array($result)) {
                Log::error('QAD Sync Error: Gagal mengambil data dari QAD API.');
                return;
            }

            $data = $result['data'] ?? [];

            // GET /customer/get mengembalikan 1 objek; /list mengembalikan array.
            $customers = QadExistingCustomer::parseList($result);
            
            if (empty($customers)) {
                Log::warning('QAD Sync Warning: Data customer dari QAD API kosong.');
                return;
            }

            $added = 0;
            $updated = 0;
            $linked = 0;

            foreach ($customers as $c) {
                if (empty($c['customerCode'])) {
                    continue;
                }

                $code = trim((string) $c['customerCode']);
                $name = !empty($c['businessRelationName']) ? $c['businessRelationName'] : (!empty($c['addressName']) ? $c['addressName'] : "Customer " . $code);
                $qadEmail = !empty($c['eMail']) ? trim((string) $c['eMail']) : null;
                $email = $qadEmail ?: (strtolower($code) . '@qad-dummy.com');
                $phone = $c['telephone'] ?? null;
                $address = $c['street1'] ?? null;
                $postal = $c['zipCode'] ?? null;

                $user = $this->findLocalUserForQadCustomer($code, $qadEmail, $name, $phone);

                if ($user && $this->qadCustomerCodeIsEmpty($user)) {
                    $user->update(['qad_customer_code' => $code]);
                    $linked++;
                    continue;
                }

                if ($user) {
                    $warehouse = $user->warehouse;
                    if (!$warehouse) {
                        $warehouse = Warehouse::create([
                            'id' => (string) Str::uuid(),
                            'name' => 'Gudang ' . $name,
                            'address' => $address,
                            'postal_code' => $postal,
                            'phone' => $phone,
                            'is_active' => true,
                        ]);
                        $user->warehouse_id = $warehouse->id;
                    } else {
                        $warehouse->update([
                            'name' => 'Gudang ' . $name,
                            'address' => $address ?? $warehouse->address,
                            'phone' => $phone ?? $warehouse->phone,
                        ]);
                    }

                    $user->update([
                        'name' => $name,
                        'email' => $email,
                        'phone' => $phone ?? $user->phone,
                        'role' => User::ROLE_DISTRIBUTOR,
                        'distributor_status' => 'approved',
                    ]);

                    $this->syncProductsToWarehouse($warehouse);
                    $updated++;
                } else {
                    $warehouse = Warehouse::create([
                        'id' => (string) Str::uuid(),
                        'name' => 'Gudang ' . $name,
                        'address' => $address,
                        'postal_code' => $postal,
                        'phone' => $phone,
                        'is_active' => true,
                    ]);

                    $user = User::create([
                        'name' => $name,
                        'email' => $email,
                        'phone' => $phone,
                        'password' => Hash::make('Rasagroup2025!'),
                        'role' => User::ROLE_DISTRIBUTOR,
                        'warehouse_id' => $warehouse->id,
                        'distributor_status' => 'approved',
                        'distributor_approved_at' => now(),
                        'qad_customer_code' => $code,
                    ]);

                    $this->syncProductsToWarehouse($warehouse);
                    $added++;
                }
            }

            $linked += $this->linkUnlinkedDistributorsFromQad($qid);

            Log::info("Sinkronisasi QAD selesai! Ditambahkan: {$added}, diperbarui: {$updated}, kode customer diisi: {$linked}.");
        } catch (\Exception $e) {
            Log::error('QAD Sync Error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
        }
    }

    private function findLocalUserForQadCustomer(string $code, ?string $email, string $name, ?string $phone): ?User
    {
        $byCode = User::where('qad_customer_code', $code)->first();
        if ($byCode) {
            return $byCode;
        }

        $unlinked = User::query()
            ->where('role', User::ROLE_DISTRIBUTOR)
            ->where(function ($q) {
                $q->whereNull('qad_customer_code')->orWhere('qad_customer_code', '');
            });

        $emailNorm = strtolower(trim((string) $email));
        if ($emailNorm !== '' && ! str_ends_with($emailNorm, '@qad-dummy.com')) {
            $byEmail = User::query()
                ->whereRaw('LOWER(email) = ?', [$emailNorm])
                ->where(function ($q) {
                    $q->whereNull('qad_customer_code')->orWhere('qad_customer_code', '');
                })
                ->first();
            if ($byEmail) {
                return $byEmail;
            }
        }

        $nameNorm = QadExistingCustomer::normalizeName($name);
        if ($nameNorm !== '') {
            $byName = (clone $unlinked)->get(['id', 'name'])->first(
                fn (User $u) => QadExistingCustomer::normalizeName($u->name) === $nameNorm
            );
            if ($byName) {
                return User::find($byName->id);
            }
        }

        $phoneDigits = $this->normalizePhoneDigits($phone);
        if (strlen($phoneDigits) >= 8) {
            $byPhone = (clone $unlinked)->whereNotNull('phone')->get(['id', 'phone'])->first(
                fn (User $u) => $this->normalizePhoneDigits($u->phone) === $phoneDigits
            );
            if ($byPhone) {
                return User::find($byPhone->id);
            }
        }

        return null;
    }

    /**
     * /customer/list tanpa filter hanya ~100 baris. Cari customer QAD
     * untuk distributor lokal yang masih tanpa kode.
     */
    private function linkUnlinkedDistributorsFromQad(QidApiService $qid): int
    {
        $unlinked = User::query()
            ->where('role', User::ROLE_DISTRIBUTOR)
            ->where(function ($q) {
                $q->whereNull('qad_customer_code')->orWhere('qad_customer_code', '');
            })
            ->get();

        $linked = 0;
        foreach ($unlinked as $user) {
            $code = QadExistingCustomer::findCode($qid, $user);
            if ($code === null) {
                continue;
            }

            $user->update(['qad_customer_code' => $code]);
            $linked++;
        }

        return $linked;
    }

    private function qadCustomerCodeIsEmpty(User $user): bool
    {
        return trim((string) $user->qad_customer_code) === '';
    }

    private function normalizePhoneDigits(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '62') && strlen($digits) > 8) {
            $digits = '0' . substr($digits, 2);
        }

        return $digits;
    }

    private function termOfPaymentFromRequest(array $validated): ?int
    {
        $method = $validated['payment_method'] ?? null;
        if ($method !== 'TOP') {
            return $method === 'CIA' ? 0 : null;
        }

        return QadCreditTerms::daysFromCode($validated['credit_terms_code'] ?? null);
    }
}
