// 13 - Instagram DM: hesaplar, sohbetler, mesajlar ve yanıt
//   GET  /api/v1/instagram/accounts                                   -> bağlı Instagram hesapları
//   GET  /api/v1/instagram/chats?instagram_account_id=                -> sohbetler (cursor ile sayfalı)
//   GET  /api/v1/instagram/messages?instagram_account_id=&igsid=      -> bir sohbetin mesajları
//   POST /api/v1/instagram/message/send                               -> yanıt (metin veya tek medya)
//
// Ön koşul: hesabınızda aktif Instagram lisansı.
// Instagram kuralı: kişiye yalnızca size son yazdığı andan itibaren 24 saat içinde yanıt verebilirsiniz;
// pencere kapalıysa 403 MESSAGING_WINDOW_CLOSED döner. Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: node 13-instagram.js
import { wpRequest, printJson, run } from './lib/client.js';

const SEND_REPLY = false; // true yaparsanız en son sohbete örnek yanıt gönderilir

run(async () => {
  // 1) Hesaplar
  const accounts = (await wpRequest('GET', '/api/v1/instagram/accounts')).data;
  if (accounts.length === 0) {
    console.log('Bağlı Instagram hesabı yok.');
    return;
  }
  for (const a of accounts) console.log(`Hesap #${a.id} @${a.username}${a.token_expired ? ' (yeniden bağlanmalı)' : ''}`);
  const account = accounts[0];

  // 2) Sohbetler
  const chats = (await wpRequest('GET', '/api/v1/instagram/chats', {
    query: { instagram_account_id: account.id, count: 20 },
  })).data;
  if (chats.chats.length === 0) {
    console.log('Sohbet yok.');
    return;
  }
  for (const c of chats.chats) console.log(`  @${c.username || c.igsid} | okunmamış: ${c.unread_count}`);

  // 3) İlk sohbetin mesajları (en yeni önce). Kişi, igsid ile tanımlanır.
  const chat = chats.chats[0];
  const messages = (await wpRequest('GET', '/api/v1/instagram/messages', {
    query: { instagram_account_id: account.id, igsid: chat.igsid, count: 20 },
  })).data;
  console.log(`\n@${chat.username || chat.igsid} ile mesajlar:`);
  for (const m of [...messages.messages].reverse()) {
    console.log(`${m.sent_by_us ? 'Siz' : 'Kişi'}: ${m.text || `(medya, tip ${m.message_type})`}`);
  }

  // 4) Yanıt gönder (metin). Medya için text yerine: media_type: 'image', media_url: 'https://...'
  if (SEND_REPLY) {
    const sent = await wpRequest('POST', '/api/v1/instagram/message/send', {
      json: { instagram_account_id: account.id, to: chat.igsid, text: 'Merhaba, mesajınız için teşekkürler!' },
    });
    printJson('Gönderildi', sent.data);
  }
});
