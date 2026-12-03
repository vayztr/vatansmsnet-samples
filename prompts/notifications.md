# İstem: Sipariş, kargo ve randevu bildirimleri

Önce `llms-full.txt` dosyasını asistana verin, sonra aşağıdaki metni kopyalayın.

---

Ekteki `llms-full.txt` VatanSMS.Net API'sinin referansıdır. Yalnızca oradaki uçları ve alan adlarını kullan.

Projem: **[dil / framework]**
Bildirim türleri: **[ör. sipariş kargoya verildi, randevu hatırlatma (randevudan 1 saat önce), sipariş iptal]**
Kanal: **[WhatsApp / SMS / önce WhatsApp]**

Bu bildirimleri VatanSMS ile gönderen bir yapı kur:

1. Yapılandırma ortam değişkenlerinden: `VATANSMS_API_KEY`, `VATANSMS_SENDER` (SMS başlığı), `VATANSMS_REG_ID` (WhatsApp cihazı).
2. VatanSMS istemcisi:
   - SMS uçları (`/api/v1/*`): `api_key` JSON gövdede.
   - WhatsApp uçları: `X-Api-Key` header'ında; `Authorization` header'ı gönderme.
   - Numaralar `+90XXXXXXXXXX` biçiminde.
   - Tarih yardımcıları: SMS `send_time` = `YYYY-MM-DD HH:mm:ss` (Europe/Istanbul), WhatsApp `send_date` = RFC 3339 (`+03:00`).
3. Kişiye özel anlık WhatsApp bildirimi için `POST /bulk/wp/nton` kullan; dönen her `reportId`'yi ilgili siparişle sakla.
4. Randevu hatırlatma için `POST /api/v1/NtoN` ile `send_time` vererek ileri tarihli SMS planla; yanıttaki `id`'yi randevu
   kaydında sakla. Randevu iptal edilir veya saati değişirse `POST /api/v1/cancel/future-sms { id }` ile planlanmış SMS'i
   iptal et (kredi iade edilir), gerekirse yenisini planla.
5. Gönderimler kullanıcı isteğinin içinde değil, **arka plan işinde (queue/job)** yapılsın; geçici hatalarda sınırlı sayıda
   yeniden dene, `Invalid sender name`, `cihaz aktif değil`, `yetersiz ... bakiyesi` gibi kalıcı hatalarda yeniden deneme.
6. Mesaj Türkçe karakter içeriyorsa `message_type: "turkce"`, içerik bilgilendirme olduğu için `message_content_type: "bilgi"`.
7. HTTP mock'lu testler: SMS'te anahtarın gövdede, WhatsApp'ta header'da gittiğini, tarih biçimlerini ve iptal akışını doğrula.

Kodun sonunda eklediğin dosyaları ve hangi ortam değişkenlerini tanımlamam gerektiğini listele.
