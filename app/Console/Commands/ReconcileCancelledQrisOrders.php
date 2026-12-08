<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Services\FaspaySnapService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class ReconcileCancelledQrisOrders extends Command
{
    protected $signature = 'orders:reconcile-cancelled-qris {--hours=48 : Rentang order dibatalkan yang dicek} {--limit=100} {--dry-run}';

    protected $description = 'Cek ke Faspay order QRIS yang dibatalkan otomatis; jika ternyata sudah dibayar, aktifkan lagi (stok/batch diabaikan).';

    public function handle(): int
    {
        $orders = Order::where('order_status', 'cancelled')
            ->where('payment_status', 'failed')
            ->where('payment_method', 'faspay_qris')
            ->where('updated_at', '>=', Carbon::now()->subHours((int) $this->option('hours')))
            ->orderBy('updated_at')
            ->limit((int) $this->option('limit'))
            ->get();

        $revived = 0;

        foreach ($orders as $order) {
            try {
                $res = (new FaspaySnapService($order->company ?: null))->queryQris($order->order_number);

                if (! $res || ($res['latestTransactionStatus'] ?? null) !== '00') {
                    continue;
                }

                $paid = (float) ($res['amount']['value'] ?? 0);
                if ($paid > 0 && abs($paid - (float) $order->total_amount) > 1.0) {
                    Log::error('Reconcile QRIS: nominal tidak sama, dilewati', ['order' => $order->order_number, 'paid' => $paid, 'expected' => $order->total_amount]);
                    continue;
                }

                $this->info("Dibayar di Faspay: {$order->order_number} ({$res['paidTime']})");
                if ($this->option('dry-run')) {
                    continue;
                }

                Log::warning('Reconcile QRIS: late payment on cancelled order, reactivating', ['order_id' => $order->id, 'order_number' => $order->order_number, 'paid_time' => $res['paidTime'] ?? null]);

                $order->payment_status = 'paid';
                $order->paid_at = ! empty($res['paidTime']) ? Carbon::parse($res['paidTime'], 'Asia/Jakarta') : now();
                $order->order_status = 'processing';
                $order->save();

                $this->afterPaid($order);
                $revived++;
            } catch (\Throwable $e) {
                Log::error('Reconcile QRIS: gagal', ['order' => $order->order_number, 'error' => $e->getMessage()]);
            }
        }

        $this->info("Dicek {$orders->count()} order, diaktifkan lagi {$revived}.");

        return self::SUCCESS;
    }

    private function afterPaid(Order $order): void
    {
        foreach ([
            fn () => \App\Support\SalesOrderSyncDispatcher::dispatch($order),
            fn () => \App\Jobs\SendSalesOrderToWmsJob::dispatch($order),
            fn () => \App\Jobs\SendWhatsAppNotification::dispatch($order, 'thank_you'),
            fn () => \App\Jobs\SendWhatsAppNotification::dispatch($order, 'warehouse_notification'),
            fn () => $order->user?->notify(new \App\Notifications\Orders\OrderProcessingNotification($order)),
        ] as $step) {
            try {
                $step();
            } catch (\Throwable $e) {
                Log::error('Reconcile QRIS: langkah lanjutan gagal', ['order' => $order->order_number, 'error' => $e->getMessage()]);
            }
        }
    }
}
