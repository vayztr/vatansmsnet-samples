<?php
// 05 - Raporlama ve bakiye takibi
//   1) Bakiye: SMS kredisi (POST /api/v1/user/information) ve WhatsApp kredisi (GET /user/detail)
//   2) SMS: son 7 günün gönderimleri (POST /api/v1/report/between) ve bir gönderimin
//      numara bazında sonucu (POST /api/v1/report/detail)
//   3) WhatsApp: son gönderimler (GET /reports/multi) ve bir gönderimin numara bazında sonucu (GET /reports)
//
// Durum kodları ve hangi kimliğin hangi uçla sorgulanacağı: docs/status-codes.md
// SMS rapor uçları yalnızca ana hesabın API anahtarıyla çalışır.
//
// Çalıştırma: php 05-reports-and-balance.php [sms-id] [whatsapp-report-id]
//   sms-id             : SMS gönderim yanıtındaki "id" (ör. 14528263)
//   whatsapp-report-id : WhatsApp gönderim yanıtındaki "reportId" / "report_id"
// Verilmezse son gönderimler kullanılır.
require __DIR__ . '/VatanSmsClient.php';

const WP_STATES = [1 => 'Başarılı', 2 => 'Başarısız', 3 => 'WhatsApp kullanmıyor', 4 => 'Beklemede', 5 => 'Duraklatıldı'];

// report/between start_date / end_date UTC olarak yorumlanır ("YYYY-MM-DD HH:mm:ss").
// Yanıttaki tarihler ise Türkiye saatiyle döner.
function utc(DateTimeImmutable $date): string
{
    return $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
}

run(function () use ($argv) {
    $client = new VatanSmsClient();
    $smsIdArg = $argv[1] ?? null;
    $wpReportIdArg = $argv[2] ?? null;

    // 1) Bakiye
    $info = $client->smsPost('/api/v1/user/information', []);
    $detail = $client->wpRequest('GET', '/user/detail'); // hesap bilgileri de döner; yalnızca kredileri kullanıyoruz
    echo "SMS kredisi: {$info['data']['credit']}   WhatsApp kredisi: {$detail['data']['wp_credit']}\n";

    // 2) SMS raporları
    $now = new DateTimeImmutable();
    $smsList = $client->smsPost('/api/v1/report/between', [
        'start_date' => utc($now->modify('-7 days')),
        'end_date' => utc($now),
    ])['data'] ?? []; // gönderim yoksa null döner
    echo "\nSon 7 günde " . count($smsList) . " SMS gönderimi:\n";
    foreach (array_slice($smsList, 0, 5) as $s) {
        echo "  id {$s['id']} | {$s['created_at']} | {$s['count']} numara, {$s['success']} başarılı, {$s['fail']} başarısız | {$s['sender']}\n";
    }

    $smsId = $smsIdArg ?? ($smsList[0]['id'] ?? null);
    if ($smsId) {
        $rows = $client->smsPost('/api/v1/report/detail', ['report_id' => (int) $smsId])['data'] ?? [];
        echo "\nSMS {$smsId} numara bazında sonuç:\n";
        foreach ($rows as $r) {
            echo "  {$r['phone']}: " . ($r['status_description'] ?: 'Sonuç bekleniyor') . "\n";
        }
    }

    // 3) WhatsApp raporları
    $multi = $client->wpRequest('GET', '/reports/multi', query: ['source' => 1, 'page' => 1, 'count' => 5]);
    $wpList = $multi['wp'] ?? [];
    echo "\nSon WhatsApp gönderimleri (toplam {$multi['wpTotalCount']}):\n";
    foreach ($wpList as $w) {
        $status = $w['state'] === 1 ? 'tamamlandı' : (WP_STATES[$w['state']] ?? $w['state']);
        echo "  {$w['report_id']} | {$w['campaign_name']} | {$w['total_count']} numara, {$w['success']} başarılı, {$w['fail']} başarısız | {$status}\n";
    }

    $wpReportId = $wpReportIdArg ?? ($wpList[0]['report_id'] ?? null);
    if ($wpReportId) {
        $rows = $client->wpRequest('GET', '/reports', query: [
            'source' => 1, 'report_id' => $wpReportId, 'page' => 1, 'count' => 100,
        ])['wp'] ?? [];
        echo "\nWhatsApp {$wpReportId} numara bazında sonuç:\n";
        foreach ($rows as $r) {
            $read = !empty($r['is_read']) ? ' (okundu)' : '';
            echo "  +{$r['country_code']}{$r['phone']}: " . (WP_STATES[$r['state']] ?? $r['state']) . "{$read}\n";
        }
    }
});
