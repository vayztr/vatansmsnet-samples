<?php
// 03b - Toplu duyuru / kampanya (WhatsApp, görsel veya PDF ekli)
// İki adımlıdır:
//   1) POST /bulk/preview/wp  (multipart/form-data) -> numaraları kontrol eder, krediyi hesaplar, bir "id" döner
//   2) POST /bulk/wp          (JSON: { id })        -> gönderimi başlatır
// Önizleme 120 saniye geçerlidir; ikinci adımı bu süre içinde çağırın.
//
// Çalıştırma: php 03b-whatsapp-campaign-with-file.php [dosya-yolu]
require __DIR__ . '/VatanSmsClient.php';

run(function () use ($argv) {
    $client = new VatanSmsClient();
    $filePath = $argv[1] ?? null; // isteğe bağlı: ./kampanya.jpg veya ./katalog.pdf

    $form = [
        'reg_id' => env('VATANSMS_REG_ID'),
        'message' => 'Yeni sezon kataloğumuz yayında! Detaylar ekte.',
        // Numaralar virgülle ayrılır ve MUTLAKA "+" ile başlamalıdır, yoksa geçersiz sayılır.
        'numbers' => implode(',', array_map('normalizePhone', [env('TEST_PHONE')])),
        'campaign_name' => 'Yeni sezon kataloğu',
        'now' => 'true',
        'send_speed' => '1',
        // İleri tarih için: 'now' => 'false', 'send_date' => '2026-12-20T10:00:00+03:00'
    ];
    if ($filePath) {
        $form['bulk_wp_file'] = new CURLFile($filePath, mime_content_type($filePath) ?: null, basename($filePath));
    }
    // Numaraları Excel ile yüklemek için: $form['bulk_wp_excel_numbers'] = new CURLFile('numaralar.xlsx');

    $p = $client->wpRequest('POST', '/bulk/preview/wp', form: $form)['data'];
    echo "\nÖnizleme: geçerli {$p['count_valid_numbers']}, geçersiz {$p['count_invalid_numbers']}, "
        . "kara listede {$p['count_blacklisted_numbers']}, harcanacak kredi {$p['total_wp_credit']}, "
        . "gönderim sonrası kalan {$p['wp_credit_after_send']}\n";
    if ($p['count_invalid_numbers'] > 0) {
        echo 'Geçersiz numaralar: ' . implode(', ', $p['top10_invalid_numbers'] ?? []) . "\n";
    }

    if ($p['count_valid_numbers'] === 0) {
        echo "Gönderilecek geçerli numara yok, gönderim yapılmadı.\n";
        return;
    }

    $sent = $client->wpRequest('POST', '/bulk/wp', json: ['id' => $p['id']]);
    printJson('Gönderim yanıtı', $sent);
    echo "\nreport_id: {$sent['data']['report_id']}\n";
});
