<?php
// 07 - WhatsApp cihaz bağlama ve kontrol (kendi paneli olan firmalar için)
//   connect: POST /wp/login/code     -> eşleştirme kodu ve regId alır
//            POST /wp/device/check   -> bağlantı tamamlanana kadar sorgular
//   list   : GET  /wp/device         -> bağlı cihazları listeler
//   remove : DELETE /wp/delete/:reg_id -> cihazı hesaptan kaldırır
//
// Önemli:
//  - Bağlantı, /wp/device/check yanıtında "is_connect": true görüldüğünde tamamlanır ve cihaz hesaba o anda
//    kaydedilir. Kod girildikten sonra bu ucu mutlaka çağırın; çağrılmazsa cihaz listede görünmez.
//  - DELETE /wp/delete/:reg_id cihazı hesabınızdan kaldırır, telefondaki WhatsApp bağlantısını kapatmaz.
//    Telefonda da kapatmak için: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap.
//  - Gelen mesajları almak (senaryo 04) için hesapta Gelen Mesajlar paketi cihaz BAĞLANMADAN ÖNCE aktif olmalıdır.
//  - Hesabın cihaz hakkı doluysa: "maksimum cihaz sayısına ulaşıldı, ..." hatası döner.
//
// Çalıştırma:
//   php 07-whatsapp-device.php connect 05551234567   # telefonu bağlar
//   php 07-whatsapp-device.php list
//   php 07-whatsapp-device.php remove <reg_id>
require __DIR__ . '/VatanSmsClient.php';

const POLL_INTERVAL_SECONDS = 5;
const MAX_WAIT_SECONDS = 180;

function connectDevice(VatanSmsClient $client, string $phoneArg): void
{
    $phone = normalizePhone($phoneArg); // ülke kodu zorunlu: +905551234567

    // 1) Eşleştirme kodu al
    $login = $client->wpRequest('POST', '/wp/login/code', json: ['phone' => $phone])['data'];
    $code = $login['code'];
    $regId = $login['regId']; // dikkat: bu uçta alan adı "regId"
    echo "\nEşleştirme kodu: {$code}\n";
    echo "Telefonda: WhatsApp > Bağlı cihazlar > Cihaz bağla > \"Bunun yerine telefon numarasıyla bağla\"\n";
    echo "adımlarını izleyip bu kodu girin. Bağlantı bekleniyor...\n";

    // 2) Bağlantı tamamlanana kadar sorgula
    $deadline = time() + MAX_WAIT_SECONDS;
    while (time() < $deadline) {
        sleep(POLL_INTERVAL_SECONDS);
        $check = $client->wpRequest('POST', '/wp/device/check', json: ['reg_id' => $regId, 'phone' => $phone])['data'];
        if (!empty($check['is_connect'])) {
            echo "\nBağlandı. reg_id: {$regId}\n";
            echo "Bu değeri gönderimlerde kullanmak için .env dosyasına VATANSMS_REG_ID olarak yazın.\n";
            return;
        }
    }
    echo "\nSüre doldu, bağlantı tamamlanmadı. Yeni kod almak için komutu tekrar çalıştırın.\n";
}

function listDevices(VatanSmsClient $client): void
{
    $devices = $client->wpRequest('GET', '/wp/device')['data'] ?? [];
    if (!$devices) {
        echo "Bağlı cihaz yok.\n";
    }
    foreach ($devices as $d) {
        $status = !empty($d['logout_date']) ? "bağlantı kopmuş ({$d['logout_date']})" : 'bağlı';
        $name = ($d['push_name'] ?? '') ?: '-';
        echo "reg_id: {$d['registration_id']}  numara: {$d['device_number']}  ad: {$name}  durum: {$status}\n";
    }
}

function removeDevice(VatanSmsClient $client, string $regId): void
{
    $res = $client->wpRequest('DELETE', '/wp/delete/' . rawurlencode($regId));
    printJson('Yanıt', $res); // { "data": { "message": "Cihaz başarıyla silindi", "is_deleted": true } }
    echo "\nCihaz hesaptan kaldırıldı. Telefonda da kapatmak için: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap.\n";
}

run(function () use ($argv) {
    $client = new VatanSmsClient();
    [$command, $arg] = [$argv[1] ?? '', $argv[2] ?? null];

    match (true) {
        $command === 'connect' && $arg !== null => connectDevice($client, $arg),
        $command === 'list' => listDevices($client),
        $command === 'remove' && $arg !== null => removeDevice($client, $arg),
        default => print("Kullanım: php 07-whatsapp-device.php connect <telefon> | list | remove <reg_id>\n"),
    };
});
