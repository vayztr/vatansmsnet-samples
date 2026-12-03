<?php
// 03a - Toplu duyuru / kampanya (SMS, herkese aynı mesaj, ret linkli)
// POST /api/v1/1toN
//
// Ticari içerikli (kampanya, reklam) mesajlarda:
//  - message_content_type: "ticari" gönderin. İYS izni olmayan numaralar gönderime otomatik olarak dahil edilmez.
//    Listedeki numaraların hiçbirinin izni yoksa "gönderilecek numara bulunamadı" hatası döner ve kredi harcanmaz.
//  - add_cancel_link: true ile mesaja ret linki eklenir. Linke tıklayan numara engellenir
//    ve sonraki gönderimlerinize dahil edilmez.
//    Ret linki için hesabınızda aktif "ret linki" paketi olmalıdır; yoksa "cancel link aktif değil" hatası döner.
//
// Çalıştırma: php 03a-sms-campaign.php
require __DIR__ . '/VatanSmsClient.php';

const ADD_CANCEL_LINK = true; // hesabınızda ret linki paketi yoksa false yapın

run(function () {
    $client = new VatanSmsClient();

    // Kendi listenizden gelen numaralar. Aynı istekte çok sayıda numara gönderebilirsiniz.
    $recipients = [env('TEST_PHONE')];

    $response = $client->smsPost('/api/v1/1toN', [
        'sender' => env('VATANSMS_SENDER'),
        'message_type' => 'turkce',
        'message_content_type' => 'ticari',
        'message' => 'Hafta sonuna özel tüm ürünlerde %20 indirim! Kod: HAFTASONU20',
        'phones' => array_map('normalizePhone', $recipients),
        'add_cancel_link' => ADD_CANCEL_LINK,
        // 'send_time' => '2026-12-20 10:00:00', // ileri tarihli gönderim (Türkiye saati)
    ]);

    printJson('Yanıt', $response);
    echo "\nGeçerli numara: {$response['numberCount']}, harcanan kredi: {$response['amount']}, kalan kredi: {$response['quantity']}\n";
});
