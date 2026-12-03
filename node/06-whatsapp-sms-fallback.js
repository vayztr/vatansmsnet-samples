// 06 - WhatsApp → SMS yedekli gönderim
//   1) POST /bulk/wp/nton                 -> mesajları WhatsApp ile gönderir (her mesaja bir reportId)
//   2) GET  /reports?source=1&report_id=  -> her mesajın durumunu kesinleşene kadar sorgular
//   3) POST /api/v1/NtoN                  -> WhatsApp'a ulaşmayan numaralara aynı mesajı SMS ile gönderir
//
// WhatsApp durumları (docs/status-codes.md):
//   1 Başarılı | 2 Başarısız | 3 Numara WhatsApp kullanmıyor | 4 Beklemede | 5 Duraklatıldı
// 2 ve 3 durumundaki mesajların WhatsApp kredisi otomatik iade edilir; bu örnek onları SMS ile tekrar gönderir.
//
// Gerçek uygulamada reportId'leri veritabanınıza kaydedip sorgulamayı arka plandaki bir işte (cron/queue) yapın;
// bu örnek anlaşılır olması için tek seferde bekler.
//
// Çalıştırma: node 06-whatsapp-sms-fallback.js
import { wpRequest, smsPost, env, normalizePhone, printJson, run } from './lib/client.js';

const POLL_INTERVAL_MS = 15_000;      // sorgulama aralığı
const MAX_WAIT_MS = 10 * 60_000;      // en fazla bekleme süresi
const FINAL_STATES = new Set([1, 2, 3]);
const FALLBACK_STATES = new Set([2, 3]);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

run(async () => {
  // Gönderilecek mesajlar (örnek veri)
  const messages = [
    { phone: env('TEST_PHONE'), text: 'Randevunuz yarın saat 15:00\'te. İptal için bizi arayın.' },
  ];

  // 1) WhatsApp ile gönder
  const sent = await wpRequest('POST', '/bulk/wp/nton', {
    json: {
      messages: messages.map((m) => ({
        reg_id: env('VATANSMS_REG_ID'),
        target: normalizePhone(m.phone),
        message: m.text,
      })),
    },
  });

  // reportId -> mesaj eşlemesi (yanıt, gönderilen sırayla her mesaj için bir rapor döner)
  const pending = new Map(sent.reports.map((r, i) => [r.reportId, { ...messages[i], state: 4 }]));
  console.log(`${pending.size} WhatsApp mesajı gönderildi, sonuçlar bekleniyor...`);

  // 2) Durumları kesinleşene kadar sorgula
  const results = new Map();
  const deadline = Date.now() + MAX_WAIT_MS;
  while (pending.size > 0 && Date.now() < deadline) {
    await sleep(POLL_INTERVAL_MS);
    for (const [reportId, msg] of pending) {
      const res = await wpRequest('GET', '/reports', { query: { source: 1, report_id: reportId } });
      const state = res.wp?.[0]?.state ?? 4;
      if (FINAL_STATES.has(state)) {
        results.set(reportId, { ...msg, state });
        pending.delete(reportId);
        console.log(`  ${normalizePhone(msg.phone)}: durum ${state}`);
      }
    }
  }

  // Süre dolduğunda hâlâ bekleyen mesajlar için SMS gönderilmez: WhatsApp mesajı daha sonra
  // iletilirse kişiye aynı mesaj iki kez ulaşır. Bunları bir sonraki kontrolde tekrar sorgulayın.
  for (const msg of pending.values()) console.log(`  ${normalizePhone(msg.phone)}: hâlâ beklemede`);

  // 3) WhatsApp'a ulaşamayanlara SMS gönder
  const fallback = [...results.values()].filter((m) => FALLBACK_STATES.has(m.state));
  if (fallback.length === 0) {
    console.log('\nSMS ile tekrar gönderilecek numara yok.');
    return;
  }

  const sms = await smsPost('/api/v1/NtoN', {
    sender: env('VATANSMS_SENDER'),
    message_type: 'turkce',
    message_content_type: 'bilgi',
    phones: fallback.map((m) => ({ phone: normalizePhone(m.phone), message: m.text })),
  });
  printJson(`\n${fallback.length} numaraya SMS gönderildi`, sms);
});
