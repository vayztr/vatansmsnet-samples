// 05 - Raporlama ve bakiye takibi
//   1) Bakiye: SMS kredisi (POST /api/v1/user/information) ve WhatsApp kredisi (GET /user/detail)
//   2) SMS: son 7 günün gönderimleri (POST /api/v1/report/between) ve bir gönderimin
//      numara bazında sonucu (POST /api/v1/report/detail)
//   3) WhatsApp: son gönderimler (GET /reports/multi) ve bir gönderimin numara bazında sonucu (GET /reports)
//
// Durum kodları ve hangi kimliğin hangi uçla sorgulanacağı: docs/status-codes.md
// SMS rapor uçları yalnızca ana hesabın API anahtarıyla çalışır.
//
// Çalıştırma: node 05-reports-and-balance.js [sms-id] [whatsapp-report-id]
//   sms-id             : SMS gönderim yanıtındaki "id" (ör. 14528263)
//   whatsapp-report-id : WhatsApp gönderim yanıtındaki "reportId" / "report_id"
// Verilmezse son gönderimler kullanılır.
import { smsPost, wpRequest, run } from './lib/client.js';

const WP_STATES = { 1: 'Başarılı', 2: 'Başarısız', 3: 'WhatsApp kullanmıyor', 4: 'Beklemede', 5: 'Duraklatıldı' };

// report/between start_date / end_date UTC olarak yorumlanır ("YYYY-MM-DD HH:mm:ss").
// Yanıttaki tarihler ise Türkiye saatiyle döner.
const utc = (date) => date.toISOString().slice(0, 19).replace('T', ' ');

run(async () => {
  const [smsIdArg, wpReportIdArg] = process.argv.slice(2);

  // 1) Bakiye
  const info = await smsPost('/api/v1/user/information', {});
  const detail = await wpRequest('GET', '/user/detail'); // hesap bilgileri de döner; yalnızca kredileri kullanıyoruz
  console.log(`SMS kredisi: ${info.data.credit}   WhatsApp kredisi: ${detail.data.wp_credit}`);

  // 2) SMS raporları
  const between = await smsPost('/api/v1/report/between', {
    start_date: utc(new Date(Date.now() - 7 * 24 * 60 * 60 * 1000)),
    end_date: utc(new Date()),
  });
  const smsList = between.data ?? []; // gönderim yoksa null döner
  console.log(`\nSon 7 günde ${smsList.length} SMS gönderimi:`);
  for (const s of smsList.slice(0, 5)) {
    console.log(`  id ${s.id} | ${s.created_at} | ${s.count} numara, ${s.success} başarılı, ${s.fail} başarısız | ${s.sender}`);
  }

  const smsId = smsIdArg ?? smsList[0]?.id;
  if (smsId) {
    const smsDetail = await smsPost('/api/v1/report/detail', { report_id: Number(smsId) });
    console.log(`\nSMS ${smsId} numara bazında sonuç:`);
    for (const r of smsDetail.data ?? []) {
      console.log(`  ${r.phone}: ${r.status_description || 'Sonuç bekleniyor'}`);
    }
  }

  // 3) WhatsApp raporları
  const multi = await wpRequest('GET', '/reports/multi', { query: { source: 1, page: 1, count: 5 } });
  const wpList = multi.wp ?? [];
  console.log(`\nSon WhatsApp gönderimleri (toplam ${multi.wpTotalCount}):`);
  for (const w of wpList) {
    const status = w.state === 1 ? 'tamamlandı' : WP_STATES[w.state] ?? w.state;
    console.log(`  ${w.report_id} | ${w.campaign_name} | ${w.total_count} numara, ${w.success} başarılı, ${w.fail} başarısız | ${status}`);
  }

  const wpReportId = wpReportIdArg ?? wpList[0]?.report_id;
  if (wpReportId) {
    const wpDetail = await wpRequest('GET', '/reports', { query: { source: 1, report_id: wpReportId, page: 1, count: 100 } });
    console.log(`\nWhatsApp ${wpReportId} numara bazında sonuç:`);
    for (const r of wpDetail.wp ?? []) {
      console.log(`  +${r.country_code}${r.phone}: ${WP_STATES[r.state] ?? r.state}${r.is_read ? ' (okundu)' : ''}`);
    }
  }
});
