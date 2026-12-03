<?php
// 06 - WhatsApp → SMS yedekli gönderim
//   1) POST /bulk/wp/nton                 -> mesajları WhatsApp ile gönderir (her mesaja bir reportId)
//   2) GET  /reports?source=1&report_id=  -> her mesajın durumunu kesinleşene kadar sorgular
//   3) POST /api/v1/NtoN                  -> WhatsApp'a ulaşmayan numaralara aynı mesajı SMS ile gönderir
//
// WhatsApp durumları (docs/status-codes.md):
//   1 Başarılı | 2 Başarısız | 3 Numara WhatsApp kullanmıyor | 4 Beklemede | 5 Duraklatıldı
// 2 ve 3 durumundaki mesajların WhatsApp kredisi otomatik iade edilir; bu örnek onları SMS ile tekrar gönderir.
//
// Gerçek uygulamada reportId'leri veritabanınıza kaydedip sorgulamayı arka plandaki bir işte (cron/queue) yapın;
// bu örnek anlaşılır olması için tek seferde bekler.
//
// Çalıştırma: php 06-whatsapp-sms-fallback.php
require __DIR__ . '/VatanSmsClient.php';

const POLL_INTERVAL_SECONDS = 15;   // sorgulama aralığı
const MAX_WAIT_SECONDS = 600;       // en fazla bekleme süresi
const FINAL_STATES = [1, 2, 3];
const FALLBACK_STATES = [2, 3];

run(function () {
    $client = new VatanSmsClient();

    // Gönderilecek mesajlar (örnek veri)
    $messages = [
        ['phone' => env('TEST_PHONE'), 'text' => "Randevunuz yarın saat 15:00'te. İptal için bizi arayın."],
    ];

    // 1) WhatsApp ile gönder
    $sent = $client->wpRequest('POST', '/bulk/wp/nton', json: ['messages' => array_map(fn ($m) => [
        'reg_id' => env('VATANSMS_REG_ID'),
        'target' => normalizePhone($m['phone']),
        'message' => $m['text'],
    ], $messages)]);

    // reportId -> mesaj eşlemesi (yanıt, gönderilen sırayla her mesaj için bir rapor döner)
    $pending = [];
    foreach ($sent['reports'] as $i => $r) {
        $pending[$r['reportId']] = $messages[$i] + ['state' => 4];
    }
    echo count($pending) . " WhatsApp mesajı gönderildi, sonuçlar bekleniyor...\n";

    // 2) Durumları kesinleşene kadar sorgula
    $results = [];
    $deadline = time() + MAX_WAIT_SECONDS;
    while ($pending && time() < $deadline) {
        sleep(POLL_INTERVAL_SECONDS);
        foreach ($pending as $reportId => $msg) {
            $rows = $client->wpRequest('GET', '/reports', query: ['source' => 1, 'report_id' => $reportId])['wp'] ?? [];
            $state = $rows[0]['state'] ?? 4;
            if (in_array($state, FINAL_STATES, true)) {
                $results[$reportId] = ['state' => $state] + $msg;
                unset($pending[$reportId]);
                echo '  ' . normalizePhone($msg['phone']) . ": durum {$state}\n";
            }
        }
    }

    // Süre dolduğunda hâlâ bekleyen mesajlar için SMS gönderilmez: WhatsApp mesajı daha sonra
    // iletilirse kişiye aynı mesaj iki kez ulaşır. Bunları bir sonraki kontrolde tekrar sorgulayın.
    foreach ($pending as $msg) {
        echo '  ' . normalizePhone($msg['phone']) . ": hâlâ beklemede\n";
    }

    // 3) WhatsApp'a ulaşamayanlara SMS gönder
    $fallback = array_values(array_filter($results, fn ($m) => in_array($m['state'], FALLBACK_STATES, true)));
    if (!$fallback) {
        echo "\nSMS ile tekrar gönderilecek numara yok.\n";
        return;
    }

    $sms = $client->smsPost('/api/v1/NtoN', [
        'sender' => env('VATANSMS_SENDER'),
        'message_type' => 'turkce',
        'message_content_type' => 'bilgi',
        'phones' => array_map(fn ($m) => ['phone' => normalizePhone($m['phone']), 'message' => $m['text']], $fallback),
    ]);
    printJson("\n" . count($fallback) . ' numaraya SMS gönderildi', $sms);
});
