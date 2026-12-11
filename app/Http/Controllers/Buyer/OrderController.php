<?php

namespace App\Http\Controllers\Buyer;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Notifications\Orders\OrderCompletedNotification;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');

        $counts = Order::where('user_id', Auth::id())
            ->selectRaw('order_status, count(*) as count')
            ->groupBy('order_status')
            ->pluck('count', 'order_status')
            ->all();

        $totalCount = array_sum($counts);

        $query = Order::with(['items.product'])
            ->where('user_id', Auth::id());

        if (in_array($status, ['pending', 'processing', 'shipped', 'delivered', 'cancelled'], true)) {
            $query->where('order_status', $status);
        }

        $orders = $query->latest()->paginate(5)->withQueryString();

        if ($request->ajax()) {
            return response()->json([
                'html' => view('buyer.orders.partials.list', compact('orders'))->render(),
                'total_count' => $totalCount,
                'counts' => $counts
            ]);
        }

        return view('buyer.orders.index', compact('orders', 'status', 'counts', 'totalCount'));
    }

    public function show(Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        $order->load(['items.product', 'sourceWarehouse.province', 'sourceWarehouse.regency', 'expedition', 'sales']);
        return view('buyer.orders.show', compact('order'));
    }
    
    public function downloadInvoice(Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        return response(\App\Support\OrderInvoicePdf::render($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="' . \App\Support\OrderInvoicePdf::filename($order) . '"',
        ]);
    }

    public function trackOrder(Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }
        
        if (!$order->tracking_number || !$order->expedition) {
            return response()->json(['success' => false, 'message' => 'Resi atau ekspedisi belum tersedia'], 400);
        }

        $code = strtolower($order->expedition->code);
        Log::info('Buyer OrderController: trackOrder requested', [
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'courier' => $code,
            'tracking_number' => $order->tracking_number,
        ]);

        $ekspedisiku = app(\App\Services\EkspedisiKuService::class);
        $result = $ekspedisiku->track($order->tracking_number, $code);

        if ($result && isset($result['success']) && $result['success']) {
            return response()->json(['success' => true, 'data' => $result['data'] ?? $result]);
        }

        // Check for specific error message
        $errorMessage = 'Gagal melacak resi';
        if (isset($result['meta']['message'])) {
            $errorMessage .= ': ' . $result['meta']['message'];
        } elseif (isset($result['status']['description'])) {
            $errorMessage .= ': ' . $result['status']['description'];
        } elseif (isset($result['message'])) {
            $errorMessage .= ': ' . $result['message'];
        }

        return response()->json(['success' => false, 'message' => $errorMessage], 400);
    }
    public function changePaymentMethod(Request $request, Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        if ($order->payment_status !== 'pending') {
            return redirect()->back()->with('error', 'Hanya pesanan pending yang bisa diganti metode pembayarannya.');
        }

        // Subdist milik distributor hanya boleh membayar dengan transfer ke rekening distributor.
        if ($order->isDistributorTransfer() && $order->user?->isSubdist()) {
            return redirect()->back()->with('error', 'Pesanan ini dibayar dengan transfer ke rekening distributor.');
        }

        if ($order->isPaymentExpired()) {
            return redirect()->back()->with('error', 'Waktu pembayaran untuk pesanan ini telah habis (30 menit). Anda tidak dapat lagi mengubah metode pembayaran atau melakukan pembayaran.');
        }

        $request->validate([
            'payment_method' => 'required|string'
        ]);

        if (! \App\Services\FaspayConfig::isChannelAvailable((string) $request->payment_method, $order->company ?: \App\Services\FaspayConfig::getDefaultCompany())) {
            return back()->with('error', 'Bank Virtual Account ini belum tersedia untuk pesanan ini. Silakan pilih metode pembayaran lain.');
        }

        $activeGateway = config('services.active_payment_gateway');
        $user = $order->user;
        $total = $order->total_amount;

        try {
            \DB::beginTransaction();

            // Clear old payment URLs if any
            $order->faspay_redirect_url = null;
            $order->faspay_bill_no = null;
            $order->virtual_account_no = null;

            if (str_starts_with($request->payment_method, 'faspay_')) {
                $orderCompany = $order->company ?: \App\Services\FaspayConfig::getDefaultCompany();

                if ($request->payment_method === 'faspay_qris') {
                    $snapService = new \App\Services\FaspaySnapService($orderCompany);
                    $qrisData = $snapService->generateQris($order, $total);
                    if ($qrisData && (isset($qrisData['qrUrl']) || isset($qrisData['additionalInfo']['qrImageUrl']) || isset($qrisData['qrDirectImageUrl']))) {
                        $rawUrl = $qrisData['qrUrl'] ?? $qrisData['additionalInfo']['qrImageUrl'] ?? null;
                        $directImg = $qrisData['qrDirectImageUrl'] ?? null;
                        if (!$directImg && $rawUrl) {
                            $parts = parse_url($rawUrl);
                            if (!empty($parts['query'])) {
                                parse_str($parts['query'], $query);
                                if (!empty($query['merchant_id']) && !empty($query['trx_id'])) {
                                    $directImg = "https://web.faspay.co.id/__assets/qr/linkaja/{$query['merchant_id']}-{$query['trx_id']}.png";
                                }
                            }
                        }
                        $order->virtual_account_no = $directImg ?: $rawUrl;
                        $order->faspay_redirect_url = $rawUrl;
                        $order->payment_method = 'faspay_qris';
                    } else {
                        throw new \Exception('Failed to generate Faspay QRIS');
                    }
                } else {
                    $prefix = \App\Services\FaspayConfig::getVaPrefix($request->payment_method, $orderCompany);
                    $targetLength = 16;
                    $prefixLength = strlen($prefix);
                    $freeDigitsLength = $targetLength - $prefixLength;
                    
                    $numericOrder = preg_replace('/[^0-9]/', '', $order->order_number);
                    if (strlen($numericOrder) > $freeDigitsLength) {
                        $freeDigits = substr($numericOrder, -$freeDigitsLength);
                    } else {
                        $freeDigits = str_pad($numericOrder, $freeDigitsLength, '0', STR_PAD_LEFT);
                    }
                    
                    $order->virtual_account_no = $prefix . $freeDigits;
                    $order->payment_method = $request->payment_method;
                }
            } else {
                $order->payment_method = $request->payment_method;
            }

            $order->save();
            \DB::commit();

            return redirect()->route('checkout.success', $order)->with('success', 'Metode pembayaran berhasil diubah.');
        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::error('Change Payment Method Error', ['error' => $e->getMessage(), 'order_id' => $order->id]);
            return redirect()->back()->with('error', 'Gagal mengubah metode pembayaran: ' . $e->getMessage());
        }
    }

    public function confirmPaymentForm(Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        if ($order->payment_status === 'paid') {
            return redirect()->route('buyer.orders.show', $order)->with('info', 'Pesanan ini sudah dibayar.');
        }

        if ($order->isPaymentExpired()) {
            return redirect()->route('buyer.orders.show', $order)->with('error', 'Waktu pembayaran untuk pesanan ini telah habis (30 menit).');
        }

        // Order yang dibayar ke distributor: pembeli memilih rekening tujuan transfer.
        $destinationAccounts = $order->isPaidToDistributor()
            ? \App\Models\DistributorBankAccount::where('distributor_id', $order->payment_distributor_id)->where('is_active', true)
                // Rekening sudah dipilih saat checkout: hanya itu yang ditampilkan.
                ->when($order->payment_destination_account_id, fn ($q, $id) => $q->whereKey($id))
                ->orderBy('bank_name')->get()
            : collect();

        return view('buyer.orders.confirm-payment', compact('order', 'destinationAccounts'));
    }

    public function storePaymentConfirmation(Request $request, Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        if ($order->isPaymentExpired()) {
            return redirect()->route('buyer.orders.show', $order)->with('error', 'Waktu pembayaran untuk pesanan ini telah habis (30 menit).');
        }

        $destination = null;
        if ($order->isPaidToDistributor()) {
            $request->validate([
                'destination_account_id' => ['required', 'string'],
            ], [
                'destination_account_id.required' => 'Pilih rekening tujuan yang Anda transfer.',
            ]);
            $destination = \App\Models\DistributorBankAccount::where('distributor_id', $order->payment_distributor_id)
                ->where('is_active', true)
                ->when($order->payment_destination_account_id, fn ($q, $id) => $q->whereKey($id))
                ->whereKey($request->destination_account_id)
                ->first();
            if (! $destination) {
                return back()->withInput()->withErrors(['destination_account_id' => 'Rekening tujuan tidak valid.']);
            }
        }

        $request->validate([
            'payment_proof' => 'required|image|max:2048',
            'payment_submit_note' => 'nullable|string|max:1000',
        ]);

        try {
            if ($request->hasFile('payment_proof')) {
                $path = $request->file('payment_proof')->store('payment_proofs', 'public');
                $order->update([
                    'payment_proof' => $path,
                    'payment_submit_note' => $request->payment_submit_note,
                    'payment_submitted_at' => now(),
                    'payment_destination_account' => $destination?->label(),
                ]);

                if ($email = \App\Models\Setting::get('payment_confirmation_email')) {
                    try {
                        \Illuminate\Support\Facades\Notification::route('mail', $email)
                            ->notify(new \App\Notifications\Orders\PaymentConfirmationSubmittedNotification($order));
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed sending payment confirmation email: ' . $e->getMessage());
                    }
                }
            }

            return redirect()->route('buyer.orders.show', $order)->with('success', 'Konfirmasi pembayaran berhasil dikirim. Tunggu verifikasi dari pusat.');
        } catch (\Exception $e) {
            return back()->with('error', 'Gagal memproses konfirmasi: ' . $e->getMessage());
        }
    }

    public function storeReview(Request $request, Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        if ($order->order_status !== 'completed') {
            return redirect()->route('buyer.orders.show', $order)->with('error', 'Ulasan hanya bisa diberikan setelah pesanan selesai.');
        }

        $data = $request->validate([
            'product_id' => ['required', 'string'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ], [
            'rating.required' => 'Pilih jumlah bintang terlebih dahulu.',
        ]);

        abort_unless($order->items()->where('product_id', $data['product_id'])->exists(), 404);

        \App\Models\ProductReview::updateOrCreate(
            ['order_id' => $order->id, 'product_id' => $data['product_id']],
            ['user_id' => Auth::id(), 'rating' => (int) $data['rating'], 'comment' => $data['comment'] ?? null]
        );

        return redirect()->route('buyer.orders.show', $order)->with('success', 'Terima kasih, ulasan Anda sudah tersimpan.');
    }

    public function confirmReceipt(Order $order)
    {
        if ($order->user_id !== Auth::id()) {
            abort(403);
        }

        if (!$order->canConfirmReceipt()) {
            return redirect()->route('buyer.orders.show', $order)->with('error', 'Pesanan belum dapat dikonfirmasi karena belum dikirim/diserahkan atau pembayaran belum diverifikasi.');
        }

        $updateData = [
            'order_status' => 'completed',
            'received_at' => now(),
        ];
        if (empty($order->shipped_at)) {
            $updateData['shipped_at'] = now();
        }

        $order->update($updateData);
        $order->creditPoints();

        if ($order->user) {
            $order->user->notify(new OrderCompletedNotification($order));
        }

        return redirect()->route('buyer.orders.show', $order)->with('success', 'Terima kasih! Pesanan telah dikonfirmasi selesai dan diterima dengan baik.');
    }
}
