<?php
// 10 - WhatsApp Business: onaylı şablonla gönderim ve kampanya raporu (resmi WhatsApp API'si)
//   POST /api/v1/wabusiness/template/send          -> şablonla kampanya oluşturur (her alıcıya kendi değişkenleri)
//   GET  /api/v1/wabusiness/campaigns/:id/reports  -> alıcı bazında gönderim durumu
//
// Önemli (ayrıntılar: docs/whatsapp-business.md):
//  - business_device_id: Panel > WhatsApp Business > Numaralarım sayfasındaki "Phone Number ID" (metin).
//  - template_id: onaylı (APPROVED) şablonun Meta kimliği.
//  - Şablon değişkenleri (params.body) şablondaki sırayla verilir: {{1}}, {{2}} ...
//  - Gönderim hızı için requests_per_minute veya complete_in_seconds zorunludur.
//  - Kara listedeki numaralar atlanır ve yanıtta "warnings" olarak döner.
//
// Çalıştırma: php 10-wabusiness-template.php
require __DIR__ . '/VatanSmsClient.php';

const REPORT_STATUS = [1 => 'Bekliyor', 2 => 'Gönderildi', 3 => 'Başarısız', 4 => 'İletildi', 5 => 'Okundu', 6 => 'Kuyrukta'];

run(function () {
    $client = new VatanSmsClient();

    // Örnek şablon gövdesi: "Merhaba {{1}}, {{2}} numaralı siparişiniz kargoya verildi."
    $recipients = [['phone' => env('TEST_PHONE'), 'name' => 'Ayşe', 'order_no' => 'SP-10023']];

    $res = $client->wpRequest('POST', '/api/v1/wabusiness/template/send', json: [
        'business_device_id' => env('VATANSMS_WABA_PHONE_NUMBER_ID'),
        'template_id' => env('VATANSMS_WABA_TEMPLATE_ID'),
        'campaign_name' => 'Kargo bildirimi',
        'requests_per_minute' => 60,
        // 'send_date' => '2026-12-20T10:00:00+03:00', // ileri tarihli gönderim
        // Görsel başlıklı şablonlarda: 'image_url' => 'https://.../urun.jpg'
        'recipients' => array_map(fn ($r) => [
            'to' => waNumber($r['phone']), // 905551234567
            'params' => ['body' => [['value' => $r['name']], ['value' => $r['order_no']]]], // {{1}}, {{2}}
        ], $recipients),
    ]);

    printJson('Yanıt', $res);
    $campaignId = $res['data']['campaign_id'];
    foreach ($res['warnings'] ?? [] as $w) {
        echo "Atlandı: {$w['to']} ({$w['message']})\n";
    }

    // Kampanya kuyruğa alınır; birkaç saniye sonra alıcı bazındaki durumu sorgula.
    // Kesin sonuçlar (iletildi/okundu/başarısız) için webhook kullanın: senaryo 15.
    sleep(10);
    $reports = $client->wpRequest('GET', "/api/v1/wabusiness/campaigns/{$campaignId}/reports", query: ['count' => 50]);
    echo "\nKampanya {$campaignId} raporu:\n";
    foreach ($reports['data']['reports'] ?? [] as $r) {
        $error = !empty($r['error']) ? " ({$r['error']})" : '';
        echo "  {$r['to']}: " . (REPORT_STATUS[$r['status']] ?? $r['status']) . "{$error}\n";
    }
});
