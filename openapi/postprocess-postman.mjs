// openapi-to-postmanv2 çıktısını müşteriye hazır hale getirir:
//  - koleksiyon değişkenleri: baseUrl, apiKey, sender, regId, whatsappReportId
//  - örnek gövdelerden ileri tarih alanlarını (send_time / send_date) çıkarır; istek varsayılan olarak hemen gönderir
//  - başlık, reg_id ve WhatsApp rapor id'si örneklerini değişkenlere bağlar
//
// Kullanım: node postprocess-postman.mjs <girdi.json> <çıktı.json>
import { readFileSync, writeFileSync } from 'node:fs';

const [input, output] = process.argv.slice(2);
const collection = JSON.parse(readFileSync(input, 'utf8'));

collection.info.description =
  'VatanSMS.Net SMS ve WhatsApp API koleksiyonu.\n\n' +
  'Kullanmadan önce koleksiyon değişkenlerini doldurun: apiKey (Panel > Sistem > Api Entegrasyonu), ' +
  'sender (onaylı SMS başlığınız), regId (WhatsApp cihazınızın reg_id değeri; "Bağlı WhatsApp cihazları" isteğiyle bulabilirsiniz), ' +
  'testPhone / waTestPhone (deneme numarası), WhatsApp Business için wabaPhoneNumberId ve wabaTemplateId.\n\n' +
  'SMS uçlarında anahtar gövdede api_key alanında, diğer uçlarda X-Api-Key header\'ında gönderilir.\n\n' +
  'Örnekler ve dokümantasyon: https://github.com/vayztr/vatansmsnet-samples';

collection.variable = [
  { key: 'baseUrl', value: 'https://api.vatansms.net' },
  { key: 'apiKey', value: '', description: 'Panel > Sistem > Api Entegrasyonu' },
  { key: 'sender', value: '', description: 'Onaylı SMS başlığınız' },
  { key: 'regId', value: '', description: 'WhatsApp cihazının reg_id değeri' },
  { key: 'whatsappReportId', value: '', description: 'WhatsApp gönderim yanıtındaki reportId / report_id' },
  { key: 'testPhone', value: '', description: 'Deneme gönderimlerinin gideceği numara, ülke koduyla: +905XXXXXXXXX' },
  { key: 'waTestPhone', value: '', description: 'WhatsApp Business deneme numarası, ülke koduyla ve + olmadan: 905XXXXXXXXX' },
  { key: 'wabaPhoneNumberId', value: '', description: 'WhatsApp Business > Numaralarım sayfasındaki Phone Number ID' },
  { key: 'wabaTemplateId', value: '', description: 'Onaylı WhatsApp Business şablonunun Meta kimliği' },
];

// Örnek numaralar gerçek bir hat olabilir; çalıştırılabilir isteklerde değişkene bağlanır.
const EXAMPLE_PHONES = new Set(['+905551234567', '+905551234567,+905321112233']);

function fixBody(raw) {
  const body = JSON.parse(raw);
  const walk = (obj) => {
    if (Array.isArray(obj)) return obj.forEach(walk);
    if (obj && typeof obj === 'object') {
      delete obj.send_time;
      delete obj.send_date;
      if (obj.sender === 'BASLIK') obj.sender = '{{sender}}';
      if (obj.reg_id === '1234567890') obj.reg_id = '{{regId}}';
      if (obj.template_id === '1234567890') obj.template_id = '{{wabaTemplateId}}';
      for (const k of ['business_device_id', 'phone_number_id']) {
        if (obj[k] === '123456789012345') obj[k] = '{{wabaPhoneNumberId}}';
      }
      if (obj.to === '905551234567') obj.to = '{{waTestPhone}}';
      for (const [k, v] of Object.entries(obj)) {
        if (typeof v === 'string' && EXAMPLE_PHONES.has(v)) obj[k] = '{{testPhone}}';
        if (Array.isArray(v)) obj[k] = v.map((x) => (typeof x === 'string' && EXAMPLE_PHONES.has(x) ? '{{testPhone}}' : x));
      }
      Object.values(obj).forEach(walk);
    }
  };
  walk(body);
  return JSON.stringify(body, null, 2);
}

function fixRequest(req) {
  if (!req) return;
  if (req.body?.mode === 'raw' && req.body.raw) req.body.raw = fixBody(req.body.raw);
  if (req.body?.mode === 'formdata') {
    req.body.formdata = req.body.formdata.filter((f) => f.key !== 'send_date');
    for (const f of req.body.formdata) {
      if (f.key === 'reg_id') f.value = '{{regId}}';
      if (f.key === 'numbers') f.value = '{{testPhone}}';
      if (f.key === 'bulk_wp_file' || f.key === 'bulk_wp_excel_numbers') f.disabled = true; // dosya seçilince açın
    }
  }
  for (const q of req.url?.query ?? []) {
    if (q.key === 'report_id') q.value = '{{whatsappReportId}}';
  }
}

function visit(items) {
  for (const item of items) {
    if (item.item) {
      visit(item.item);
      continue;
    }
    fixRequest(item.request);
    for (const res of item.response ?? []) fixRequest(res.originalRequest);
  }
}
visit(collection.item);

writeFileSync(output, JSON.stringify(collection, null, 2) + '\n');
console.log(`Postman koleksiyonu yazıldı: ${output}`);
