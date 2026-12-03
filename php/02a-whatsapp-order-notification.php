<?php
// 02a - Sipariş / kargo bildirimi (WhatsApp, kişiye özel mesaj)
// Her alıcıya farklı içerik gönderir: POST /bulk/wp/nton
// Önizleme adımı yoktur, istek kabul edildiği anda gönderim başlar.
//
// Çalıştırma: php 02a-whatsapp-order-notification.php
require __DIR__ . '/VatanSmsClient.php';

run(function () {
    $client = new VatanSmsClient();
    $regId = env('VATANSMS_REG_ID');

    // Kendi sisteminizden gelen siparişler (örnek veri)
    $orders = [
        ['phone' => env('TEST_PHONE'), 'name' => 'Ayşe', 'order_no' => 'SP-10023', 'cargo' => 'Yurtiçi Kargo', 'tracking' => '7300123456'],
    ];

    $response = $client->wpRequest('POST', '/bulk/wp/nton', json: [
        // 'send_date' => '2026-12-17T13:15:00+03:00', // ileri tarihli gönderim için (saat dilimi zorunlu)
        'messages' => array_map(fn ($o) => [
            'reg_id' => $regId,
            'target' => normalizePhone($o['phone']), // +905551234567
            'message' => "Merhaba {$o['name']}, {$o['order_no']} numaralı siparişiniz kargoya verildi.\n"
                . "Kargo: {$o['cargo']}\nTakip no: {$o['tracking']}",
        ], $orders),
    ]);

    printJson('Yanıt', $response);
    // Her mesaj için ayrı bir reportId döner. Teslimat durumunu sorgulamak için saklayın.
    foreach ($response['reports'] ?? [] as $r) {
        echo "{$r['phone']} -> reportId: {$r['reportId']}\n";
    }
});
