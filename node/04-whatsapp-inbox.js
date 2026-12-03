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
// Çalıştırma: node 04-whatsapp-inbox.js
import { mkdirSync, writeFileSync } from 'node:fs';
import { join, basename } from 'node:path';
import { wpRequest, wpDownload, env, run } from './lib/client.js';

const SEND_REPLY = false; // true yaparsanız ilk okunmamış sohbete örnek yanıt gönderilir

run(async () => {
  // 1) Okunmamış mesajı olan sohbetler (sayfa başına 20 sohbet, en yeni en üstte)
  const chatsRes = await wpRequest('GET', '/whatsapp/incomingchats', {
    query: { page: 1, get_unread: true },
  });
  const chats = chatsRes.data.chats ?? []; // sonuç yoksa null döner
  console.log(`Toplam okunmamış mesaj: ${chatsRes.data.total_unread_count}`);
  if (chats.length === 0) {
    console.log('Okunmamış sohbet yok.');
    return;
  }
  for (const c of chats) console.log(`- ${c.with}: ${c.unread_count} okunmamış | son mesaj: ${c.text}`);

  const chat = chats[0];

  // 2) Mesaj geçmişi. direction=2: mesaj zamanına göre en yeniden eskiye. Sayfa başına 20 mesaj.
  const messagesRes = await wpRequest('GET', '/whatsapp/incomingmessages', {
    query: { chat: chat.chat, page: 1, direction: 2 },
  });
  const messages = messagesRes.data ?? [];
  console.log(`\n${chat.with} ile son mesajlar:`);
  for (const m of [...messages].reverse()) {
    const who = m.sendby === m.main_phone ? 'Siz' : 'Müşteri';
    console.log(`[${m.time}] ${who}: ${m.text}${m.file ? `  (ek: ${m.file})` : ''}`);
  }

  // 3) Medya ekleri. "file" alanındaki ad URL'de kodlanarak kullanılmalıdır (boşluk vb. içerebilir).
  for (const m of messages.filter((x) => x.file)) {
    const { bytes, contentType } = await wpDownload(`/whatsapp/file/${encodeURIComponent(m.file)}`);
    mkdirSync('downloads', { recursive: true });
    const target = join('downloads', basename(m.file));
    writeFileSync(target, bytes);
    console.log(`İndirildi: ${target} (${contentType}, ${bytes.length} bayt)`);
  }

  // 4) Okundu işaretle. DİKKAT: "chat" alanına sohbet anahtarı değil, müşterinin numarası (with) gönderilir.
  //    Yanlış değer gönderilirse de 200 döner ama hiçbir mesaj işaretlenmez.
  await wpRequest('POST', '/whatsapp/readchat', {
    json: { main_phone: chat.main_phone, chat: chat.with },
  });
  console.log('\nSohbet okundu olarak işaretlendi.');

  // 5) Yanıt gönder (aynı cihazdan)
  if (SEND_REPLY) {
    const reply = await wpRequest('POST', '/bulk/wp/nton', {
      json: {
        messages: [{
          reg_id: chat.regid || env('VATANSMS_REG_ID'), // mesajın geldiği cihazdan yanıt ver
          // "with" ülke koduyla gelir (yabancı numara olabilir); +90 eklemeyin, yalnızca "+" ekleyin.
          target: chat.with.startsWith('+') ? chat.with : `+${chat.with}`,
          message: 'Merhaba, mesajınızı aldık. En kısa sürede dönüş yapacağız.',
        }],
      },
    });
    console.log(`Yanıt gönderildi. reportId: ${reply.reports[0].reportId}`);
  }
});
