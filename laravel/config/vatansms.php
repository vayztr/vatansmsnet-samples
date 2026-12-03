<?php

return [

    /*
    | Panel > Sistem > Api Entegrasyonu sayfasındaki API anahtarınız.
    | SMS uçlarında istek gövdesinde (api_key), WhatsApp uçlarında X-Api-Key header'ında gönderilir;
    | bu ayrımı VatanSmsClient sizin yerinize yapar.
    */
    'api_key' => env('VATANSMS_API_KEY'),

    'base_url' => env('VATANSMS_BASE_URL', 'https://api.vatansms.net'),

    // Onaylı SMS başlığınız (birebir aynı yazılmalı). Listesi: php artisan vatansms:check
    'sender' => env('VATANSMS_SENDER'),

    // WhatsApp gönderimi yapacak cihazın reg_id değeri. Listesi: php artisan vatansms:check
    'reg_id' => env('VATANSMS_REG_ID'),

    'timeout' => (int) env('VATANSMS_TIMEOUT', 30),

    'otp' => [
        'length' => 6,
        'ttl_seconds' => 180,          // kodun geçerlilik süresi
        'max_attempts' => 5,           // aynı koda en fazla deneme
        'resend_after_seconds' => 60,  // aynı numaraya yeni kod için bekleme süresi
    ],

];
