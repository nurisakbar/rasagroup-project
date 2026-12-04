<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\FaspayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FaspayWebhookController extends Controller
{
    public function handle(Request $request)
    {
        try {
            $data = $request->all();
            
            Log::info('Faspay Webhook Received - FULL DEBUG', [
                'headers' => $request->headers->all(),
                'payload' => $data,
                'auth_user' => $request->getUser()
            ]);

            // Basic Auth Validation for Legacy Faspay Webhook (supports RDI & MCR)
            $authUser = $request->getUser();
            $authPass = $request->getPassword();
            
            $companies = config('services.faspay.companies', []);
            $matchedCompany = null;

            foreach ($companies as $code => $cfg) {
                $expectedUser = $cfg['user_id'] ?? null;
                $expectedPass = $cfg['password'] ?? null;
                if (!empty($expectedUser) && $authUser === $expectedUser && $authPass === $expectedPass) {
                    $matchedCompany = $code;
                    break;
                }
            }

            // Fallback check against default/flat keys
            if (!$matchedCompany) {
                $defaultUser = config('services.faspay.user_id');
                $defaultPass = config('services.faspay.password');
                if ($authUser === $defaultUser && $authPass === $defaultPass) {
                    $matchedCompany = \App\Services\FaspayConfig::getDefaultCompany();
                }
            }

            if (!$matchedCompany) {
                Log::warning('Faspay Webhook Basic Auth Failed', [
                    'user' => $authUser
                ]);
                return response()->json(['error' => 'Unauthorized'], 401);
            }

            $companyConfig = \App\Services\FaspayConfig::getCompanyConfig($matchedCompany);
            $billNo = $data['bill_no'] ?? null;
            $paymentStatusCode = $data['payment_status_code'] ?? null;
            $signature = $data['signature'] ?? null;
            $trxId = $data['trx_id'] ?? '';
            $merchantId = $companyConfig['merchant_id'] ?? config('services.faspay.merchant_id');

            if (!$billNo || !$paymentStatusCode) {
                return $this->jsonResponse($trxId, $merchantId, $billNo, '01', 'Failed');
            }

            // Verify signature (using the matched company credentials)
            $faspayService = new FaspayService($matchedCompany);
            $expectedSignature = $faspayService->generateCallbackSignature($billNo, $paymentStatusCode);
            
            if ($signature && strtolower($signature) !== strtolower($expectedSignature)) {
                Log::warning('Faspay webhook signature verification failed', [
                    'company' => $matchedCompany,
                    'expected' => $expectedSignature,
                    'received' => $signature
                ]);
            }

            // Find order by faspay_bill_no, order_number, or virtual_account_no
            $order = Order::where('faspay_bill_no', $billNo)
                ->orWhere('order_number', $billNo)
                ->orWhere('virtual_account_no', $billNo)
                ->first();

            if (!$order) {
                // Check if this notification belongs to an External QRIS transaction
                $extTx = \App\Models\ExternalQrisTransaction::where('reference_no', $billNo)
                    ->orWhere('faspay_reference_no', $billNo)
                    ->first();

                if ($extTx) {
                    Log::info('Faspay Legacy Webhook: Matched External QRIS Transaction', [
                        'reference_no' => $extTx->reference_no,
                        'status_code' => $paymentStatusCode,
                    ]);

                    if ($paymentStatusCode == '2') {
                        $extTx->markAsPaid($data);
                        try {
                            app(\App\Services\ExternalQrisWebhookDispatcher::class)->dispatch($extTx, $data);
                        } catch (\Throwable $e) {
                            Log::error('Faspay Legacy Webhook: Failed to dispatch 3rd party webhook', ['error' => $e->getMessage()]);
                        }
                    }

                    return $this->jsonResponse($trxId, $merchantId, $billNo, '00', 'Success');
                }

                Log::warning('Faspay webhook: Order not found', [
                    'bill_no' => $billNo,
                ]);
                return $this->jsonResponse($trxId, $merchantId, $billNo, '01', 'Failed');
            }

            DB::beginTransaction();
            try {
                // Faspay payment_status_code: 2 = Payment Success, 0 = Unpaid, 3 = Payment Failed/Expired
                if ($paymentStatusCode == '2') {
                    if ($order->payment_status !== 'paid') {
                        $order->update([
                            'payment_status' => 'paid',
                            'paid_at' => now(),
                        ]);

                        if ($order->payment_method !== 'term_of_payment') {
                            \App\Jobs\SendSalesOrderToWmsJob::dispatch($order);
                        }

                        // 'cancelled' = dibayar setelah dibatalkan otomatis; aktifkan lagi tanpa cek stok/batch.
                        if (in_array($order->order_status, ['pending', 'cancelled'], true)) {
                            if ($order->order_status === 'cancelled') {
                                Log::warning('Faspay webhook: late payment on cancelled order, reactivating', ['order_id' => $order->id, 'order_number' => $order->order_number]);
                            }
                            $order->update(['order_status' => 'processing']);
                        }

                        if ($order->user) {
                            $order->user->notify(new \App\Notifications\Orders\OrderProcessingNotification($order));
                        }

                        $order->creditPoints();

                        Log::info('Faspay payment successful', [
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'amount' => $order->total_amount,
                        ]);
                        
                        \App\Jobs\SendWhatsAppNotification::dispatch($order, 'thank_you');
                        \App\Jobs\SendWhatsAppNotification::dispatch($order, 'warehouse_notification');
                        \App\Support\SalesOrderSyncDispatcher::dispatch($order);
                        \App\Jobs\SyncOrderToZohoJob::dispatch($order->id);
                    }
                } elseif (in_array($paymentStatusCode, ['3', '4', '5', '7', '8'])) { // Various failure/cancellation codes
                    if ($order->payment_status !== 'failed') {
                        $order->update([
                            'payment_status' => 'failed',
                        ]);
                        Log::info('Faspay payment failed or expired', [
                            'order_id' => $order->id,
                            'order_number' => $order->order_number,
                            'status_code' => $paymentStatusCode
                        ]);
                    }
                } else {
                    Log::info('Faspay webhook: Unhandled status or unpaid', [
                        'status_code' => $paymentStatusCode,
                        'order_id' => $order->id,
                    ]);
                }

                DB::commit();
                
                return $this->jsonResponse($trxId, $merchantId, $billNo, '00', 'Success');

            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Faspay webhook processing error', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                return $this->jsonResponse($trxId, $merchantId, $billNo, '01', 'Failed');
            }
        } catch (\Exception $e) {
            Log::error('Faspay webhook exception', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json(['error' => 'Internal server error'], 500);
        }
    }

    private function jsonResponse($trxId, $merchantId, $billNo, $code, $desc)
    {
        return response()->json([
            'response' => 'Payment Notification',
            'trx_id' => $trxId,
            'merchant_id' => $merchantId,
            'bill_no' => $billNo,
            'response_code' => $code,
            'response_desc' => $desc
        ], 200);
    }

    /**
     * Handle Return URL / Landing Page setelah pembayaran E-Wallet atau Debit di Faspay.
     */
    public function returnUrl(Request $request)
    {
        Log::info('Faspay Return URL / Landing Page Accessed', [
            'params' => $request->all(),
            'url' => $request->fullUrl(),
        ]);

        $billNo = $request->input('bill_no') 
               ?: $request->input('order_number') 
               ?: $request->input('order_id') 
               ?: $request->input('id_order') 
               ?: $request->input('bill_reff');

        $order = null;
        if ($billNo) {
            $order = Order::where('faspay_bill_no', $billNo)
                ->orWhere('order_number', $billNo)
                ->orWhere('virtual_account_no', $billNo)
                ->orWhere('id', $billNo)
                ->first();
        }

        if ($order) {
            $status = $request->input('status');
            $signature = $request->input('signature');

            if ($status === '2' && $signature && $order->payment_status !== 'paid') {
                $faspayService = new \App\Services\FaspayService($order->company);
                $expectedSignature = $faspayService->generateCallbackSignature($order->faspay_bill_no ?? $order->order_number, $status);
                
                if (strtolower($signature) === strtolower($expectedSignature)) {
                    $order->payment_status = 'paid';
                    $order->paid_at = now();
                    $order->order_status = 'processing';
                    $order->save();
                    
                    if ($order->user) {
                        $order->user->notify(new \App\Notifications\Orders\OrderProcessingNotification($order));
                    }
                    
                    Log::info('Order updated to paid via Faspay Return URL', ['order_id' => $order->id]);
                    
                    if ($order->payment_method !== 'term_of_payment') {
                        \App\Jobs\SendSalesOrderToWmsJob::dispatch($order);
                    }
                } else {
                    Log::warning('Faspay Return URL invalid signature', ['received' => $signature, 'expected' => $expectedSignature]);
                }
            }

            if (auth()->check()) {
                return redirect()->route('checkout.success', $order)
                    ->with('success', 'Pembayaran pesanan #' . $order->order_number . ' sedang diproses/telah berhasil.');
            }

            return redirect()->route('login')
                ->with('status', 'Pembayaran pesanan #' . $order->order_number . ' berhasil diterima. Silakan login untuk melihat status pesanan.');
        }

        if (auth()->check()) {
            return redirect()->route('buyer.orders.index')
                ->with('success', 'Pembayaran Anda sedang diproses oleh sistem. Silakan cek status pesanan di halaman ini.');
        }

        return redirect()->route('home');
    }
}
