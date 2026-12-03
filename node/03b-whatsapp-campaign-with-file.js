// 03b - Toplu duyuru / kampanya (WhatsApp, görsel veya PDF ekli)
// İki adımlıdır:
//   1) POST /bulk/preview/wp  (multipart/form-data) -> numaraları kontrol eder, krediyi hesaplar, bir "id" döner
//   2) POST /bulk/wp          (JSON: { id })        -> gönderimi başlatır
// Önizleme 120 saniye geçerlidir; ikinci adımı bu süre içinde çağırın.
//
// Çalıştırma: node 03b-whatsapp-campaign-with-file.js [dosya-yolu]
import { readFileSync } from 'node:fs';
import { basename } from 'node:path';
import { wpRequest, env, normalizePhone, printJson, run } from './lib/client.js';

run(async () => {
  const filePath = process.argv[2]; // isteğe bağlı: ./kampanya.jpg veya ./katalog.pdf

  const form = new FormData();
  form.set('reg_id', env('VATANSMS_REG_ID'));
  form.set('message', 'Yeni sezon kataloğumuz yayında! Detaylar ekte.');
  // Numaralar virgülle ayrılır ve MUTLAKA "+" ile başlamalıdır, yoksa geçersiz sayılır.
  form.set('numbers', [env('TEST_PHONE')].map(normalizePhone).join(','));
  form.set('campaign_name', 'Yeni sezon kataloğu');
  form.set('now', 'true');
  form.set('send_speed', '1');
  // İleri tarih için: form.set('now', 'false'); form.set('send_date', '2026-12-20T10:00:00+03:00');
  if (filePath) {
    form.set('bulk_wp_file', new Blob([readFileSync(filePath)]), basename(filePath));
  }
  // Numaraları Excel ile yüklemek için: form.set('bulk_wp_excel_numbers', new Blob([...]), 'numaralar.xlsx');

  const preview = await wpRequest('POST', '/bulk/preview/wp', { form });
  const p = preview.data;
  console.log(`\nÖnizleme: geçerli ${p.count_valid_numbers}, geçersiz ${p.count_invalid_numbers}, ` +
    `kara listede ${p.count_blacklisted_numbers}, harcanacak kredi ${p.total_wp_credit}, ` +
    `gönderim sonrası kalan ${p.wp_credit_after_send}`);
  if (p.count_invalid_numbers > 0) console.log('Geçersiz numaralar:', p.top10_invalid_numbers);

  if (p.count_valid_numbers === 0) {
    console.log('Gönderilecek geçerli numara yok, gönderim yapılmadı.');
    return;
  }

  const sent = await wpRequest('POST', '/bulk/wp', { json: { id: p.id } });
  printJson('Gönderim yanıtı', sent);
  console.log(`\nreport_id: ${sent.data.report_id}`);
});
