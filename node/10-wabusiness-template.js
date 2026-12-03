// 10 - WhatsApp Business: onaylı şablonla gönderim ve kampanya raporu (resmi WhatsApp API'si)
//   POST /api/v1/wabusiness/template/send            -> şablonla kampanya oluşturur (her alıcıya kendi değişkenleri)
//   GET  /api/v1/wabusiness/campaigns/:id/reports    -> alıcı bazında gönderim durumu
//
// Önemli (ayrıntılar: docs/whatsapp-business.md):
//  - business_device_id: Panel > WhatsApp Business > Numaralarım sayfasındaki "Phone Number ID" (metin).
//  - template_id: onaylı (APPROVED) şablonun Meta kimliği.
//  - Şablon değişkenleri (params.body) şablondaki sırayla verilir: {{1}}, {{2}} ...
//  - Gönderim hızı için requests_per_minute veya complete_in_seconds zorunludur.
//  - Kara listedeki numaralar atlanır ve yanıtta "warnings" olarak döner.
//
// Çalıştırma: node 10-wabusiness-template.js
import { wpRequest, env, waNumber, printJson, run } from './lib/client.js';

const REPORT_STATUS = { 1: 'Bekliyor', 2: 'Gönderildi', 3: 'Başarısız', 4: 'İletildi', 5: 'Okundu', 6: 'Kuyrukta' };
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

run(async () => {
  // Örnek şablon gövdesi: "Merhaba {{1}}, {{2}} numaralı siparişiniz kargoya verildi."
  const recipients = [
    { phone: env('TEST_PHONE'), name: 'Ayşe', orderNo: 'SP-10023' },
  ];

  const res = await wpRequest('POST', '/api/v1/wabusiness/template/send', {
    json: {
      business_device_id: env('VATANSMS_WABA_PHONE_NUMBER_ID'),
      template_id: env('VATANSMS_WABA_TEMPLATE_ID'),
      campaign_name: 'Kargo bildirimi',
      requests_per_minute: 60,
      // send_date: '2026-12-20T10:00:00+03:00', // ileri tarihli gönderim
      // Görsel başlıklı şablonlarda: image_url: 'https://.../urun.jpg'
      recipients: recipients.map((r) => ({
        to: waNumber(r.phone), // 905551234567
        params: { body: [{ value: r.name }, { value: r.orderNo }] }, // {{1}}, {{2}}
      })),
    },
  });

  printJson('Yanıt', res);
  const campaignId = res.data.campaign_id;
  for (const w of res.warnings ?? []) console.log(`Atlandı: ${w.to} (${w.message})`);

  // Kampanya kuyruğa alınır; birkaç saniye sonra alıcı bazındaki durumu sorgula.
  // Kesin sonuçlar (iletildi/okundu/başarısız) için webhook kullanın: senaryo 15.
  await sleep(10_000);
  const reports = await wpRequest('GET', `/api/v1/wabusiness/campaigns/${campaignId}/reports`, { query: { count: 50 } });
  console.log(`\nKampanya ${campaignId} raporu:`);
  for (const r of reports.data.reports ?? []) {
    console.log(`  ${r.to}: ${REPORT_STATUS[r.status] ?? r.status}${r.error ? ` (${r.error})` : ''}`);
  }
});
