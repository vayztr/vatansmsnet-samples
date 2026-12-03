<?php
// 14 - Flow (chatbot) API kanalı: kendi uygulamanızdaki kullanıcıları panelde kurduğunuz flow'lara bağlayın
//   setup <callback_url>  : PUT  /flow/api/config           -> bot yanıtlarının gönderileceği adresi kaydeder
//   send <contact> <metin>: POST /flow/api/messages         -> kullanıcının mesajını flow'a iletir
//   pause <contact>       : POST /flow/api/contacts/pause   -> botu bu kişi için susturur (temsilci devraldı)
//   resume <contact>      : POST /flow/api/contacts/resume  -> botu yeniden açar
//   status <c1,c2,...>    : GET  /flow/api/contacts/paused  -> bot bu kişiler için susturulmuş mu
//
// Nasıl çalışır: mesajı POST /flow/api/messages ile gönderirsiniz (202 döner); botun cevabı her zaman
// callback_url adresinize imzalı bir POST olarak gelir (alıcı örneği: senaryo 15).
// Ön koşul: aktif Flow paketi ve panelde yayınlanmış (active), API kanalına açık bir flow.
// Ayrıntılar: docs/flow-api.md
//
// Çalıştırma:
//   php 14-flow-api.php setup https://ornek.com/webhooks/flow
//   php 14-flow-api.php send kullanici-42 "Merhaba"
//   php 14-flow-api.php pause kullanici-42
//   php 14-flow-api.php resume kullanici-42
//   php 14-flow-api.php status kullanici-42,kullanici-43
require __DIR__ . '/VatanSmsClient.php';

const USAGE = "Kullanım: php 14-flow-api.php setup <callback_url> | send <contact_id> <metin> | pause|resume <contact_id> | status <id,id>\n";

/** RFC 4122 sürüm 4 UUID */
function uuid4(): string
{
    $b = random_bytes(16);
    $b[6] = chr(ord($b[6]) & 0x0f | 0x40);
    $b[8] = chr(ord($b[8]) & 0x3f | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

run(function () use ($argv) {
    $client = new VatanSmsClient();
    $args = array_slice($argv, 1);
    $command = $args[0] ?? '';

    if ($command === 'setup' && count($args) === 2) {
        // callback_url: https olmalı ve herkese açık bir adrese çıkmalı.
        $res = $client->wpRequest('PUT', '/flow/api/config', json: ['callback_url' => $args[1], 'is_active' => true]);
        printJson('Ayar', $res['data']);
        // secret yalnızca ilk kayıtta (veya rotate_secret: true ile) bir kez döner; kaydedin.
        if (!empty($res['data']['secret'])) {
            echo "\nBu secret değerini .env dosyasına FLOW_CALLBACK_SECRET olarak yazın.\n";
        }
    } elseif ($command === 'send' && count($args) >= 3) {
        $res = $client->wpRequest('POST', '/flow/api/messages', json: [
            'contact_id' => $args[1],                  // sizin sisteminizdeki kullanıcı kimliği (A-Z a-z 0-9 _ . @ + -)
            'text' => implode(' ', array_slice($args, 2)),
            'message_id' => uuid4(),                   // aynı mesajı tekrar gönderirseniz 10 dk içinde çift işlenmez
            // 'selection_id' => 'evet',               // kullanıcı bir butona/listeye tıkladıysa seçimin id'si
            // 'variables' => ['musteri_no' => '1234'], // flow içinde kullanılacak değişkenler
        ]);
        printJson('Yanıt', $res['data']); // {"accepted": true, "duplicate": false}
        echo "\nBotun cevabı callback_url adresinize gelecek (senaryo 15).\n";
    } elseif (in_array($command, ['pause', 'resume'], true) && count($args) === 2) {
        $res = $client->wpRequest('POST', "/flow/api/contacts/{$command}", json: ['contact_id' => $args[1]]);
        printJson('Durum', $res['data']); // {bot_paused, conversation_state, reason}
    } elseif ($command === 'status' && count($args) === 2) {
        $res = $client->wpRequest('GET', '/flow/api/contacts/paused', query: ['contact_id' => $args[1]]);
        printJson('Bot susturulmuş mu', $res['data']); // {"kullanici-42": true, ...} (en fazla 100 kişi)
    } else {
        echo USAGE;
    }
});
