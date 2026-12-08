<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FaspaySnapService
{
    protected $company;
    protected $companyConfig;
    protected $baseUrl;
    protected $clientId;
    protected $partnerId;
    protected $privateKeyPath;
    
    public function __construct(?string $company = null)
    {
        $this->company = $company ? strtolower($company) : FaspayConfig::getDefaultCompany();
        $this->companyConfig = FaspayConfig::getCompanyConfig($this->company);

        $env = $this->companyConfig['env'] ?? config('services.faspay.env', 'dev');
        $isProduction = in_array(strtolower($env), ['production', 'prod']);
        
        $this->baseUrl = $this->companyConfig['snap_base_url'] ?? config('services.faspay.snap_base_url');
        // Auto-switch to production URL if env is production and URL is still pointing to sandbox
        if ($isProduction && str_contains($this->baseUrl, 'sandbox')) {
            $this->baseUrl = 'https://debit.faspay.co.id/v1.0';
        }
        
        $this->clientId = $this->companyConfig['snap_client_id'] ?: ($this->companyConfig['merchant_id'] ?? '37020');
        $this->partnerId = $this->clientId;

        $configPath = $this->companyConfig['private_key_path'] ?? null;

        $resolvedPath = ($configPath && str_starts_with($configPath, '/')) ? $configPath : base_path($configPath ?? 'storage/app/faspay_private_key.pem');

        // Fallback to legacy path if company-specific key does not exist
        if (!file_exists($resolvedPath)) {
            $legacyPath = base_path('storage/app/faspay_private_key.pem');
            if (file_exists($legacyPath)) {
                $resolvedPath = $legacyPath;
            }
        }

        $this->privateKeyPath = $resolvedPath;
    }

    /**
     * Get the active company code.
     */
    public function getCompany(): string
    {
        return $this->company;
    }

    /**
     * Get private key contents.
     */
    public function getPrivateKey(): string
    {
        if (file_exists($this->privateKeyPath)) {
            return file_get_contents($this->privateKeyPath);
        }
        return '';
    }


    /**
     * Generate SNAP Symmetric Signature (HMAC-SHA512)
     */
    public function generateSymmetricSignature($httpMethod, $endpointUrl, $accessToken, $requestBody, $timestamp, $clientSecret)
    {
        $bodyHash = hash('sha256', is_string($requestBody) ? $requestBody : json_encode($requestBody));
        $stringToSign = $httpMethod . ':' . $endpointUrl . ':' . $accessToken . ':' . strtolower($bodyHash) . ':' . $timestamp;
        
        return base64_encode(hash_hmac('sha512', $stringToSign, $clientSecret, true));
    }

    /**
     * Generate SNAP Asymmetric Signature (RSA-SHA256)
     */
    public function generateTransactionAsymmetricSignature($method, $endpoint, $payload, $timestamp, $privateKey = null)
    {
        $privateKey = $privateKey ?: $this->getPrivateKey();
        $minifyPayload = is_string($payload) ? $payload : json_encode($payload, JSON_UNESCAPED_SLASHES);
        $hashPayload = strtolower(hash('sha256', $minifyPayload));
        $stringToSign = $method . ":" . $endpoint . ":" . $hashPayload . ":" . $timestamp;
        
        Log::debug('Faspay Transaction Signature: Key Debug Info', [
            'company' => $this->company,
            'header' => substr(trim($privateKey), 0, 30)
        ]);

        $keyResource = openssl_pkey_get_private($privateKey);
        if (!$keyResource) {
            $error = openssl_error_string();
            Log::error('Faspay Signature Error: Supplied key is empty or cannot be coerced into a private key.', [
                'company' => $this->company,
                'openssl_error' => $error
            ]);
            throw new \Exception("Faspay Private Key configuration is invalid or missing for [{$this->company}]. Ensure FASPAY_SNAP_PRIVATE_KEY points to a valid private key. OpenSSL Error: " . $error);
        }
        
        openssl_sign($stringToSign, $signature, $keyResource, OPENSSL_ALGO_SHA256);
        return base64_encode($signature);
    }

    /**
     * Generate QRIS
     */
    public function generateQris($order, $amount)
    {
        // Re-align company if order specifies one
        if (!empty($order->company) && $order->company !== $this->company) {
            return (new self($order->company))->generateQris($order, $amount);
        }

        $timestamp = now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpoint = '/v1.0/qr/qr-mpm-generate';
        $url = rtrim($this->baseUrl, '/') . '/qr/qr-mpm-generate';
        $partnerId = $this->partnerId;
        $privateKey = $this->getPrivateKey();
        
        Log::debug('Faspay QRIS Generation: Path Debug Info', [
            'company' => $this->company,
            'resolved_path' => $this->privateKeyPath,
            'file_exists' => file_exists($this->privateKeyPath)
        ]);

        $payload = [
            'partnerReferenceNo' => (string) $order->order_number,
            'amount' => [
                'value' => number_format(round((float) $amount), 2, '.', ''),
                'currency' => 'IDR'
            ],
            'merchantId' => $partnerId,
            'validityPeriod' => now()->addHours(1)->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
            'additionalInfo' => [
                'billDate' => now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
                'billDescription' => 'Payment #' . $order->order_number,
                'channelCode' => '715',
                'phoneNo' => self::sanitizePhoneNo($order->user?->phone)
            ]
        ];

        $requestBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = $this->generateTransactionAsymmetricSignature('POST', $endpoint, $requestBody, $timestamp, $privateKey);

        $headers = [
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => date('YmdHis') . rand(1000, 9999),
            'CHANNEL-ID' => '77001',
            'Content-Type' => 'application/json'
        ];

        Log::debug('Faspay SNAP QRIS Request', [
            'company' => $this->company,
            'url' => $url,
            'headers' => $headers,
            'payload' => $payload,
        ]);

        $response = Http::withoutVerifying()
            ->withHeaders($headers)
            ->withBody($requestBody, 'application/json')
            ->post($url);

        Log::debug('Faspay SNAP QRIS Response', [
            'company' => $this->company,
            'status' => $response->status(),
            'body' => $response->body(),
        ]);

        if ($response->successful()) {
            $data = $response->json();
            $referenceNo = $data['referenceNo'] ?? null;
            $merchantId = $data['additionalInfo']['merchantId'] ?? $partnerId;
            if ($referenceNo && $merchantId) {
                $data['qrDirectImageUrl'] = "https://web.faspay.co.id/__assets/qr/linkaja/{$merchantId}-{$referenceNo}.png";
            }
            return $data;
        }

        Log::error('Faspay SNAP QRIS Error', [
            'company' => $this->company,
            'url' => $url,
            'headers' => $headers,
            'payload' => $payload,
            'status' => $response->status(),
            'body' => $response->body()
        ]);

        return null;
    }

    /**
     * Normalisasi nomor telepon untuk field additionalInfo.phoneNo Faspay SNAP (hanya digit, format 08..., maks 15 digit).
     * Mencegah error 4004702 "Invalid Field Format additionalInfo.phoneNo" akibat spasi, tanda +, atau tanda hubung.
     */
    public static function sanitizePhoneNo(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);

        if ($digits === '' || strlen($digits) < 8) {
            return '081234567890';
        }

        if (str_starts_with($digits, '62')) {
            $digits = '0' . substr($digits, 2);
        }

        return substr($digits, 0, 15);
    }

    /**
     * Generate Standalone QRIS (Decoupled from local Order model, suitable for external apps)
     *
     * @param string $referenceNo Unique reference number from external app
     * @param float|int|string $amount Total transaction amount
     * @param array $options ['customer_name', 'customer_phone', 'description', 'channel_code', 'validity_minutes']
     * @return array|null
     */
    public function generateStandaloneQris(string $referenceNo, $amount, array $options = []): ?array
    {
        $timestamp = now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpoint = '/v1.0/qr/qr-mpm-generate';
        $url = rtrim($this->baseUrl, '/') . '/qr/qr-mpm-generate';
        $partnerId = $this->partnerId;
        $privateKey = $this->getPrivateKey();
        $channelCode = (string) ($options['channel_code'] ?? '715');
        $validityMinutes = (int) ($options['validity_minutes'] ?? 60);

        $payload = [
            'partnerReferenceNo' => (string) $referenceNo,
            'amount' => [
                'value' => number_format(round((float) $amount), 2, '.', ''),
                'currency' => 'IDR'
            ],
            'merchantId' => $partnerId,
            'validityPeriod' => now()->addMinutes($validityMinutes)->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
            'additionalInfo' => [
                'billDate' => now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
                'billDescription' => substr($options['description'] ?? ('Payment #' . $referenceNo), 0, 50),
                'channelCode' => $channelCode,
                'phoneNo' => self::sanitizePhoneNo($options['customer_phone'] ?? null)
            ]
        ];

        $requestBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = $this->generateTransactionAsymmetricSignature('POST', $endpoint, $requestBody, $timestamp, $privateKey);

        $headers = [
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => date('YmdHis') . rand(1000, 9999),
            'CHANNEL-ID' => '77001',
            'Content-Type' => 'application/json'
        ];

        Log::info('Faspay Standalone QRIS Request', [
            'company' => $this->company,
            'reference_no' => $referenceNo,
            'amount' => $amount,
            'channel_code' => $channelCode,
            'url' => $url
        ]);

        $response = Http::withoutVerifying()
            ->withHeaders($headers)
            ->withBody($requestBody, 'application/json')
            ->post($url);

        Log::info('Faspay Standalone QRIS Response', [
            'company' => $this->company,
            'reference_no' => $referenceNo,
            'status' => $response->status(),
            'body' => $response->json() ?? $response->body()
        ]);

        if ($response->successful()) {
            return $response->json();
        }

        Log::error('Faspay Standalone QRIS Error', [
            'company' => $this->company,
            'reference_no' => $referenceNo,
            'status' => $response->status(),
            'body' => $response->body()
        ]);

        return null;
    }

    /**
     * Query QRIS Payment Status via Faspay SNAP API
     *
     * @param string $originalPartnerReferenceNo
     * @param string|null $originalReferenceNo
     * @param string $channelCode
     * @return array|null
     */
    public function queryQris(string $originalPartnerReferenceNo, ?string $originalReferenceNo = null, string $channelCode = '715'): ?array
    {
        $timestamp = now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpoint = '/v1.0/qr/qr-mpm-query';
        $url = rtrim($this->baseUrl, '/') . '/qr/qr-mpm-query';
        $partnerId = $this->partnerId;
        $privateKey = $this->getPrivateKey();

        $payload = [
            'originalPartnerReferenceNo' => (string) $originalPartnerReferenceNo,
            'merchantId' => $partnerId,
            'serviceCode' => '47',
            'additionalInfo' => [
                'channelCode' => (string) $channelCode,
                'billDescription' => 'Inquiry Payment QRIS'
            ]
        ];

        if (!empty($originalReferenceNo)) {
            $payload['originalReferenceNo'] = (string) $originalReferenceNo;
        }

        $requestBody = json_encode($payload, JSON_UNESCAPED_SLASHES);
        $signature = $this->generateTransactionAsymmetricSignature('POST', $endpoint, $requestBody, $timestamp, $privateKey);

        $headers = [
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => date('YmdHis') . rand(1000, 9999),
            'CHANNEL-ID' => '77001',
            'Content-Type' => 'application/json'
        ];

        $response = Http::withoutVerifying()
            ->withHeaders($headers)
            ->withBody($requestBody, 'application/json')
            ->post($url);

        Log::info('Faspay QRIS Query Response', [
            'company' => $this->company,
            'partner_reference_no' => $originalPartnerReferenceNo,
            'status' => $response->status(),
            'body' => $response->json() ?? $response->body()
        ]);

        if ($response->successful()) {
            return $response->json();
        }

        return null;
    }

    /**
     * Direct Debit Payment (Host-to-Host)
     */
    public function directDebitPayment($order, $amount, $paymentChannelUid = '812')
    {
        // Re-align company if order specifies one
        if (!empty($order->company) && $order->company !== $this->company) {
            return (new self($order->company))->directDebitPayment($order, $amount, $paymentChannelUid);
        }

        $timestamp = now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpoint = '/v1.0/debit/payment-host-to-host';
        $url = rtrim($this->baseUrl, '/') . '/debit/payment-host-to-host';
        $partnerId = $this->partnerId;
        $privateKey = $this->getPrivateKey();
        
        // Ensure amount is string with 2 decimal places (whole Rupiah in IDR)
        $amountStr = number_format(round((float) $amount), 2, '.', '');
        
        $payload = [
            'partnerReferenceNo' => (string) $order->order_number,
            'merchantId' => $partnerId,
            'amount' => [
                'value' => $amountStr,
                'currency' => 'IDR'
            ],
            'customerEmail' => $order->user->email ?? 'customer@rasagroup.co.id',
            'customerPhone' => $order->user->phone ?? '081234567890',
            'validUpTo' => now()->addHours(24)->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
            'additionalInfo' => [
                'billDate' => now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP'),
                'channelCode' => $paymentChannelUid,
                'paymentChannelUid' => $paymentChannelUid,
                'customerName' => $order->user->name ?? 'Customer Rasa Group',
                'billDescription' => 'Payment #' . $order->order_number
            ]
        ];

        $signature = $this->generateTransactionAsymmetricSignature('POST', $endpoint, $payload, $timestamp, $privateKey);

        $headers = [
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => date('YmdHis') . rand(1000, 9999),
            'CHANNEL-ID' => '77001',
            'Content-Type' => 'application/json'
        ];

        \Log::info('Faspay SNAP Direct Debit Request', [
            'company' => $this->company,
            'url' => $url,
            'headers' => $headers,
            'payload' => $payload
        ]);

        $response = Http::withoutVerifying()
            ->withHeaders($headers)
            ->post($url, $payload);

        if ($response->successful()) {
            \Log::info('Faspay SNAP Direct Debit Response', [
                'company' => $this->company,
                'status' => $response->status(),
                'body' => $response->json()
            ]);
            return $response->json();
        }

        Log::error('Faspay SNAP Direct Debit Error', [
            'company' => $this->company,
            'url' => $url,
            'headers' => $headers,
            'payload' => $payload,
            'status' => $response->status(),
            'body' => $response->body()
        ]);

        return null;
    }

    /**
     * Direct Debit Payment Status
     */
    public function directDebitPaymentStatus($order)
    {
        // Re-align company if order specifies one
        if (!empty($order->company) && $order->company !== $this->company) {
            return (new self($order->company))->directDebitPaymentStatus($order);
        }

        $timestamp = now()->timezone('Asia/Jakarta')->format('Y-m-d\TH:i:sP');
        $endpoint = '/v1.0/debit/status';
        $url = rtrim($this->baseUrl, '/') . '/debit/status';
        $partnerId = $this->partnerId;
        $privateKey = $this->getPrivateKey();
        
        $payload = [
            'originalPartnerReferenceNo' => (string) $order->order_number,
            'merchantId' => $partnerId,
            'serviceCode' => '55'
        ];

        $signature = $this->generateTransactionAsymmetricSignature('POST', $endpoint, $payload, $timestamp, $privateKey);

        $headers = [
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => $signature,
            'X-PARTNER-ID' => $partnerId,
            'X-EXTERNAL-ID' => date('YmdHis') . rand(1000, 9999),
            'CHANNEL-ID' => '77001',
            'Content-Type' => 'application/json'
        ];

        $response = Http::withoutVerifying()
            ->withHeaders($headers)
            ->post($url, $payload);

        Log::info("Faspay SNAP Direct Debit Status Response", [
            'company' => $this->company,
            'scenario' => 'Direct Debit Payment Status',
            'request_url' => $url,
            'http_code' => $response->status(),
            'response_body' => $response->json() ?? $response->body()
        ]);

        if ($response->successful()) {
            return $response->json();
        }

        Log::error('Faspay SNAP Direct Debit Status Error', [
            'company' => $this->company,
            'url' => $url,
            'headers' => $headers,
            'payload' => $payload,
            'status' => $response->status(),
            'body' => $response->body()
        ]);

        return null;
    }
}
