# Kimlik Doğrulama

Tüm isteklerde aynı **API anahtarı** kullanılır. Anahtarınızı panelde
**Sistem > Api Entegrasyonu** sayfasından alabilirsiniz. Bu sayfa yalnızca ana hesapta görünür;
alt kullanıcılar göremez.

Anahtar aynıdır, ancak **SMS ve WhatsApp uçlarında farklı yerde gönderilir.** İlk kurulumda en sık
yapılan hata budur.

| API | Uçlar | Anahtar nerede? |
|---|---|---|
| **SMS** | `/api/v1/*` (otp, 1toN, NtoN, senders, cancel/future-sms, report/*, user/information, kara liste …) | İstek gövdesinde `api_key` alanı |
| **WhatsApp ve diğerleri** | `/bulk/*`, `/wp/*`, `/whatsapp/*`, `/reports*`, `/user/detail`, `/subuser*` | `X-Api-Key` header'ı |
| **WhatsApp Business, Web Chat, Instagram, Flow** | `/api/v1/wabusiness/*`, `/api/v1/webchat/*`, `/api/v1/instagram/*`, `/flow/*` ve webhook yönetimi | `X-Api-Key` header'ı (bu uçlar `/api/v1/` altında olsa da header kullanır) |

## SMS

```http
POST /api/v1/otp
Content-Type: application/json

{
  "api_key": "API_ANAHTARINIZ",
  "sender": "BASLIGINIZ",
  "message_type": "normal",
  "message": "Doğrulama kodunuz: 482913",
  "phones": ["+905551234567"]
}
```

> **Not:** SMS uçlarında `X-Api-Key` header'ı tek başına yeterli değildir. Header gönderseniz bile
> gövdede `api_key` yoksa istek `400` hatasıyla döner. `application/x-www-form-urlencoded`
> gövdede ya da query string'de (`?api_key=...`) göndermek de kabul edilir, ancak JSON gövde önerilir.

## WhatsApp

```http
POST /bulk/wp/nton
X-Api-Key: API_ANAHTARINIZ
Content-Type: application/json

{ "messages": [ { "reg_id": "1234567890", "target": "+905551234567", "message": "Merhaba" } ] }
```

## Yanıt kodları

| Durum | Anlamı |
|---|---|
| `401` `{"message":"Unauthorized"}` | Anahtar eksik, hatalı ya da süresi dolmuş |
| `401` `"Invalid API credentials"` | SMS uçlarında anahtar doğrulandı ama hesap bulunamadı |
| `403` | Alt kullanıcının bu işlem için yetkisi yok |

## SMS API için e-imza ön koşulu

**1 Nisan 2026 ve sonrasında** açılan hesaplarda SMS gönderim uçlarını (`/api/v1/otp`, `1toN`, `NtoN`,
`cancel/future-sms`) kullanabilmek için hesaba
geçerli bir **e-imza** veya **mobil imza** cihazının daha önce bir kez bağlanmış olması gerekir.
Bu koşul sağlanmazsa istek şu yanıtla döner:

```json
{ "message": "E-imza cihazı bulunamadı veya geçersiz. Lütfen e-imzanızı bir kereliğine bağlayınız." }
```

Henüz kredi yüklenmemiş ve test başlığı tanımlı **test hesapları** bu kontrolden muaftır.
WhatsApp uçlarında bu kontrol yapılmaz.

## Güvenlik

- Anahtarı **yalnızca sunucu tarafında** kullanın. Tarayıcıya, mobil uygulamaya veya
  herkese açık bir repoya koymayın.
- Anahtarınız sızdıysa panelde **Api Entegrasyonu** sayfasından yenileyin. Eski anahtar
  hemen geçersiz olur.
- Hesabınızda **izinli IP** listesi tanımlıysa, bu listede olmayan bir IP'den yapılan gönderimler
  `ip adresi izin verilmedi` hatasıyla reddedilir.
