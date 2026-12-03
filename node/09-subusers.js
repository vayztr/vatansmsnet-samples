// 09 - Alt kullanıcı yönetimi (bayi, şube, departman hesapları)
//   POST   /api/v1/senders -> ana hesabın başlıkları (alt kullanıcıya verilecek başlık id'leri)
//   POST   /subuser        -> alt kullanıcı oluşturur (yanıt id döndürmez)
//   GET    /subuser        -> alt kullanıcıları listeler (yeni oluşturulanın id'si buradan bulunur)
//   GET    /subuser/:id    -> tek alt kullanıcı
//   PUT    /subuser/:id    -> günceller
//   DELETE /subuser/:id    -> siler; alt kullanıcıda kalan kredi ana hesaba iade edilir
//
// Önemli (ayrıntılar: docs/subusers.md):
//  - Tüm alanlar JSON gövdede gönderilir (query string kullanılmaz).
//  - sms_credit_limit / wp_credit_limit: ana hesabınızdan DÜŞÜLÜP alt kullanıcıya aktarılır.
//  - senders: ANA hesabın başlık id'leri (/api/v1/senders yanıtındaki "id").
//  - PUT tam güncellemedir: name, surname, username, phone, email her seferinde gönderilir;
//    senders listesi alt kullanıcının başlıklarını TAMAMEN değiştirir (boş liste = tüm başlıkları kaldırır).
//  - Yeni alt kullanıcının panel yetkileri kapalı başlar; yetkileri panelden verin.
//
// Bu örnek hesabınızda bir deneme alt kullanıcısı oluşturur ve sonunda siler.
//
// Çalıştırma: node 09-subusers.js
import { randomBytes } from 'node:crypto';
import { smsPost, wpRequest, env, printJson, run } from './lib/client.js';

const SMS_CREDIT_LIMIT = 0; // alt kullanıcıya aktarılacak SMS kredisi (ana hesaptan düşülür)
const WP_CREDIT_LIMIT = 0;  // alt kullanıcıya aktarılacak WhatsApp kredisi (ana hesaptan düşülür)

run(async () => {
  // 1) Alt kullanıcıya verilecek başlığın id'sini bul (ana hesabın başlıkları)
  const senders = (await smsPost('/api/v1/senders', {})).data ?? [];
  const sender = senders.find((s) => s.sender === env('VATANSMS_SENDER'));
  if (!sender) throw new Error(`"${env('VATANSMS_SENDER')}" başlığı bulunamadı.`);

  // 2) Oluştur. Kullanıcı adı, telefon ve e-posta sistem genelinde benzersiz olmalıdır.
  const suffix = Date.now().toString().slice(-7);
  const subUser = {
    name: 'Kadıköy',
    surname: 'Şubesi',
    username: `sube_${suffix}`,
    password: `${randomBytes(6).toString('base64url')}!7a`, // alt kullanıcının panel giriş şifresi
    phone: `+90500${suffix}`, // ülke koduyla
    email: `sube_${suffix}@example.com`,
    sms_credit_limit: SMS_CREDIT_LIMIT,
    wp_credit_limit: WP_CREDIT_LIMIT,
    senders: [sender.id],
  };
  const created = await wpRequest('POST', '/subuser', { json: subUser });
  console.log(`Oluşturma: ${created.data}`); // "işlem başarılı"

  // 3) Yanıt id döndürmediği için listeden kullanıcı adıyla bul
  const list = (await wpRequest('GET', '/subuser')).data ?? []; // alt kullanıcı yoksa null döner
  const mine = list.find((u) => u.username === subUser.username);
  if (!mine) throw new Error('Oluşturulan alt kullanıcı listede bulunamadı.');
  console.log(`\nToplam ${list.length} alt kullanıcı. Yeni alt kullanıcının id'si: ${mine.id}`);

  // 4) Tek alt kullanıcıyı getir
  const detail = await wpRequest('GET', `/subuser/${mine.id}`);
  printJson('Alt kullanıcı', detail.data); // sms_credit, wp_credit, sendername (alt kullanıcının kendi başlık kayıtları)

  // 5) Güncelle: tüm alanları gönderin; senders'a korunacak başlıkların hepsini (ana hesap id'leri) yazın
  const updated = await wpRequest('PUT', `/subuser/${mine.id}`, {
    json: {
      name: 'Kadıköy',
      surname: 'Merkez Şubesi',
      username: subUser.username,
      phone: subUser.phone,
      email: subUser.email,
      senders: [sender.id],
    },
  });
  console.log(`\nGüncellendi: ${updated.data.surname}`);

  // 6) Sil: alt kullanıcıda kalan SMS ve WhatsApp kredisi ana hesaba iade edilir
  const removed = await wpRequest('DELETE', `/subuser/${mine.id}`);
  console.log(`\n${removed.data}`);
});
