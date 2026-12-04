<?php

namespace App\Jobs;

use App\Models\Order;
use App\Services\LalamoveOrderService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Ambil POD / status per stop dari Lalamove setelah event PICKED_UP atau COMPLETED
 * (data ini tidak dikirim di payload webhook).
 */
class FetchLalamoveOrderDetails implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function backoff(): array
    {
        return [15, 60];
    }

    public function __construct(public Order $order)
    {
    }

    public function handle(LalamoveOrderService $service): void
    {
        if (! $service->syncDetails($this->order->fresh())) {
            Log::warning('FetchLalamoveOrderDetails: gagal mengambil detail order', ['order' => $this->order->order_number]);
            $this->release(30);
        }
    }
}
