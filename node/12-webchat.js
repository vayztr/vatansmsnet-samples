// 12 - Web Chat: sitenizdeki sohbet penceresinden gelen mesajlar ve yanıt
//   GET  /api/v1/webchat/chats                  -> sohbetler (en yeni önce, cursor ile sayfalı)
//   GET  /api/v1/webchat/chats/:id/messages     -> bir sohbetin mesajları
//   POST /api/v1/webchat/message/send           -> ziyaretçiye yanıt (yalnızca metin)
//
// Ön koşul: hesabınızda aktif Web Chat lisansı. Yeni mesajları anında almak için webhook kullanın (senaryo 15).
// Ayrıntılar: docs/webchat-instagram.md
//
// Çalıştırma: node 12-webchat.js
import { wpRequest, printJson, run } from './lib/client.js';

const SEND_REPLY = false; // true yaparsanız en son sohbete örnek yanıt gönderilir

run(async () => {
  // 1) Sohbetler. count en fazla 100; sonraki sayfa için yanıttaki next_cursor'u cursor olarak gönderin.
  const chats = (await wpRequest('GET', '/api/v1/webchat/chats', { query: { count: 20 } })).data;
  if (chats.chats.length === 0) {
    console.log('Sohbet yok.');
    return;
  }
  for (const c of chats.chats) {
    console.log(`#${c.id} ${c.visitor_name || c.visitor_email || c.visitor_phone} | okunmamış: ${c.unread_count}`);
  }

  // 2) İlk sohbetin mesajları (en yeni önce)
  const chat = chats.chats[0];
  const messages = (await wpRequest('GET', `/api/v1/webchat/chats/${chat.id}/messages`, { query: { count: 20 } })).data;
  console.log(`\nSohbet #${chat.id}:`);
  for (const m of [...messages.messages].reverse()) {
    console.log(`[${m.created_at}] ${m.author}: ${m.text}`); // author: visitor | bot | agent
  }

  // 3) Yanıt gönder. API'den gönderilen yanıt sohbet botunu duraklatmaz.
  if (SEND_REPLY) {
    const sent = await wpRequest('POST', '/api/v1/webchat/message/send', {
      json: { chat_id: chat.id, text: 'Merhaba, size nasıl yardımcı olabilirim?' },
    });
    printJson('Gönderildi', sent.data);
  }
});
