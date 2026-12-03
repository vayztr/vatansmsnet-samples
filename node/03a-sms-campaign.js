// 03a - Toplu duyuru / kampanya (SMS, herkese aynı mesaj, ret linkli)
// POST /api/v1/1toN
//
// Ticari içerikli (kampanya, reklam) mesajlarda:
//  - message_content_type: "ticari" gönderin. İYS izni olmayan numaralar gönderime otomatik olarak dahil edilmez.
//    Listedeki numaraların hiçbirinin izni yoksa "gönderilecek numara bulunamadı" hatası döner ve kredi harcanmaz.
//  - add_cancel_link: true ile mesaja ret linki eklenir. Linke tıklayan numara engellenir
//    ve sonraki gönderimlerinize dahil edilmez.
//    Ret linki için hesabınızda aktif "ret linki" paketi olmalıdır; yoksa "cancel link aktif değil" hatası döner.
//
// Çalıştırma: node 03a-sms-campaign.js
import { smsPost, env, normalizePhone, printJson, run } from './lib/client.js';

const ADD_CANCEL_LINK = true; // hesabınızda ret linki paketi yoksa false yapın

run(async () => {
  // Kendi listenizden gelen numaralar. Aynı istekte çok sayıda numara gönderebilirsiniz.
  const recipients = [env('TEST_PHONE')];

  const response = await smsPost('/api/v1/1toN', {
    sender: env('VATANSMS_SENDER'),
    message_type: 'turkce',
    message_content_type: 'ticari',
    message: 'Hafta sonuna özel tüm ürünlerde %20 indirim! Kod: HAFTASONU20',
    phones: recipients.map(normalizePhone),
    add_cancel_link: ADD_CANCEL_LINK,
    // send_time: '2026-12-20 10:00:00', // ileri tarihli gönderim (Türkiye saati)
  });

  printJson('Yanıt', response);
  console.log(`\nGeçerli numara: ${response.numberCount}, harcanan kredi: ${response.amount}, kalan kredi: ${response.quantity}`);
});
