<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Traits\HasOperationalHours;

class Warehouse extends Model
{
    use HasFactory, HasUuids, HasOperationalHours;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'kode_hub',
        'qad_location_code',
        'qad_customer_code',
        'zoho_location_id',
        'zoho_inventory_location_id',
        'stock_source',
        'name',
        'slug',
        'address',
        'postal_code',
        'phone',
        'description',
        'signature',
        'sync_sources',
        'province_id',
        'regency_id',
        'district_id',
        'village_id',
        'latitude',
        'longitude',
        'is_active',
        'owner_distributor_id',
        'send_to_jubelio',
        'target_role',
    ];

    /**
     * Distributor pemilik gudang (gudang tambahan buatan distributor sendiri).
     */
    public function ownerDistributor(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_distributor_id');
    }

    /** Gudang siap melayani subdist: aktif dan alamat (kecamatan) lengkap. */
    public function isReadyForSubdist(): bool
    {
        return (bool) $this->is_active && filled($this->district_id);
    }

    protected $casts = [
        'is_active' => 'boolean',
        'send_to_jubelio' => 'boolean',
        'target_role' => 'array',
        'sync_sources' => 'array',
    ];

    /** @var array<int, string>|null kode customer QAD yang dipakai hub (cache per request) */
    private static ?array $hubQadCustomerCodes = null;

    /**
     * Kode customer QAD hub (diisi admin di form hub). Bila ada, sales order dari hub ini dikirim ke QAD
     * memakai customer tsb: customer outlet tidak dibuat dan alamat/data customer tidak di-patch.
     */
    /**
     * Hub aktif yang melayani order outlet (Gudang Order berisi "outlet").
     */
    /** Sembunyikan gudang khusus subdist (buatan distributor) dari daftar/pilihan hub umum. */
    public function scopePublicHubs($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('target_role')
                ->orWhereRaw('NOT JSON_VALID(`target_role`)')
                ->orWhereRaw('NOT JSON_CONTAINS(`target_role`, ?)', [json_encode('subdist')]);
        });
    }

    public function scopeOutletHubs($query)
    {
        return $query->where('is_active', true)
            ->whereRaw('JSON_VALID(`target_role`)')
            ->whereRaw('JSON_CONTAINS(`target_role`, ?)', [json_encode('outlet')]);
    }

    public function genericQadCustomerCode(): ?string
    {
        $code = trim((string) $this->qad_customer_code);

        return $code !== '' ? $code : null;
    }

    public function usesGenericQadCustomer(): bool
    {
        return $this->genericQadCustomerCode() !== null;
    }

    /**
     * Apakah kode customer ini milik sebuah hub (bukan customer outlet).
     */
    public static function isGenericQadCustomerCode(?string $code): bool
    {
        $code = trim((string) $code);
        if ($code === '') {
            return false;
        }

        self::$hubQadCustomerCodes ??= static::query()
            ->whereNotNull('qad_customer_code')
            ->where('qad_customer_code', '<>', '')
            ->pluck('qad_customer_code')
            ->map(fn ($value) => trim((string) $value))
            ->all();

        return in_array($code, self::$hubQadCustomerCodes, true);
    }

    protected static function booted(): void
    {
        static::saved(fn () => self::$hubQadCustomerCodes = null);
        static::deleted(fn () => self::$hubQadCustomerCodes = null);
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    protected static function boot()
    {
        parent::boot();
        
        static::creating(function ($warehouse) {
            if (empty($warehouse->slug)) {
                $warehouse->slug = static::generateUniqueSlug($warehouse->name);
            }
        });
    }

    public static function generateUniqueSlug($name)
    {
        $slug = \Illuminate\Support\Str::slug($name);
        $originalSlug = $slug;
        $count = 1;
        while (static::where('slug', $slug)->exists()) {
            $slug = $originalSlug . '-' . $count;
            $count++;
        }
        return $slug;
    }

    public function wilayah()
    {
        return $this->belongsTo(WilayahAdministratif::class, 'village_id', 'village_id');
    }

    public function village()
    {
        return $this->belongsTo(Village::class, 'village_id', 'village_id');
    }

    public function district()
    {
        return $this->belongsTo(District::class, 'district_id', 'district_id');
    }

    public function regency()
    {
        return $this->belongsTo(Regency::class, 'regency_id', 'regency_id');
    }

    public function province()
    {
        return $this->belongsTo(Province::class, 'province_id', 'province_id');
    }

    public function getProvinceNameAttribute(): ?string
    {
        return $this->wilayah?->province_name ?? WilayahAdministratif::where('province_id', $this->province_id)->first()?->province_name;
    }

    public function getRegencyNameAttribute(): ?string
    {
        return $this->wilayah?->regency_name ?? WilayahAdministratif::where('regency_id', $this->regency_id)->first()?->regency_name;
    }

    public function getDistrictNameAttribute(): ?string
    {
        return $this->wilayah?->district_name ?? WilayahAdministratif::where('district_id', $this->district_id)->first()?->district_name;
    }

    public function getVillageNameAttribute(): ?string
    {
        return $this->wilayah?->village_name ?? WilayahAdministratif::where('village_id', $this->village_id)->first()?->village_name;
    }

    public function stocks(): HasMany
    {
        return $this->hasMany(WarehouseStock::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'warehouse_stocks')
            ->withPivot('stock')
            ->withTimestamps();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function getTotalStockAttribute(): int
    {
        return $this->stocks()->sum('stock');
    }

    public function getProductsCountAttribute(): int
    {
        return $this->stocks()->count();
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

    /**
     * Kode lokasi diawali FG = gudang QAD. Selain itu (kosong atau kode lain) = Jubelio.
     */
    public function isEcommerce(): bool
    {
        // Sengaja tanpa target_role 'ecommerce': hub biasa (mis. Hub Surabaya Tidar) juga melayani role itu.
        return str_contains(strtolower((string) $this->name), 'ecomm')
            || str_contains(strtolower((string) $this->kode_hub), 'ecomm')
            || str_contains(strtolower((string) $this->qad_location_code), 'ecomm');
    }

    /**
     * Gudang yang ditandai ecom (lihat isEcommerce()).
     */
    public function scopeEcommerce($query)
    {
        return $query->where(function ($q) {
            $q->whereRaw("LOWER(COALESCE(name, '')) LIKE '%ecomm%'")
                ->orWhereRaw("LOWER(COALESCE(kode_hub, '')) LIKE '%ecomm%'")
                ->orWhereRaw("LOWER(COALESCE(qad_location_code, '')) LIKE '%ecomm%'");
        });
    }

    public function hasQadLocationCode(): bool
    {
        $code = strtoupper(trim((string) ($this->qad_location_code ?? '')));

        return $code !== '' && str_starts_with($code, 'FG');
    }

    public function syncSourceBadgesHtml(): string
    {
        $sources = is_array($this->sync_sources) ? $this->sync_sources : [];
        $badges = [];

        if (in_array('jubelio', $sources, true)) {
            $badges[] = '<span class="label label-warning">Jubelio</span>';
        }
        if (in_array('qad', $sources, true)) {
            $badges[] = '<span class="label label-primary">QAD</span>';
        }

        return $badges === [] ? '<span class="text-muted">-</span>' : implode(' ', $badges);
    }

    public function getFullLocationAttribute(): string
    {
        $parts = [];
        if ($this->regency) {
            $parts[] = $this->regency->name;
        }
        if ($this->province) {
            $parts[] = $this->province->name;
        }
        return implode(', ', $parts) ?: '-';
    }

    public function getFullAddressAttribute(): string
    {
        $parts = [];
        if ($this->address) {
            $parts[] = $this->address;
        }
        
        $regionParts = [];
        if ($this->village_name) {
            $regionParts[] = $this->village_name;
        }
        if ($this->district_name) {
            $regionParts[] = $this->district_name;
        }
        if ($this->regency_name) {
            $regionParts[] = $this->regency_name;
        }
        if ($this->province_name) {
            $regionParts[] = $this->province_name;
        }
        
        if (!empty($regionParts)) {
            $parts[] = implode(', ', $regionParts);
        }
        
        if ($this->postal_code) {
            $parts[] = $this->postal_code;
        }
        
        return implode(', ', $parts) ?: '-';
    }

    /**
     * Find the best warehouse for a given address.
     *
     * @param  string|null  $excludeWarehouseId  Mis. hub distributor sendiri — tidak dipilih untuk pengiriman belanja.
     */
    public static function findBestHubForAddress(Address $address, ?string $excludeWarehouseId = null, float $totalAmount = 0): ?self
    {
        $exclude = $excludeWarehouseId;
        $user = $address->user;

        // Subdist: selalu gudang distributornya, tanpa aturan jarak maupun nilai order.
        if ($user?->isSubdist()) {
            return $user->subdistWarehouse();
        }

        // Custom Logic: If total >= 25,000,000 force MM2100 hub
        if ($totalAmount >= 25000000) {
            $mm2100 = self::where('is_active', true)->where('name', 'like', '%MM2100%')->first();
            if ($mm2100) {
                return $mm2100;
            }
        }

        // Outlet/reseller yang terdaftar di sebuah hub belanja dari hub tersebut (setelah aturan order >= 25 juta).
        $registeredHub = $user?->registeredShoppingHub();
        if ($registeredHub && (string) $registeredHub->id !== (string) $exclude) {
            return $registeredHub;
        }
        
        // User role mapping
        $rolesAllowed = ['umum', 'ecommerce']; // default for regular users
        
        if ($user) {
            if ($user->isDistributor()) {
                $rolesAllowed = ['distributor']; // STRICTLY distributor only
            } elseif ($user->isOutlet() || $user->isSubdist() || $user->isEcom()) {
                $hasSalesCode = $user->hasOwnSalesCode();
                if (! $hasSalesCode && request()->filled('sales_code')) {
                    $hasSalesCode = \App\Models\User::isKnownSalesCode(request('sales_code'));
                }

                if ($user->usesOutletChannel($hasSalesCode)) {
                    $rolesAllowed = ['outlet']; // Kode sales di URL atau reseller: dikirim dari gudang outlet
                } else {
                    $rolesAllowed = ['ecommerce']; // Jika tanpa kode sales di URL, dikirim dari gudang ecommerce
                }
            }
        }

        $queryBuilder = function () use ($exclude, $rolesAllowed) {
            return self::where('is_active', true)
                ->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))
                ->whereRaw('JSON_VALID(`target_role`)')
                ->where(function ($q) use ($rolesAllowed) {
                    foreach ($rolesAllowed as $role) {
                        $q->orWhereRaw('JSON_CONTAINS(`target_role`, ?)', [json_encode($role)]);
                    }
                });
        };

        // 1. Try finding nearest by Latitude/Longitude first
        if ($address->latitude && $address->longitude) {
            $lat = (float) $address->latitude;
            $lng = (float) $address->longitude;

            $hub = $queryBuilder()
                ->whereNotNull('latitude')
                ->whereNotNull('longitude')
                ->orderByRaw("POW(latitude - ?, 2) + POW(longitude - ?, 2) ASC", [$lat, $lng])
                ->first();
                
            if ($hub) {
                return $hub;
            }
        }

        // 2. Try Same District
        if ($address->district_id) {
            $hub = $queryBuilder()
                ->where('district_id', $address->district_id)
                ->first();
            if ($hub) {
                return $hub;
            }
        }

        // 3. Try Same Regency
        if ($address->regency_id) {
            $hub = $queryBuilder()
                ->where('regency_id', $address->regency_id)
                ->first();
            if ($hub) {
                return $hub;
            }
        }

        // 4. Try Same Province
        if ($address->province_id) {
            $hub = $queryBuilder()
                ->where('province_id', $address->province_id)
                ->first();
            if ($hub) {
                return $hub;
            }
        }

        // 5. Fallback: any active hub (respect exclusion; hindari fallback ke hub sendiri distributor)
        return $queryBuilder()
            ->orderByRaw("CASE WHEN name LIKE '%MM2100%' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->first();
    }

    /**
     * Asal data batch saat order dibuat: 'zoho' bila Sumber Stok gudang = Zoho, selain itu 'wms'.
     */
    public function batchSource(): string
    {
        return $this->stock_source === 'zoho' ? 'zoho' : 'wms';
    }

    /**
     * Sumber Stok = Zoho: berlaku untuk pembelian outlet dari gudang order outlet.
     */
    public function usesZohoStock(?User $user = null): bool
    {
        $user ??= \Illuminate\Support\Facades\Auth::user();

        return $this->stock_source === 'zoho'
            && in_array('outlet', (array) $this->target_role, true)
            && $user
            && ! $user->isSubdist()
            && ($user->isOutlet() || $user->isReseller());
    }

    /**
     * Stok Zoho hasil tarikan terakhir. Belum ditarik / tidak ada di Zoho / minus = 0.
     */
    public function zohoStockFor(string $productId): int
    {
        $qty = \App\Models\WarehouseStock::where('warehouse_id', $this->id)
            ->where('product_id', $productId)
            ->value('zoho_stock');

        return max(0, (int) floor((float) $qty));
    }

    public function getAvailableStock(\App\Models\Product $product): int
    {
        if ($this->usesZohoStock()) {
            return $this->zohoStockFor((string) $product->id);
        }

        $dbStock = \App\Models\WarehouseStock::where('warehouse_id', $this->id)
            ->where('product_id', $product->id)
            ->value('stock') ?? 0;

        $user = \Illuminate\Support\Facades\Auth::user();
        $hasSalesCode = request()->filled('sales_code') || ($user?->hasOwnSalesCode() ?? false);
        // Subdist memakai stok manual gudang distributor, bukan WMS.
        $shouldUseWms = $user && ! $user->isSubdist() && ($user->isDistributor() || $user->isReseller() || ($user->isOutlet() && $hasSalesCode));

        if ($shouldUseWms) {
            $wmsStockMap = app(\App\Services\WmsService::class)->qtyByItemCode(
                $this,
                $user?->shelfLifeMonths() ?? 0
            );

            if ($wmsStockMap !== null) {
                $productCodes = $product->getAllCodes();
                $wmsStock = 0;
                $checkedKeys = [];
                foreach ($productCodes as $code) {
                    $key = strtoupper(trim((string) $code));
                    if (!isset($checkedKeys[$key])) {
                        $wmsStock += (int) ($wmsStockMap[$key] ?? 0);
                        $checkedKeys[$key] = true;
                    }
                }
                return $wmsStock;
            }
            return 0;
        }

        // Jika bukan Distributor/Outlet dengan sales code, langsung gunakan stok dari Jubelio (database lokal)
        return (int) $dbStock;
    }
}
