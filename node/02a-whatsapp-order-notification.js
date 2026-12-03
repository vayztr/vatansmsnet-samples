// 02a - Sipariş / kargo bildirimi (WhatsApp, kişiye özel mesaj)
// Her alıcıya farklı içerik gönderir: POST /bulk/wp/nton
// Önizleme adımı yoktur, istek kabul edildiği anda gönderim başlar.
//
// Çalıştırma: node 02a-whatsapp-order-notification.js
import { wpRequest, env, normalizePhone, printJson, run } from './lib/client.js';

run(async () => {
  const regId = env('VATANSMS_REG_ID');

  // Kendi sisteminizden gelen siparişler (örnek veri)
  const orders = [
    { phone: env('TEST_PHONE'), name: 'Ayşe', orderNo: 'SP-10023', cargo: 'Yurtiçi Kargo', tracking: '7300123456' },
  ];

  const response = await wpRequest('POST', '/bulk/wp/nton', {
    json: {
      // send_date: '2026-12-17T13:15:00+03:00', // ileri tarihli gönderim için (saat dilimi zorunlu)
      messages: orders.map((o) => ({
        reg_id: regId,
        target: normalizePhone(o.phone), // +905551234567
        message:
          `Merhaba ${o.name}, ${o.orderNo} numaralı siparişiniz kargoya verildi.\n` +
          `Kargo: ${o.cargo}\nTakip no: ${o.tracking}`,
      })),
    },
  });

  printJson('Yanıt', response);
  // Her mesaj için ayrı bir reportId döner. Teslimat durumunu sorgulamak için saklayın.
  for (const r of response.reports ?? []) console.log(`${r.phone} -> reportId: ${r.reportId}`);
});
