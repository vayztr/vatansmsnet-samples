<?php
// 13 - Instagram DM: hesaplar, sohbetler, mesajlar ve yanıt
//   GET  /api/v1/instagram/accounts                                -> bağlı Instagram hesapları
//   GET  /api/v1/instagram/chats?instagram_account_id=             -> sohbetler (cursor ile sayfalı)
//   GET  /api/v1/instagram/messages?instagram_account_id=&igsid=   -> bir sohbetin mesajları
//   POST /api/v1/instagram/message/send                            -> yanıt (metin veya tek medya)
//
// Ön koşul: hesabınızda aktif Instagram lisansı.
// Instagram kuralı: kişiye yalnızca size son yazdığı andan itibaren 24 saat içinde yanıt verebilirsiniz;
// pencere kapalıysa 403 MESSAGING_WINDOW_CLOSED döner. Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: php 13-instagram.php
require __DIR__ . '/VatanSmsClient.php';

const SEND_REPLY = false; // true yaparsanız en son sohbete örnek yanıt gönderilir

run(function () {
    $client = new VatanSmsClient();

    // 1) Hesaplar
    $accounts = $client->wpRequest('GET', '/api/v1/instagram/accounts')['data'];
    if (!$accounts) {
        echo "Bağlı Instagram hesabı yok.\n";
        return;
    }
    foreach ($accounts as $a) {
        echo "Hesap #{$a['id']} @{$a['username']}" . ($a['token_expired'] ? ' (yeniden bağlanmalı)' : '') . "\n";
    }
    $account = $accounts[0];

    // 2) Sohbetler
    $chats = $client->wpRequest('GET', '/api/v1/instagram/chats', query: [
        'instagram_account_id' => $account['id'], 'count' => 20,
    ])['data']['chats'];
    if (!$chats) {
        echo "Sohbet yok.\n";
        return;
    }
    foreach ($chats as $c) {
        echo '  @' . ($c['username'] ?: $c['igsid']) . " | okunmamış: {$c['unread_count']}\n";
    }

    // 3) İlk sohbetin mesajları (en yeni önce). Kişi, igsid ile tanımlanır.
    $chat = $chats[0];
    $messages = $client->wpRequest('GET', '/api/v1/instagram/messages', query: [
        'instagram_account_id' => $account['id'], 'igsid' => $chat['igsid'], 'count' => 20,
    ])['data']['messages'];
    echo "\n@" . ($chat['username'] ?: $chat['igsid']) . " ile mesajlar:\n";
    foreach (array_reverse($messages) as $m) {
        $who = $m['sent_by_us'] ? 'Siz' : 'Kişi';
        $text = $m['text'] ?: "(medya, tip {$m['message_type']})";
        echo "{$who}: {$text}\n";
    }

    // 4) Yanıt gönder (metin). Medya için text yerine: 'media_type' => 'image', 'media_url' => 'https://...'
    if (SEND_REPLY) {
        $sent = $client->wpRequest('POST', '/api/v1/instagram/message/send', json: [
            'instagram_account_id' => $account['id'], 'to' => $chat['igsid'], 'text' => 'Merhaba, mesajınız için teşekkürler!',
        ]);
        printJson('Gönderildi', $sent['data']);
    }
});
