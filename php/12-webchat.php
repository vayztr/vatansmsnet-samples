<?php
// 12 - Web Chat: sitenizdeki sohbet penceresinden gelen mesajlar ve yanıt
//   GET  /api/v1/webchat/chats                -> sohbetler (en yeni önce, cursor ile sayfalı)
//   GET  /api/v1/webchat/chats/:id/messages   -> bir sohbetin mesajları
//   POST /api/v1/webchat/message/send         -> ziyaretçiye yanıt (yalnızca metin)
//
// Ön koşul: hesabınızda aktif Web Chat lisansı. Yeni mesajları anında almak için webhook kullanın (senaryo 15).
// Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: php 12-webchat.php
require __DIR__ . '/VatanSmsClient.php';

const SEND_REPLY = false; // true yaparsanız en son sohbete örnek yanıt gönderilir

run(function () {
    $client = new VatanSmsClient();

    // 1) Sohbetler. count en fazla 100; sonraki sayfa için yanıttaki next_cursor'u cursor olarak gönderin.
    $chats = $client->wpRequest('GET', '/api/v1/webchat/chats', query: ['count' => 20])['data']['chats'];
    if (!$chats) {
        echo "Sohbet yok.\n";
        return;
    }
    foreach ($chats as $c) {
        $who = $c['visitor_name'] ?: ($c['visitor_email'] ?: $c['visitor_phone']);
        echo "#{$c['id']} {$who} | okunmamış: {$c['unread_count']}\n";
    }

    // 2) İlk sohbetin mesajları (en yeni önce)
    $chat = $chats[0];
    $messages = $client->wpRequest('GET', "/api/v1/webchat/chats/{$chat['id']}/messages", query: ['count' => 20])['data']['messages'];
    echo "\nSohbet #{$chat['id']}:\n";
    foreach (array_reverse($messages) as $m) {
        echo "[{$m['created_at']}] {$m['author']}: {$m['text']}\n"; // author: visitor | bot | agent
    }

    // 3) Yanıt gönder. API'den gönderilen yanıt sohbet botunu duraklatmaz.
    if (SEND_REPLY) {
        $sent = $client->wpRequest('POST', '/api/v1/webchat/message/send', json: [
            'chat_id' => $chat['id'], 'text' => 'Merhaba, size nasıl yardımcı olabilirim?',
        ]);
        printJson('Gönderildi', $sent['data']);
    }
});
