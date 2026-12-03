<?php
// 04 - Gelen WhatsApp mesajları ve iki yönlü sohbet (CRM / destek ekranı)
//   1) GET  /whatsapp/incomingchats             -> sohbet listesi (her sohbetin son mesajı + okunmamış sayısı)
//   2) GET  /whatsapp/incomingmessages?chat=... -> bir sohbetin mesaj geçmişi
//   3) GET  /whatsapp/file/:filename            -> mesajdaki medyayı (görsel, PDF, ses...) indirir
//   4) POST /whatsapp/readchat                  -> sohbeti okundu olarak işaretler
//   5) POST /bulk/wp/nton                       -> müşteriye yanıt gönderir
//
// ÖN KOŞUL: Hesabınızda aktif "Gelen Mesajlar" paketi olmalıdır. Paket yoksa gelen mesajlar sisteme
// hiç kaydedilmez ve sohbet listesi boş döner. Paketi WhatsApp cihazınızı bağladıktan SONRA aldıysanız
// cihazı panelden çıkış yapıp yeniden bağlayın; paket bilgisi cihaza bağlantı sırasında iletilir.
//
// Sohbet alanları:
//   main_phone : sizin WhatsApp numaranız, "+" olmadan (ör. 905321112233)
//   with       : müşterinin numarası
//   chat       : sohbet anahtarı = main_phone + "-" + with  (mesaj geçmişi için kullanılır)
//
// Çalıştırma: php 04-whatsapp-inbox.php
require __DIR__ . '/VatanSmsClient.php';

const SEND_REPLY = false; // true yaparsanız ilk okunmamış sohbete örnek yanıt gönderilir

run(function () {
    $client = new VatanSmsClient();

    // 1) Okunmamış mesajı olan sohbetler (sayfa başına 20 sohbet, en yeni en üstte)
    $chatsRes = $client->wpRequest('GET', '/whatsapp/incomingchats', query: ['page' => 1, 'get_unread' => 'true'])['data'];
    $chats = $chatsRes['chats'] ?? []; // sonuç yoksa null döner
    echo "Toplam okunmamış mesaj: {$chatsRes['total_unread_count']}\n";
    if (!$chats) {
        echo "Okunmamış sohbet yok.\n";
        return;
    }
    foreach ($chats as $c) {
        echo "- {$c['with']}: {$c['unread_count']} okunmamış | son mesaj: {$c['text']}\n";
    }

    $chat = $chats[0];

    // 2) Mesaj geçmişi. direction=2: mesaj zamanına göre en yeniden eskiye. Sayfa başına 20 mesaj.
    $messages = $client->wpRequest('GET', '/whatsapp/incomingmessages', query: [
        'chat' => $chat['chat'], 'page' => 1, 'direction' => 2,
    ])['data'] ?? [];
    echo "\n{$chat['with']} ile son mesajlar:\n";
    foreach (array_reverse($messages) as $m) {
        $who = $m['sendby'] === $m['main_phone'] ? 'Siz' : 'Müşteri';
        $attachment = !empty($m['file']) ? "  (ek: {$m['file']})" : '';
        echo "[{$m['time']}] {$who}: {$m['text']}{$attachment}\n";
    }

    // 3) Medya ekleri. "file" alanındaki ad URL'de kodlanarak kullanılmalıdır (boşluk vb. içerebilir).
    foreach ($messages as $m) {
        if (empty($m['file'])) {
            continue;
        }
        [$content, $contentType] = $client->wpDownload('/whatsapp/file/' . rawurlencode($m['file']));
        @mkdir('downloads');
        $target = 'downloads/' . basename($m['file']);
        file_put_contents($target, $content);
        echo "İndirildi: {$target} ({$contentType}, " . strlen($content) . " bayt)\n";
    }

    // 4) Okundu işaretle. DİKKAT: "chat" alanına sohbet anahtarı değil, müşterinin numarası (with) gönderilir.
    //    Yanlış değer gönderilirse de 200 döner ama hiçbir mesaj işaretlenmez.
    $client->wpRequest('POST', '/whatsapp/readchat', json: ['main_phone' => $chat['main_phone'], 'chat' => $chat['with']]);
    echo "\nSohbet okundu olarak işaretlendi.\n";

    // 5) Yanıt gönder (mesajın geldiği cihazdan)
    if (SEND_REPLY) {
        $reply = $client->wpRequest('POST', '/bulk/wp/nton', json: ['messages' => [[
            'reg_id' => ($chat['regid'] ?? '') ?: env('VATANSMS_REG_ID'),
            // "with" ülke koduyla gelir (yabancı numara olabilir); +90 eklemeyin, yalnızca "+" ekleyin.
            'target' => str_starts_with($chat['with'], '+') ? $chat['with'] : '+' . $chat['with'],
            'message' => 'Merhaba, mesajınızı aldık. En kısa sürede dönüş yapacağız.',
        ]]]);
        echo "Yanıt gönderildi. reportId: {$reply['reports'][0]['reportId']}\n";
    }
});
