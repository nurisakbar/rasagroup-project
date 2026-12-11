<?php

namespace App\Http\Controllers\Distributor;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\WarehouseStock;
use App\Models\WarehouseStockHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Yajra\DataTables\Facades\DataTables;

class StockController extends Controller
{
    /**
     * Display the stock list.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        $warehouses = $user->distributorWarehouses();
        $warehouse = $this->currentWarehouse($request);

        if ($request->ajax()) {
            $query = WarehouseStock::with(['product.brand', 'product.category'])
                ->where('warehouse_id', $warehouse->id)
                ->whereHas('product'); // Only show stocks with valid products

            // Filter by stock level
            if ($request->filled('filter')) {
                switch ($request->filter) {
                    case 'low':
                        $query->where('stock', '<=', 10);
                        break;
                    case 'medium':
                        $query->where('stock', '>', 10)->where('stock', '<=', 50);
                        break;
                    case 'high':
                        $query->where('stock', '>', 50);
                        break;
                }
            }

            return DataTables::of($query)
                ->filter(function ($query) use ($request) {
                    $keyword = $request->input('search.value');
                    if ($keyword === null || trim((string) $keyword) === '') {
                        return;
                    }
                    $kw = trim((string) $keyword);
                    $query->whereHas('product', function ($q) use ($kw) {
                        $q->where(function ($inner) use ($kw) {
                            $inner->where('name', 'like', '%'.$kw.'%')
                                ->orWhere('code', 'like', '%'.$kw.'%');
                        });
                    });
                }, false)
                ->addIndexColumn()
                ->addColumn('product_image', function ($stock) {
                    if ($stock->product && $stock->product->image_url) {
                        return '<img src="' . asset($stock->product->image_url) . '" alt="' . ($stock->product->display_name ?? '') . '" style="width: 50px; height: 50px; object-fit: cover; border-radius: 5px;">';
                    }
                    return '<div style="width: 50px; height: 50px; background: #ddd; border-radius: 5px; display: flex; align-items: center; justify-content: center;"><i class="fa fa-image text-muted"></i></div>';
                })
                ->addColumn('product_name', function ($stock) {
                    if (!$stock->product) {
                        return '<span class="text-muted">Produk tidak ditemukan</span>';
                    }
                    $html = '<strong>' . $stock->product->display_name . '</strong>';
                    if ($stock->product->code) {
                        $html .= '<br><small class="text-muted">Kode: ' . $stock->product->code . '</small>';
                    }
                    if ($stock->product->status !== 'active') {
                        $html .= '<br><span class="label label-warning">Produk Nonaktif</span>';
                    }
                    return $html;
                })
                ->addColumn('product_brand', function ($stock) {
                    if ($stock->product && $stock->product->brand) {
                        return '<span class="label label-primary">' . $stock->product->brand->name . '</span>';
                    }
                    return '<span class="text-muted">-</span>';
                })
                ->addColumn('product_price', function ($stock) {
                    if (!$stock->product) {
                        return '-';
                    }
                    return 'Rp ' . number_format($stock->product->price, 0, ',', '.');
                })
                ->addColumn('stock_badge', function ($stock) {
                    if ($stock->stock <= 10) {
                        return '<span class="badge badge-stock-low-maroon" style="font-size: 14px;">' . number_format($stock->stock) . '</span><br><small class="text-stock-low-maroon"><i class="fa fa-warning"></i> Stock rendah!</small>';
                    } elseif ($stock->stock <= 50) {
                        return '<span class="badge bg-yellow" style="font-size: 14px;">' . number_format($stock->stock) . '</span>';
                    } else {
                        return '<span class="badge bg-green" style="font-size: 14px;">' . number_format($stock->stock) . '</span>';
                    }
                })
                ->addColumn('updated_at_formatted', function ($stock) {
                    return $stock->updated_at->format('d M Y, H:i');
                })
                ->addColumn('action', function ($stock) {
                    $updateBtn = '<button type="button" class="btn btn-primary btn-sm btn-update-stock" 
                        data-stock-id="' . $stock->id . '"
                        data-product-name="' . ($stock->product ? htmlspecialchars($stock->product->display_name) : '') . '"
                        data-product-price="' . ($stock->product ? number_format($stock->product->price, 0, ',', '.') : '0') . '"
                        data-current-stock="' . $stock->stock . '"
                        data-product-image="' . ($stock->product && $stock->product->image_url ? asset($stock->product->image_url) : '') . '"
                        data-bs-toggle="modal" 
                        data-bs-target="#updateStockModal">
                        <i class="fi-rs-edit mr-5"></i> Update
                    </button>';
                    
                    $historyBtn = '<a href="' . route('distributor.stock.histories', ['warehouse_id' => $stock->warehouse_id, 'product_id' => $stock->product_id]) . '" class="btn btn-outline-secondary btn-sm"><i class="fi-rs-time-past mr-5"></i> Riwayat</a>';

                    return '<div class="d-flex justify-content-end gap-2">' . $historyBtn . $updateBtn . '</div>';
                })
                ->setRowClass(fn (WarehouseStock $stock) => $stock->stock <= 10 ? 'stock-row-low' : '')
                ->rawColumns(['product_image', 'product_name', 'product_brand', 'stock_badge', 'action'])
                ->make(true);
        }

        return view('buyer.distributor.stock.index', compact('warehouse', 'warehouses'));
    }

    /**
     * Update stock.
     */
    public function update(Request $request, WarehouseStock $stock)
    {
        $user = Auth::user();
        
        // Ensure user can only update stock of their own warehouses
        if (! $user->distributorWarehouses()->contains('id', $stock->warehouse_id)) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'stock' => ['required', 'integer', 'min:0'],
        ]);

        $before = (int) $stock->stock;
        $stock->update(['stock' => $validated['stock']]);

        // Penyesuaian manual dicatat agar stok order subdist bisa diaudit.
        if ($before !== (int) $validated['stock']) {
            WarehouseStockHistory::create([
                'warehouse_id' => $stock->warehouse_id,
                'product_id' => $stock->product_id,
                'user_id' => $user->id,
                'stock_before' => $before,
                'stock_after' => (int) $validated['stock'],
                'quantity_added' => (int) $validated['stock'] - $before,
                'notes' => 'Penyesuaian manual distributor',
            ]);
        }

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Stock berhasil diupdate.'
            ]);
        }

        return back()->with('success', 'Stock berhasil diupdate.');
    }

    /**
     * Sync all products to warehouse.
     */
    public function sync(Request $request)
    {
        $user = Auth::user();
        $warehouse = $this->currentWarehouse($request);

        // Get all active products not in this warehouse
        $existingProductIds = WarehouseStock::where('warehouse_id', $warehouse->id)
            ->pluck('product_id')
            ->toArray();

        $newProducts = Product::where('status', 'active')
            ->whereNotIn('id', $existingProductIds)
            ->get();

        $count = 0;
        foreach ($newProducts as $product) {
            WarehouseStock::create([
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'stock' => 0,
            ]);
            $count++;
        }

        return redirect()->route('distributor.stock.index', ['warehouse_id' => $warehouse->id])
            ->with('success', "{$count} produk berhasil disinkronkan ke {$warehouse->name}.");
    }

    /**
     * Riwayat perubahan stok seluruh produk di satu gudang (penyesuaian manual, konversi order pembelian,
     * POS, order subdist). Bisa difilter per produk (?product_id=).
     */
    public function histories(Request $request)
    {
        $warehouse = $this->currentWarehouse($request);
        $warehouses = Auth::user()->distributorWarehouses();
        $product = $request->filled('product_id') ? Product::withoutGlobalScopes()->find($request->input('product_id')) : null;

        if ($request->ajax()) {
            $query = WarehouseStockHistory::with(['order:id,order_number', 'user:id,name', 'product:id,code,name,commercial_name'])
                ->where('warehouse_id', $warehouse->id)
                ->when($product, fn ($q) => $q->where('product_id', $product->id));

            if ($request->filled('search') && ! empty($request->search['value'])) {
                $term = $request->search['value'];
                $query->where(function ($q) use ($term) {
                    $q->where('notes', 'like', "%{$term}%")
                        ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
                        ->orWhereHas('order', fn ($o) => $o->where('order_number', 'like', "%{$term}%"));
                });
            }

            return DataTables::of($query)
                ->order(fn ($q) => $q->orderByDesc('created_at'))
                ->addColumn('waktu', fn ($h) => $h->created_at?->timezone('Asia/Jakarta')->format('d M Y, H:i'))
                ->addColumn('produk', fn ($h) => '<strong>' . e($h->product?->code ?? '-') . '</strong><br><small class="text-muted">' . e($h->product?->display_name ?? '') . '</small>')
                ->addColumn('perubahan', function ($h) {
                    $delta = (int) $h->stock_after - (int) $h->stock_before;
                    $cls = $delta > 0 ? 'text-success' : ($delta < 0 ? 'text-danger' : 'text-muted');

                    return '<span class="text-muted">' . number_format($h->stock_before) . '</span> <i class="fi-rs-arrow-small-right"></i> <strong>' . number_format($h->stock_after) . '</strong>'
                        . '<br><small class="' . $cls . '">' . ($delta > 0 ? '+' : '') . number_format($delta) . ' unit</small>';
                })
                ->addColumn('keterangan', function ($h) {
                    $html = e($h->notes ?: '-');
                    if ($h->order) {
                        $html .= '<br><small class="text-muted">Order ' . e($h->order->order_number) . '</small>';
                    }

                    return $html;
                })
                ->addColumn('oleh', fn ($h) => e($h->user?->name ?? '-'))
                ->rawColumns(['produk', 'perubahan', 'keterangan'])
                ->make(true);
        }

        return view('buyer.distributor.stock.histories', compact('warehouse', 'warehouses', 'product'));
    }

    /**
     * Show stock history for a specific stock.
     */
    public function history(WarehouseStock $stock, Request $request)
    {
        $user = Auth::user();
        
        // Ensure user can only view stock history of their own warehouses
        if (! $user->distributorWarehouses()->contains('id', $stock->warehouse_id)) {
            abort(403, 'Unauthorized action.');
        }

        return redirect()->route('distributor.stock.histories', ['warehouse_id' => $stock->warehouse_id, 'product_id' => $stock->product_id]);

        $stock->load(['product.brand', 'product.category', 'warehouse']);

        if ($request->ajax()) {
            $query = WarehouseStockHistory::with(['order', 'user'])
                ->where('warehouse_id', $stock->warehouse_id)
                ->where('product_id', $stock->product_id)
                ->orderBy('created_at', 'desc');

            return DataTables::of($query)
                ->addIndexColumn()
                ->addColumn('order_info', function ($history) {
                    if ($history->order) {
                        return '<strong>' . $history->order->order_number . '</strong><br><small class="text-muted">' . $history->order->created_at->format('d M Y') . '</small>';
                    }
                    return '<span class="text-muted">-</span>';
                })
                ->addColumn('user_info', function ($history) {
                    if ($history->user) {
                        return $history->user->name . '<br><small class="text-muted">' . $history->user->email . '</small>';
                    }
                    return '<span class="text-muted">-</span>';
                })
                ->addColumn('stock_change', function ($history) {
                    $html = '<div class="text-center">';
                    $html .= '<span class="text-muted">' . number_format($history->stock_before) . '</span>';
                    $html .= ' <i class="fa fa-arrow-right text-primary"></i> ';
                    $html .= '<strong class="text-success">' . number_format($history->stock_after) . '</strong>';
                    $html .= '<br><small class="text-info">+' . number_format($history->quantity_added) . ' unit</small>';
                    $html .= '</div>';
                    return $html;
                })
                ->addColumn('notes_display', function ($history) {
                    return $history->notes ?: '<span class="text-muted">-</span>';
                })
                ->addColumn('created_at_formatted', function ($history) {
                    return $history->created_at->format('d M Y, H:i');
                })
                ->rawColumns(['order_info', 'user_info', 'stock_change', 'notes_display'])
                ->make(true);
        }

        return view('distributor.stock.history', compact('stock'));
    }

    /**
     * Gudang yang sedang dikelola: ?warehouse_id= (harus milik distributor ini), default gudang utama.
     */
    private function currentWarehouse(Request $request)
    {
        $warehouses = Auth::user()->distributorWarehouses();
        $chosen = $request->filled('warehouse_id') ? $warehouses->firstWhere('id', $request->input('warehouse_id')) : null;
        if ($request->filled('warehouse_id') && ! $chosen) {
            abort(403, 'Gudang bukan milik Anda.');
        }

        return $chosen ?? $warehouses->first() ?? abort(404, 'Gudang belum tersedia.');
    }
}

