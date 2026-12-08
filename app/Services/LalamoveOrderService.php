<?php

namespace App\Services;

use App\Models\Order;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Aturan pembatalan (sebelum match / setelah match <= 5 menit) dan sinkron detail order (POD per stop).
 */
class LalamoveOrderService
{
    public const CANCEL_WINDOW_MINUTES = 5;

    /** Status booking yang sudah tidak bisa dibatalkan. */
    private const FINAL_STATUSES = ['picked_up', 'completed', 'delivered', 'cancelled', 'canceled', 'rejected', 'expired'];

    public function __construct(private EkspedisiKuService $ekspedisiku)
    {
    }

    public static function isLalamove(Order $order): bool
    {
        return $order->expedition?->code === 'lalamove';
    }

    /**
     * Waktu driver ter-match: event ON_GOING / DRIVER_ASSIGNED pertama setelah ASSIGNING_DRIVER terakhir.
     * null jika belum ada driver (atau driver sempat menolak lalu kembali mencari).
     */
    public function matchedAt(Order $order): ?Carbon
    {
        $matched = null;

        foreach (($order->lalamove_tracking['events'] ?? []) as $event) {
            $status = strtoupper((string) ($event['status'] ?? ''));
            $type = strtoupper((string) ($event['event'] ?? ''));

            if ($status === 'ASSIGNING_DRIVER') {
                $matched = null;
            } elseif ($matched === null && ($status === 'ON_GOING' || $type === 'DRIVER_ASSIGNED' || $status === 'DRIVER_ASSIGNED')) {
                $matched = isset($event['at']) ? Carbon::parse($event['at']) : null;
            }
        }

        return $matched;
    }

    /**
     * @return array{allowed: bool, phase: string, reason: ?string, deadline: ?Carbon}
     */
    public function cancelState(Order $order): array
    {
        $shipmentId = $order->ekspedisiku_shipment_id ?: $order->tracking_number;
        $booking = strtolower((string) $order->ekspedisiku_booking_status);

        if (! self::isLalamove($order) || ! $shipmentId) {
            return ['allowed' => false, 'phase' => 'none', 'reason' => 'Order belum memiliki booking Lalamove.', 'deadline' => null];
        }

        if (in_array($booking, self::FINAL_STATUSES, true)) {
            $reason = in_array($booking, ['cancelled', 'canceled'], true)
                ? 'Order Lalamove sudah dibatalkan.'
                : 'Order Lalamove sudah '.str_replace('_', ' ', $booking).' dan tidak bisa dibatalkan.';

            return ['allowed' => false, 'phase' => 'closed', 'reason' => $reason, 'deadline' => null];
        }

        $matchedAt = $this->matchedAt($order);

        if ($matchedAt === null) {
            return ['allowed' => true, 'phase' => 'before_match', 'reason' => null, 'deadline' => null];
        }

        $deadline = $matchedAt->copy()->addMinutes(self::CANCEL_WINDOW_MINUTES);

        if (now()->greaterThan($deadline)) {
            return [
                'allowed' => false,
                'phase' => 'after_match_expired',
                'reason' => 'Driver sudah ter-match lebih dari '.self::CANCEL_WINDOW_MINUTES.' menit; pembatalan gratis sudah lewat.',
                'deadline' => $deadline,
            ];
        }

        return ['allowed' => true, 'phase' => 'after_match', 'reason' => null, 'deadline' => $deadline];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function cancel(Order $order): array
    {
        $state = $this->cancelState($order);

        if (! $state['allowed']) {
            return ['ok' => false, 'message' => (string) $state['reason']];
        }

        $shipmentId = (string) ($order->ekspedisiku_shipment_id ?: $order->tracking_number);
        $result = $this->ekspedisiku->cancelLalamoveOrder($shipmentId);

        if (! is_array($result) || ! ($result['success'] ?? false)) {
            $error = $this->errorMessage($result) ?? 'Gagal membatalkan order Lalamove.';
            Log::warning('LalamoveOrderService: cancel failed', ['order' => $order->order_number, 'error' => $error]);

            $this->appendEvent($order, 'CANCEL_FAILED', null, ['error' => $error]);

            return ['ok' => false, 'message' => $error];
        }

        // Status final akan dikonfirmasi webhook CANCELED; tandai dulu agar tombol tidak bisa ditekan dua kali.
        $order->update([
            'ekspedisiku_booking_status' => 'cancelled',
            'ekspedisiku_booking_last_error' => 'Dibatalkan dari sistem ('.$state['phase'].')',
        ]);
        $this->appendEvent($order, 'CANCEL_REQUESTED', 'CANCELED', ['phase' => $state['phase']]);

        return ['ok' => true, 'message' => 'Order Lalamove berhasil dibatalkan.'];
    }

    /**
     * Ambil detail order dari Lalamove dan simpan status per stop + bukti pengiriman (POD).
     */
    public function syncDetails(Order $order): bool
    {
        $shipmentId = (string) ($order->ekspedisiku_shipment_id ?: $order->tracking_number);
        if ($shipmentId === '') {
            return false;
        }

        $result = $this->ekspedisiku->getLalamoveOrder($shipmentId);
        if (! is_array($result) || ! ($result['success'] ?? false) || ! is_array($result['data'] ?? null)) {
            return false;
        }

        $data = $result['data'];
        $tracking = is_array($order->lalamove_tracking) ? $order->lalamove_tracking : [];

        $tracking['stops'] = collect($data['stops'] ?? [])->filter(fn ($stop) => is_array($stop))->map(fn ($stop, $i) => array_filter([
            'stop_id' => $stop['stopId'] ?? null,
            'sequence' => $i,
            'name' => $stop['name'] ?? null,
            'address' => $stop['address'] ?? null,
            'status' => $stop['POD']['status'] ?? null,
            'delivered_at' => $stop['POD']['deliveredAt'] ?? null,
            'pod_image' => $stop['POD']['image'] ?? null,
        ], fn ($v) => $v !== null && $v !== ''))->values()->all();

        if (! empty($data['priceBreakdown']) && is_array($data['priceBreakdown'])) {
            $tracking['price_breakdown'] = $data['priceBreakdown'];
        }
        if (! empty($data['shareLink'])) {
            $tracking['share_link'] = $data['shareLink'];
        }
        $tracking['details_synced_at'] = now()->toIso8601String();
        $tracking['lalamove_status'] = $data['status'] ?? null;

        $order->update(['lalamove_tracking' => $tracking]);

        return true;
    }

    private function appendEvent(Order $order, string $type, ?string $status, array $extra = []): void
    {
        $tracking = is_array($order->lalamove_tracking) ? $order->lalamove_tracking : [];
        $tracking['events'] = array_slice(array_merge($tracking['events'] ?? [], [array_merge([
            'event' => $type,
            'status' => $status,
            'order_id' => $order->ekspedisiku_shipment_id ?: $order->tracking_number,
            'at' => now()->toIso8601String(),
        ], $extra)]), -50);

        $order->update(['lalamove_tracking' => $tracking]);
    }

    private function errorMessage(mixed $result): ?string
    {
        if (! is_array($result)) {
            return null;
        }

        $lalamoveErrors = data_get($result, 'error.lalamove.errors');
        if (is_array($lalamoveErrors) && isset($lalamoveErrors[0]['message'])) {
            return trim(($lalamoveErrors[0]['id'] ?? '').': '.$lalamoveErrors[0]['message'], ': ');
        }

        return $result['message'] ?? null;
    }
}
