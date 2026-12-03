# İstem: Mevcut VatanSMS entegrasyonunu gözden geçirme

Önce `llms-full.txt` dosyasını asistana verin, ardından VatanSMS'e istek atan kodunuzu ekleyin ve aşağıdaki metni kopyalayın.

---

Ekteki `llms-full.txt` VatanSMS.Net API'sinin referansıdır. Ekteki kodum bu API'ye istek atıyor.
Kodu aşağıdaki kontrol listesine göre incele. Her madde için **Sorun yok / Sorun var / Uygulanamaz** yaz;
sorun varsa ilgili satırı göster ve düzeltilmiş kodu ver. Referansta olmayan bir davranış varsayma.

1. SMS uçlarında (`/api/v1/*`) `api_key` JSON gövdede mi? (Yalnızca header ile gönderim 400 döner.)
2. WhatsApp uçlarında anahtar `X-Api-Key` header'ında mı? `Authorization` header'ı gönderiliyor mu (göndermemeli)?
3. API anahtarı koda gömülü mü, istemci tarafına (tarayıcı, mobil uygulama) sızıyor mu?
4. Numaralar `+90XXXXXXXXXX` biçimine normalize ediliyor mu? `/bulk/preview/wp`'ye `+` olmadan numara gidiyor mu?
5. SMS `send_time` `YYYY-MM-DD HH:mm:ss` ve Türkiye saati mi? WhatsApp `send_date` saat dilimli RFC 3339 mu?
   Sunucu UTC'de çalışıyorsa saat kayması var mı?
6. Hata kontrolü yalnızca HTTP koduna mı bakıyor? SMS'te `status == "ERROR"` kontrol ediliyor mu?
   Hata mesajı `description` / `message` / `data` alanlarından okunuyor mu?
7. Doğru `message_type` (`turkce` / `normal` / `unicode`) ve `message_content_type` (`bilgi` / `ticari`) kullanılıyor mu?
   OTP'de `add_cancel_link` gönderiliyor mu (gönderilmemeli)?
8. İleri tarihli SMS'lerin `id`'si saklanıyor mu, iptal akışı (`/api/v1/cancel/future-sms`) var mı?
9. İki adımlı WhatsApp gönderiminde önizleme `id`'si 120 saniye içinde `/bulk/wp`'ye gönderiliyor mu?
   `count_valid_numbers == 0` kontrol ediliyor mu?
10. `readchat` çağrısında `chat` alanına `with` mi gönderiliyor?
11. Gönderimler kullanıcı isteğini bloklamadan (kuyrukta) mı yapılıyor? Zaman aşımı tanımlı mı?
    Kalıcı hatalarda gereksiz yeniden deneme var mı?
12. OTP: kod güvenli rastgele mi üretiliyor, hash'li ve kısa ömürlü mü saklanıyor, deneme ve tekrar gönderim sınırı var mı?
13. Raporlar: WhatsApp `state` değerleri doğru mu yorumlanıyor (3 = WhatsApp kullanmıyor, 4 = beklemede)?
    `report/between` tarihleri UTC olarak mı gönderiliyor? Bekleyen WhatsApp mesajları için erken SMS gönderimi var mı?

Sonunda en kritik 3 sorunu öncelik sırasıyla özetle.
