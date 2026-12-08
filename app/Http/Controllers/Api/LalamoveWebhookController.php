<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\CreateShipmentBooking;
use App\Jobs\FetchLalamoveOrderDetails;
use App\Models\Order;
use App\Notifications\Orders\OrderShippedNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class LalamoveWebhookController extends Controller
{
    private const MAX_EVENT_HISTORY = 50;

    /**
     * Lalamove dashboard URL check (GET).
     */
    public function verify(): JsonResponse
    {
        return response()->json(['success' => true]);
    }

    /**
     * Receive Lalamove events (ORDER_STATUS_CHANGED, DRIVER_ASSIGNED, ORDER_AMOUNT_CHANGED,
     * ORDER_REPLACED, ORDER_EDITED, WALLET_BALANCE_CHANGED) and update the matching Rasa order.
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        $eventType = strtoupper((string) $request->input('eventType', ''));

        Log::info('Lalamove webhook received', [
            'event' => $eventType,
            'payload' => $payload,
        ]);

        // Ping/verifikasi URL dari dashboard Lalamove.
        if ($request->has('data.url')) {
            return response()->json(['success' => true]);
        }

        if (! $this->signatureValid($request)) {
            Log::warning('Lalamove webhook rejected: invalid signature', ['event' => $eventType]);

            return response()->json(['success' => false, 'message' => 'Invalid signature'], 401);
        }

        // Event yang sama bisa dikirim ulang oleh Lalamove: abaikan duplikat.
        // eventId dipakai bersama oleh beberapa jenis event (mis. ORDER_STATUS_CHANGED & DRIVER_ASSIGNED),
        // jadi kunci dedup harus memuat eventType (+ status) agar event driver tidak ikut terbuang.
        $eventId = $request->input('eventId');
        if (is_string($eventId) && $eventId !== '') {
            $dedupKey = 'lalamove_event:'.$eventId.':'.$eventType.':'.(string) $request->input('data.order.status', '');
            if (! Cache::add($dedupKey, true, now()->addDay())) {
                return response()->json(['success' => true]);
            }
        }

        // Saldo wallet tidak terkait order.
        if ($eventType === 'WALLET_BALANCE_CHANGED') {
            return response()->json(['success' => true]);
        }

        $lalamoveOrderId = $request->input('data.order.orderId')
            ?? $request->input('data.orderId')
            ?? $request->input('orderId');

        if (! is_string($lalamoveOrderId) || $lalamoveOrderId === '') {
            Log::warning('Lalamove webhook missing order id', ['payload' => $payload]);

            return response()->json(['success' => true]);
        }

        // Cancel & clone / order edit (return trip): order baru menggantikan order lama.
        $previousOrderId = $request->input('data.order.previousOrderId') ?? $request->input('data.previousOrderId');

        $order = $this->findOrder($lalamoveOrderId, is_string($previousOrderId) ? $previousOrderId : null);

        if (! $order) {
            Log::warning('Lalamove webhook order not found', [
                'lalamove_order_id' => $lalamoveOrderId,
                'previous_order_id' => $previousOrderId,
            ]);

            return response()->json(['success' => true]);
        }

        $status = $request->input('data.order.status')
            ?? $request->input('data.status')
            ?? ($eventType === 'DRIVER_ASSIGNED' ? 'DRIVER_ASSIGNED' : null);

        $this->applyEvent($order, $eventType, $status === null ? '' : (string) $status, $lalamoveOrderId, $request);

        return response()->json(['success' => true]);
    }

    /**
     * Tanda tangan webhook Lalamove v3: HMAC-SHA256(secret, "{timestamp}\r\nPOST\r\n{path}\r\n\r\n{json(data)}").
     * Hanya diberlakukan jika LALAMOVE_WEBHOOK_VERIFY=true.
     */
    protected function signatureValid(Request $request): bool
    {
        if (! config('services.lalamove.webhook_verify')) {
            return true;
        }

        $secret = (string) config('services.lalamove.api_secret');
        $timestamp = (string) $request->input('timestamp', '');
        $signature = (string) $request->input('signature', '');

        if ($secret === '' || $timestamp === '' || $signature === '') {
            return false;
        }

        // Pakai body mentah: middleware Laravel mengubah "" menjadi null sehingga re-encode $request->input('data')
        // tidak identik dengan yang ditandatangani Lalamove.
        $rawPayload = json_decode($request->getContent());
        if (! is_object($rawPayload) || ! property_exists($rawPayload, 'data')) {
            return false;
        }
        $body = json_encode($rawPayload->data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $raw = $timestamp."\r\nPOST\r\n/".ltrim($request->path(), '/')."\r\n\r\n".$body;
        $expected = hash_hmac('sha256', $raw, $secret);

        return hash_equals($expected, strtolower($signature));
    }

    protected function findOrder(string $lalamoveOrderId, ?string $previousOrderId): ?Order
    {
        $ids = array_values(array_filter([$lalamoveOrderId, $previousOrderId]));

        return Order::query()
            ->whereIn('tracking_number', $ids)
            ->orWhereIn('ekspedisiku_shipment_id', $ids)
            ->first();
    }

    protected function applyEvent(Order $order, string $eventType, string $status, string $lalamoveOrderId, Request $request): void
    {
        $normalized = strtoupper(str_replace([' ', '-'], '_', trim($status)));
        $oldStatus = $order->order_status;
        $tracking = is_array($order->lalamove_tracking) ? $order->lalamove_tracking : [];

        $updates = [
            'ekspedisiku_booking_last_error' => null,
        ];

        // Return trip / cancel & clone: pindahkan order ke order id Lalamove yang baru, simpan riwayatnya.
        if ($order->tracking_number !== $lalamoveOrderId || $order->ekspedisiku_shipment_id !== $lalamoveOrderId) {
            $tracking['order_id_history'] = array_values(array_unique(array_filter(array_merge(
                $tracking['order_id_history'] ?? [],
                [$order->tracking_number, $order->ekspedisiku_shipment_id]
            ))));
            $updates['tracking_number'] = $lalamoveOrderId;
            $updates['ekspedisiku_shipment_id'] = $lalamoveOrderId;
        }

        // Driver (DRIVER_ASSIGNED / ORDER_STATUS_CHANGED yang membawa data driver).
        $driver = $request->input('data.driver');
        if (is_array($driver) && $driver !== []) {
            $tracking['driver'] = array_filter([
                'name' => $driver['name'] ?? null,
                'phone' => $driver['phone'] ?? null,
                'plate_number' => $driver['plateNumber'] ?? null,
                'photo' => $driver['photo'] ?? null,
                'driver_id' => $driver['driverId'] ?? null,
            ], fn ($v) => $v !== null && $v !== '');
        }

        // Status per stop & bukti pengiriman (POD).
        $stops = $request->input('data.order.stops') ?? $request->input('data.stops');
        if (is_array($stops)) {
            $tracking['stops'] = collect($stops)->filter(fn ($stop) => is_array($stop))->map(fn ($stop) => array_filter([
                'stop_id' => $stop['stopId'] ?? null,
                'name' => $stop['name'] ?? null,
                'address' => $stop['address'] ?? null,
                'status' => $stop['POD']['status'] ?? $stop['status'] ?? null,
                'delivered_at' => $stop['POD']['deliveredAt'] ?? null,
                'pod_image' => $stop['POD']['image'] ?? null,
            ], fn ($v) => $v !== null && $v !== ''))->values()->all();
        }

        // Perubahan biaya (ORDER_AMOUNT_CHANGED).
        $price = $request->input('data.order.priceBreakdown') ?? $request->input('data.priceBreakdown');
        if (is_array($price)) {
            $tracking['price_breakdown'] = $price;
        }

        $tracking['events'] = array_slice(array_merge($tracking['events'] ?? [], [[
            'event' => $eventType,
            'status' => $normalized ?: null,
            'order_id' => $lalamoveOrderId,
            'at' => now()->toIso8601String(),
        ]]), -self::MAX_EVENT_HISTORY);

        if ($normalized !== '') {
            $updates['ekspedisiku_booking_status'] = strtolower($normalized);
        }

        // ASSIGNING_DRIVER / ON_GOING / DRIVER_ASSIGNED: driver belum mengambil barang, jangan tandai shipped.
        // Hanya PICKED_UP yang berarti barang sudah di tangan driver.
        if ($normalized === 'PICKED_UP') {
            if (! in_array($oldStatus, ['shipped', 'delivered', 'completed', 'cancelled'], true)) {
                $updates['order_status'] = 'shipped';
            }
            if (! $order->shipped_at || $oldStatus !== 'shipped') {
                $updates['shipped_at'] = now();
            }
        }

        if (in_array($normalized, ['COMPLETED', 'DELIVERED'], true)) {
            if (! in_array($oldStatus, ['delivered', 'completed', 'cancelled'], true)) {
                $updates['order_status'] = 'delivered';
            }
            if (! $order->shipped_at) {
                $updates['shipped_at'] = now();
            }
            if (! $order->received_at) {
                $updates['received_at'] = now();
            }
        }

        $rebook = false;

        if (in_array($normalized, ['CANCELED', 'CANCELLED'], true)) {
            $updates['ekspedisiku_booking_status'] = 'cancelled';
            $updates['ekspedisiku_booking_last_error'] = 'Lalamove '.$normalized;
        }

        // Driver menolak / order kedaluwarsa tanpa driver: butuh tindakan (booking ulang).
        if (in_array($normalized, ['REJECTED', 'EXPIRED'], true)) {
            $updates['ekspedisiku_booking_status'] = 'failed';
            $updates['ekspedisiku_booking_last_error'] = 'Lalamove '.$normalized;
            $rebook = $this->shouldRebook($order);
            $tracking['last_failure'] = ['status' => $normalized, 'at' => now()->toIso8601String(), 'auto_rebook' => $rebook];
        }

        $updates['lalamove_tracking'] = $tracking;
        $order->update($updates);

        // POD / status per stop tidak ada di payload webhook; ambil dari detail order Lalamove.
        if (in_array($normalized, ['PICKED_UP', 'COMPLETED', 'DELIVERED'], true)) {
            FetchLalamoveOrderDetails::dispatch($order)->delay(now()->addSeconds(5));
        }

        if ($rebook) {
            // Order id lama sudah tidak berlaku; kosongkan agar booking baru memakai referensi baru (-B02, -B03, ...).
            $order->update(['tracking_number' => null, 'ekspedisiku_shipment_id' => null]);
            CreateShipmentBooking::dispatch($order->fresh());
        }

        if (
            $order->user
            && $oldStatus !== 'shipped'
            && $order->order_status === 'shipped'
        ) {
            $order->user->notify(new OrderShippedNotification($order));
        }

        Log::info('Lalamove webhook processed', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'lalamove_order_id' => $lalamoveOrderId,
            'event' => $eventType,
            'lalamove_status' => $normalized,
            'order_status' => $order->order_status,
            'auto_rebook' => $rebook,
        ]);

        if (in_array($normalized, ['REJECTED', 'EXPIRED'], true) && ! $rebook) {
            Log::warning('Lalamove: butuh tindakan manual (booking ulang)', [
                'order_number' => $order->order_number,
                'status' => $normalized,
            ]);
        }
    }

    protected function shouldRebook(Order $order): bool
    {
        if (! config('services.lalamove.auto_rebook')) {
            return false;
        }

        if (in_array($order->order_status, ['delivered', 'completed', 'cancelled'], true)) {
            return false;
        }

        return (int) ($order->ekspedisiku_booking_attempt ?? 0) < max(1, (int) config('services.lalamove.max_rebook', 3));
    }
}
