// 07 - WhatsApp cihaz bağlama ve kontrol (kendi paneli olan firmalar için)
//   connect: POST /wp/login/code    -> eşleştirme kodu ve regId alır
//            POST /wp/device/check  -> bağlantı tamamlanana kadar sorgular
//   list   : GET  /wp/device        -> bağlı cihazları listeler
//   remove : DELETE /wp/delete/:reg_id -> cihazı hesaptan kaldırır
//
// Önemli:
//  - Bağlantı, /wp/device/check yanıtında "is_connect": true görüldüğünde tamamlanır ve cihaz hesaba o anda
//    kaydedilir. Kod girildikten sonra bu ucu mutlaka çağırın; çağrılmazsa cihaz listede görünmez.
//  - DELETE /wp/delete/:reg_id cihazı hesabınızdan kaldırır, telefondaki WhatsApp bağlantısını kapatmaz.
//    Telefonda da kapatmak için: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap.
//  - Gelen mesajları almak (senaryo 04) için hesapta Gelen Mesajlar paketi cihaz BAĞLANMADAN ÖNCE aktif olmalıdır.
//  - Hesabın cihaz hakkı doluysa: "maksimum cihaz sayısına ulaşıldı, ..." hatası döner.
//
// Çalıştırma:
//   node 07-whatsapp-device.js connect 05551234567   # telefonu bağlar
//   node 07-whatsapp-device.js list
//   node 07-whatsapp-device.js remove <reg_id>
import { wpRequest, normalizePhone, printJson, run } from './lib/client.js';

const POLL_INTERVAL_MS = 5_000;
const MAX_WAIT_MS = 3 * 60_000;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function connect(phoneArg) {
  if (!phoneArg) throw new Error('Kullanım: node 07-whatsapp-device.js connect <telefon>');
  const phone = normalizePhone(phoneArg); // ülke kodu zorunlu: +905551234567

  // 1) Eşleştirme kodu al
  const login = await wpRequest('POST', '/wp/login/code', { json: { phone } });
  const { code, regId } = login.data; // dikkat: bu uçta alan adı "regId"
  console.log(`\nEşleştirme kodu: ${code}`);
  console.log('Telefonda: WhatsApp > Bağlı cihazlar > Cihaz bağla > "Bunun yerine telefon numarasıyla bağla"');
  console.log('adımlarını izleyip bu kodu girin. Bağlantı bekleniyor...');

  // 2) Bağlantı tamamlanana kadar sorgula
  const deadline = Date.now() + MAX_WAIT_MS;
  while (Date.now() < deadline) {
    await sleep(POLL_INTERVAL_MS);
    const check = await wpRequest('POST', '/wp/device/check', { json: { reg_id: regId, phone } });
    if (check.data.is_connect) {
      console.log(`\nBağlandı. reg_id: ${regId}`);
      console.log('Bu değeri gönderimlerde kullanmak için .env dosyasına VATANSMS_REG_ID olarak yazın.');
      return;
    }
  }
  console.log('\nSüre doldu, bağlantı tamamlanmadı. Yeni kod almak için komutu tekrar çalıştırın.');
}

async function list() {
  const devices = (await wpRequest('GET', '/wp/device')).data ?? [];
  if (devices.length === 0) console.log('Bağlı cihaz yok.');
  for (const d of devices) {
    const status = d.logout_date ? `bağlantı kopmuş (${d.logout_date})` : 'bağlı';
    console.log(`reg_id: ${d.registration_id}  numara: ${d.device_number}  ad: ${d.push_name || '-'}  durum: ${status}`);
  }
}

async function remove(regId) {
  if (!regId) throw new Error('Kullanım: node 07-whatsapp-device.js remove <reg_id>');
  const res = await wpRequest('DELETE', `/wp/delete/${encodeURIComponent(regId)}`);
  printJson('Yanıt', res); // { data: { message: "Cihaz başarıyla silindi", is_deleted: true } }
  console.log('\nCihaz hesaptan kaldırıldı. Telefonda da kapatmak için: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap.');
}

run(async () => {
  const [command, arg] = process.argv.slice(2);
  if (command === 'connect') return connect(arg);
  if (command === 'list') return list();
  if (command === 'remove') return remove(arg);
  console.log('Kullanım: node 07-whatsapp-device.js connect <telefon> | list | remove <reg_id>');
});
