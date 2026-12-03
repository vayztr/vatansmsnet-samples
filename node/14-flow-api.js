// 14 - Flow (chatbot) API kanalı: kendi uygulamanızdaki kullanıcıları panelde kurduğunuz flow'lara bağlayın
//   setup <callback_url>  : PUT  /flow/api/config            -> bot yanıtlarının gönderileceği adresi kaydeder
//   send <contact> <metin>: POST /flow/api/messages          -> kullanıcının mesajını flow'a iletir
//   pause <contact>       : POST /flow/api/contacts/pause    -> botu bu kişi için susturur (temsilci devraldı)
//   resume <contact>      : POST /flow/api/contacts/resume   -> botu yeniden açar
//   status <c1,c2,...>    : GET  /flow/api/contacts/paused   -> bot bu kişiler için susturulmuş mu
//
// Nasıl çalışır: mesajı POST /flow/api/messages ile gönderirsiniz (202 döner); botun cevabı her zaman
// callback_url adresinize imzalı bir POST olarak gelir (alıcı örneği: senaryo 15).
// Ön koşul: aktif Flow paketi ve panelde yayınlanmış (active), API kanalına açık bir flow.
// Ayrıntılar: docs/flow-api.md
//
// Çalıştırma:
//   node 14-flow-api.js setup https://ornek.com/webhooks/flow
//   node 14-flow-api.js send kullanici-42 "Merhaba"
//   node 14-flow-api.js pause kullanici-42
//   node 14-flow-api.js resume kullanici-42
//   node 14-flow-api.js status kullanici-42,kullanici-43
import { randomUUID } from 'node:crypto';
import { wpRequest, printJson, run } from './lib/client.js';

const USAGE = 'Kullanım: node 14-flow-api.js setup <callback_url> | send <contact_id> <metin> | pause|resume <contact_id> | status <id,id>';

run(async () => {
  const [command, arg1, ...rest] = process.argv.slice(2);

  if (command === 'setup' && arg1) {
    // callback_url: https olmalı ve herkese açık bir adrese çıkmalı.
    const res = await wpRequest('PUT', '/flow/api/config', { json: { callback_url: arg1, is_active: true } });
    printJson('Ayar', res.data);
    // secret yalnızca ilk kayıtta (veya rotate_secret: true ile) bir kez döner; kaydedin.
    if (res.data.secret) console.log('\nBu secret değerini .env dosyasına FLOW_CALLBACK_SECRET olarak yazın.');
    return;
  }

  if (command === 'send' && arg1 && rest.length) {
    const res = await wpRequest('POST', '/flow/api/messages', {
      json: {
        contact_id: arg1,          // sizin sisteminizdeki kullanıcı kimliği (A-Z a-z 0-9 _ . @ + -)
        text: rest.join(' '),
        message_id: randomUUID(),  // aynı mesajı tekrar gönderirseniz 10 dk içinde çift işlenmez
        // selection_id: 'evet',   // kullanıcı bir butona/listeye tıkladıysa seçimin id'si
        // variables: { musteri_no: '1234' }, // flow içinde kullanılacak değişkenler
      },
    });
    printJson('Yanıt', res.data); // { accepted: true, duplicate: false }
    console.log('\nBotun cevabı callback_url adresinize gelecek (senaryo 15).');
    return;
  }

  if ((command === 'pause' || command === 'resume') && arg1) {
    const res = await wpRequest('POST', `/flow/api/contacts/${command}`, { json: { contact_id: arg1 } });
    printJson('Durum', res.data); // { bot_paused, conversation_state, reason }
    return;
  }

  if (command === 'status' && arg1) {
    const res = await wpRequest('GET', '/flow/api/contacts/paused', { query: { contact_id: arg1 } });
    printJson('Bot susturulmuş mu', res.data); // { "kullanici-42": true, ... } (en fazla 100 kişi)
    return;
  }

  console.log(USAGE);
});
