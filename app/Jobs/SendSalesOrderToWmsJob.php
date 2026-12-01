<?php

namespace App\Jobs;

use App\Exceptions\WmsBatchValidationException;
use App\Models\Order;
use App\Services\WmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SendSalesOrderToWmsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $timeout = 120;

    /** @var list<int> */
    public array $backoff = [30, 60, 120, 300, 600];

    public function __construct(public Order $order)
    {
    }

    public function handle(WmsService $wms): void
    {
        $order = $this->order->fresh(['items.product', 'user', 'sourceWarehouse']);
        if (! $order) {
            return;
        }

        if (! $order->shouldSyncToWms()) {
            Log::info('WMS Sync: dilewati, gudang pengirim ditandai ecom.', ['order_number' => $order->order_number]);

            return;
        }

        $this->order = $order;
        $order->loadMissing('items.product');

        $apiUrl = config('services.wms.api_url');
        $apiKey = config('services.wms.api_key');

        if (empty($apiUrl) || empty($apiKey)) {
            Log::warning('WMS API is not configured. Skipping Sales Order Sync.', ['order_number' => $order->order_number]);

            return;
        }

        // Selaraskan kode lokasi order dengan Kode Lokasi QAD warehouse terbaru.
        $location = $order->wmsLocationCode();
        if ($location && $location !== $order->source_qad_location_code) {
            Log::info('WMS Sync: kode lokasi order diperbarui mengikuti warehouse.', [
                'order_number' => $order->order_number,
                'from' => $order->source_qad_location_code,
                'to' => $location,
            ]);
            $order->source_qad_location_code = $location;
            $order->save();
        }

        try {
            $this->assertOrderedItemBatches($order, $wms);
        } catch (WmsBatchValidationException $e) {
            $this->markFailed($order, $e->getMessage());

            return;
        } catch (\Throwable $e) {
            $this->markFailed($order, $e->getMessage());

            throw $e;
        }

        $itemsPayload = [];

        foreach ($order->items as $item) {
            $productCodes = $item->product ? $item->product->getAllCodes() : [];
            $defaultCode = $item->product ? $item->product->code : '';

            $batchesByCode = [];

            if (! empty($item->allocated_batches) && is_array($item->allocated_batches)) {
                foreach ($item->allocated_batches as $batch) {
                    $code = $batch['item_code'] ?? $defaultCode;
                    if (!isset($batchesByCode[$code])) {
                        $batchesByCode[$code] = [];
                    }
                    $batchesByCode[$code][] = [
                        'batch_number' => $batch['lot_serial'] ?? '',
                        'location_code' => $order->source_qad_location_code ?? '',
                        'quantity' => (float) ($batch['qty'] ?? 0),
                    ];
                }
            }

            foreach ($batchesByCode as $code => $batchesPayload) {
                $totalBatchQty = array_sum(array_column($batchesPayload, 'quantity'));

                $itemsPayload[] = [
                    'item_code' => $code,
                    'quantity' => (float) $totalBatchQty,
                    'batches' => $batchesPayload,
                ];
            }
            
            // Check if there are no allocated batches (fallback)
            if (empty($batchesByCode)) {
                $itemsPayload[] = [
                    'item_code' => $defaultCode,
                    'quantity' => (float) $item->quantity,
                    'batches' => [],
                ];
            }
        }

        $payload = [
            'so_number' => $order->order_number,
            'items' => $itemsPayload,
        ];

        // is_update selalu dikirim: false bila order belum pernah dikirim ke WMS (wms_so_status null,
        // atau failure reason menunjukkan SO belum pernah masuk/dikirim ke WMS), true selain itu.
        $payload['is_update'] = self::shouldUseIsUpdate($order);

        try {
            $response = $this->postSalesOrder($apiUrl, $apiKey, $payload);

            if (($payload['is_update'] ?? false) === true && $this->indicatesNeverSent($response)) {
                Log::warning('WMS Sync: WMS menyatakan SO belum pernah dikirim, kirim ulang dengan is_update=false.', [
                    'order_number' => $order->order_number,
                ]);
                $payload['is_update'] = false;
                $response = $this->postSalesOrder($apiUrl, $apiKey, $payload);
            }

            if (isset($payload['is_update']) && $this->rejectsIsUpdate($response)) {
                Log::warning('WMS Sync: API WMS menolak is_update, kirim ulang tanpa field tersebut.', [
                    'order_number' => $order->order_number,
                ]);
                unset($payload['is_update']);
                $response = $this->postSalesOrder($apiUrl, $apiKey, $payload);
            }

            $order->wms_so_synced_at = now();

            if ($response->successful()) {
                $responseData = $response->json();
                $status = $responseData['data']['status'] ?? 'QUEUED';

                if ($response->status() === 200 && empty($responseData['data']['status'])) {
                    $status = 'SUCCESS';
                }

                $order->wms_so_status = $status;
                $order->wms_so_failure_reason = $responseData['data']['failure_reason'] ?? null;
                $order->save();

                Log::info('WMS Sync: Sales Order successfully sent.', [
                    'order_number' => $order->order_number,
                    'status' => $status,
                ]);

                // Jadwalkan pengecekan status akhir ke WMS 30 detik kemudian jika status masih QUEUED / antrean
                if (in_array(strtoupper((string) $status), ['QUEUED', 'UPDATE_QUEUED', 'PENDING'], true)) {
                    \App\Jobs\CheckWmsOrderStatusJob::dispatch($order)->delay(now()->addSeconds(30));
                    Log::info('WMS Sync: Dispatched CheckWmsOrderStatusJob with 30s delay.', [
                        'order_number' => $order->order_number,
                    ]);
                }

                // Jika pengiriman ke WMS langsung SUCCESS, kirimkan sales order ke Jubelio secara paralel jika memenuhi syarat
                if (strtoupper((string) $status) === 'SUCCESS' && $order->shouldSyncToJubelio() && \App\Support\SalesOrderSyncDispatcher::isJubelioEnabled() && empty($order->jubelio_salesorder_id)) {
                    \App\Jobs\SyncOrderToJubelio::dispatch($order);
                    Log::info('WMS Sync: Dispatched SyncOrderToJubelio in parallel after WMS success.', [
                        'order_number' => $order->order_number,
                    ]);
                }

                return;
            }

            $errorData = $response->json();
            $errorMessage = $errorData['message'] ?? $response->body();
            if (is_array($errorMessage)) {
                $errorMessage = implode(', ', $errorMessage);
            }

            $this->markFailed($order, (string) $errorMessage);

            Log::error('WMS Sync: Failed to send Sales Order.', [
                'order_number' => $order->order_number,
                'status_code' => $response->status(),
                'error' => $errorMessage,
                'payload' => $payload,
            ]);

            if ($response->serverError()) {
                throw new \RuntimeException('WMS sales-orders HTTP '.$response->status().': '.$errorMessage);
            }
        } catch (WmsBatchValidationException $e) {
            $this->markFailed($order, $e->getMessage());
        } catch (ConnectionException $e) {
            $this->markFailed($order, $e->getMessage());
            throw $e;
        } catch (\RuntimeException $e) {
            if (str_starts_with($e->getMessage(), 'WMS sales-orders HTTP')) {
                throw $e;
            }

            $this->markFailed($order, $e->getMessage());
            throw $e;
        } catch (\Exception $e) {
            $this->markFailed($order, $e->getMessage());

            Log::error('WMS Sync: Exception when sending Sales Order.', [
                'order_number' => $order->order_number,
                'exception' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    private function assertOrderedItemBatches(Order $order, WmsService $wms): void
    {
        $location = $order->wmsLocationCode();
        if (! $location) {
            throw new WmsBatchValidationException('Hub belum punya kode lokasi WMS/QAD.');
        }

        $itemCodes = [];
        foreach ($order->items as $item) {
            if ($item->product) {
                $itemCodes = array_merge($itemCodes, $item->product->getAllCodes());
            }
        }
        $itemCodes = array_values(array_unique(array_filter($itemCodes)));

        $grouped = $wms->batchesForItemCodes(
            $location,
            $itemCodes,
            $order->user?->shelfLifeMonths() ?? 0
        );

        foreach ($order->items as $item) {
            $productName = $item->product?->name ?: ($item->product?->code ?? '');
            $allocated = is_array($item->allocated_batches) ? $item->allocated_batches : [];

            if ($allocated === []) {
                throw new WmsBatchValidationException("Batch belum dipilih untuk {$productName}.");
            }

            $productCodes = $item->product ? $item->product->getAllCodes() : [];
            $available = $wms->batchesForProduct($grouped, $productCodes);
            $used = [];

            foreach ($allocated as $batch) {
                $lot = trim((string) ($batch['lot_serial'] ?? ''));
                $qty = (int) ($batch['qty'] ?? 0);
                if ($lot === '' || $qty < 1) {
                    throw new WmsBatchValidationException("Batch tidak valid untuk {$productName}.");
                }

                $found = null;
                foreach ($available as $row) {
                    if ((string) $row['lot_serial'] === $lot) {
                        $found = $row;
                        break;
                    }
                }

                if (! $found) {
                    throw new WmsBatchValidationException("Batch {$lot} tidak tersedia di WMS untuk {$productName}.");
                }

                $used[$lot] = ($used[$lot] ?? 0) + $qty;
                if ($used[$lot] > (int) $found['qty']) {
                    throw new WmsBatchValidationException(
                        "Qty {$productName} batch {$lot} melebihi stok WMS (".(int) $found['qty'].').'
                    );
                }
            }
        }
    }

    /**
     * Tentukan nilai flag is_update saat mengirim Sales Order ke WMS.
     * Bernilai false jika SO belum pernah dikirim atau WMS menyatakan SO belum pernah dikirim / belum bisa diverifikasi.
     */
    public static function shouldUseIsUpdate(Order $order): bool
    {
        if ($order->wms_so_status === null) {
            return false;
        }

        $reason = strtolower((string) $order->wms_so_failure_reason);

        if (str_contains($reason, 'belum pernah dikirim') || str_contains($reason, 'belum bisa diverifikasi')) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function postSalesOrder(string $apiUrl, string $apiKey, array $payload): \Illuminate\Http\Client\Response
    {
        return Http::withHeaders([
            'x-api-key' => $apiKey,
            'Accept' => 'application/json',
        ])->timeout(30)->post(rtrim($apiUrl, '/') . '/sales-orders', $payload);
    }

    private function indicatesNeverSent(\Illuminate\Http\Client\Response $response): bool
    {
        return ! $response->successful()
            && str_contains(strtolower($response->body()), 'belum pernah dikirim');
    }

    private function rejectsIsUpdate(\Illuminate\Http\Client\Response $response): bool
    {
        return $response->clientError()
            && str_contains(strtolower($response->body()), 'is_update should not exist');
    }

    private function markFailed(Order $order, string $message): void
    {
        $order->wms_so_status = 'FAILED';
        $order->wms_so_synced_at = now();
        $order->wms_so_failure_reason = substr($message, 0, 500);
        $order->save();
    }
}
