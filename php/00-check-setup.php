<?php
// 00 - Kurulum kontrolü
// API anahtarınızın çalıştığını doğrular. .env dosyasına yazmanız gereken
// SMS başlığını (VATANSMS_SENDER) ve WhatsApp cihazının reg_id değerini (VATANSMS_REG_ID) listeler.
//
// Çalıştırma: php 00-check-setup.php
require __DIR__ . '/VatanSmsClient.php';

run(function () {
    $client = new VatanSmsClient();

    // SMS başlıkları: POST /api/v1/senders  (api_key gövdede)
    $senders = $client->smsPost('/api/v1/senders', [])['data'] ?? []; // kayıt yoksa data: null döner
    echo "\nSMS başlıklarınız (VATANSMS_SENDER):\n";
    if (!$senders) {
        echo "  - Tanımlı başlık yok. Panelden başlık başvurusu yapın.\n";
    }
    foreach ($senders as $s) {
        echo "  - {$s['sender']}\n";
    }

    // WhatsApp cihazları: GET /wp/device  (X-Api-Key header)
    $devices = $client->wpRequest('GET', '/wp/device')['data'] ?? [];
    echo "\nWhatsApp cihazlarınız (VATANSMS_REG_ID):\n";
    if (!$devices) {
        echo "  - Bağlı cihaz yok. Panelden WhatsApp numaranızı bağlayın.\n";
    }
    foreach ($devices as $d) {
        $status = !empty($d['logout_date']) ? "bağlantı kopmuş ({$d['logout_date']})" : 'bağlı';
        echo "  - reg_id: {$d['registration_id']}  numara: {$d['device_number']}  durum: {$status}\n";
    }

    echo "\nKurulum tamam: API anahtarınız çalışıyor.\n";
});
