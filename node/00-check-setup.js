// 00 - Kurulum kontrolü
// API anahtarınızın çalıştığını doğrular. .env dosyasına yazmanız gereken
// SMS başlığını (VATANSMS_SENDER) ve WhatsApp cihazının reg_id değerini (VATANSMS_REG_ID) listeler.
//
// Çalıştırma: node 00-check-setup.js
import { smsPost, wpRequest, env, run } from './lib/client.js';

run(async () => {
  env('VATANSMS_API_KEY');

  // SMS başlıkları: POST /api/v1/senders  (api_key gövdede)
  const senders = await smsPost('/api/v1/senders', {});
  const senderList = senders.data ?? []; // kayıt yoksa data: null döner
  console.log('\nSMS başlıklarınız (VATANSMS_SENDER):');
  if (senderList.length === 0) console.log('  - Tanımlı başlık yok. Panelden başlık başvurusu yapın.');
  for (const s of senderList) console.log(`  - ${s.sender}`);

  // WhatsApp cihazları: GET /wp/device  (X-Api-Key header)
  const devices = await wpRequest('GET', '/wp/device');
  const deviceList = devices.data ?? [];
  console.log('\nWhatsApp cihazlarınız (VATANSMS_REG_ID):');
  if (deviceList.length === 0) console.log('  - Bağlı cihaz yok. Panelden WhatsApp numaranızı bağlayın.');
  for (const d of deviceList) {
    const status = d.logout_date ? `bağlantı kopmuş (${d.logout_date})` : 'bağlı';
    console.log(`  - reg_id: ${d.registration_id}  numara: ${d.device_number}  durum: ${status}`);
  }

  console.log('\nKurulum tamam: API anahtarınız çalışıyor.');
});
