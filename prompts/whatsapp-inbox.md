# İstem: Gelen WhatsApp mesajları (CRM / destek ekranı)

Önce `llms-full.txt` dosyasını asistana verin, sonra aşağıdaki metni kopyalayın.

---

Ekteki `llms-full.txt` VatanSMS.Net API'sinin referansıdır. Yalnızca oradaki uçları ve alan adlarını kullan.

Projem: **[dil / framework, ör. Next.js + Node API, Laravel, ASP.NET Core]**

VatanSMS'e gelen WhatsApp mesajlarını kendi destek ekranımda göstermek ve yanıtlamak istiyorum. Şunları yaz:

1. Sunucu tarafında VatanSMS istemcisi; WhatsApp uçlarında anahtar `X-Api-Key` header'ında (`VATANSMS_API_KEY` ortam değişkeninden).
   Anahtar tarayıcıya asla gitmesin; ön yüz yalnızca kendi API'mi çağırsın.
2. Kendi API'mde şu uçlar:
   - Sohbet listesi → `GET /whatsapp/incomingchats` (sayfa başına 20; `get_unread`, `with` filtreleri). `chats` null gelebilir, boş liste say.
   - Bir sohbetin mesajları → `GET /whatsapp/incomingmessages?chat=<chat>&direction=2` (en yeni en üstte; ekranda eskiden yeniye çevir).
   - Medya → `GET /whatsapp/file/<file>` ham baytları proxy'le; dosya adını URL-encode et, `Content-Type`'ı aktar.
   - Okundu işaretle → `POST /whatsapp/readchat { main_phone, chat: <with> }`. `chat` alanına sohbet anahtarı değil `with` yazılır.
   - Yanıt gönder → `POST /bulk/wp/nton` ile `reg_id` = sohbetin `regid`'i, `target` = `"+" + with` (+90 ekleme).
3. Mesaj balonunda gönderen ayrımı: `sendby == main_phone` ise mesajı biz göndermişiz.
4. Zaman alanlarını saat dilimi bilgisiyle ayrıştır (RFC 3339).
5. Yeni mesajlar için periyodik yenileme (ör. 10 sn) yeterli; gereksiz istekten kaçınmak için yalnızca açık sohbeti sık yenile.
6. Önemli ön koşulu kullanıcıya gösterilecek hata/boş durum metnine ekle: hesapta aktif "Gelen Mesajlar" paketi yoksa veya
   WhatsApp cihazı paketten önce bağlandıysa liste boş gelir; cihaz yeniden bağlanmalıdır.

Kodun sonunda eklediğin dosyaları ve uçları listele.
