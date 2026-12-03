# İstem: OTP (SMS doğrulama kodu) entegrasyonu

Önce `llms-full.txt` dosyasını asistana verin, sonra aşağıdaki metni kopyalayın.

---

Ekteki `llms-full.txt` VatanSMS.Net API'sinin referansıdır. Yalnızca oradaki uçları ve alan adlarını kullan.

Projem: **[dil / framework, ör. Laravel 12, Express + TypeScript, Django, ASP.NET Core 8]**
Kullanım yeri: **[ör. üyelikte telefon doğrulama, girişte 2FA, şifre sıfırlama]**

VatanSMS `POST /api/v1/otp` ucunu kullanarak SMS ile doğrulama kodu gönderen ve doğrulayan bir akış yaz:

1. Yapılandırma: `VATANSMS_API_KEY` ve `VATANSMS_SENDER` ortam değişkenlerinden okunsun. Anahtar koda gömülmesin.
2. Küçük bir VatanSMS istemcisi: SMS isteklerinde `api_key` JSON gövdede gönderilsin. HTTP 2xx olmayan veya
   `status == "ERROR"` dönen yanıtlarda hata fırlatılsın; mesaj `description` → `message` → `data` sırasıyla okunsun.
3. Telefon numarası `+90XXXXXXXXXX` biçimine normalize edilsin.
4. 6 haneli kod kriptografik olarak güvenli rastgele üretilsin, **hash'lenerek** 3 dakika saklansın (projedeki cache/DB'de).
5. Güvenlik: aynı koda en fazla 5 deneme; aynı numaraya 60 saniye içinde yeni kod gönderilmesin; kod doğrulanınca silinsin.
   IP bazlı istek sınırlaması (rate limit) da eklensin.
6. İki uç: `POST /otp/send { phone }` ve `POST /otp/verify { phone, code }`.
   VatanSMS hatasını logla, kullanıcıya genel bir mesaj göster (API ayrıntısını sızdırma).
7. Mesaj Türkçe karakter içerdiği için `message_type: "turkce"` kullan; OTP'de `add_cancel_link` gönderme.
8. VatanSMS'e gerçek istek atmayan (HTTP mock'lu) testler yaz: isteğin gövdesinde `api_key` olduğunu,
   numaranın `+90` biçiminde gittiğini, doğru/yanlış kod ve bekleme süresi senaryolarını doğrula.

Kodun sonunda hangi dosyaları eklediğini/değiştirdiğini ve nasıl deneyeceğimi kısaca açıkla.
