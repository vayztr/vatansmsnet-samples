# VatanSMS.Net API Örnekleri

[![CI](https://github.com/vayztr/vatansmsnet-samples/actions/workflows/ci.yml/badge.svg)](https://github.com/vayztr/vatansmsnet-samples/actions/workflows/ci.yml)
[![Smoke](https://github.com/vayztr/vatansmsnet-samples/actions/workflows/smoke.yml/badge.svg)](https://github.com/vayztr/vatansmsnet-samples/actions/workflows/smoke.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

VatanSMS.Net **SMS** ve **WhatsApp** API'lerini kendi projenize eklemeniz için hazırlanmış,
çalıştırılabilir örnekler. Her örnek gerçek bir senaryoyu (OTP, sipariş bildirimi, kampanya, gelen mesajlar …)
baştan sona uygular. Kodu kopyalayıp kendi projenize uyarlayabilirsiniz.

**Laravel** kullanıyorsanız hazır servis sınıfı, bildirim kanalları ve OTP akışı içeren
[Laravel örneğine](laravel/) bakın. **Yapay zekâ asistanıyla** (ChatGPT, Gemini, Cursor …) entegrasyon yapacaksanız
[`llms-full.txt`](llms-full.txt) ve [hazır istemleri](prompts/) kullanın.

- API adresi: `https://api.vatansms.net`
- Ayrıntılı API dokümantasyonu: [docs.vatansms.net](https://docs.vatansms.net/)

## Senaryolar

| # | Senaryo | Uçlar | Go | Node.js | Python | PHP | C# |
|---|---|---|:-:|:-:|:-:|:-:|:-:|
| 00 | **Kurulum kontrolü**: anahtarı doğrular, başlıkları ve WhatsApp cihazlarını (`reg_id`) listeler | `/api/v1/senders`, `/wp/device` | [▶](go/cmd/00-check-setup/main.go) | [▶](node/00-check-setup.js) | [▶](python/00_check_setup.py) | [▶](php/00-check-setup.php) | [▶](csharp/Scenarios/00-CheckSetup.cs) |
| 01 | **OTP / doğrulama kodu** (SMS) | `/api/v1/otp` | [▶](go/cmd/01-otp/main.go) | [▶](node/01-otp.js) | [▶](python/01_otp.py) | [▶](php/01-otp.php) | [▶](csharp/Scenarios/01-Otp.cs) |
| 02a | **Sipariş / kargo bildirimi**: kişiye özel mesaj (WhatsApp) | `/bulk/wp/nton` | [▶](go/cmd/02a-whatsapp-order-notification/main.go) | [▶](node/02a-whatsapp-order-notification.js) | [▶](python/02a_whatsapp_order_notification.py) | [▶](php/02a-whatsapp-order-notification.php) | [▶](csharp/Scenarios/02a-WhatsAppOrderNotification.cs) |
| 02b | **Randevu hatırlatma**: ileri tarihli SMS ve iptali | `/api/v1/NtoN`, `/api/v1/cancel/future-sms` | [▶](go/cmd/02b-sms-appointment-reminder/main.go) | [▶](node/02b-sms-appointment-reminder.js) | [▶](python/02b_sms_appointment_reminder.py) | [▶](php/02b-sms-appointment-reminder.php) | [▶](csharp/Scenarios/02b-SmsAppointmentReminder.cs) |
| 03a | **Toplu kampanya**: ret linkli SMS | `/api/v1/1toN` | [▶](go/cmd/03a-sms-campaign/main.go) | [▶](node/03a-sms-campaign.js) | [▶](python/03a_sms_campaign.py) | [▶](php/03a-sms-campaign.php) | [▶](csharp/Scenarios/03a-SmsCampaign.cs) |
| 03b | **Toplu kampanya**: görsel/PDF ekli WhatsApp (iki adımlı) | `/bulk/preview/wp` → `/bulk/wp` | [▶](go/cmd/03b-whatsapp-campaign-with-file/main.go) | [▶](node/03b-whatsapp-campaign-with-file.js) | [▶](python/03b_whatsapp_campaign_with_file.py) | [▶](php/03b-whatsapp-campaign-with-file.php) | [▶](csharp/Scenarios/03b-WhatsAppCampaignWithFile.cs) |
| 04 | **Gelen WhatsApp mesajları**: sohbet listesi, geçmiş, medya, okundu, yanıt | `/whatsapp/*`, `/bulk/wp/nton` | [▶](go/cmd/04-whatsapp-inbox/main.go) | [▶](node/04-whatsapp-inbox.js) | [▶](python/04_whatsapp_inbox.py) | [▶](php/04-whatsapp-inbox.php) | [▶](csharp/Scenarios/04-WhatsAppInbox.cs) |
| 05 | **Raporlama ve bakiye**: SMS ve WhatsApp teslim durumları, kalan kredi | `/api/v1/report/*`, `/api/v1/user/information`, `/reports`, `/reports/multi`, `/user/detail` | [▶](go/cmd/05-reports-and-balance/main.go) | [▶](node/05-reports-and-balance.js) | [▶](python/05_reports_and_balance.py) | [▶](php/05-reports-and-balance.php) | [▶](csharp/Scenarios/05-ReportsAndBalance.cs) |
| 06 | **WhatsApp → SMS yedekli gönderim**: WhatsApp'a ulaşmayan numaralara SMS | `/bulk/wp/nton` → `/reports` → `/api/v1/NtoN` | [▶](go/cmd/06-whatsapp-sms-fallback/main.go) | [▶](node/06-whatsapp-sms-fallback.js) | [▶](python/06_whatsapp_sms_fallback.py) | [▶](php/06-whatsapp-sms-fallback.php) | [▶](csharp/Scenarios/06-WhatsAppSmsFallback.cs) |
| 07 | **WhatsApp cihaz bağlama**: eşleştirme kodu, bağlantı kontrolü, cihaz listesi, cihazı kaldırma | `/wp/login/code`, `/wp/device/check`, `/wp/device`, `/wp/delete/:reg_id` | [▶](go/cmd/07-whatsapp-device/main.go) | [▶](node/07-whatsapp-device.js) | [▶](python/07_whatsapp_device.py) | [▶](php/07-whatsapp-device.php) | [▶](csharp/Scenarios/07-WhatsAppDevice.cs) |
| 08 | **Kara liste**: numara ekleme, listeleme, çıkarma | `/api/v1/add/blacklist`, `/api/v1/blacklists`, `/api/v1/delete/blacklist` | [▶](go/cmd/08-blacklist/main.go) | [▶](node/08-blacklist.js) | [▶](python/08_blacklist.py) | [▶](php/08-blacklist.php) | [▶](csharp/Scenarios/08-Blacklist.cs) |
| 09 | **Alt kullanıcı yönetimi**: bayi / şube hesabı açma, başlık ve kredi verme, güncelleme, silme | `/subuser`, `/subuser/:id` | [▶](go/cmd/09-subusers/main.go) | [▶](node/09-subusers.js) | [▶](python/09_subusers.py) | [▶](php/09-subusers.php) | [▶](csharp/Scenarios/09-SubUsers.cs) |
| 10 | **WhatsApp Business şablon gönderimi**: onaylı şablonla kişiye özel kampanya ve rapor | `/api/v1/wabusiness/template/send`, `/campaigns/:id/reports` | [▶](go/cmd/10-wabusiness-template/main.go) | [▶](node/10-wabusiness-template.js) | [▶](python/10_wabusiness_template.py) | [▶](php/10-wabusiness-template.php) | [▶](csharp/Scenarios/10-WaBusinessTemplate.cs) |
| 11 | **WhatsApp Business serbest mesaj**: 24 saat penceresinde metin, medya, butonlu mesaj | `/api/v1/wabusiness/message/send` | [▶](go/cmd/11-wabusiness-message/main.go) | [▶](node/11-wabusiness-message.js) | [▶](python/11_wabusiness_message.py) | [▶](php/11-wabusiness-message.php) | [▶](csharp/Scenarios/11-WaBusinessMessage.cs) |
| 12 | **Web Chat**: site sohbetleri, mesaj geçmişi, yanıt | `/api/v1/webchat/*` | [▶](go/cmd/12-webchat/main.go) | [▶](node/12-webchat.js) | [▶](python/12_webchat.py) | [▶](php/12-webchat.php) | [▶](csharp/Scenarios/12-WebChat.cs) |
| 13 | **Instagram DM**: hesaplar, sohbetler, mesajlar, yanıt | `/api/v1/instagram/*` | [▶](go/cmd/13-instagram/main.go) | [▶](node/13-instagram.js) | [▶](python/13_instagram.py) | [▶](php/13-instagram.php) | [▶](csharp/Scenarios/13-Instagram.cs) |
| 14 | **Flow (chatbot) API kanalı**: kendi uygulamanızı panel flow'larına bağlama, botu susturma | `/flow/api/*` | [▶](go/cmd/14-flow-api/main.go) | [▶](node/14-flow-api.js) | [▶](python/14_flow_api.py) | [▶](php/14-flow-api.php) | [▶](csharp/Scenarios/14-FlowApi.cs) |
| 15 | **Webhook alıcısı**: WhatsApp Business, Web Chat, Instagram ve Flow olaylarını doğrulayarak alma | `X-Webhook-Secret`, `X-Signature` (HMAC) | [▶](go/cmd/15-webhook-receiver/main.go) | [▶](node/15-webhook-receiver.js) | [▶](python/15_webhook_receiver.py) | [▶](php/15-webhook-receiver.php) | [▶](csharp/Scenarios/15-WebhookReceiver.cs) |

## OpenAPI ve Postman

| Dosya | Nasıl kullanılır? |
|---|---|
| [`openapi/openapi.yaml`](openapi/openapi.yaml) | OpenAPI 3.1 tanımı. [Swagger Editor](https://editor.swagger.io)'a, Insomnia'ya veya istemci kodu üreten araçlara verebilirsiniz. |
| [`postman/vatansmsnet.postman_collection.json`](postman/vatansmsnet.postman_collection.json) | Postman koleksiyonu. Postman > **Import** ile içe aktarın. |

Postman'de koleksiyonun **Variables** sekmesinden şu değerleri doldurun:
`apiKey` (API anahtarınız), `sender` (SMS başlığınız), `regId` (WhatsApp cihazınızın reg_id değeri),
`testPhone` (deneme gönderimlerinin gideceği numara, ör. `+905XXXXXXXXX`). WhatsApp Business istekleri için ayrıca
`wabaPhoneNumberId`, `wabaTemplateId` ve `waTestPhone` (`+` olmadan, ör. `905XXXXXXXXX`).

> Koleksiyondaki gönderim istekleri **gerçek gönderim yapar** ve kredi harcar.

## Başlamadan önce

1. **API anahtarı:** Panelde **Sistem > Api Entegrasyonu** sayfasından alın. Sayfa yalnızca ana hesapta görünür.
2. **SMS başlığı:** SMS göndermek için onaylı bir başlığınız olmalıdır.
3. **WhatsApp cihazı:** WhatsApp göndermek için panelden bir WhatsApp numarası bağlamış olmalısınız.
   Gelen mesajları almak için (senaryo 04) ayrıca **Gelen Mesajlar paketi** gerekir. Bu paket cihaz
   bağlanırken etkinleşir: paketi cihazı bağladıktan sonra aldıysanız cihazı yeniden bağlayın.
4. **WhatsApp Business, Web Chat, Instagram, Flow (senaryo 10–15):** her kanal için hesabınızda ilgili paketin
   (lisansın) aktif olması gerekir. WhatsApp Business'ta gönderim yapacağınız numaranın "Phone Number ID" değeri
   Panel > WhatsApp Business > Numaralarım sayfasındadır.
5. **E-imza (SMS):** 1 Nisan 2026 ve sonrasında açılan hesaplarda SMS API'yi kullanabilmek için
   e-imza veya mobil imzanın bir kez bağlanmış olması gerekir. Ayrıntı: [docs/authentication.md](docs/authentication.md)

## Hızlı başlangıç

```bash
git clone https://github.com/vayztr/vatansmsnet-samples.git
cd vatansmsnet-samples
cp .env.example .env     # VATANSMS_API_KEY ve TEST_PHONE değerlerini doldurun
```

Önce kurulum kontrolünü çalıştırın. Bu komut `.env` dosyasına yazacağınız başlığı ve `reg_id` değerini listeler:

| Dil | Gereksinim | Komut |
|---|---|---|
| Go | 1.22+ | `cd go && go run ./cmd/00-check-setup` |
| Node.js | 18+ | `cd node && node 00-check-setup.js` |
| Python | 3.9+ | `cd python && pip install -r requirements.txt && python 00_check_setup.py` |
| PHP | 8.1+ (curl) | `cd php && php 00-check-setup.php` |
| C# | .NET 8+ | `cd csharp && dotnet run -- 00-check-setup` |
| Laravel | PHP 8.2+, Composer | Kurulum adımları: [laravel/README.md](laravel/README.md) |

> Örnekler **gerçek gönderim yapar** ve kredi harcar. Mesajlar `.env` dosyasındaki `TEST_PHONE` numarasına gider.
> İstisnalar: 02b SMS'i ileri tarihe planlar ve hemen iptal eder (kredi iade edilir); 05 yalnızca okuma yapar;
> 08 varsayılan olarak uydurma bir numarayı kara listeye ekleyip tekrar siler; 09 bir deneme alt kullanıcısı
> oluşturup sonunda siler (varsayılan kredi limiti 0).

## En sık yapılan hatalar

| Sorun | Çözüm |
|---|---|
| SMS isteği `400` dönüyor, header'da `X-Api-Key` var | SMS uçlarında anahtar **gövdede** `api_key` alanı olarak gönderilir. WhatsApp uçlarında ise header'da. → [Kimlik doğrulama](docs/authentication.md) |
| WhatsApp önizlemesinde numaralar "geçersiz" çıkıyor | `/bulk/preview/wp` yalnızca `+` ile başlayan numaraları kabul eder: `+905551234567`. → [Biçimler](docs/formats.md) |
| `send_date` reddediliyor | WhatsApp tarihinde saat dilimi zorunludur: `2026-12-17T13:15:00+03:00`. SMS'te ise `2026-12-17 13:15:00` (Türkiye saati). |
| `/bulk/wp` "key bulunamadı , lütfen tekrar deneyiniz" hatası veriyor | Önizleme 120 saniye geçerlidir. İki adımı arka arkaya çağırın. |
| `cihaz aktif değil` | `reg_id` değerindeki WhatsApp cihazının bağlantısı kopmuş. Panelden yeniden bağlayın, `00-check-setup` ile durumu kontrol edin. |
| `/bulk/preview/wp` "veri/veriler getirilirken bir problem oluştu" | Çoğunlukla `send_date` biçimi hatalıdır (saat dilimi eksik). |
| `cancel link aktif değil` | `add_cancel_link: true` için hesabınızda aktif ret linki paketi olmalıdır. |
| Ticari SMS'te `gönderilecek numara bulunamadı` | Numaraların hiçbirinin İYS'de ticari mesaj izni yok veya hepsi kara listede. Kredi harcanmaz. |
| `ticari mesaj gönderimi için iys tanımlamanız bulunmamaktadır` | Ticari gönderim için önce panelden İYS bilgilerinizi (marka kodu) tanımlayın. |
| Gelen mesajlar listesi hep boş (`chats: null`) | Hesapta aktif **Gelen Mesajlar paketi** yok ya da paket cihaz bağlandıktan sonra alınmış. Paketi kontrol edin, cihazı panelden çıkış yapıp yeniden bağlayın. |
| Okundu işaretleme çalışmıyor ama `200` dönüyor | `/whatsapp/readchat` isteğindeki `chat` alanına sohbet anahtarı değil, müşterinin numarası (`with`) yazılır. |
| SMS raporunda `data` boş (`null`) | Numara bazındaki kayıtlar gönderimden birkaç saniye sonra oluşur; kısa süre sonra tekrar sorgulayın. |
| SMS rapor uçları `record not found` dönüyor | SMS rapor uçları yalnızca ana hesabın API anahtarıyla çalışır. |
| `report/between` beklenen gönderimleri getirmiyor | `start_date` / `end_date` UTC olarak yorumlanır (Türkiye saatinden 3 saat geri). Yanıttaki tarihler ise Türkiye saatindedir. |
| WhatsApp mesajı "beklemede" (`state: 4`) kalıyor | Sonuç gelene kadar aralıklarla sorgulayın. Durum kodları: [docs/status-codes.md](docs/status-codes.md) |
| Cihaz silindi ama telefonda hâlâ bağlı görünüyor | `DELETE /wp/delete/:reg_id` cihazı hesaptan kaldırır, telefondaki bağlantıyı kapatmaz. Telefonda: WhatsApp > Bağlı cihazlar > ilgili cihaz > Çıkış yap. |
| Kod girildi ama cihaz listede yok | Eşleştirme `/wp/device/check` yanıtında `is_connect: true` görüldüğünde tamamlanır; bu ucu çağırın. |
| Kara listeye ekleme `veri/veriler bulunamadı` dönüyor | Numarayı ülke koduyla gönderin: `+905551234567`. |
| Alt kullanıcı oluştu ama id dönmedi | `POST /subuser` id döndürmez; `GET /subuser` listesinden `username` ile bulun. |
| Alt kullanıcıyı güncelleyince başlıkları silindi | `PUT /subuser/:id` başlıkları `senders` listesiyle tamamen değiştirir; korunacak tüm başlıkları ana hesap id'leriyle gönderin. → [Alt kullanıcılar](docs/subusers.md) |
| Alt kullanıcı alanları query string ile gönderildi ama dikkate alınmadı | `/subuser` uçlarında alanları JSON gövdede gönderin. |
| WhatsApp Business serbest mesajı gitmedi, webhook'ta `error_code: 131047` | Müşterinin son mesajından 24 saat geçmiş; şablonla gönderin (senaryo 10). |
| WhatsApp Business `Geçersiz WhatsApp numarası` | Alıcıyı ülke koduyla ve `+` olmadan yazın: `905551234567`. |
| Instagram `MESSAGING_WINDOW_CLOSED` | Kişinin son mesajından 24 saat geçmiş; kişi tekrar yazana kadar yanıt verilemez. |
| Flow API `202` döndü ama bot cevap vermedi | Yayında (active) ve API kanalına açık bir flow olmalı; bot o kişi için susturulmuş olabilir (`/flow/api/contacts/paused`). |
| Webhook isteklerini doğrulama | WhatsApp Business / Web Chat / Instagram: `X-Webhook-Secret` = kayıttaki secret. Flow: `X-Signature` HMAC. → [Webhook'lar](docs/webhooks.md) |

## Dokümanlar

- [Kimlik doğrulama](docs/authentication.md): SMS ve WhatsApp'ta anahtarın gönderilmesi, e-imza koşulu, güvenlik
- [Numara ve tarih biçimleri](docs/formats.md): telefon, `send_time` / `send_date`, karakter tipi, ret linki
- [Yanıt ve hata biçimleri](docs/errors.md): uçların döndürdüğü gövdeler ve hata mesajlarını okuma
- [Rapor ve durum kodları](docs/status-codes.md): hangi gönderimin hangi uçla sorgulanacağı, SMS ve WhatsApp durum değerleri, bakiye
- [Alt kullanıcılar](docs/subusers.md): alt kullanıcı açma, kredi ve başlık verme, güncelleme ve silme kuralları
- [WhatsApp Business](docs/whatsapp-business.md): şablon ve serbest mesaj, 24 saat penceresi, kampanya raporları
- [Web Chat ve Instagram](docs/webchat-instagram.md): sohbetler, mesajlar, yanıt ve kurallar
- [Flow API kanalı](docs/flow-api.md): chatbot'u kendi uygulamanıza bağlama, imzalı callback'ler
- [Webhook'lar](docs/webhooks.md): kayıt, doğrulama ve olay biçimleri

## Yapay zekâ asistanları

| Dosya | Ne için? |
|---|---|
| [`llms-full.txt`](llms-full.txt) | Tek dosyalık, doğrulanmış API referansı (İngilizce; yapay zekâ araçları için önerilir). Asistanınıza bağlam olarak verin. |
| [`llms-full.tr.txt`](llms-full.tr.txt) | Aynı referansın Türkçe sürümü |
| [`llms.txt`](llms.txt) | [llms.txt](https://llmstxt.org) standardında dizin |
| [`prompts/`](prompts/) | OTP, bildirim, gelen mesajlar, teslim raporları ve entegrasyon gözden geçirme için hazır istemler (Türkçe; İngilizce: [`prompts/en/`](prompts/en/)) |
| [`AGENTS.md`](AGENTS.md) | Bu repoda çalışan kod asistanları için talimatlar |

## Hazır kütüphaneler (SDK)

Doğrudan HTTP yerine kütüphane kullanmak isterseniz:
[PHP](https://github.com/vayztr/vatansmsnet-php) ·
[C# / .NET](https://github.com/vayztr/vatansmsnet-dotnet) ·
[VB.NET](https://github.com/vayztr/vatansmsnet-vbdotnet) ·
[Delphi](https://github.com/vayztr/vatansmsnet-delphi)

## Güvenlik

API anahtarınızı yalnızca sunucu tarafında kullanın. `.env` dosyası `.gitignore` içindedir,
GitHub'a göndermeyin. Bu repoda bir güvenlik açığı fark ederseniz lütfen herkese açık bir issue açmak
yerine [iletisim@vayz.tr](mailto:iletisim@vayz.tr) adresine bildirin.
