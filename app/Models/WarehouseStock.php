<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WarehouseStock extends Model
{
    use HasFactory, HasUuids;

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'warehouse_id',
        'product_id',
        'stock',
        'zoho_stock',
        'zoho_synced_at',
        'zoho_batches',
    ];

    protected $casts = [
        'stock' => 'integer',
        'zoho_stock' => 'float',
        'zoho_synced_at' => 'datetime',
        'zoho_batches' => 'array',
    ];

    /**
     * Jumlah yang sudah dipesan outlet dari gudang ini tetapi belum ada di Zoho (belum jadi Sales Order),
     * agar tarikan stok Zoho tidak menimpa pengurangan lokal. Dibatasi 7 hari supaya order lama
     * yang tidak pernah dikirim ke Zoho tidak mengurangi stok selamanya.
     *
     * @return array<string, int>  product_id => qty
     */
    public static function reservedNotInZoho(string $warehouseId): array
    {
        return OrderItem::query()
            ->whereHas('order', fn ($q) => $q
                ->where('source_warehouse_id', $warehouseId)
                ->whereNull('zoho_salesorder_id')
                ->whereIn('order_status', ['pending', 'processing'])
                ->where('created_at', '>=', now()->subDays(7))
                ->whereHas('user', fn ($u) => $u->where('role', User::ROLE_OUTLET)))
            ->selectRaw('product_id, SUM(quantity) as qty')
            ->groupBy('product_id')
            ->pluck('qty', 'product_id')
            ->map(fn ($qty) => (int) $qty)
            ->all();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
