# İstem: Teslim raporu takibi ve WhatsApp → SMS yedekli gönderim

Önce `llms-full.txt` dosyasını asistana verin, sonra aşağıdaki metni kopyalayın.

---

Ekteki `llms-full.txt` VatanSMS.Net API'sinin referansıdır. Yalnızca oradaki uçları ve alan adlarını kullan.

Projem: **[dil / framework]**
Veritabanım: **[ör. PostgreSQL, MySQL]**
Yedekli gönderim: **[evet: WhatsApp'a ulaşmayanlara SMS / hayır: yalnızca rapor takibi]**

VatanSMS gönderimlerimin teslim durumlarını kendi sistemime işleyen bir yapı kur:

1. Gönderim kaydı tablosu: kanal (sms/whatsapp), VatanSMS kimliği (SMS'te yanıttaki `id`, WhatsApp'ta her mesajın
   `reportId`'si), telefon, mesaj, durum, son kontrol zamanı.
2. Arka planda dakikada bir çalışan bir iş (cron/queue) sonuçlanmamış kayıtları sorgulasın:
   - SMS: `POST /api/v1/report/detail { report_id }` → `status_description` ("İletim başarılı." / "İletim başarısız. ..." / boş = bekliyor).
     `data` null gelebilir (kayıtlar birkaç saniye sonra oluşur); `page` gönderme. Bu uç yalnızca ana hesap anahtarıyla çalışır.
   - WhatsApp: `GET /reports?source=1&report_id=<reportId>` → yanıt `data`'ya sarılı değil, `wp[0].state`:
     1 başarılı, 2 başarısız, 3 WhatsApp kullanmıyor (kesin); 4 beklemede, 5 duraklatıldı (kesin değil).
3. Kesin duruma ulaşan kaydı güncelle ve sorgulamayı bırak. Makul bir süre (ör. 24 saat) sonra hâlâ kesinleşmeyenleri
   "sonuç alınamadı" olarak işaretle.
4. Yedekli gönderim açıksa: WhatsApp durumu 2 veya 3 olan kayıtlar için aynı metni `POST /api/v1/NtoN` ile SMS olarak gönder
   ve yeni SMS `id`'sini kaydet. Hâlâ 4/5 durumundaki mesajlar için SMS gönderme (sonradan iletilip çift mesaj oluşabilir).
5. Kimlik doğrulama: SMS uçlarında `api_key` JSON gövdede, WhatsApp uçlarında `X-Api-Key` header'ında (ortam değişkeninden).
6. Kendi isteklerimi sınırla: aynı kaydı dakikada bir kereden sık sorgulama; toplu kayıtlarda istekleri sırayla gönder.
7. HTTP mock'lu testler: durum eşlemesi, null `data`, yedekli gönderim kararı ve "beklemede kalanlara SMS gönderilmez" kuralı.

Kodun sonunda eklediğin dosyaları, tabloyu ve işi nasıl zamanlayacağımı açıkla.
