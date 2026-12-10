<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'active_payment_gateway' => env('ACTIVE_PAYMENT_GATEWAY', 'faspay'),
    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'n8n' => [
        'cis_ar_balance_url' => env('N8N_CIS_AR_BALANCE_URL', 'https://n8n.locton.id/webhook/cis-ar-balance'),
    ],

    'wms' => [
        'api_url' => env('WMS_EXTERNAL_API_URL', 'https://wmsrcapi-dev.rasagroupoffice.com/api/v1/external'),
        'api_key' => env('WMS_EXTERNAL_API_KEY', ''),
        // Key yang dipakai WMS saat memanggil webhook RasaConnect (header x-api-key).
        'webhook_key' => env('WMS_WEBHOOK_KEY') ?: env('WMS_EXTERNAL_API_KEY', ''),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'zoho' => [
        // false = tidak ada data yang dikirim ke Zoho (mis. di server dev).
        'enabled' => filter_var(env('ZOHO_ENABLED', false), FILTER_VALIDATE_BOOLEAN),
        'client_id' => env('ZOHO_CLIENT_ID'),
        'client_secret' => env('ZOHO_CLIENT_SECRET'),
        'refresh_token' => env('ZOHO_REFRESH_TOKEN'),
        'org_id' => env('ZOHO_ORG_ID'),
        // Kode akun penjualan (chart of accounts Zoho) untuk baris invoice; diskon per item ikut mengurangi akun ini.
        'sales_account_code' => env('ZOHO_SALES_ACCOUNT_CODE', '41101'),
        // Akun "Deposit To" pada Payment Receipt (Faspay Clearing, kode 11202).
        'payment_account_id' => env('ZOHO_PAYMENT_ACCOUNT_ID', '7386545000007590003'),
        // true = setelah SO/invoice dibuat, buat Package di Zoho berisi batch yang dialokasikan (batch dilacak di level paket).
        'package_with_batch' => filter_var(env('ZOHO_PACKAGE_WITH_BATCH', false), FILTER_VALIDATE_BOOLEAN),
        // true = batch yang dialokasikan ditulis di baris Invoice Zoho (tanpa Package), lewat update invoice setelah dibuat.
        // Buat Shipment Order (paket berstatus dikirim) setelah Package dibuat.
        'package_shipment' => filter_var(env('ZOHO_PACKAGE_SHIPMENT', true), FILTER_VALIDATE_BOOLEAN),
        'batch_on_invoice' => filter_var(env('ZOHO_BATCH_ON_INVOICE', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'faspay' => [
        'default' => env('FASPAY_DEFAULT_COMPANY', 'mcr'),

        // Backward-compatibility keys (points to default / RDI)
        'merchant_id' => env('FASPAY_RDI_MERCHANT_ID', env('FASPAY_MERCHANT_ID', '37020')),
        'user_id' => env('FASPAY_RDI_USER_ID', env('FASPAY_USER_ID', 'bot37020')),
        'password' => env('FASPAY_RDI_PASSWORD', env('FASPAY_PASSWORD')),
        'env' => env('FASPAY_RDI_ENV', env('FASPAY_ENV', 'dev')),
        'va_partner_id' => env('FASPAY_RDI_VA_PARTNER_ID', env('FASPAY_VA_PARTNER_ID', '37020')),
        'qris_partner_id' => env('FASPAY_RDI_QRIS_PARTNER_ID', env('FASPAY_QRIS_PARTNER_ID', '37020')),
        'snap_base_url' => env('FASPAY_SNAP_BASE_URL', 'https://debit-sandbox.faspay.co.id/v1.0'),
        'snap_client_id' => env('FASPAY_RDI_SNAP_CLIENT_ID', env('FASPAY_SNAP_CLIENT_ID', '37020')),
        'private_key_path' => env('FASPAY_RDI_SNAP_PRIVATE_KEY_PATH', env('FASPAY_SNAP_PRIVATE_KEY_PATH', 'storage/app/faspay_private_key.pem')),
        'public_key_path' => env('FASPAY_RDI_SNAP_PUBLIC_KEY_PATH', env('FASPAY_SNAP_PUBLIC_KEY_PATH', 'storage/app/37020_server.crt')),

        // Multi-company credentials
        'companies' => [
            'rdi' => [
                'code' => 'rdi',
                'name' => 'PT Rasa Distribusi Indonesia',
                'merchant_id' => env('FASPAY_RDI_MERCHANT_ID', env('FASPAY_MERCHANT_ID', '37020')),
                'user_id' => env('FASPAY_RDI_USER_ID', env('FASPAY_USER_ID', 'bot37020')),
                'password' => env('FASPAY_RDI_PASSWORD', env('FASPAY_PASSWORD')),
                'env' => env('FASPAY_RDI_ENV', env('FASPAY_ENV', 'dev')),
                'va_partner_id' => env('FASPAY_RDI_VA_PARTNER_ID', env('FASPAY_VA_PARTNER_ID', '37020')),
                'qris_partner_id' => env('FASPAY_RDI_QRIS_PARTNER_ID', env('FASPAY_QRIS_PARTNER_ID', '37020')),
                'snap_base_url' => env('FASPAY_RDI_SNAP_BASE_URL', env('FASPAY_SNAP_BASE_URL', 'https://debit-sandbox.faspay.co.id/v1.0')),
                'snap_client_id' => env('FASPAY_RDI_SNAP_CLIENT_ID', env('FASPAY_SNAP_CLIENT_ID', '37020')),
                'private_key_path' => env('FASPAY_RDI_SNAP_PRIVATE_KEY_PATH', env('FASPAY_SNAP_PRIVATE_KEY_PATH', 'storage/app/faspay_private_key.pem')),
                'public_key_path' => env('FASPAY_RDI_SNAP_PUBLIC_KEY_PATH', env('FASPAY_SNAP_PUBLIC_KEY_PATH', 'storage/app/37020_server.crt')),
                'va_prefixes' => [
                    'faspay_permata_va'  => env('FASPAY_RDI_VA_PERMATA', '735161'),
                    'faspay_mandiri_va'  => env('FASPAY_RDI_VA_MANDIRI', '88558010'),
                    'faspay_bri_va'      => env('FASPAY_RDI_VA_BRI', ''),
                    'faspay_cimb_va'     => env('FASPAY_RDI_VA_CIMB', '222550'),
                    'faspay_bni_va'      => env('FASPAY_RDI_VA_BNI', ''),
                    'faspay_sinarmas_va' => env('FASPAY_RDI_VA_SINARMAS', '885648'),
                    'faspay_maybank_va'  => env('FASPAY_RDI_VA_MAYBANK', '78218052'),
                    'faspay_danamon_va'  => env('FASPAY_RDI_VA_DANAMON', '797039'),
                    'faspay_bsi_va'      => env('FASPAY_RDI_VA_BSI', '12601021'),
                    'faspay_bca_va'      => env('FASPAY_RDI_VA_BCA', ''),
                ],
            ],

            'mcr' => [
                'code' => 'mcr',
                'name' => 'PT Multi Citra Rasa',
                'merchant_id' => env('FASPAY_MCR_MERCHANT_ID'),
                'user_id' => env('FASPAY_MCR_USER_ID'),
                'password' => env('FASPAY_MCR_PASSWORD'),
                'env' => env('FASPAY_MCR_ENV', env('FASPAY_ENV', 'dev')),
                'va_partner_id' => env('FASPAY_MCR_VA_PARTNER_ID'),
                'qris_partner_id' => env('FASPAY_MCR_QRIS_PARTNER_ID'),
                'snap_base_url' => env('FASPAY_MCR_SNAP_BASE_URL', env('FASPAY_SNAP_BASE_URL', 'https://debit-sandbox.faspay.co.id/v1.0')),
                'snap_client_id' => env('FASPAY_MCR_SNAP_CLIENT_ID'),
                'private_key_path' => env('FASPAY_MCR_SNAP_PRIVATE_KEY_PATH', 'storage/app/faspay/mcr/faspay_private_key.pem'),
                'public_key_path' => env('FASPAY_MCR_SNAP_PUBLIC_KEY_PATH', 'storage/app/faspay/mcr/faspay_public_key.pem'),
                'va_prefixes' => [
                    'faspay_permata_va'  => env('FASPAY_MCR_VA_PERMATA', '735136'),
                    'faspay_mandiri_va'  => env('FASPAY_MCR_VA_MANDIRI', '88558038'),
                    'faspay_bri_va'      => env('FASPAY_MCR_VA_BRI', ''),
                    'faspay_cimb_va'     => env('FASPAY_MCR_VA_CIMB', '222555'),
                    'faspay_bni_va'      => env('FASPAY_MCR_VA_BNI', '9881236387'),
                    'faspay_sinarmas_va' => env('FASPAY_MCR_VA_SINARMAS', '885655'),
                    'faspay_maybank_va'  => env('FASPAY_MCR_VA_MAYBANK', '78218638'),
                    'faspay_danamon_va'  => env('FASPAY_MCR_VA_DANAMON', '797055'),
                    'faspay_bsi_va'      => env('FASPAY_MCR_VA_BSI', '12601038'),
                    'faspay_bca_va'      => env('FASPAY_MCR_VA_BCA', '19005022'),
                ],
            ],
        ],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URL'),
        'maps_api_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'ekspedisiku' => [
        'token' => env('EKSPEDISIKU_TOKEN'),
        'base_url' => env('EKSPEDISIKU_BASE_URL', 'http://localhost:8000/api'),
        /** Fallback kode pos pengirim (warehouse) bila tidak ada di DB; Lion Parcel wajib isi. */
        'default_sender_postal_code' => env('EKSPEDISIKU_DEFAULT_SENDER_POSTAL', ''),
        'lalamove_service_type' => env('EKSPEDISIKU_LALAMOVE_SERVICE_TYPE', 'MOTORCYCLE'),
    ],

    'lalamove' => [
        'api_key' => env('LALAMOVE_API_KEY'),
        'api_secret' => env('LALAMOVE_API_SECRET'),
        // Verifikasi tanda tangan webhook (HMAC-SHA256 dgn API secret). Aktifkan setelah dicocokkan dengan sandbox.
        'webhook_verify' => (bool) env('LALAMOVE_WEBHOOK_VERIFY', false),
        // Booking ulang otomatis jika driver menolak / order kedaluwarsa (maks. lalamove_max_rebook kali).
        'auto_rebook' => (bool) env('LALAMOVE_AUTO_REBOOK', false),
        'max_rebook' => (int) env('LALAMOVE_MAX_REBOOK', 3),
        'base_url' => env('LALAMOVE_BASE_URL', 'https://rest.sandbox.lalamove.com'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Finance Approval External Notification
    |--------------------------------------------------------------------------
    | POST otomatis ke pihak eksternal saat transaksi butuh approval finance
    | (contoh: order Term of Payment dengan finance_approved = 0).
    */
    'finance_approval' => [
        'webhook_url' => env('FINANCE_APPROVAL_WEBHOOK_URL'),
        'webhook_token' => env('FINANCE_APPROVAL_WEBHOOK_TOKEN'),
        'webhook_secret' => env('FINANCE_APPROVAL_WEBHOOK_SECRET'),
        'timeout' => env('FINANCE_APPROVAL_WEBHOOK_TIMEOUT', 15),
        'enabled' => env('FINANCE_APPROVAL_WEBHOOK_ENABLED', true),
        'x_token' => env('FINANCE_APPROVAL_X_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | External QRIS Integration
    |--------------------------------------------------------------------------
    | API Key proteksi untuk endpoint generate & query QRIS yang diakses aplikasi lain.
    */
    // Kunci bersama (X-API-KEY) yang diterima semua endpoint server-to-server RasaConnect,
    // berdampingan dengan kunci lama tiap service (lihat App\Support\ApiKey).
    'rasaconnect' => [
        'api_key' => env('RASACONNECT_API_KEY'),
    ],

    'external_qris' => [
        'api_key' => env('EXTERNAL_QRIS_API_KEY', 'rasa-qris-secret-key-2026'),
        'default_callback_url' => env('EXTERNAL_QRIS_DEFAULT_CALLBACK_URL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Meta WhatsApp Cloud API Configuration
    |--------------------------------------------------------------------------
    */
    'meta_wa' => [
        'token' => env('META_WA_TOKEN'),
        'phone_number_id' => env('META_WA_PHONE_NUMBER_ID'),
        'api_version' => env('META_WA_API_VERSION', 'v25.0'),
        'otp_template' => env('META_WA_OTP_TEMPLATE', 'otp_register'),
        'otp_template_lang' => env('META_WA_OTP_TEMPLATE_LANG', 'en'),
        // Template WA tagihan untuk pembeli saat checkout. Kosong = tidak dikirim.
        'payment_template' => env('META_WA_PAYMENT_TEMPLATE'),
        'order_notification_template' => env('META_WA_ORDER_NOTIFICATION_TEMPLATE', 'rasaconnect_notifikasi_order_baru'),
        // Template Meta "pesanan siap diambil" (6 parameter: nama, no. pesanan, lokasi, waktu siap, catatan, link).
        // Kosong = kirim teks biasa (hanya sampai bila pembeli membalas dalam 24 jam terakhir).
        'pickup_ready_template' => env('META_WA_PICKUP_READY_TEMPLATE'),
        // Template lain (kosong = kirim teks via Meta, hanya sampai dalam jendela 24 jam):
        // tracking: {{1}} nama, {{2}} no. pesanan, {{3}} ekspedisi, {{4}} no. resi, {{5}} link
        'tracking_template' => env('META_WA_TRACKING_TEMPLATE'),
        // serah terima: {{1}} nama, {{2}} no. pesanan, {{3}} waktu, {{4}} link
        'pickup_handover_template' => env('META_WA_PICKUP_HANDOVER_TEMPLATE'),
        // status DRiiPPreneur: {{1}} nama, {{2}} status
        'driippreneur_status_template' => env('META_WA_DRIIPPRENEUR_STATUS_TEMPLATE'),
        // pesanan sampai / selesai: {{1}} nama, {{2}} no. pesanan, {{3}} link
        'delivered_template' => env('META_WA_DELIVERED_TEMPLATE'),
        'completed_template' => env('META_WA_COMPLETED_TEMPLATE'),
        'template_lang' => env('META_WA_TEMPLATE_LANG', 'id'),
        'provider' => env('WHATSAPP_PROVIDER', 'meta'),
    ],

];

