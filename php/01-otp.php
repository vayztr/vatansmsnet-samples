<?php
// 01 - OTP / doğrulama kodu (SMS)
// Üyelik, giriş (2FA) ve şifre sıfırlama için tek kullanımlık kod gönderir.
//
// Kodu SİZ üretir ve SİZ doğrularsınız: API yalnızca SMS'i iletir.
// Üretilen kodu kendi veritabanınızda/önbelleğinizde kısa bir süreyle (ör. 3 dk) saklayın.
//
// Çalıştırma: php 01-otp.php
require __DIR__ . '/VatanSmsClient.php';

run(function () {
    $client = new VatanSmsClient();
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

    $response = $client->smsPost('/api/v1/otp', [
        'sender' => env('VATANSMS_SENDER'), // onaylı başlığınız, birebir aynı yazılmalı
        'message_type' => 'turkce',         // mesajda Türkçe karakter var (ş, ı, ğ...)
        'message' => "Doğrulama kodunuz: {$code}. Bu kodu kimseyle paylaşmayın.",
        'phones' => [normalizePhone(env('TEST_PHONE'))],
        // OTP mesajlarına ret linki eklemeyin (add_cancel_link varsayılan: false)
    ]);

    printJson('Yanıt', $response);
    echo "\nGönderilen kod: {$code}  (rapor id: {$response['id']}, harcanan kredi: {$response['amount']})\n";
});
