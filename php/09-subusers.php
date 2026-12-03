<?php
// 09 - Alt kullanıcı yönetimi (bayi, şube, departman hesapları)
//   POST   /api/v1/senders -> ana hesabın başlıkları (alt kullanıcıya verilecek başlık id'leri)
//   POST   /subuser        -> alt kullanıcı oluşturur (yanıt id döndürmez)
//   GET    /subuser        -> alt kullanıcıları listeler (yeni oluşturulanın id'si buradan bulunur)
//   GET    /subuser/:id    -> tek alt kullanıcı
//   PUT    /subuser/:id    -> günceller
//   DELETE /subuser/:id    -> siler; alt kullanıcıda kalan kredi ana hesaba iade edilir
//
// Önemli (ayrıntılar: docs/subusers.md):
//  - Tüm alanlar JSON gövdede gönderilir (query string kullanılmaz).
//  - sms_credit_limit / wp_credit_limit: ana hesabınızdan DÜŞÜLÜP alt kullanıcıya aktarılır.
//  - senders: ANA hesabın başlık id'leri (/api/v1/senders yanıtındaki "id").
//  - PUT tam güncellemedir: name, surname, username, phone, email her seferinde gönderilir;
//    senders listesi alt kullanıcının başlıklarını TAMAMEN değiştirir (boş liste = tüm başlıkları kaldırır).
//  - Yeni alt kullanıcının panel yetkileri kapalı başlar; yetkileri panelden verin.
//
// Bu örnek hesabınızda bir deneme alt kullanıcısı oluşturur ve sonunda siler.
//
// Çalıştırma: php 09-subusers.php
require __DIR__ . '/VatanSmsClient.php';

const SMS_CREDIT_LIMIT = 0; // alt kullanıcıya aktarılacak SMS kredisi (ana hesaptan düşülür)
const WP_CREDIT_LIMIT = 0;  // alt kullanıcıya aktarılacak WhatsApp kredisi (ana hesaptan düşülür)

run(function () {
    $client = new VatanSmsClient();

    // 1) Alt kullanıcıya verilecek başlığın id'sini bul (ana hesabın başlıkları)
    $senders = $client->smsPost('/api/v1/senders', [])['data'] ?? [];
    $sender = current(array_filter($senders, fn ($s) => $s['sender'] === env('VATANSMS_SENDER')));
    if (!$sender) {
        throw new RuntimeException('"' . env('VATANSMS_SENDER') . '" başlığı bulunamadı.');
    }

    // 2) Oluştur. Kullanıcı adı, telefon ve e-posta sistem genelinde benzersiz olmalıdır.
    $suffix = substr((string) (int) (microtime(true) * 1000), -7);
    $subUser = [
        'name' => 'Kadıköy',
        'surname' => 'Şubesi',
        'username' => "sube_{$suffix}",
        'password' => bin2hex(random_bytes(4)) . '!7a', // alt kullanıcının panel giriş şifresi
        'phone' => "+90500{$suffix}", // ülke koduyla
        'email' => "sube_{$suffix}@example.com",
        'sms_credit_limit' => SMS_CREDIT_LIMIT,
        'wp_credit_limit' => WP_CREDIT_LIMIT,
        'senders' => [$sender['id']],
    ];
    $created = $client->wpRequest('POST', '/subuser', json: $subUser);
    echo "Oluşturma: {$created['data']}\n"; // "işlem başarılı"

    // 3) Yanıt id döndürmediği için listeden kullanıcı adıyla bul
    $users = $client->wpRequest('GET', '/subuser')['data'] ?? []; // alt kullanıcı yoksa null döner
    $mine = current(array_filter($users, fn ($u) => $u['username'] === $subUser['username']));
    if (!$mine) {
        throw new RuntimeException('Oluşturulan alt kullanıcı listede bulunamadı.');
    }
    echo "\nToplam " . count($users) . " alt kullanıcı. Yeni alt kullanıcının id'si: {$mine['id']}\n";

    // 4) Tek alt kullanıcıyı getir
    $detail = $client->wpRequest('GET', "/subuser/{$mine['id']}");
    printJson('Alt kullanıcı', $detail['data']); // sms_credit, wp_credit, sendername (alt kullanıcının kendi başlık kayıtları)

    // 5) Güncelle: tüm alanları gönderin; senders'a korunacak başlıkların hepsini (ana hesap id'leri) yazın
    $updated = $client->wpRequest('PUT', "/subuser/{$mine['id']}", json: [
        'name' => 'Kadıköy',
        'surname' => 'Merkez Şubesi',
        'username' => $subUser['username'],
        'phone' => $subUser['phone'],
        'email' => $subUser['email'],
        'senders' => [$sender['id']],
    ]);
    echo "\nGüncellendi: {$updated['data']['surname']}\n";

    // 6) Sil: alt kullanıcıda kalan SMS ve WhatsApp kredisi ana hesaba iade edilir
    $removed = $client->wpRequest('DELETE', "/subuser/{$mine['id']}");
    echo "\n{$removed['data']}\n";
});
