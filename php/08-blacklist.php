<?php
// 08 - Kara liste yönetimi (SMS)
// İYS çıkışlarını ve "beni listeden çıkarın" taleplerini kara listeye işler.
// Kara listedeki numaralara gönderim yapılmaz; gönderim yanıtında bu numaralar sayılmaz.
//   1) POST /api/v1/add/blacklist     -> numara ekler (tek numara)
//   2) POST /api/v1/blacklists        -> listeyi getirir (en fazla 10.000 kayıt)
//   3) POST /api/v1/delete/blacklist  -> numarayı listeden çıkarır
//
// Numara biçimi: ülke koduyla gönderin (+905551234567). "0555..." biçimi kabul edilmez.
// Kara liste API anahtarının ait olduğu kullanıcıya aittir; alt kullanıcıların listeleri ayrıdır.
//
// Çalıştırma: php 08-blacklist.php [numara]
// Varsayılan olarak uydurma bir numara (+905000000000) eklenir ve sonunda tekrar silinir.
require __DIR__ . '/VatanSmsClient.php';

run(function () use ($argv) {
    $client = new VatanSmsClient();
    $phone = normalizePhone($argv[1] ?? '+905000000000'); // +90XXXXXXXXXX

    // 1) Ekle
    $added = $client->smsPost('/api/v1/add/blacklist', ['phone' => $phone]);
    echo $added['data'] . "\n"; // "Girdiğiniz telefon numarası(...) başarıyla kara listenize eklendi."
    // Numara zaten listedeyse hata döner: "bu numara ile kayıtlı kayıt zaten bulunmaktadır"

    // 2) Listele. "phone" alanı ülke kodu olmadan sayı olarak, ülke kodu ayrı alanda döner.
    $entries = $client->smsPost('/api/v1/blacklists', [])['data'] ?? [];
    echo "\nKara listede " . count($entries) . " numara var. Son eklenenler:\n";
    foreach (array_slice($entries, -5) as $e) {
        echo "  +{$e['country_code']}{$e['phone']} | {$e['created_at']} | {$e['added_type']}\n";
    }
    $found = (bool) array_filter($entries, fn ($e) => "+{$e['country_code']}{$e['phone']}" === $phone);
    echo "{$phone} listede: " . ($found ? 'evet' : 'hayır') . "\n";

    // 3) Sil (numara ülke koduyla, birebir eşleşmeli)
    $removed = $client->smsPost('/api/v1/delete/blacklist', ['phone' => $phone]);
    echo "\n{$removed['data']}\n";
    // Listede olmayan numara için hata döner: "veri/veriler bulunamadı"
});
