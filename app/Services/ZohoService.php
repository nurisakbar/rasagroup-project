<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Pricing\SalesLinePricing;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class ZohoService
{
    protected string $apiDomain = 'https://www.zohoapis.com';
    protected string $orgId;
    
    public function __construct()
    {
        $this->orgId = (string) config('services.zoho.org_id', env('ZOHO_ORG_ID'));
    }

    /**
     * Saklar integrasi Zoho (ZOHO_ENABLED). Dimatikan di server dev agar order uji tidak masuk ke Zoho.
     */
    public static function isEnabled(): bool
    {
        return (bool) config('services.zoho.enabled', true);
    }

    /**
     * Check if Zoho Books integration is configured
     */
    public static function isConfigured(): bool
    {
        return static::isEnabled()
            && !empty(config('services.zoho.client_id'))
            && !empty(config('services.zoho.client_secret'))
            && !empty(config('services.zoho.refresh_token'))
            && !empty(config('services.zoho.org_id'));
    }

    /**
     * Get list of branches/locations from Zoho Books
     *
     * @return array<int, array<string, mixed>>
     */
    public function getBranches(): array
    {
        if (!static::isConfigured()) {
            return [];
        }

        return Cache::remember('zoho_branches_list', 86400, function () {
            try {
                $response = $this->client()->get("{$this->apiDomain}/books/v3/branches");
                if ($response->successful()) {
                    return $response->json('branches') ?? [];
                }
            } catch (\Throwable $e) {
                Log::warning('ZohoService: failed to fetch branches from Zoho', ['error' => $e->getMessage()]);
            }

            return [];
        });
    }

    /**
     * Pilihan dropdown di form gudang. Hanya membaca, jadi tetap tampil walau ZOHO_ENABLED=false
     * (saklar itu mencegah data terkirim ke Zoho).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getBranchesForForm(): array
    {
        return $this->readList('books/v3/branches', 'branches', 'zoho_branches_list');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getInventoryLocations(): array
    {
        return $this->readList('inventory/v1/locations', 'locations', 'zoho_inventory_locations');
    }

    /**
     * Stok "tersedia untuk dijual" di satu lokasi Zoho Inventory. Hanya membaca.
     *
     * @param  array<int, string>  $codes  kode produk (dicocokkan dengan SKU Zoho)
     * @return array<string, float>  KODE (huruf besar) => qty; SKU yang tidak ada di Zoho tidak dikembalikan
     */
    public function getLocationStockBySku(string $locationId, array $codes, ?array &$batches = null, ?callable $progress = null): array
    {
        $report = fn (int $pct, string $msg) => $progress ? $progress($pct, $msg) : null;
        $wanted = array_flip(array_map(fn ($c) => strtoupper(trim((string) $c)), $codes));
        $http = Http::withToken($this->requestAccessToken())->timeout(60);
        $get = fn (string $path, array $query) => $http
            ->get("{$this->apiDomain}/inventory/v1/{$path}", $query + ['organization_id' => $this->orgId])
            ->throw()
            ->json();

        $itemIds = [];
        $page = 1;
        do {
            $report(min(20, 2 + $page * 2), 'Mengambil daftar item Zoho (halaman '.$page.')');
            $data = $get('items', ['page' => $page++, 'per_page' => 200]);
            foreach ($data['items'] ?? [] as $item) {
                if (isset($wanted[strtoupper(trim((string) ($item['sku'] ?? '')))])) {
                    $itemIds[] = $item['item_id'];
                }
            }
        } while (! empty($data['page_context']['has_more_page']));

        $stock = [];
        $withStock = [];
        $chunks = array_chunk($itemIds, 100);
        foreach ($chunks as $ci => $chunk) {
            $report(20 + (int) round(($ci / max(1, count($chunks))) * 30), 'Mengambil stok per lokasi ('.($ci + 1).'/'.count($chunks).')');
            foreach ($get('itemdetails', ['item_ids' => implode(',', $chunk)])['items'] ?? [] as $item) {
                foreach ($item['locations'] ?? [] as $location) {
                    if ((string) $location['location_id'] === $locationId) {
                        $sku = strtoupper(trim((string) $item['sku']));
                        $stock[$sku] = self::physicalAvailableStock($location);
                        if ($stock[$sku] > 0) {
                            $withStock[$sku] = (string) $item['item_id'];
                        }
                    }
                }
            }
        }

        // Batch hanya ditarik untuk item yang punya stok di lokasi ini (1 panggilan per item).
        if ($batches !== null) {
            $batches = [];
            $done = 0;
            foreach ($withStock as $sku => $itemId) {
                $report(50 + (int) round(($done++ / max(1, count($withStock))) * 45), 'Mengambil batch ('.$done.'/'.count($withStock).' item berstok)');
                $found = $this->getItemBatchesAtLocation($itemId, $locationId);
                if ($found) {
                    $batches[$sku] = $found;
                }
            }
        }

        return $stock;
    }

    /**
     * Stok fisik "tersedia untuk dijual" satu lokasi dari baris `locations` itemdetails Zoho.
     * Stok Fisik (location_actual_available_for_sale_stock) yang dipakai, sama dengan tab
     * "Physical Stock" di Zoho; stok akuntansi baru bertambah setelah bill dan bisa 0 padahal barang ada.
     * Bila field fisik tidak ada, jatuh ke stok akuntansi.
     *
     * @param  array<string, mixed>  $location
     */
    public static function physicalAvailableStock(array $location): float
    {
        return (float) ($location['location_actual_available_for_sale_stock']
            ?? $location['location_available_for_sale_stock']
            ?? 0);
    }

    /**
     * Batch (nomor, kedaluwarsa, sisa) satu item Zoho pada satu lokasi. Hanya membaca.
     * Gagal / tidak ada batch → array kosong (tarikan stok tidak ikut gagal).
     *
     * @return array<int, array{batch_id: string, batch_in_id: string, batch_number: string, expiry_date: ?string, qty: float}>
     */
    public function getItemBatchesAtLocation(string $itemId, string $locationId): array
    {
        try {
            $rows = Http::withToken($this->requestAccessToken())->timeout(30)
                ->get("{$this->apiDomain}/inventory/v1/items/batches", [
                    'item_id' => $itemId,
                    'location_id' => $locationId,
                    'organization_id' => $this->orgId,
                ])
                ->throw()
                ->json('batches') ?? [];
        } catch (\Throwable $e) {
            Log::warning('Zoho: gagal menarik batch item', ['item_id' => $itemId, 'error' => $e->getMessage()]);

            return [];
        }

        $out = [];
        foreach ($rows as $row) {
            $qty = 0.0;
            foreach ($row['associated_locations'] ?? [] as $loc) {
                if ((string) ($loc['location_id'] ?? '') === $locationId) {
                    $qty += (float) ($loc['balance_quantity'] ?? 0);
                }
            }
            if ($qty > 0) {
                $out[] = [
                    'batch_id' => (string) ($row['batch_id'] ?? ''),
                    'batch_in_id' => (string) ($row['batch_in_id'] ?? ''),
                    'batch_number' => (string) ($row['batch_number'] ?? ''),
                    'expiry_date' => ($row['expiry_date'] ?? '') ?: null,
                    'qty' => $qty,
                ];
            }
        }

        return $out;
    }

    /**
     * Batch Zoho per produk di satu lokasi, dalam bentuk yang sama dengan batch WMS
     * (lot_serial, qty, expired) agar bisa dialokasikan FEFO saat order dibuat. Hanya membaca;
     * item tidak dibuat di Zoho bila belum ada.
     *
     * @param  iterable<\App\Models\Product>  $products
     * @return array<string, array<int, array{lot_serial: string, qty: float, expired: ?string, batch_id: string}>>  KODE (huruf besar) => batch
     */
    public function batchesForProducts(string $locationId, iterable $products, int $minShelfLifeMonths = 0): array
    {
        $minExpiry = $minShelfLifeMonths > 0 ? now()->addMonthsNoOverflow($minShelfLifeMonths)->startOfDay() : null;
        $out = [];

        foreach ($products as $product) {
            $itemId = $product->zoho_item_id ?: $this->findItemIdBySku((string) $product->code);
            if (! $itemId) {
                continue;
            }

            $batches = [];
            foreach ($this->getItemBatchesAtLocation((string) $itemId, $locationId) as $b) {
                if ($minExpiry && $b['expiry_date'] && \Illuminate\Support\Carbon::parse($b['expiry_date'])->lt($minExpiry)) {
                    continue;
                }
                $batches[] = ['lot_serial' => $b['batch_number'], 'qty' => $b['qty'], 'expired' => $b['expiry_date'], 'batch_id' => $b['batch_id']];
            }

            if ($batches) {
                foreach ($product->getAllCodes() as $code) {
                    $out[strtoupper(trim((string) $code))] = $batches;
                }
            }
        }

        return $out;
    }

    private function findItemIdBySku(string $sku): ?string
    {
        if (trim($sku) === '') {
            return null;
        }

        try {
            return Http::withToken($this->requestAccessToken())->timeout(30)
                ->get("{$this->apiDomain}/inventory/v1/items", ['sku' => $sku, 'organization_id' => $this->orgId])
                ->throw()
                ->json('items.0.item_id');
        } catch (\Throwable $e) {
            Log::warning('Zoho: gagal mencari item untuk batch', ['sku' => $sku, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Stok "tersedia untuk dijual" di satu lokasi, untuk item Zoho tertentu. Hanya membaca.
     *
     * @param  array<int, string>  $itemIds
     * @return array<string, float>  item_id => qty
     */
    public function getLocationStockByItemId(string $locationId, array $itemIds): array
    {
        $stock = [];
        foreach (array_chunk($itemIds, 100) as $chunk) {
            $items = Http::withToken($this->requestAccessToken())->timeout(60)
                ->get("{$this->apiDomain}/inventory/v1/itemdetails", ['item_ids' => implode(',', $chunk), 'organization_id' => $this->orgId])
                ->throw()
                ->json('items') ?? [];

            foreach ($items as $item) {
                foreach ($item['locations'] ?? [] as $location) {
                    if ((string) $location['location_id'] === $locationId) {
                        $stock[(string) $item['item_id']] = self::physicalAvailableStock($location);
                    }
                }
            }
        }

        return $stock;
    }

    /**
     * GET daftar referensi dari Zoho. Hasil kosong/gagal tidak di-cache.
     *
     * @return array<int, array<string, mixed>>
     */
    private function readList(string $path, string $key, string $cacheKey): array
    {
        foreach (['client_id', 'client_secret', 'refresh_token', 'org_id'] as $setting) {
            if (empty(config("services.zoho.{$setting}"))) {
                return [];
            }
        }

        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        try {
            $response = Http::withToken($this->requestAccessToken())
                ->timeout(15)
                ->get("{$this->apiDomain}/{$path}", ['organization_id' => $this->orgId]);
            $list = $response->successful() ? ($response->json($key) ?? []) : [];
        } catch (\Throwable $e) {
            Log::warning("ZohoService: failed to fetch {$path}", ['error' => $e->getMessage()]);

            return [];
        }

        if ($list) {
            Cache::put($cacheKey, $list, 86400);
        }

        return $list;
    }

    /**
     * Resolve the Zoho Location/Branch ID for a warehouse
     */
    public function resolveLocationId(?Warehouse $warehouse): string
    {
        $defaultBranchId = '7386545000000093096'; // Head Office (Primary)

        if (!$warehouse) {
            return $defaultBranchId;
        }

        $branches = $this->getBranches();
        $activeBranchIds = [];
        $primaryBranchId = $defaultBranchId;

        foreach ($branches as $b) {
            $bId = (string) ($b['branch_id'] ?? '');
            if (!empty($b['is_primary_branch'])) {
                $primaryBranchId = $bId;
            }
            if (!empty($b['is_branch_active']) && ($b['branch_status'] ?? '') === 'active') {
                $activeBranchIds[] = $bId;
            }
        }

        // 1. Direct explicit mapping from warehouse model
        if (!empty($warehouse->zoho_location_id)) {
            $mappedId = (string) $warehouse->zoho_location_id;
            // If the mapped location is active in Zoho, use it
            if (empty($activeBranchIds) || in_array($mappedId, $activeBranchIds, true)) {
                return $mappedId;
            }

            Log::info("ZohoService: Mapped location {$mappedId} for warehouse {$warehouse->name} is inactive in Zoho. Falling back to primary branch {$primaryBranchId}.");
            return $primaryBranchId;
        }

        // 2. Name / Code heuristic fallback
        $name = strtolower($warehouse->name ?? '');

        foreach ($branches as $b) {
            $bId = (string) ($b['branch_id'] ?? '');
            $bName = strtolower((string) ($b['branch_name'] ?? ''));

            if (!empty($activeBranchIds) && !in_array($bId, $activeBranchIds, true)) {
                continue;
            }

            if (str_contains($name, 'bekasi') && str_contains($bName, 'bekasi')) return $bId;
            if (str_contains($name, 'maggiore') && str_contains($bName, 'maggiore')) return $bId;
            if (str_contains($name, 'tomang') && str_contains($bName, 'tomang')) return $bId;
            if (str_contains($name, 'surabaya') && str_contains($bName, 'surabaya')) return $bId;
        }

        return $primaryBranchId;
    }

    /**
     * Resolve PPN (11%) Tax ID in Zoho Books
     */
    public function resolvePpnTaxId(): ?string
    {
        return Cache::remember('zoho_ppn_tax_id', 86400, function () {
            try {
                $response = $this->client()->get("{$this->apiDomain}/books/v3/settings/taxes");
                if ($response->successful()) {
                    $taxes = $response->json('taxes') ?? [];
                    foreach ($taxes as $tax) {
                        if (($tax['tax_percentage'] ?? 0) == 11 && strtolower((string) ($tax['status'] ?? '')) === 'active') {
                            return (string) $tax['tax_id'];
                        }
                    }
                    foreach ($taxes as $tax) {
                        if (str_contains(strtolower((string) ($tax['tax_name'] ?? '')), 'ppn') && strtolower((string) ($tax['status'] ?? '')) === 'active') {
                            return (string) $tax['tax_id'];
                        }
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('ZohoService: failed to fetch taxes from Zoho', ['error' => $e->getMessage()]);
            }

            return '7386545000001141159'; // Default active PPN 11% Tax ID in Zoho Books
        });
    }

    /**
     * Account ID Zoho untuk akun penjualan (default kode 41101 "Sales"), dicari dari chart of accounts.
     * Gagal keras bila akun tidak ditemukan agar penjualan tidak terposting ke akun yang salah.
     */
    public function resolveSalesAccountId(): string
    {
        $code = trim((string) config('services.zoho.sales_account_code', '41101'));
        $cacheKey = 'zoho_sales_account_id_' . $code;

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->client()->get("{$this->apiDomain}/books/v3/chartofaccounts", [
            'filter_by' => 'AccountType.Income',
            'per_page' => 200,
        ]);

        if ($response->successful()) {
            foreach ($response->json('chartofaccounts') ?? [] as $account) {
                if (trim((string) ($account['account_code'] ?? '')) === $code && ! empty($account['account_id'])) {
                    $accountId = (string) $account['account_id'];
                    Cache::put($cacheKey, $accountId, 86400);

                    return $accountId;
                }
            }
        }

        throw new \Exception("Zoho: akun penjualan dengan kode {$code} tidak ditemukan di chart of accounts.");
    }

    /**
     * Get active access token (cached or generate new)
     */
    public function getAccessToken(): string
    {
        if (! static::isEnabled()) {
            throw new \RuntimeException('Integrasi Zoho dimatikan (ZOHO_ENABLED=false).');
        }

        return $this->requestAccessToken();
    }

    private function requestAccessToken(): string
    {
        return Cache::remember('zoho_access_token', 3500, function () {
            $response = Http::asForm()->post('https://accounts.zoho.com/oauth/v2/token', [
                'refresh_token' => config('services.zoho.refresh_token', env('ZOHO_REFRESH_TOKEN')),
                'client_id' => config('services.zoho.client_id', env('ZOHO_CLIENT_ID')),
                'client_secret' => config('services.zoho.client_secret', env('ZOHO_CLIENT_SECRET')),
                'grant_type' => 'refresh_token',
            ]);

            if ($response->successful()) {
                $data = $response->json();
                return $data['access_token'];
            }

            Log::error('Failed to get Zoho Access Token', [
                'response' => $response->body()
            ]);

            throw new \Exception('Gagal mendapatkan Zoho Access Token: ' . $response->body());
        });
    }

    /**
     * Base HTTP Client configured with Authorization and Org ID
     */
    /** Pengali harga sebelum PPN menjadi harga termasuk PPN 11%. */
    public const PPN_MULTIPLIER = 1.11;

    /** Harga baris yang dikirim ke Zoho: harga list × pengali PPN (1.0 bila tanpa PPN), dibulatkan 2 desimal. */
    public static function inclusivePrice(float|int|string $listPrice, float $multiplier): float
    {
        return round((float) $listPrice * $multiplier, 2);
    }

    protected function client()
    {
        if (! static::isEnabled()) {
            throw new \RuntimeException('Integrasi Zoho dimatikan (ZOHO_ENABLED=false).');
        }

        return Http::withToken($this->getAccessToken())
            ->withHeaders(['Content-Type' => 'application/json'])
            ->withQueryParameters(['organization_id' => $this->orgId]);
    }

    /**
     * Resolve Customer ID in Zoho
     */
    public function resolveCustomer(User $user): string
    {
        if ($user->zoho_customer_id) {
            return $user->zoho_customer_id;
        }

        // Search by email
        $response = $this->client()->get("{$this->apiDomain}/books/v3/contacts", [
            'email_contains' => $user->email,
        ]);

        if ($response->successful() && !empty($response->json('contacts'))) {
            $contact = $response->json('contacts')[0];
            $user->update(['zoho_customer_id' => $contact['contact_id']]);
            return $contact['contact_id'];
        }

        // Create new
        $response = $this->client()->post("{$this->apiDomain}/books/v3/contacts", [
            'contact_name' => $user->name,
            'company_name' => $user->name,
            'contact_type' => 'customer',
            'customer_sub_type' => 'individual',
            'billing_address' => [
                'attention' => $user->name,
                'address' => 'Customer Address', // Fallback
                'country' => 'Indonesia',
            ],
            'contact_persons' => [
                [
                    'first_name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone ?? '',
                ]
            ]
        ]);

        if ($response->successful()) {
            $contactId = $response->json('contact.contact_id');
            $user->update(['zoho_customer_id' => $contactId]);
            return $contactId;
        }

        Log::error('Zoho: Failed to create customer', ['response' => $response->body()]);
        throw new \Exception('Failed to create customer in Zoho');
    }

    /**
     * Resolve Item ID in Zoho
     */
    public function resolveItem(Product $product): string
    {
        if ($product->zoho_item_id) {
            return $product->zoho_item_id;
        }

        $sku = $product->code ?: 'SKU-' . $product->id;

        // Search by SKU via Inventory API
        $response = $this->client()->get("{$this->apiDomain}/inventory/v1/items", [
            'sku' => $sku,
        ]);

        if ($response->successful() && !empty($response->json('items'))) {
            $item = $response->json('items')[0];
            $product->update(['zoho_item_id' => $item['item_id']]);
            return $item['item_id'];
        }

        // Create new item in Books
        $response = $this->client()->post("{$this->apiDomain}/books/v3/items", [
            'name' => $product->display_name ?? $product->name,
            'sku' => $sku,
            'rate' => $product->price ?? 0,
            'item_type' => 'inventory', // Assuming inventory, might be 'sales' if not tracked
        ]);

        if ($response->successful()) {
            $itemId = $response->json('item.item_id');
            $product->update(['zoho_item_id' => $itemId]);
            return $itemId;
        }

        Log::error('Zoho: Failed to create item', ['response' => $response->body()]);
        throw new \Exception('Failed to create item in Zoho: ' . $product->name);
    }

    /**
     * Mark a draft invoice as sent in Zoho Books
     * Endpoint: POST /books/v3/invoices/{invoice_id}/status/sent
     * Documentation: https://www.zoho.com/books/api/v3/invoices/#mark-an-invoice-as-sent
     */
    public function markInvoiceAsSent(string $invoiceId): bool
    {
        $response = $this->client()->post("{$this->apiDomain}/books/v3/invoices/{$invoiceId}/status/sent");

        if (!$response->successful() || $response->json('code') !== 0) {
            $msg = $response->json('message') ?? $response->body();
            // Idempotent: If invoice is already marked as sent or paid, treat as success
            if (str_contains(strtolower($msg), 'already') || str_contains(strtolower($msg), 'sent') || str_contains(strtolower($msg), 'paid')) {
                Log::info("Zoho: Invoice {$invoiceId} is already marked as sent/processed.");
                return true;
            }

            Log::error("Zoho: Failed to mark invoice {$invoiceId} as sent", [
                'status' => $response->status(),
                'response' => $response->json() ?? $response->body()
            ]);

            throw new \Exception("Failed to mark Invoice {$invoiceId} as sent in Zoho: {$msg}");
        }

        Log::info("Zoho: Successfully marked invoice {$invoiceId} as sent.");
        return true;
    }

    /**
     * Open a draft Sales Order in Zoho Books
     * Endpoint: POST /books/v3/salesorders/{salesorder_id}/status/open
     */
    public function openSalesOrder(string $salesorderId): bool
    {
        $response = $this->client()->post("{$this->apiDomain}/books/v3/salesorders/{$salesorderId}/status/open");

        if (!$response->successful() || $response->json('code') !== 0) {
            $msg = $response->json('message') ?? $response->body();
            if (str_contains(strtolower($msg), 'already') || str_contains(strtolower($msg), 'open')) {
                Log::info("Zoho: Sales Order {$salesorderId} is already open.");
                return true;
            }

            Log::error("Zoho: Failed to open Sales Order {$salesorderId}", [
                'status' => $response->status(),
                'response' => $response->json() ?? $response->body()
            ]);

            throw new \Exception("Failed to open Sales Order {$salesorderId} in Zoho: {$msg}");
        }

        Log::info("Zoho: Successfully opened Sales Order {$salesorderId}.");
        return true;
    }

    /**
     * Get Invoice details from Zoho Books
     */
    public function getInvoice(string $invoiceId): ?array
    {
        $response = $this->client()->get("{$this->apiDomain}/books/v3/invoices/{$invoiceId}");
        if ($response->successful()) {
            return $response->json('invoice');
        }
        return null;
    }

    /**
     * Ambil nomor dokumen (mis. SO/2026/12/00678) dari satu dokumen Zoho; null bila tidak ditemukan.
     */
    public function fetchDocumentNumber(string $path, string $id, string $objectKey, string $numberKey): ?string
    {
        $response = $this->client()->get("{$this->apiDomain}/{$path}/{$id}");

        return $response->successful() ? ($response->json("{$objectKey}.{$numberKey}") ?: null) : null;
    }

    /**
     * Daftar Salesperson Zoho Books untuk pilihan mapping di admin (cache 10 menit).
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function listSalespersons(bool $refresh = false): array
    {
        if ($refresh) {
            Cache::forget('zoho_salespersons');
        }

        return Cache::remember('zoho_salespersons', 600, function () {
            $response = $this->client()->get("{$this->apiDomain}/books/v3/salespersons");
            if (! $response->successful()) {
                throw new \RuntimeException('Gagal mengambil Salesperson Zoho: '.$response->body());
            }

            return collect($response->json('data', $response->json('salespersons', [])))
                ->map(fn ($sp) => ['id' => (string) $sp['salesperson_id'], 'name' => trim((string) ($sp['salesperson_name'] ?? ''))])
                ->filter(fn ($sp) => $sp['id'] !== '')
                ->sortBy(fn ($sp) => mb_strtolower($sp['name']))
                ->values()
                ->all();
        });
    }

    /**
     * ID Salesperson Zoho untuk order ini: hanya dari mapping di data sales (users.zoho_salesperson_id).
     */
    public function resolveSalespersonId(Order $order): ?string
    {
        return ($order->sales?->zoho_salesperson_id ?: null);
    }

    /**
     * Get Sales Order details from Zoho Books
     */
    public function getSalesOrder(string $salesorderId): ?array
    {
        $response = $this->client()->get("{$this->apiDomain}/books/v3/salesorders/{$salesorderId}");
        if ($response->successful()) {
            return $response->json('salesorder');
        }
        return null;
    }

    /**
     * Create Order -> Invoice -> Payment flow
     */
    public function createOrderToPaymentFlow(Order $order)
    {
        // Dikunci per order: job, tombol admin, dan sync Jubelio tidak boleh membuat dokumen dobel.
        return Cache::lock('zoho-order:' . $order->id, 300)->block(120, function () use ($order) {
            $order->refresh();
            $this->runOrderToPaymentFlow($order);
        });
    }

    /**
     * Metode bayar order → nama Payment Mode di Zoho Books (Settings > Payment Modes).
     */
    public static function paymentModeFor(?string $paymentMethod): string
    {
        $method = strtolower(trim((string) $paymentMethod));

        return match (true) {
            str_contains($method, 'qris') => 'QRIS',
            str_ends_with($method, '_va') => 'Virtual Account',
            str_starts_with($method, 'faspay') => 'FASPAY',
            in_array($method, ['manual_transfer', 'transfer', 'term_of_payment'], true) => 'Bank Transfer',
            in_array($method, ['cash', 'cod'], true) => 'Cash',
            default => 'Others',
        };
    }

    private function runOrderToPaymentFlow(Order $order): void
    {
        if (! static::isEnabled()) {
            Log::info('Zoho: sync dilewati karena integrasi Zoho dimatikan (ZOHO_ENABLED=false).', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
            ]);

            return;
        }

        if (! $order->shouldSyncToZoho()) {
            Log::info('Zoho: sync dilewati karena gudang pengirim ditandai ecom.', ['order_number' => $order->order_number]);

            return;
        }

        try {
            $order->loadMissing(['user', 'items.product', 'sourceWarehouse']);
            
            $customerId = $this->resolveCustomer($order->user);
            $locationId = $this->resolveLocationId($order->sourceWarehouse);
            
            // 1. Resolve or Create Sales Order
            $salesorderId = $order->zoho_salesorder_id;
            $zohoLineItems = [];

            $usesPpn = ($order->pakai_ppn || ($order->user && $order->user->usesPpn()));
            // Pembukuan Zoho tanpa pajak: order ber-PPN dikirim dengan harga sudah termasuk PPN (mis. 100.000 → 111.000),
            // tanpa tax_id. SO lama yang sudah memakai tax_id tetap diproses dengan cara lama (lihat pembuatan invoice).
            $taxId = null;
            $ppnMultiplier = $usesPpn ? self::PPN_MULTIPLIER : 1.0;

            // Harga per item, sama dengan payload QAD: rate = harga list (DPP katalog), diskon = % per baris.
            // Diskon lama di level order ikut dilebur ke tiap baris (lihat SalesLinePricing).
            $linePricing = [];
            $netDpp = 0.0;
            foreach ($order->items as $index => $item) {
                $pricing = SalesLinePricing::forItem($item, (float) $item->soldBaseUnitPrice());
                $linePricing[$index] = $pricing;
                $netDpp += round($pricing['net_price'] * $ppnMultiplier * (float) $item->quantity, 2);
            }

            $shippingCost = (float) ($order->shipping_cost ?? 0);
            $totalAmount = (float) $order->total_amount;
            $estimatedTotal = $netDpp + $shippingCost;
            $roundingAdjustment = round($totalAmount - $estimatedTotal, 2);

            $adjustmentPayload = [];
            if (abs($roundingAdjustment) > 0.001 && abs($roundingAdjustment) <= 5.0) {
                $adjustmentPayload = [
                    'adjustment' => $roundingAdjustment,
                    'adjustment_description' => 'Pembulatan',
                ];
            }

            $itemLevelDiscount = [
                'discount_type' => 'item_level',
                'is_discount_before_tax' => true,
            ];

            $salesAccountId = $this->resolveSalesAccountId();
            $soRecord = [];

            if (!$salesorderId) {
                $lineItems = [];
                foreach ($order->items->values() as $index => $item) {
                    $pricing = $linePricing[$index];
                    $lineItem = [
                        'item_id' => $this->resolveItem($item->product),
                        'quantity' => $item->quantity,
                        'rate' => self::inclusivePrice($pricing['list_price'], $ppnMultiplier),
                        'location_id' => $locationId,
                    ];
                    if ($pricing['discount_percent'] > 0) {
                        $lineItem['discount'] = $pricing['discount_percent'] . '%';
                    }
                    if ($taxId) {
                        $lineItem['tax_id'] = $taxId;
                    }
                    $lineItems[] = $lineItem;
                }

                $soData = array_merge([
                    'customer_id' => $customerId,
                    'branch_id' => $locationId,
                    'location_id' => $locationId,
                    'reference_number' => $order->order_number,
                    'date' => $order->created_at->format('Y-m-d'),
                    'line_items' => $lineItems,
                    'custom_fields' => [
                        ['api_name' => 'cf_source', 'value' => 'rasaconnect']
                    ],
                    'shipping_charge' => $order->shipping_cost ?? 0,
                ], $itemLevelDiscount, $adjustmentPayload);

                $salespersonId = $this->resolveSalespersonId($order);
                if ($salespersonId) {
                    $soData['salesperson_id'] = $salespersonId;
                }

                $soResponse = $this->client()->post("{$this->apiDomain}/books/v3/salesorders", $soData);

                if (!$soResponse->successful()) {
                    throw new \Exception('Failed to create Sales Order: ' . $soResponse->body());
                }

                $soRecord = $soResponse->json('salesorder') ?? [];
                $salesorderId = $soRecord['salesorder_id'] ?? null;
                $zohoLineItems = $soRecord['line_items'] ?? [];
                $order->update(['zoho_salesorder_id' => $salesorderId, 'zoho_salesorder_number' => $soRecord['salesorder_number'] ?? null]);

                // Open SO
                $this->openSalesOrder($salesorderId);
            } else {
                // If invoice is not created yet, retrieve SO line items
                if (!$order->zoho_invoice_id) {
                    $soRecord = $this->getSalesOrder($salesorderId) ?? [];
                    $zohoLineItems = $soRecord['line_items'] ?? [];
                    if (!empty($soRecord['branch_id'])) {
                        $locationId = (string) $soRecord['branch_id'];
                    }
                }
            }

            // 2. Resolve or Create Invoice
            $invoiceId = $order->zoho_invoice_id;
            $invoiceBalance = 0.0;

            if (!$invoiceId) {
                // SO lama (sebelum diskon per item) memakai harga net + diskon level dokumen: invoice mengikuti SO tsb.
                $soIsItemLevel = ($soRecord['discount_type'] ?? '') === 'item_level'
                    && count($zohoLineItems) === count($linePricing);

                // Invoice tertaut ke baris SO: Zoho melacak batch di Package (dibuat setelah payment), bukan di invoice.
                $invoiceLineItems = [];
                foreach (array_values($zohoLineItems) as $index => $zItem) {
                    // SO lama masih berpajak (tax_id ada): harga tetap sebelum PPN. SO baru: harga sudah termasuk PPN.
                    $lineMultiplier = empty($zItem['tax_id']) ? $ppnMultiplier : 1.0;
                    $invItem = [
                        'item_id' => $zItem['item_id'],
                        'salesorder_item_id' => $zItem['line_item_id'] ?? null,
                        'quantity' => $zItem['quantity'],
                        'rate' => $soIsItemLevel ? self::inclusivePrice($linePricing[$index]['list_price'], $lineMultiplier) : $zItem['rate'],
                        'location_id' => $zItem['location_id'] ?? $locationId,
                        'account_id' => $salesAccountId,
                    ];
                    if ($soIsItemLevel && $linePricing[$index]['discount_percent'] > 0) {
                        $invItem['discount'] = $linePricing[$index]['discount_percent'] . '%';
                    }
                    $appliedTaxId = !empty($zItem['tax_id']) ? $zItem['tax_id'] : $taxId;
                    if ($appliedTaxId) {
                        $invItem['tax_id'] = $appliedTaxId;
                    }
                    $invoiceLineItems[] = $invItem;
                }

                if ($soIsItemLevel) {
                    $invoiceTotals = array_merge($itemLevelDiscount, $adjustmentPayload);
                } else {
                    $invoiceTotals = [];
                    if ((float) ($soRecord['discount'] ?? 0) > 0) {
                        $invoiceTotals['discount'] = $soRecord['discount'];
                        $invoiceTotals['discount_type'] = 'entity_level';
                        $invoiceTotals['is_discount_before_tax'] = (bool) ($soRecord['is_discount_before_tax'] ?? true);
                    }
                    if (abs((float) ($soRecord['adjustment'] ?? 0)) > 0.001) {
                        $invoiceTotals['adjustment'] = (float) $soRecord['adjustment'];
                        $invoiceTotals['adjustment_description'] = $soRecord['adjustment_description'] ?? 'Pembulatan';
                    }
                }

                $invData = array_merge([
                    'customer_id' => $customerId,
                    'branch_id' => $locationId,
                    'location_id' => $locationId,
                    'reference_number' => $order->order_number,
                    'line_items' => $invoiceLineItems,
                    'shipping_charge' => $order->shipping_cost ?? 0,
                ], $invoiceTotals);

                if ($salespersonId = $this->resolveSalespersonId($order)) {
                    $invData['salesperson_id'] = $salespersonId;
                }

                $invResponse = $this->client()->post("{$this->apiDomain}/books/v3/invoices", $invData);

                if (!$invResponse->successful()) {
                    throw new \Exception('Failed to create Invoice: ' . $invResponse->body());
                }

                $invoiceId = $invResponse->json('invoice.invoice_id');
                $invoiceBalance = (float) $invResponse->json('invoice.balance');
                $order->update(['zoho_invoice_id' => $invoiceId, 'zoho_invoice_number' => $invResponse->json('invoice.invoice_number')]);

                // Mark Invoice as Sent
                $this->markInvoiceAsSent($invoiceId);
            } else {
                $invData = $this->getInvoice($invoiceId);
                $invoiceBalance = (float) ($invData['balance'] ?? $order->total_amount);
                if (!empty($invData['branch_id'])) {
                    $locationId = (string) $invData['branch_id'];
                }

                // Ensure invoice is marked as sent if it is still in draft
                if (($invData['status'] ?? '') === 'draft') {
                    $this->markInvoiceAsSent($invoiceId);
                }
            }

            // 3. Create Payment
            if (!$order->zoho_payment_id && $order->total_amount > 0 && $order->payment_status === 'paid') {
                $mode = self::paymentModeFor($order->payment_method);

                $paymentAmount = ($invoiceBalance > 0 && abs($invoiceBalance - (float) $order->total_amount) < 1.0)
                    ? $invoiceBalance
                    : (float) $order->total_amount;

                $payResponse = $this->client()->post("{$this->apiDomain}/books/v3/customerpayments", [
                    'customer_id' => $customerId,
                    'branch_id' => $locationId,
                    'location_id' => $locationId,
                    'payment_mode' => $mode,
                    'account_id' => config('services.zoho.payment_account_id'),
                    'amount' => $paymentAmount,
                    'date' => ($order->paid_at ?? $order->finance_approved_at ?? now())->format('Y-m-d'),
                    'invoices' => [
                        [
                            'invoice_id' => $invoiceId,
                            'amount_applied' => $paymentAmount,
                        ]
                    ],
                    'reference_number' => $order->order_number
                ]);

                if ($payResponse->successful()) {
                    $paymentId = $payResponse->json('payment.payment_id');
                    $order->update(['zoho_payment_id' => $paymentId, 'zoho_payment_number' => $payResponse->json('payment.payment_number')]);
                } else {
                    throw new \Exception('Failed to create Payment: ' . $payResponse->body());
                }
            }

            if ($salesorderId && empty($order->zoho_package_id)) {
                $soLines = $zohoLineItems ?: (($this->getSalesOrder((string) $salesorderId) ?? [])['line_items'] ?? []);
                $this->createPackageWithBatches($order, (string) $salesorderId, array_values($soLines), (string) $locationId);
            }

            Log::info("Successfully synced Order {$order->order_number} to Zoho (Branch: {$locationId}).");

            \App\Jobs\SyncOrderZohoStockJob::dispatch((string) $order->id);

        } catch (\Exception $e) {
            Log::error('Zoho Integration Error: ' . $e->getMessage(), [
                'order_id' => $order->id
            ]);
            throw $e;
        }
    }

    /**
     * Susun baris Package Zoho (so_line_item_id + batches) dari alokasi batch order. Null bila ada baris
     * yang batch-nya tidak bisa dipastikan (nomor batch tak ditemukan / jumlah tidak sama dengan qty).
     *
     * @param  iterable<\App\Models\OrderItem>  $orderItems
     * @param  array<int, array<string, mixed>>  $soLineItems  line_items Sales Order Zoho (urutan = urutan item order)
     * @return array<int, array<string, mixed>>|null
     */
    public function buildPackageLines(iterable $orderItems, array $soLineItems, string $locationId, bool $withInIds = false): ?array
    {
        $lines = [];
        foreach (array_values(is_array($orderItems) ? $orderItems : iterator_to_array($orderItems, false)) as $i => $item) {
            $so = $soLineItems[$i] ?? null;
            if (! $so || empty($so['line_item_id'])) {
                return null;
            }

            $allocated = is_array($item->allocated_batches) ? $item->allocated_batches : [];
            if (! $allocated) {
                return null;
            }

            $lookup = null;
            $batches = [];
            foreach ($allocated as $b) {
                $id = (string) ($b['zoho_batch_id'] ?? '');
                $inId = '';
                if ($id === '' || $withInIds) {
                    $lookup ??= collect($this->getItemBatchesAtLocation((string) $so['item_id'], $locationId))->keyBy('batch_number')->all();
                    $found = $lookup[(string) ($b['lot_serial'] ?? '')] ?? null;
                    $id = $id !== '' ? $id : (string) ($found['batch_id'] ?? '');
                    $inId = (string) ($found['batch_in_id'] ?? '');
                }
                if ($id === '' || ($withInIds && $inId === '')) {
                    return null;
                }
                $entry = ['batch_id' => $id, 'out_quantity' => (float) $b['qty']];
                if ($withInIds) {
                    $entry['batch_in_id'] = $inId;
                }
                $batches[] = $entry;
            }

            if (abs(array_sum(array_column($batches, 'out_quantity')) - (float) $so['quantity']) > 0.0001) {
                return null;
            }

            $lines[] = ['so_line_item_id' => (string) $so['line_item_id'], 'quantity' => (float) $so['quantity'], 'batches' => $batches];
        }

        return $lines ?: null;
    }

    /**
     * Buat Package di Zoho untuk Sales Order, berisi batch yang dipakai (batch dilacak di level paket).
     * Gagal di sini tidak menggagalkan sinkron order: hanya dicatat di log.
     *
     * @param  array<int, array<string, mixed>>  $soLineItems
     */
    private function createPackageWithBatches(Order $order, string $salesorderId, array $soLineItems, string $locationId): void
    {
        try {
            $order->loadMissing('items');
            $lines = $this->buildPackageLines($order->items, $soLineItems, $locationId);
            if (! $lines) {
                Log::warning('Zoho: package dilewati, batch order belum lengkap/cocok', ['order_number' => $order->order_number]);

                return;
            }

            // salesorder_id lewat withQueryParameters: query string di URL akan ditimpa opsi query client() (organization_id).
            $response = $this->client()->withQueryParameters(['salesorder_id' => $salesorderId])->post("{$this->apiDomain}/inventory/v1/packages", [
                'date' => now('Asia/Jakarta')->toDateString(),
                'line_items' => $lines,
                'notes' => 'Order '.$order->order_number,
            ]);

            if (! $response->successful()) {
                Log::error('Zoho: gagal membuat package', ['order_number' => $order->order_number, 'body' => $response->body()]);

                return;
            }

            $order->update(['zoho_package_id' => $response->json('package.package_id'), 'zoho_package_number' => $response->json('package.package_number')]);
            Log::info('Zoho: package dengan batch dibuat', ['order_number' => $order->order_number, 'package_id' => $order->zoho_package_id]);

            $this->createShipmentForPackage($order, $salesorderId, (string) $order->zoho_package_id);
        } catch (\Throwable $e) {
            Log::error('Zoho: error membuat package', ['order_number' => $order->order_number, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Buat Shipment Order untuk Package (paket menjadi "Shipped"). Gagal tidak menggagalkan sinkron order.
     */
    private function createShipmentForPackage(Order $order, string $salesorderId, string $packageId): void
    {
        if (! empty($order->zoho_shipment_id)) {
            return;
        }

        try {
            $response = $this->client()
                ->withQueryParameters(['salesorder_id' => $salesorderId, 'package_ids' => $packageId])
                ->post("{$this->apiDomain}/inventory/v1/shipmentorders", array_filter([
                    'date' => now('Asia/Jakarta')->toDateString(),
                    'delivery_method' => 'Pengiriman RasaConnect',
                    'tracking_number' => $order->tracking_number,
                    'notes' => 'Order '.$order->order_number,
                ], fn ($v) => $v !== null && $v !== ''));

            if (! $response->successful()) {
                Log::error('Zoho: gagal membuat shipment', ['order_number' => $order->order_number, 'body' => $response->body()]);

                return;
            }

            $order->update(['zoho_shipment_id' => $response->json('shipmentorder.shipment_id'), 'zoho_shipment_number' => $response->json('shipmentorder.shipment_number')]);
            Log::info('Zoho: shipment dibuat', ['order_number' => $order->order_number, 'shipment_id' => $order->zoho_shipment_id]);
        } catch (\Throwable $e) {
            Log::error('Zoho: error membuat shipment', ['order_number' => $order->order_number, 'error' => $e->getMessage()]);
        }
    }
}
