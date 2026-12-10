<?php

namespace App\Models;

use App\Support\Pricing\PricingContext;
use App\Models\Scopes\SyncedInJubelioAndQadScope;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Log;

class Product extends Model
{
    /** Cache per request: stok gudang distributor untuk subdist (warehouse_id => [product_id => stok]). */
    protected static array $subdistStockMap = [];

    use HasFactory, HasUuids, SoftDeletes;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'name',
        'commercial_name',
        'description',
        'technical_description',
        'brand_id',
        'category_id',
        'slug',
        'size',
        'unit',
        'large_unit',
        'units_per_large',
        'price',
        'reseller_point',
        'weight',
        'image',
        'status',
        'is_discount',
        'discount_price',
        'discount_start_date',
        'discount_end_date',
        'sync_sources',
        'created_by',
        'alternate_codes',
        'zoho_item_id',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'reseller_point' => 'integer',
        'weight' => 'integer',
        'units_per_large' => 'integer',
        'sync_sources' => 'array',
        'is_discount' => 'boolean',
        'discount_start_date' => 'date',
        'discount_end_date' => 'date',
        'alternate_codes' => 'array',
    ];

    /**
     * Boot the model.
     */
    protected static function boot()
    {
        parent::boot();
        // static::addGlobalScope(new SyncedInJubelioAndQadScope()); // Moved to frontend controllers only


        static::creating(function ($product) {
            if (!$product->slug) {
                $product->slug = \Illuminate\Support\Str::slug($product->display_name ?: $product->name);
                
                // Ensure uniqueness (bypass global scope — slug bisa bentrok dengan produk tersembunyi)
                $originalSlug = $product->slug;
                $count = 1;
                while (static::withoutGlobalScopes()->where('slug', $product->slug)->exists()) {
                    $product->slug = $originalSlug . '-' . $count;
                    $count++;
                }
            }

            Log::info('Product: Creating product', [
                'code' => $product->code,
                'name' => $product->name,
                'data' => $product->toArray(),
            ]);
        });

        static::created(function ($product) {
            Log::info('Product: Product created successfully', [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'exists_in_db' => static::withoutGlobalScopes()->where('id', $product->id)->exists(),
            ]);
        });

        static::saving(function ($product) {
            if ($product->isDirty('name') || $product->isDirty('commercial_name')) {
                $product->slug = \Illuminate\Support\Str::slug($product->display_name ?: $product->name);
                
                // Ensure uniqueness (bypass global scope)
                $originalSlug = $product->slug;
                $count = 1;
                while (static::withoutGlobalScopes()->where('slug', $product->slug)->where('id', '!=', $product->id)->exists()) {
                    $product->slug = $originalSlug . '-' . $count;
                    $count++;
                }
            }

            Log::debug('Product: Saving product', [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'is_dirty' => $product->isDirty(),
                'dirty_attributes' => $product->getDirty(),
            ]);
        });

        static::saved(function ($product) {
            Log::info('Product: Product saved successfully', [
                'id' => $product->id,
                'code' => $product->code,
                'name' => $product->name,
                'was_recently_created' => $product->wasRecentlyCreated,
            ]);
        });
    }
    
    public function getAllCodes(): array
    {
        $codes = [];
        if (filled($this->code)) {
            $codes[] = $this->code;
        }
        
        if (is_array($this->alternate_codes)) {
            $codes = array_merge($codes, $this->alternate_codes);
        }
        
        return array_values(array_unique(array_filter($codes)));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function warehouseStocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function promos(): BelongsToMany
    {
        return $this->belongsToMany(Promo::class, 'promo_product')
            ->withTimestamps();
    }

    public function markSyncSource(string $source): self
    {
        $sources = is_array($this->sync_sources) ? $this->sync_sources : [];

        if (! in_array($source, $sources, true)) {
            $sources[] = $source;
            $this->sync_sources = $sources;
        }

        return $this;
    }

    public function syncSourceBadgesHtml(): string
    {
        $sources = is_array($this->sync_sources) ? $this->sync_sources : [];
        $hasJubelio = in_array('jubelio', $sources, true);
        $hasQad = in_array('qad', $sources, true);

        if (! $hasJubelio && ! $hasQad) {
            return '<span class="text-muted">-</span>';
        }

        $badges = [];

        if ($hasJubelio && $hasQad) {
            $badges[] = '<span class="label label-success">Keduanya</span>';
        }

        if ($hasJubelio) {
            $badges[] = '<span class="label label-warning">Jubelio</span>';
        }

        if ($hasQad) {
            $badges[] = '<span class="label label-primary">QAD</span>';
        }

        return implode(' ', $badges);
    }

    public function hasSyncSource(string $source): bool
    {
        return in_array($source, is_array($this->sync_sources) ? $this->sync_sources : [], true);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    public function scopeFilterBySyncSource($query, string $source): void
    {
        match ($source) {
            'jubelio' => $query->withoutGlobalScope(SyncedInJubelioAndQadScope::class)
                ->whereJsonContains('sync_sources', 'jubelio')
                ->whereJsonDoesntContain('sync_sources', 'qad'),
            'qad' => $query->withoutGlobalScope(SyncedInJubelioAndQadScope::class)
                ->whereJsonContains('sync_sources', 'qad')
                ->whereJsonDoesntContain('sync_sources', 'jubelio'),
            'both' => $query->whereJsonContains('sync_sources', 'jubelio')
                ->whereJsonContains('sync_sources', 'qad'),
            default => null,
        };
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    public function scopeIncludingUnsyncedSources($query): void
    {
        $query->withoutGlobalScope(SyncedInJubelioAndQadScope::class);
    }

    /**
     * Produk aktif untuk dijual: status aktif, harga > 0, dan terdaftar di Jubelio atau QAD (sync_sources),
     * sama dengan syarat tampil di etalase (pembeli umum: Jubelio, distributor: QAD).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    public function scopeSellable($query): void
    {
        $query->where('status', 'active')
            ->where('price', '>', 0)
            ->where(fn ($q) => $q->whereJsonContains('sync_sources', 'jubelio')->orWhereJsonContains('sync_sources', 'qad'));
    }

    /**
     * Hanya produk dengan harga > 0 untuk tampilan pembeli (storefront).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    public function scopeWithBuyerPrice($query): void
    {
        $query->where('price', '>', 0);
    }

    /**
     * Urutkan: produk dengan stok > 0 di depan (sesuai hub terpilih di session, atau total semua gudang).
     *
     * @param  \Illuminate\Database\Eloquent\Builder  $query
     */
    public function scopeFrontendFilter($query)
    {
        $query->where('status', 'active');
        
        if (auth()->check() && auth()->user()->role === \App\Models\User::ROLE_DISTRIBUTOR) {
            return $query->whereJsonContains('sync_sources', 'qad');
        }

        return $query->whereJsonContains('sync_sources', 'jubelio');
    }

    /**
     * Ekspresi SQL harga efektif: harga master warehouse konteks (bila ada), atau products.price.
     *
     * @return array{0: string, 1: array<int, mixed>}
     */
    public static function effectivePriceSql(): array
    {
        $warehouseId = PricingContext::current()->warehouseId();
        if ($warehouseId === null) {
            return ['products.price', []];
        }

        $now = now()->toDateTimeString();

        return [
            '(COALESCE((SELECT wpp.price FROM warehouse_product_prices wpp'
                . ' WHERE wpp.warehouse_id = ? AND wpp.product_id = products.id AND wpp.effective_from <= ?'
                . ' AND (wpp.effective_to IS NULL OR wpp.effective_to > ?)'
                . ' ORDER BY wpp.effective_from DESC, wpp.created_at DESC LIMIT 1), products.price))',
            [$warehouseId, $now, $now],
        ];
    }

    /**
     * Filter harga sesuai harga yang tampil di storefront (harga warehouse konteks).
     */
    public function scopeWhereEffectivePrice($query, string $operator, float $value): void
    {
        [$sql, $bindings] = static::effectivePriceSql();
        $query->whereRaw($sql . ' ' . (in_array($operator, ['>=', '<=', '>', '<', '='], true) ? $operator : '=') . ' ?', [...$bindings, $value]);
    }

    public function scopeOrderByEffectivePrice($query, string $direction = 'asc'): void
    {
        [$sql, $bindings] = static::effectivePriceSql();
        $query->orderByRaw($sql . ' ' . (strtolower($direction) === 'desc' ? 'DESC' : 'ASC'), $bindings);
    }

    public function scopeOrderByInStockFirst($query, ?string $warehouseId = null): void
    {
        if (! \App\Support\ShopFulfillment::showStockOnStorefront()) {
            return;
        }

        if ($warehouseId) {
            $query->orderByRaw(
                '(SELECT CASE WHEN COALESCE(SUM(ws.stock), 0) > 0 THEN 1 ELSE 0 END FROM warehouse_stocks ws WHERE ws.product_id = products.id AND ws.warehouse_id = ?) DESC',
                [$warehouseId]
            );
        } else {
            $query->orderByRaw(
                '(SELECT CASE WHEN COALESCE(SUM(ws.stock), 0) > 0 THEN 1 ELSE 0 END FROM warehouse_stocks ws WHERE ws.product_id = products.id) DESC'
            );
        }
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order', 'asc');
    }

    public function priceLevels(): BelongsToMany
    {
        return $this->belongsToMany(PriceLevel::class, 'product_price_levels')
            ->withPivot('price')
            ->withTimestamps();
    }

    public function productPriceLevels(): HasMany
    {
        return $this->hasMany(ProductPriceLevel::class);
    }

    /**
     * Get price for a specific price level.
     */
    public function getPriceForLevel(PriceLevel $priceLevel): float
    {
        return $priceLevel->calculatePriceForProduct($this);
    }

    public function getFormattedWeightAttribute(): string
    {
        if ($this->weight >= 1000) {
            return number_format($this->weight / 1000, 1) . ' kg';
        }
        return $this->weight . ' gram';
    }

    public function getFullNameAttribute(): string
    {
        $displayName = $this->commercial_name ?: $this->name;
        if ($this->code) {
            return "[{$this->code}] {$displayName}";
        }
        return $displayName;
    }

    /**
     * Get display name attribute (uses commercial_name as primary, falls back to name).
     */
    public function getDisplayNameAttribute(): string
    {
        return $this->commercial_name ?: $this->name;
    }

    /**
     * Get the image URL attribute.
     * Handles different path formats: products/filename.jpg, storage/products/filename.jpg, or full URL
     * Always returns full URL with domain in format: domain.com/storage/products/filename.jpg
     */
    public function getImageUrlAttribute(): ?string
    {
        if (!$this->image) {
            return asset('logo/Rasa Connect - Logo 2_Maroon 1.png');
        }

        if (filter_var($this->image, FILTER_VALIDATE_URL)) {
            return $this->image;
        }

        return asset('storage/' . $this->image);
    }

    /**
     * Get current stock based on selected hub in session.
     */
    public function getCurrentStockAttribute(): int
    {
        if (auth()->check()) {
            $user = auth()->user();

            // Subdist: stok yang tampil selalu stok gudang distributornya (bukan hub di session),
            // diambil dari stok manual gudang tersebut, bukan WMS.
            if ($user->isSubdist()) {
                $distributorWarehouse = $user->subdistWarehouse();

                if (! $distributorWarehouse) {
                    return 0;
                }

                self::$subdistStockMap[$distributorWarehouse->id] ??= \App\Models\WarehouseStock::where('warehouse_id', $distributorWarehouse->id)
                    ->pluck('stock', 'product_id')
                    ->all();

                return (int) (self::$subdistStockMap[$distributorWarehouse->id][$this->id] ?? 0);
            }

            $selectedHubId = session('selected_hub_id');
            
            // Jika belum ada hub terpilih di session, coba cari otomatis berdasarkan alamat utama
            if (!$selectedHubId) {
                $address = $user->addresses()->where('is_default', true)->first() ?? $user->addresses()->first();
                if ($address) {
                    $hub = \App\Models\Warehouse::findBestHubForAddress($address);
                    if ($hub) {
                        $selectedHubId = $hub->id;
                        session([
                            'selected_hub_id' => $hub->id,
                            'selected_hub_name' => $hub->name,
                            'selected_hub_slug' => $hub->slug
                        ]);
                    }
                }
            }

            if ($selectedHubId) {
                $warehouse = \App\Models\Warehouse::find($selectedHubId);
                
                if ($warehouse && $warehouse->usesZohoStock($user)) {
                    return $warehouse->zohoStockFor((string) $this->id);
                }

                $hasSalesCode = request()->filled('sales_code') || $user->hasOwnSalesCode();
                $shouldUseWms = ! $user->isSubdist() && ($user->isDistributor() || $user->isReseller() || ($user->isOutlet() && $hasSalesCode));

                // Ambil dari WMS jika Distributor atau Outlet ber-kode sales
                if ($shouldUseWms && $warehouse) {
                    $wms = app(\App\Services\WmsService::class);
                    $wmsStockMap = $wms->qtyByItemCode($warehouse, $user->shelfLifeMonths());
                    if ($wmsStockMap !== null) {
                        $totalStock = 0;
                        $codes = $this->getAllCodes();
                        foreach ($codes as $code) {
                            $totalStock += ($wmsStockMap[strtoupper(trim((string)$code))] ?? 0);
                        }
                        return $totalStock;
                    }
                    return 0; // WMS gagal / tidak ada
                }

                // Selain itu (Buyer biasa, atau Outlet tanpa kode sales) ambil dari lokal
                $stock = $this->warehouseStocks->where('warehouse_id', $selectedHubId)->first();
                return $stock ? $stock->stock : 0;
            }
        }

        // Jika belum login (Guest) atau user tidak punya alamat, tampilkan stok statis 10
        return 10;
    }

    /**
     * Get the route key for the model.
     *
     * @return string
     */
    public function getRouteKeyName()
    {
        return request()->is('admin/*') ? 'id' : 'slug';
    }

    /**
     * Produk bisa dipesan dalam satuan kecil (UoM) atau satuan besar bila konversi diisi.
     */
    public function hasDualUnitOrdering(): bool
    {
        return filled($this->unit)
            && filled($this->large_unit)
            && (int) ($this->units_per_large ?? 0) > 1;
    }

    /**
     * Jumlah isi satuan besar dalam satuan UoM kecil (stok & harga mengacu ke satuan kecil).
     */
    public function unitsPerLargeEffective(): int
    {
        return $this->hasDualUnitOrdering() ? (int) $this->units_per_large : 1;
    }

    /**
     * Konversi qty yang diinput user (per satuan besar atau kecil) ke qty basis (satuan kecil).
     *
     * @param  string  $uom  'base' | 'large'
     */
    public function orderedQuantityToBase(int $orderedQty, string $uom): int
    {
        if ($orderedQty < 1) {
            return 0;
        }

        if ($uom === 'large' && $this->hasDualUnitOrdering()) {
            return $orderedQty * $this->unitsPerLargeEffective();
        }

        return $orderedQty;
    }

    /**
     * Harga katalog. Di storefront/keranjang/checkout memakai harga master warehouse aktif
     * (lihat PricingContext); di luar itu (admin, job) harga global kolom products.price.
     */
    public function getPriceAttribute($value): ?string
    {
        $master = $this->exists ? PricingContext::current()->masterPriceFor($this->getKey()) : null;
        if ($master !== null) {
            return $master;
        }

        return $value === null ? null : number_format((float) $value, 2, '.', '');
    }

    /**
     * Ada harga master warehouse yang sedang dipakai untuk produk ini.
     */
    public function usesWarehousePrice(): bool
    {
        return $this->exists && PricingContext::current()->masterPriceFor($this->getKey()) !== null;
    }

    public function hasActiveDiscount(): bool
    {
        // Harga warehouse menggantikan harga & diskon global produk.
        if ($this->usesWarehousePrice()) {
            return false;
        }

        if (!$this->is_discount) {
            return false;
        }

        $now = now()->startOfDay();

        if ($this->discount_start_date && \Carbon\Carbon::parse($this->discount_start_date)->startOfDay()->greaterThan($now)) {
            return false;
        }

        if ($this->discount_end_date && \Carbon\Carbon::parse($this->discount_end_date)->endOfDay()->lessThan($now)) {
            return false;
        }

        return true;
    }

    public function getFinalPriceAttribute(): float
    {
        if ($this->hasActiveDiscount() && $this->discount_price !== null) {
            return (float) $this->discount_price;
        }

        return (float) $this->price;
    }
}
