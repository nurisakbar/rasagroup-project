<?php

namespace App\Helpers;

use App\Services\WACloudService;
use App\Services\QadWhatsAppService;
use Illuminate\Support\Facades\Log;

class WACloudHelper
{
    /**
     * Send WhatsApp text message
     * 
     * @param string $phone Phone number (can be in any format, will be auto-formatted)
     * @param string $message Message text
     * @return array|null Returns message data on success, null on failure
     */
    public static function sendText(string $phone, string $message): ?array
    {
        try {
            // Semua WhatsApp dikirim lewat Meta (WhatsApp Cloud API).
            $metaService = app(\App\Services\MetaWhatsAppService::class);
            $result = $metaService->sendText($phone, $message);
            
            if ($result['success']) {
                Log::info('WhatsApp text message sent via Meta API', [
                    'phone' => $phone,
                ]);
                return $result;
            }

            Log::error('Failed to send WhatsApp via Meta API', [
                'phone' => $phone,
                'message' => $result['message'] ?? 'Unknown error'
            ]);
            
            return null;
        } catch (\Exception $e) {
            Log::error('Failed to send WhatsApp text message via helper', [
                'phone' => $phone,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Send WhatsApp template message
     * 
     * @param string $phone Phone number
     * @param string $templateName Name of the template
     * @param string $languageCode Language code (default: en_US)
     * @param array $components Template components
     * @return array|null
     */
    public static function sendTemplate(string $phone, string $templateName, string $languageCode = 'en_US', array $components = []): ?array
    {
        try {
            $metaService = app(\App\Services\MetaWhatsAppService::class);
            $result = $metaService->sendTemplate($phone, $templateName, $languageCode, $components);
            
            if ($result['success']) {
                Log::info('WhatsApp template message sent via Meta API', [
                    'phone' => $phone,
                    'template' => $templateName,
                ]);
                return $result;
            }

            Log::error('Failed to send WhatsApp template via Meta API', [
                'phone' => $phone,
                'template' => $templateName,
                'message' => $result['message'] ?? 'Unknown error'
            ]);
            
            return null;
        } catch (\Exception $e) {
            Log::error('Failed to send WhatsApp template message via helper', [
                'phone' => $phone,
                'template' => $templateName,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Send WhatsApp document message
     * 
     * @param string $phone Phone number (can be in any format, will be auto-formatted)
     * @param string $documentUrl Full URL to the document
     * @param string|null $filename Optional filename for the document
     * @return array|null Returns message data on success, null on failure
     */
    public static function sendImage(string $phone, string $imageUrl, ?string $caption = null): ?array
    {
        return self::sendMediaViaMeta($phone, 'image', $imageUrl, null, $caption);
    }

    public static function sendDocument(string $phone, string $documentUrl, ?string $filename = null): ?array
    {
        return self::sendMediaViaMeta($phone, 'document', $documentUrl, $filename);
    }

    private static function sendMediaViaMeta(string $phone, string $type, string $url, ?string $filename = null, ?string $caption = null): ?array
    {
        try {
            $result = app(\App\Services\MetaWhatsAppService::class)->sendMedia($phone, $type, $url, $filename, $caption);
            if (! empty($result['success'])) {
                Log::info('WhatsApp ' . $type . ' sent via Meta API', ['phone' => $phone, 'url' => $url]);

                return $result;
            }

            Log::error('Failed to send WhatsApp ' . $type . ' via Meta API', [
                'phone' => $phone,
                'message' => $result['message'] ?? 'Unknown error',
            ]);

            return null;
        } catch (\Exception $e) {
            Log::error('Failed to send WhatsApp ' . $type . ' via helper', ['phone' => $phone, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Send WhatsApp text message with auto-retry
     * 
     * @param string $phone Phone number
     * @param string $message Message text
     * @param int $maxRetries Maximum number of retry attempts
     * @return array|null
     */
    public static function sendTextWithRetry(string $phone, string $message, int $maxRetries = 3): ?array
    {
        $attempt = 0;
        $lastError = null;

        while ($attempt < $maxRetries) {
            $result = self::sendText($phone, $message);
            
            if ($result !== null) {
                return $result;
            }

            $attempt++;
            
            if ($attempt < $maxRetries) {
                // Wait before retry (exponential backoff)
                sleep(pow(2, $attempt - 1));
            }
        }

        Log::error('Failed to send WhatsApp text message after retries', [
            'phone' => $phone,
            'attempts' => $attempt,
        ]);

        return null;
    }

    /**
     * Send WhatsApp document message with auto-retry
     * 
     * @param string $phone Phone number
     * @param string $documentUrl Document URL
     * @param string|null $filename Optional filename
     * @param int $maxRetries Maximum number of retry attempts
     * @return array|null
     */
    public static function sendDocumentWithRetry(string $phone, string $documentUrl, ?string $filename = null, int $maxRetries = 3): ?array
    {
        $attempt = 0;
        $lastError = null;

        while ($attempt < $maxRetries) {
            $result = self::sendDocument($phone, $documentUrl, $filename);
            
            if ($result !== null) {
                return $result;
            }

            $attempt++;
            
            if ($attempt < $maxRetries) {
                // Wait before retry (exponential backoff)
                sleep(pow(2, $attempt - 1));
            }
        }

        Log::error('Failed to send WhatsApp document message after retries', [
            'phone' => $phone,
            'document_url' => $documentUrl,
            'attempts' => $attempt,
        ]);

        return null;
    }

    /**
     * Format phone number to WhatsApp format
     * 
     * @param string $phone Phone number in any format
     * @return string Formatted phone number (62xxxxxxxxxx)
     */
    public static function formatPhone(string $phone): string
    {
        $waCloud = new WACloudService();
        return $waCloud->formatPhoneNumber($phone);
    }

    /**
     * Check if WhatsApp service is configured
     * 
     * @return bool
     */
    public static function isConfigured(): bool
    {
        // Semua WhatsApp dikirim lewat Meta.
        return app(\App\Services\MetaWhatsAppService::class)->isConfigured();
    }

    /**
     * Send payment notification after checkout
     * 
     * @param \App\Models\Order $order Order model
     * @return array|null
     */
    public static function sendPaymentNotification(\App\Models\Order $order): ?array
    {
        if (!self::isConfigured()) {
            Log::warning('WhatsApp API not configured. Cannot send payment notification.');
            return null;
        }

        $phone = ($order->user && $order->user->phone) ? $order->user->phone : ($order->address ? $order->address->phone : null);
        if (!$phone) {
            Log::warning('Order address or phone not available for payment notification', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        // Template "order baru" kalimatnya untuk staf hub, jadi pembeli hanya dikirimi bila template
        // khusus pembeli sudah diisi (META_WA_PAYMENT_TEMPLATE; parameter: hub, no. pesanan, tautan).
        $metaService = app(\App\Services\MetaWhatsAppService::class);
        $useMetaTemplate = $metaService->isConfigured();
        $templateName = config('services.meta_wa.payment_template');
        if ($useMetaTemplate && ! $templateName) {
            Log::info('WA tagihan ke pembeli dilewati: META_WA_PAYMENT_TEMPLATE belum diisi', [
                'order_id' => $order->id,
            ]);

            return null;
        }

        try {
            $message = self::buildPaymentMessage($order);
            
            Log::info('Sending payment notification via WhatsApp', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'phone' => $phone,
                'payment_method' => $order->payment_method,
                'has_faspay_url' => !empty($order->faspay_redirect_url),
            ]);
            
            $result = null;
            if ($useMetaTemplate) {
                $languageCode = config('services.meta_wa.template_lang') ?: env('META_WA_TEMPLATE_LANG', 'id');
                
                $orderUrl = $order->customerOrderUrl();

                $hubName = $order->sourceWarehouse ? $order->sourceWarehouse->name : 'RasaConnect';

                $components = [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $hubName],
                            ['type' => 'text', 'text' => (string) $order->order_number],
                            ['type' => 'text', 'text' => $orderUrl],
                        ],
                    ],
                ];

                Log::info('Sending payment notification via Meta Template', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'template' => $templateName,
                ]);

                $templateResult = self::sendTemplate($phone, $templateName, $languageCode, $components);
                if (!empty($templateResult) && isset($templateResult['success']) && $templateResult['success']) {
                    $result = $templateResult;
                }
            }

            // Fallback ke pesan teks jika template tidak digunakan atau gagal
            if (!$result) {
                $result = self::sendText($phone, $message);
            }
            
            if ($result) {
                Log::info('Payment notification sent via WhatsApp', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'result' => $result,
                ]);
            }
            
            return $result;
        } catch (\Exception $e) {
            Log::error('Failed to send payment notification via WhatsApp', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Send thank you notification after order is successfully created
     * 
     * @param \App\Models\Order $order Order model
     * @return array|null
     */
    public static function sendThankYouNotification(\App\Models\Order $order): ?array
    {
        if (!self::isConfigured()) {
            Log::warning('WhatsApp API not configured. Cannot send thank you notification.');
            return null;
        }

        $phone = ($order->user && $order->user->phone) ? $order->user->phone : ($order->address ? $order->address->phone : null);
        if (!$phone) {
            Log::warning('Order address or phone not available for thank you notification', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        try {
            $metaService = app(\App\Services\MetaWhatsAppService::class);
            $useMetaTemplate = $metaService->isConfigured();

            $result = null;
            if ($useMetaTemplate) {
                $templateName = config('services.meta_wa.order_notification_template') ?: env('META_WA_ORDER_NOTIFICATION_TEMPLATE', 'rasaconnect_notifikasi_order_baru');
                $languageCode = config('services.meta_wa.template_lang') ?: env('META_WA_TEMPLATE_LANG', 'id');
                
                $orderUrl = $order->customerOrderUrl();

                $hubName = $order->sourceWarehouse ? $order->sourceWarehouse->name : 'RasaConnect';

                $components = [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $hubName],
                            ['type' => 'text', 'text' => (string) $order->order_number],
                            ['type' => 'text', 'text' => $orderUrl],
                        ],
                    ],
                ];

                Log::info('Sending thank you notification via Meta Template', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'template' => $templateName,
                ]);

                $templateResult = self::sendTemplate($phone, $templateName, $languageCode, $components);
                if (!empty($templateResult) && isset($templateResult['success']) && $templateResult['success']) {
                    $result = $templateResult;
                }
            }

            if (!$result) {
                $message = self::buildThankYouMessage($order);
                Log::info('Sending thank you notification via WhatsApp Text', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                ]);
                $result = self::sendText($phone, $message);
            }

            if ($result) {
                Log::info('Thank you notification sent via WhatsApp', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'result' => $result,
                ]);
            }

            return $result;
        } catch (\Exception $e) {
            Log::error('Failed to send thank you notification via WhatsApp', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Send tracking number notification when order is shipped
     * 
     * @param \App\Models\Order $order Order model
     * @return array|null
     */
    public static function sendTrackingNotification(\App\Models\Order $order): ?array
    {
        if (!self::isConfigured()) {
            Log::warning('QAD WhatsApp API not configured. Cannot send tracking notification.');
            return null;
        }

        if ((!$order->user || !$order->user->phone) && (!$order->address || !$order->address->phone)) {
            Log::warning('No phone number available for tracking notification', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        if (!$order->tracking_number) {
            Log::warning('Order tracking number not available', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        try {
            $phone = $order->address && $order->address->phone ? $order->address->phone : ($order->user ? $order->user->phone : null);
            $message = self::buildTrackingMessage($order);
            // {{1}} nama, {{2}} no. pesanan, {{3}} ekspedisi, {{4}} no. resi, {{5}} link pesanan
            $templateResult = self::sendConfiguredTemplate('tracking_template', $phone, [
                $order->user?->name ?: 'Pelanggan',
                $order->order_number,
                $order->expedition?->name ?: 'Kurir',
                $order->tracking_number,
                $order->customerOrderUrl(),
            ], ['order_id' => $order->id, 'type' => 'tracking']);
            
            Log::info('Sending tracking notification via WhatsApp', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'phone' => $phone,
                'tracking_number' => $order->tracking_number,
            ]);
            
            $result = $templateResult ?? self::sendText($phone, $message);
            
            if ($result) {
                Log::info('Tracking notification sent via WhatsApp', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'message_id' => $result['message_id'] ?? null,
                ]);
            }
            
            return $result;
        } catch (\Exception $e) {
            Log::error('Failed to send tracking notification via WhatsApp', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Send pickup ready notification to customer
     * 
     * @param \App\Models\Order $order Order model
     * @return array|null
     */
    /**
     * Kirim template Meta yang namanya diatur di config services.meta_wa.{$configKey}.
     * Mengembalikan null bila template belum diatur atau gagal (pemanggil lalu mengirim teks via Meta).
     *
     * @param  list<string|int|float|null>  $params  parameter body {{1}}, {{2}}, ...
     */
    private static function sendConfiguredTemplate(string $configKey, ?string $phone, array $params, array $logContext = []): ?array
    {
        $templateName = config('services.meta_wa.' . $configKey);
        if (! $phone || ! $templateName) {
            return null;
        }

        $components = [[
            'type' => 'body',
            'parameters' => array_map(fn ($text) => ['type' => 'text', 'text' => (string) ($text ?? '-')], $params),
        ]];

        Log::info('Sending WhatsApp via Meta Template', $logContext + ['phone' => $phone, 'template' => $templateName]);

        $result = self::sendTemplate($phone, $templateName, config('services.meta_wa.template_lang') ?: 'id', $components);

        return (! empty($result) && ! empty($result['success'])) ? $result : null;
    }

    /**
     * Kirim "pesanan siap diambil" lewat template Meta (META_WA_PICKUP_READY_TEMPLATE).
     * Parameter body: {{1}} nama pembeli, {{2}} no. pesanan, {{3}} lokasi pengambilan,
     * {{4}} waktu siap diambil, {{5}} catatan gudang, {{6}} link detail pesanan.
     */
    private static function sendPickupReadyTemplate(\App\Models\Order $order, ?string $phone): ?array
    {
        return self::sendConfiguredTemplate('pickup_ready_template', $phone, [
            $order->user?->name ?: 'Pelanggan',
            $order->order_number,
            $order->pickupLocationText(),
            $order->pickup_ready_at ? \App\Support\Wib::format($order->pickup_ready_at, 'd M Y, H:i') . ' WIB' : 'segera',
            $order->pickup_note ?: '-',
            $order->customerOrderUrl(),
        ], ['order_id' => $order->id, 'type' => 'pickup_ready']);
    }

    public static function sendPickupReadyNotification(\App\Models\Order $order): ?array
    {
        if (!self::isConfigured()) {
            Log::warning('QAD WhatsApp API not configured. Cannot send pickup ready notification.');
            return null;
        }

        if ((!$order->user || !$order->user->phone) && (!$order->address || !$order->address->phone)) {
            Log::warning('No phone number available for pickup ready notification', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        if (!$order->pickup_ready_at) {
            Log::warning('Order pickup_ready_at not available', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        try {
            $phone = $order->address && $order->address->phone ? $order->address->phone : ($order->user ? $order->user->phone : null);

            // Template Meta agar pesan tetap sampai di luar jendela 24 jam; teks biasa sebagai cadangan.
            $result = self::sendPickupReadyTemplate($order, $phone);

            if (! $result) {
                $message = self::buildPickupReadyMessage($order);

                Log::info('Sending pickup ready notification via WhatsApp', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                ]);

                $result = self::sendText($phone, $message);
            }
            
            if ($result) {
                Log::info('Pickup ready notification sent via WhatsApp', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'message_id' => $result['message_id'] ?? null,
                ]);
            }
            
            return $result;
        } catch (\Exception $e) {
            Log::error('Failed to send pickup ready notification via WhatsApp', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Send pickup handover notification to customer
     * 
     * @param \App\Models\Order $order Order model
     * @return array|null
     */
    public static function sendPickupHandoverNotification(\App\Models\Order $order): ?array
    {
        if (!self::isConfigured()) {
            Log::warning('QAD WhatsApp API not configured. Cannot send pickup handover notification.');
            return null;
        }

        if ((!$order->user || !$order->user->phone) && (!$order->address || !$order->address->phone)) {
            Log::warning('No phone number available for pickup handover notification', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        if (!$order->shipped_at) {
            Log::warning('Order shipped_at not available', [
                'order_id' => $order->id,
            ]);
            return null;
        }

        try {
            $phone = $order->address && $order->address->phone ? $order->address->phone : ($order->user ? $order->user->phone : null);
            $message = self::buildPickupHandoverMessage($order);
            // {{1}} nama, {{2}} no. pesanan, {{3}} waktu serah terima, {{4}} link pesanan
            $templateResult = self::sendConfiguredTemplate('pickup_handover_template', $phone, [
                $order->user?->name ?: 'Pelanggan',
                $order->order_number,
                $order->shipped_at ? \App\Support\Wib::format($order->shipped_at, 'd M Y, H:i') . ' WIB' : now(\App\Support\Wib::TZ)->format('d M Y, H:i') . ' WIB',
                $order->customerOrderUrl(),
            ], ['order_id' => $order->id, 'type' => 'pickup_handover']);
            
            Log::info('Sending pickup handover notification via WhatsApp', [
                'order_id' => $order->id,
                'order_number' => $order->order_number,
                'phone' => $phone,
            ]);
            
            $result = $templateResult ?? self::sendText($phone, $message);
            
            if ($result) {
                Log::info('Pickup handover notification sent via WhatsApp', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number,
                    'phone' => $phone,
                    'message_id' => $result['message_id'] ?? null,
                ]);
            }
            
            return $result;
        } catch (\Exception $e) {
            Log::error('Failed to send pickup handover notification via WhatsApp', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Notify warehouse/hub owners about a new paid order
     * 
     * @param \App\Models\Order $order Order model
     * @return void
     */
    public static function notifyWarehouseOwnersAboutPayment(\App\Models\Order $order): void
    {
        if (!self::isConfigured()) {
            Log::warning('WhatsApp service not configured. Cannot notify warehouse owners.');
            return;
        }

        if (!$order->source_warehouse_id) {
            Log::warning('Order has no source warehouse', [
                'order_id' => $order->id,
            ]);
            return;
        }

        try {
            $order->loadMissing([
                'items.product',
                'address.village',
                'address.district',
                'address.regency',
                'address.province',
                'expedition',
                'sourceWarehouse',
            ]);

            $message = self::buildWarehouseOrderNotificationMessage($order);
            self::deliverWarehouseStaffWhatsApp($order, $message, 'warehouse_payment');
        } catch (\Exception $e) {
            Log::error('Failed to notify warehouse owners about payment', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Kabari pemilik hub / staf warehouse & distributor terkait bahwa ada pesanan baru masuk
     * (belum tentu lunas — untuk checkout marketplace & pesanan distributor).
     */
    public static function notifyWarehouseOwnersAboutNewOrder(\App\Models\Order $order): void
    {
        if (! self::isConfigured()) {
            Log::warning('WhatsApp service not configured. Cannot notify warehouse owners (new order).');

            return;
        }

        if (! $order->source_warehouse_id) {
            Log::warning('Order has no source warehouse (new order notify skipped)', [
                'order_id' => $order->id,
            ]);

            return;
        }

        // Penjualan POS: tidak kirim WA "pesanan baru" ke staf hub (bukan alur inbound).
        if ($order->order_type === \App\Models\Order::TYPE_POS) {
            return;
        }

        try {
            $order->loadMissing([
                'items.product',
                'address.village',
                'address.district',
                'address.regency',
                'address.province',
                'expedition',
                'sourceWarehouse',
                'user',
            ]);

            $message = self::buildWarehouseNewOrderNotificationMessage($order);
            self::deliverWarehouseStaffWhatsApp($order, $message, 'warehouse_new_order');
        } catch (\Exception $e) {
            Log::error('Failed to notify warehouse owners about new order', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  'warehouse_payment'|'warehouse_new_order'  $context
     */
    private static function deliverWarehouseStaffWhatsApp(\App\Models\Order $order, string $message, string $context): void
    {
        $warehouseOwners = \App\Models\User::where('warehouse_id', $order->source_warehouse_id)
            ->where(function ($query) {
                $query->where('role', 'distributor')
                      ->orWhere(function ($q) {
                          $q->where('role', 'warehouse')
                            ->where('sub_role', 'admin');
                      });
            })
            ->get();

        $warehouse = $order->sourceWarehouse ?? \App\Models\Warehouse::find($order->source_warehouse_id);
        $warehouseName = $warehouse ? $warehouse->name : 'Hub';

        $templateName = config('services.meta_wa.order_notification_template') ?: env('META_WA_ORDER_NOTIFICATION_TEMPLATE', 'rasaconnect_notifikasi_order_baru');
        $languageCode = config('services.meta_wa.template_lang') ?: env('META_WA_TEMPLATE_LANG', 'id');
        $metaService = app(\App\Services\MetaWhatsAppService::class);
        $useMetaTemplate = $metaService->isConfigured();

        $sentTo = [];

        foreach ($warehouseOwners as $owner) {
            if (! $owner->phone) {
                continue;
            }
            $key = preg_replace('/\D+/', '', (string) $owner->phone);
            if ($key === '' || isset($sentTo[$key])) {
                continue;
            }

            // Sesuaikan link order berdasarkan peran (distributor vs warehouse)
            try {
                $orderUrl = ($owner->role === 'distributor')
                    ? route('distributor.manage-orders.show', $order)
                    : route('warehouse.orders.show', $order);
            } catch (\Throwable $e) {
                $baseUrl = rtrim(config('app.url') ?: url('/'), '/');
                $orderUrl = ($owner->role === 'distributor')
                    ? "{$baseUrl}/distributor/manage-orders/{$order->id}"
                    : "{$baseUrl}/warehouse/orders/{$order->id}";
            }

            Log::info('Sending WhatsApp to warehouse staff', [
                'context' => $context,
                'order_id' => $order->id,
                'owner_id' => $owner->id,
                'phone' => $owner->phone,
                'order_url' => $orderUrl,
                'use_template' => $useMetaTemplate,
            ]);

            $sent = false;
            if ($useMetaTemplate) {
                $components = [
                    [
                        'type' => 'body',
                        'parameters' => [
                            ['type' => 'text', 'text' => $warehouseName],
                            ['type' => 'text', 'text' => (string) $order->order_number],
                            ['type' => 'text', 'text' => $orderUrl],
                        ],
                    ],
                ];
                $templateResult = self::sendTemplate($owner->phone, $templateName, $languageCode, $components);
                $sent = !empty($templateResult);
            }

            // Fallback ke pesan teks jika template gagal atau Meta belum terkonfigurasi
            if (!$sent) {
                $personalizedMessage = str_replace('[NAMA_USER]', $owner->name, $message);
                self::sendText($owner->phone, $personalizedMessage);
            }

            $sentTo[$key] = true;
        }

        $warehouse = $order->sourceWarehouse ?? \App\Models\Warehouse::find($order->source_warehouse_id);
        if ($warehouse && $warehouse->phone) {
            $key = preg_replace('/\D+/', '', (string) $warehouse->phone);
            if ($key !== '' && ! isset($sentTo[$key])) {
                try {
                    $orderUrl = route('warehouse.orders.show', $order);
                } catch (\Throwable $e) {
                    $baseUrl = rtrim(config('app.url') ?: url('/'), '/');
                    $orderUrl = "{$baseUrl}/warehouse/orders/{$order->id}";
                }

                Log::info('Sending WhatsApp to hub contact number', [
                    'context' => $context,
                    'order_id' => $order->id,
                    'warehouse_id' => $warehouse->id,
                    'phone' => $warehouse->phone,
                    'order_url' => $orderUrl,
                    'use_template' => $useMetaTemplate,
                ]);

                $sent = false;
                if ($useMetaTemplate) {
                    $components = [
                        [
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => $warehouseName],
                                ['type' => 'text', 'text' => (string) $order->order_number],
                                ['type' => 'text', 'text' => $orderUrl],
                            ],
                        ],
                    ];
                    $templateResult = self::sendTemplate($warehouse->phone, $templateName, $languageCode, $components);
                    $sent = !empty($templateResult);
                }

                if (!$sent) {
                    $personalizedMessage = str_replace('[NAMA_USER]', 'Admin Hub', $message);
                    self::sendText($warehouse->phone, $personalizedMessage);
                }

                $sentTo[$key] = true;
            }
        }

        if ($warehouseOwners->isEmpty() && (! $warehouse || ! $warehouse->phone)) {
            Log::info('No warehouse staff or hub phone to notify', [
                'context' => $context,
                'warehouse_id' => $order->source_warehouse_id,
                'order_id' => $order->id,
            ]);
        }
    }

    private static function buildWarehouseNewOrderNotificationMessage(\App\Models\Order $order): string
    {
        $hubName = $order->sourceWarehouse?->name ?? 'Hub Anda';
        $paymentStatus = match ($order->payment_status) {
            'paid' => 'Sudah dibayar',
            'pending' => 'Menunggu pembayaran',
            'failed' => 'Pembayaran gagal',
            'refunded' => 'Dikembalikan',
            default => (string) $order->payment_status,
        };

        $methodLabel = match ($order->payment_method) {
            'manual_transfer' => 'Transfer Manual (BCA)',
            'distributor_transfer' => 'Transfer ke Rekening Distributor',
            'distributor_top' => 'Tempo (TOP) ke Distributor' . ($order->payment_term_days ? ' ' . $order->payment_term_days . ' hari' : ''),
            'term_of_payment' => 'Term of payment / tempo',
            default => ucfirst(str_replace('_', ' ', (string) $order->payment_method)),
        };

        $orderTypeLabel = $order->order_type === \App\Models\Order::TYPE_DISTRIBUTOR
            ? 'Pesanan distributor'
            : 'Pesanan online';

        $message = "*PESANAN BARU MASUK*\n\n";
        $message .= "Halo [NAMA_USER], ada pesanan baru untuk *{$hubName}*.\n\n";
        $message .= "*Ringkasan:*\n";
        $message .= "Jenis: {$orderTypeLabel}\n";
        $message .= "No. Pesanan: *#{$order->order_number}*\n";
        $message .= 'Tanggal: ' . $order->created_at->format('d/m/Y H:i') . "\n";
        $message .= "Status bayar: *{$paymentStatus}*\n";
        $message .= "Metode: {$methodLabel}\n";
        $message .= 'Total: Rp ' . number_format((float) $order->total_amount, 0, ',', '.') . "\n\n";

        if ($order->items && $order->items->count() > 0) {
            $message .= "*Item:*\n";
            foreach ($order->items as $item) {
                $productName = $item->product ? $item->product->name : 'Produk';
                $message .= "• {$productName} (Qty: {$item->quantity})\n";
            }
            $message .= "\n";
        }

        $message .= '*Kurir:* ' . ($order->expedition ? $order->expedition->name : '-') . ' (' . ($order->expedition_service ?: '-') . ")\n\n";

        $message .= "*Pemesan / tujuan:*\n";
        if ($order->user) {
            $message .= "{$order->user->name}\n";
        }
        if ($order->address) {
            $message .= "{$order->address->recipient_name}\n";
            $message .= "{$order->address->phone}\n";
            $message .= "{$order->address->address_detail}\n";
            $parts = [];
            if ($order->address->village) {
                $parts[] = $order->address->village->name;
            }
            if ($order->address->district) {
                $parts[] = 'Kec. ' . $order->address->district->name;
            }
            if ($order->address->regency) {
                $parts[] = $order->address->regency->name;
            }
            if ($order->address->province) {
                $parts[] = $order->address->province->name;
            }
            if ($order->address->postal_code) {
                $parts[] = (string) $order->address->postal_code;
            }
            if ($parts !== []) {
                $message .= implode(', ', $parts) . "\n";
            }
        }
        $message .= "\n";

        if ($order->notes) {
            $message .= '*Catatan pemesan:* ' . $order->notes . "\n\n";
        }

        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "Silakan cek *dashboard Warehouse / Distributor* untuk memproses pesanan.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        $message .= 'Tim Rasa Group.';

        return $message;
    }

    /**
     * Build thank you notification message
     * 
     * @param \App\Models\Order $order Order model
     * @return string
     */
    private static function buildThankYouMessage(\App\Models\Order $order): string
    {
        $message = "*Pembayaran Berhasil!*\n\n";
        
        $message .= "Terima kasih! Pembayaran untuk pesanan *#{$order->order_number}* telah berhasil kami terima.\n\n";
        
        $message .= "*Informasi Pengiriman:*\n";
        $message .= "Pesanan Anda akan segera kami proses dan dikirim ke alamat:\n";
        
        if ($order->address) {
            $message .= "{$order->address->recipient_name}\n";
            $message .= "{$order->address->phone}\n";
            $message .= "{$order->address->address_detail}\n";
            
            $addressParts = [];
            if ($order->address->village) {
                $addressParts[] = $order->address->village->name;
            }
            if ($order->address->district) {
                $addressParts[] = 'Kec. ' . $order->address->district->name;
            }
            if ($order->address->regency) {
                $addressParts[] = $order->address->regency->name;
            }
            if ($order->address->province) {
                $addressParts[] = $order->address->province->name;
            }
            if ($order->address->postal_code) {
                $addressParts[] = $order->address->postal_code;
            }
            
            if (!empty($addressParts)) {
                $message .= implode(', ', $addressParts) . "\n";
            }
        }
        
        $message .= "\n";
        
        // Add expedition info if available
        if ($order->expedition) {
            $message .= "*Ekspedisi:* {$order->expedition->name}\n";
            
            // Get service name
            $serviceName = $order->expedition_service;
            if ($order->expedition->services && is_array($order->expedition->services)) {
                foreach ($order->expedition->services as $service) {
                    if (isset($service['code']) && $service['code'] === $order->expedition_service) {
                        $serviceName = $service['name'] ?? $order->expedition_service;
                        break;
                    }
                }
            }
            $message .= "Layanan: {$serviceName}\n";
            
            // Add estimated delivery days if available
            if ($order->expedition->est_days_min && $order->expedition->est_days_max) {
                $estDays = $order->expedition->est_days_min === $order->expedition->est_days_max
                    ? $order->expedition->est_days_min . ' hari'
                    : $order->expedition->est_days_min . '-' . $order->expedition->est_days_max . ' hari';
                $message .= "Estimasi Pengiriman: {$estDays}\n";
            }
            
            $message .= "\n";
        }
        
        $message .= "⏳ *Status Pesanan:*\n";
        $message .= "Pesanan Anda sedang dalam proses packing dan akan segera dikirim.\n";
        $message .= "Anda akan menerima notifikasi update melalui WhatsApp ketika pesanan sudah dikirim.\n\n";
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "*Butuh Bantuan?*\n";
        $message .= "Jika ada pertanyaan atau perubahan pesanan, silakan hubungi customer service kami.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        $message .= "Terima kasih telah mempercayakan Rasa Group untuk kebutuhan Anda!\n";
        $message .= "Kami berharap Anda puas dengan produk dan layanan kami.";
        
        return $message;
    }

    /**
     * Build tracking notification message
     * 
     * @param \App\Models\Order $order Order model
     * @return string
     */
    private static function buildTrackingMessage(\App\Models\Order $order): string
    {
        $message = "*PESANAN ANDA SEDANG DIKIRIM*\n\n";
        
        $message .= "Kabar gembira! Pesanan *#{$order->order_number}* telah diserahkan ke kurir dan sedang dalam perjalanan menuju lokasi Anda.\n\n";
        
        $message .= "*Informasi Pengiriman:*\n";
        
        if ($order->expedition) {
            $message .= "Kurir: *{$order->expedition->name}*\n";
        }
        
        $message .= "No. Resi: *{$order->tracking_number}*\n\n";
        
        $message .= "*Tips:*\n";
        $message .= "Anda dapat melacak posisi pesanan Anda secara berkala melalui website kurir terkait atau di menu 'Pesanan Saya' pada aplikasi/website kami.\n\n";
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "*Butuh Bantuan?*\n";
        $message .= "Hubungi customer service kami jika Anda menemui kendala dalam pengiriman.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        $message .= "Terima kasih telah berbelanja di Rasa Group!";
        
        return $message;
    }

    /**
     * Build pickup ready notification message
     * 
     * @param \App\Models\Order $order Order model
     * @return string
     */
    private static function buildPickupReadyMessage(\App\Models\Order $order): string
    {
        $message = "*Pesanan Anda Siap Diambil!*\n\n";
        
        $message .= "Kabar gembira! Pesanan *#{$order->order_number}* telah disiapkan dan siap untuk Anda ambil di gudang kami.\n\n";
        
        if ($order->pickup_ready_at) {
            $message .= "*Jadwal Siap Diambil:*\n";
            $message .= "*" . $order->pickup_ready_at->translatedFormat('l, d F Y H:i') . " WIB*\n\n";
        }
        
        if ($order->pickup_note) {
            $message .= "*Catatan Pengambilan:*\n";
            $message .= "{$order->pickup_note}\n\n";
        }
        
        $message .= "*Informasi Tambahan:*\n";
        $message .= "Silakan tunjukkan pesan ini atau nomor pesanan Anda kepada petugas gudang kami saat pengambilan.\n\n";
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "*Butuh Bantuan?*\n";
        $message .= "Hubungi customer service kami jika Anda memiliki pertanyaan lebih lanjut.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        $message .= "Terima kasih telah berbelanja di Rasa Group!";
        
        return $message;
    }

    /**
     * Build pickup handover notification message
     * 
     * @param \App\Models\Order $order Order model
     * @return string
     */
    /**
     * WA ke pembeli: pesanan sudah sampai (status delivered) atau selesai (completed).
     * Template Meta: META_WA_DELIVERED_TEMPLATE / META_WA_COMPLETED_TEMPLATE
     * ({{1}} nama, {{2}} no. pesanan, {{3}} link pesanan); teks via Meta sebagai cadangan.
     */
    public static function sendOrderStatusNotification(\App\Models\Order $order, string $status): ?array
    {
        if (! self::isConfigured() || ! in_array($status, ['delivered', 'completed'], true)) {
            return null;
        }

        $order->loadMissing(['user', 'address']);
        $phone = $order->address && $order->address->phone ? $order->address->phone : $order->user?->phone;
        if (! $phone) {
            Log::warning('No phone number available for order status notification', ['order_id' => $order->id, 'status' => $status]);

            return null;
        }

        $name = $order->user?->name ?: 'Pelanggan';
        $url = $order->customerOrderUrl();
        $result = self::sendConfiguredTemplate($status . '_template', $phone, [$name, $order->order_number, $url], [
            'order_id' => $order->id,
            'type' => $status,
        ]);

        if (! $result) {
            $isDistributor = $order->order_type === \App\Models\Order::TYPE_DISTRIBUTOR;
            $message = $status === 'delivered'
                ? "*Pesanan Sudah Sampai*\n\nHalo {$name}, pesanan *#{$order->order_number}* telah sampai di alamat tujuan.\n\n"
                    . ($isDistributor
                        ? 'Silakan periksa barang, lalu klik "Masukkan ke Stock" pada halaman pesanan: '
                        : 'Silakan periksa barang, lalu klik "Konfirmasi Sudah Diterima" pada halaman pesanan: ')
                    . $url
                : "*Pesanan Selesai*\n\nHalo {$name}, pesanan *#{$order->order_number}* telah selesai. Terima kasih telah berbelanja di RasaConnect!\n\nDetail pesanan: {$url}";

            $result = self::sendText($phone, $message);
        }

        if ($result) {
            Log::info('Order status notification sent via WhatsApp', ['order_id' => $order->id, 'status' => $status, 'phone' => $phone]);
        }

        return $result;
    }

    private static function buildPickupHandoverMessage(\App\Models\Order $order): string
    {
        $message = "*Pesanan Anda Telah Diserahkan!*\n\n";
        
        $message .= "Pesanan *#{$order->order_number}* telah berhasil diserahkan dan diambil pada tanggal *" . $order->shipped_at->translatedFormat('d F Y H:i') . " WIB*.\n\n";
        
        $message .= "Kami harap barang yang Anda terima dalam kondisi baik dan sesuai pesanan.\n\n";
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "*Butuh Bantuan?*\n";
        $message .= "Hubungi customer service kami jika Anda menemui kendala dengan pesanan Anda.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        $message .= "Terima kasih telah berbelanja di Rasa Group!";
        
        return $message;
    }

    /**
     * Build notification message for warehouse owners
     * 
     * @param \App\Models\Order $order Order model
     * @return string
     */
    private static function buildWarehouseOrderNotificationMessage(\App\Models\Order $order): string
    {
        if ($order->payment_method === 'term_of_payment') {
            $message = "*PESANAN BARU MASUK (TEMPO/TOP)*\n\n";
            $message .= "Halo [NAMA_USER], ada pesanan baru dengan metode pembayaran Tempo (TOP).\n";
            $message .= "Pesanan ini *SUDAH BISA DIPROSES* tanpa menunggu pembayaran lunas.\n\n";
        } else {
            $message = "*PESANAN BARU MASUK (SUDAH LUNAS)*\n\n";
            $message .= "Halo [NAMA_USER], ada pesanan baru yang masuk ke Hub/Gudang Anda dan sudah dikonfirmasi lunas.\n\n";
        }
        
        $message .= "*Detail Pesanan:*\n";
        $message .= "No. Pesanan: *#{$order->order_number}*\n";
        $message .= "Tanggal: " . $order->created_at->format('d/m/Y H:i') . "\n";
        $message .= "Total: Rp " . number_format($order->total_amount, 0, ',', '.') . "\n\n";
        
        if ($order->items && $order->items->count() > 0) {
            $message .= "*Item:* \n";
            foreach ($order->items as $item) {
                $productName = $item->product ? $item->product->name : 'Produk';
                $message .= "• {$productName} (Qty: {$item->quantity})\n";
            }
            $message .= "\n";
        }
        
        $message .= "*Kurir:* " . ($order->expedition ? $order->expedition->name : '-') . " (" . ($order->expedition_service ?: '-') . ")\n\n";
        
        $message .= "*Tujuan:* \n";
        if ($order->address) {
            $message .= "{$order->address->recipient_name}\n";
            $message .= "{$order->address->phone}\n";
            $message .= "{$order->address->address_detail}\n";
            $addrParts = array_filter([
                $order->address->regency?->name,
                $order->address->province?->name,
            ]);
            $message .= ($addrParts !== [] ? implode(', ', $addrParts) : '-') . "\n\n";
        } else {
            $message .= "Lihat detail di dashboard\n\n";
        }

        $message .= '*Catatan:* ' . ($order->notes ?: '-') . "\n\n";
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "Silakan login ke dashboard Warehouse Anda untuk memproses pesanan ini.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        $message .= "Terima kasih, tim Rasa Group.";
        
        return $message;
    }

    /**
     * Build payment notification message
     * 
     * @param \App\Models\Order $order Order model
     * @return string
     */
    private static function buildPaymentMessage(\App\Models\Order $order): string
    {
        $message = "*Pesanan #{$order->order_number} Berhasil Dibuat*\n\n";
        
        $message .= "Terima kasih telah berbelanja di Rasa Group!\n\n";
        
        // Add order items detail
        if ($order->items && $order->items->count() > 0) {
            $message .= "🛍️ *Item Pesanan:*\n";
            $itemNumber = 1;
            foreach ($order->items as $item) {
                $productName = $item->product ? $item->product->name : 'Produk';
                $message .= "{$itemNumber}. {$productName}\n";
                $message .= "   Qty: {$item->quantity} x Rp " . number_format($item->price, 0, ',', '.') . "\n";
                $message .= "   Subtotal: Rp " . number_format($item->subtotal, 0, ',', '.') . "\n\n";
                $itemNumber++;
            }
        }
        
        $message .= "*Rincian Pembayaran:*\n";
        $message .= "Subtotal: Rp " . number_format($order->subtotal, 0, ',', '.') . "\n";
        
        if ($order->shipping_cost > 0) {
            $message .= "Ongkir: Rp " . number_format($order->shipping_cost, 0, ',', '.') . "\n";
        }
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "Total Pembayaran: *Rp " . number_format($order->total_amount, 0, ',', '.') . "*\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        // Add expedition information
        if ($order->expedition) {
            $message .= "*Informasi Pengiriman:*\n";
            $message .= "Ekspedisi: *{$order->expedition->name}*\n";
            
            // Get service name from expedition_service code
            $serviceName = $order->expedition_service;
            if ($order->expedition->services && is_array($order->expedition->services)) {
                foreach ($order->expedition->services as $service) {
                    if (isset($service['code']) && $service['code'] === $order->expedition_service) {
                        $serviceName = $service['name'] ?? $order->expedition_service;
                        break;
                    }
                }
            }
            $message .= "Layanan: {$serviceName}\n";
            
            // Add estimated delivery days if available
            if ($order->expedition->est_days_min && $order->expedition->est_days_max) {
                $estDays = $order->expedition->est_days_min === $order->expedition->est_days_max
                    ? $order->expedition->est_days_min . ' hari'
                    : $order->expedition->est_days_min . '-' . $order->expedition->est_days_max . ' hari';
                $message .= "Estimasi Pengiriman: {$estDays}\n";
            }
            
            $message .= "\n";
        }
        
        $message .= "━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "*CARA PEMBAYARAN*\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        if ($order->payment_method === 'faspay') {
            // Link pembayaran dari faspay
            $invoiceUrl = $order->faspay_redirect_url;
            
            if ($invoiceUrl) {
                $message .= "🔗 *Link Pembayaran:*\n";
                $message .= $invoiceUrl . "\n\n";
                $message .= "📝 *Langkah Pembayaran:*\n";
                $message .= "1. Klik link pembayaran di atas untuk melakukan pembayaran\n";
                $message .= "2. Pilih metode pembayaran yang tersedia\n";
                $message .= "3. Selesaikan pembayaran sesuai instruksi\n";
                $message .= "4. Pesanan akan otomatis diproses setelah pembayaran berhasil\n\n";
                $message .= "⏰ *Catatan:* Link pembayaran berlaku sementara waktu sesuai sistem.\n";
                $message .= "Jika link tidak bisa diklik, copy dan paste ke browser Anda.\n";
            } else {
                Log::warning('Payment link not available for payment notification', [
                    'order_id' => $order->id,
                ]);
                $message .= "⚠️ *Link Pembayaran:*\n";
                $message .= "Link pembayaran sedang diproses. Silakan cek email atau kunjungi halaman pesanan untuk link pembayaran.\n";
                $message .= "Atau hubungi customer service kami untuk bantuan.\n";
            }
        } elseif ($order->payment_method === 'manual_transfer') {
            $message .= "Metode: *Transfer Bank Manual*\n\n";
            
            // Get bank accounts from settings or use default
            $bankAccounts = self::getBankAccounts();
            
            $message .= "💰 *Rekening Tujuan:*\n";
            foreach ($bankAccounts as $bank => $account) {
                $message .= "• *{$bank}:*\n";
                $message .= "  No. Rek: *{$account['number']}*\n";
                $message .= "  a.n: {$account['name']}\n\n";
            }
            
            $message .= "📝 *Langkah Pembayaran:*\n";
            $message .= "1. Transfer sebesar *Rp " . number_format($order->total_amount, 0, ',', '.') . "*\n";
            $message .= "   ke salah satu rekening di atas\n\n";
            $message .= "2. Setelah transfer, kirim bukti transfer ke WhatsApp ini dengan format:\n";
            $message .= "   *BUKTI TRANSFER*\n";
            $message .= "   Order: #{$order->order_number}\n";
            $message .= "   Bank: [Nama Bank]\n";
            $message .= "   Jumlah: Rp " . number_format($order->total_amount, 0, ',', '.') . "\n";
            $message .= "   [Lampirkan foto bukti transfer]\n\n";
            $message .= "3. Tim kami akan memverifikasi pembayaran Anda\n";
            $message .= "4. Pesanan akan diproses setelah pembayaran dikonfirmasi\n\n";
            $message .= "⏰ *Catatan:* Konfirmasi pembayaran maksimal 1x24 jam setelah transfer.\n";
        } else {
            $message .= "Metode: " . ucfirst(str_replace('_', ' ', $order->payment_method)) . "\n";
            $message .= "Silakan ikuti instruksi pembayaran yang diberikan.\n";
        }
        
        $message .= "\n━━━━━━━━━━━━━━━━━━━━\n";
        $message .= "*Butuh Bantuan?*\n";
        $message .= "Hubungi customer service kami untuk pertanyaan lebih lanjut.\n";
        $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
        
        $message .= "Terima kasih atas kepercayaan Anda!";
        
        return $message;
    }

    /**
     * Get bank accounts for manual transfer
     * 
     * @return array
     */
    private static function getBankAccounts(): array
    {
        // Try to get from settings first
        $bcaNumber = \App\Models\Setting::get('bank_bca_number', '1234567890');
        $bcaName = \App\Models\Setting::get('bank_bca_name', 'PT Rasa Group Indonesia');
        $mandiriNumber = \App\Models\Setting::get('bank_mandiri_number', '0987654321');
        $mandiriName = \App\Models\Setting::get('bank_mandiri_name', 'PT Rasa Group Indonesia');
        $bniNumber = \App\Models\Setting::get('bank_bni_number', '5678901234');
        $bniName = \App\Models\Setting::get('bank_bni_name', 'PT Rasa Group Indonesia');
        
        return [
            'BCA' => [
                'number' => $bcaNumber,
                'name' => $bcaName,
            ],
            'Mandiri' => [
                'number' => $mandiriNumber,
                'name' => $mandiriName,
            ],
            'BNI' => [
                'number' => $bniNumber,
                'name' => $bniName,
            ],
        ];
    }
    /**
     * Send DRiiPPreneur status notification (Approved/Rejected)
     * 
     * @param \App\Models\User $user Driippreneur user
     * @return array|null
     */
    public static function sendDriippreneurStatusNotification(\App\Models\User $user): ?array
    {
        if (!self::isConfigured()) {
            Log::warning('QAD WhatsApp API not configured. Cannot send DRiiPPreneur status notification.');
            return null;
        }

        if (!$user->phone) {
            Log::warning('Driippreneur phone not available', [
                'user_id' => $user->id,
            ]);
            return null;
        }

        try {
            $message = self::buildDriippreneurStatusMessage($user);
            
            Log::info('Sending DRiiPPreneur status notification via WhatsApp', [
                'user_id' => $user->id,
                'phone' => $user->phone,
                'status' => $user->driippreneur_status,
            ]);
            
            // {{1}} nama, {{2}} status pendaftaran DRiiPPreneur
            $result = self::sendConfiguredTemplate('driippreneur_status_template', $user->phone, [
                $user->name ?: 'Pelanggan',
                ucfirst((string) $user->driippreneur_status),
            ], ['user_id' => $user->id, 'type' => 'driippreneur_status']) ?? self::sendText($user->phone, $message);
            
            if ($result) {
                Log::info('DRiiPPreneur status notification sent via WhatsApp', [
                    'user_id' => $user->id,
                    'phone' => $user->phone,
                    'message_id' => $result['message_id'] ?? null,
                ]);
            }
            
            return $result;
        } catch (\Exception $e) {
            Log::error('Failed to send DRiiPPreneur status notification via WhatsApp', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            return null;
        }
    }

    /**
     * Build DRiiPPreneur status notification message
     * 
     * @param \App\Models\User $user Driippreneur user
     * @return string
     */
    private static function buildDriippreneurStatusMessage(\App\Models\User $user): string
    {
        if ($user->driippreneur_status === 'approved') {
            $message = "*Selamat, Akun Affiliator Anda Disetujui!*\n\n";
            $message .= "Halo *{$user->name}*,\n\n";
            $message .= "Kabar gembira! Permohonan Anda untuk menjadi *Affiliator Rasa Group (DRiiPPreneur)* telah disetujui.\n\n";
            $message .= "Sekarang Anda sudah bisa mulai berbagi link affiliasi dan mendapatkan poin dari setiap transaksi yang berhasil.\n\n";
            $message .= "🚀 *Apa langkah selanjutnya?*\n";
            $message .= "1. Login ke akun Anda di website/aplikasi Rasa Group\n";
            $message .= "2. Buka menu 'Affiliasi' atau 'Dashboard DRiiPPreneur'\n";
            $message .= "3. Bagikan link produk atau kode referral Anda kepada rekan-rekan\n\n";
            $message .= "━━━━━━━━━━━━━━━━━━━━\n";
            $message .= "*Butuh Bantuan?*\n";
            $message .= "Jika ada pertanyaan seputar program affiliasi, jangan ragu untuk menghubungi tim support kami.\n";
            $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
            $message .= "Mari tumbuh sukses bersama Rasa Group!";
        } else {
            $message = "📢 *Update Status Aplikasi Affiliator*\n\n";
            $message .= "Halo *{$user->name}*,\n\n";
            $message .= "Kami ingin menginformasikan bahwa saat ini permohonan Anda untuk menjadi *Affiliator Rasa Group (DRiiPPreneur)* belum dapat kami setujui.\n\n";
            
            if ($user->driippreneur_rejection_reason) {
                $message .= "*Alasan:* {$user->driippreneur_rejection_reason}\n\n";
            }
            
            $message .= "Terima kasih telah tertarik dengan program kami. Anda masih bisa melengkapi data yang kurang dan mencoba mengajukan kembali di kemudian hari.\n\n";
            $message .= "━━━━━━━━━━━━━━━━━━━━\n";
            $message .= "*Butuh Bantuan?*\n";
            $message .= "Hubungi kami jika Anda memiliki pertanyaan lebih lanjut.\n";
            $message .= "━━━━━━━━━━━━━━━━━━━━\n\n";
            $message .= "Terima kasih, tim Rasa Group.";
        }
        
        return $message;
    }
}

