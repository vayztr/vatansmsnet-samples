// 08 - Kara liste yönetimi (SMS)
// İYS çıkışlarını ve "beni listeden çıkarın" taleplerini kara listeye işler.
// Kara listedeki numaralara gönderim yapılmaz; gönderim yanıtında bu numaralar sayılmaz.
//   1) POST /api/v1/add/blacklist     -> numara ekler (tek numara)
//   2) POST /api/v1/blacklists        -> listeyi getirir (en fazla 10.000 kayıt)
//   3) POST /api/v1/delete/blacklist  -> numarayı listeden çıkarır
//
// Numara biçimi: ülke koduyla gönderin (+905551234567). "0555..." biçimi kabul edilmez.
// Kara liste API anahtarının ait olduğu kullanıcıya aittir; alt kullanıcıların listeleri ayrıdır.
//
// Çalıştırma: node 08-blacklist.js [numara]
// Varsayılan olarak uydurma bir numara (+905000000000) eklenir ve sonunda tekrar silinir.
import { smsPost, normalizePhone, run } from './lib/client.js';

run(async () => {
  const phone = normalizePhone(process.argv[2] ?? '+905000000000'); // +90XXXXXXXXXX

  // 1) Ekle
  const added = await smsPost('/api/v1/add/blacklist', { phone });
  console.log(added.data); // "Girdiğiniz telefon numarası(...) başarıyla kara listenize eklendi."
  // Numara zaten listedeyse hata döner: "bu numara ile kayıtlı kayıt zaten bulunmaktadır"

  // 2) Listele. "phone" alanı ülke kodu olmadan sayı olarak, ülke kodu ayrı alanda döner.
  const list = await smsPost('/api/v1/blacklists', {});
  const entries = list.data ?? [];
  console.log(`\nKara listede ${entries.length} numara var. Son eklenenler:`);
  for (const e of entries.slice(-5)) {
    console.log(`  +${e.country_code}${e.phone} | ${e.created_at} | ${e.added_type}`);
  }
  const found = entries.some((e) => `+${e.country_code}${e.phone}` === phone);
  console.log(`${phone} listede: ${found ? 'evet' : 'hayır'}`);

  // 3) Sil (numara ülke koduyla, birebir eşleşmeli)
  const removed = await smsPost('/api/v1/delete/blacklist', { phone });
  console.log(`\n${removed.data}`);
  // Listede olmayan numara için hata döner: "veri/veriler bulunamadı"
});
