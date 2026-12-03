# Flow (chatbot) API kanalı

Panelde kurduğunuz flow'ları (sohbet botlarını) kendi uygulamanıza bağlar: mobil uygulamanız, kendi sohbet ekranınız
veya başka bir mesajlaşma sistemi. Kullanıcının mesajını API ile gönderirsiniz; botun cevabı **her zaman**
callback adresinize gelir.

```
Sizin sisteminiz ──POST /flow/api/messages──▶ Flow motoru ──POST callback_url──▶ Sizin sisteminiz
```

API anahtarı `X-Api-Key` header'ında gönderilir. Hesabınızda **Flow paketi** aktif olmalıdır
(yoksa `403`: `Flow lisansınız bulunmamaktadır`).

## 1. Callback adresini kaydedin: `PUT /flow/api/config`

```json
{ "callback_url": "https://ornek.com/webhooks/flow", "is_active": true }
```

- `callback_url` **https** olmalı ve herkese açık bir adrese çıkmalıdır (özel/yerel IP'ler reddedilir).
- İlk kayıtta yanıtta `secret` döner; **yalnızca bir kez** gösterilir, saklayın. Yenilemek için `"rotate_secret": true` gönderin
  (eski secret hemen geçersiz olur).
- Mevcut ayarı görmek için `GET /flow/api/config` (`secret` dönmez).

## 2. Kullanıcı mesajını gönderin: `POST /flow/api/messages`

```json
{ "contact_id": "kullanici-42", "text": "Merhaba", "message_id": "8f1c…", "variables": { "musteri_no": "1234" } }
```

| Alan | Açıklama |
|---|---|
| `contact_id` | Zorunlu. Sizin sisteminizdeki kullanıcı kimliği: 1–128 karakter, `A-Z a-z 0-9 _ . @ + -` |
| `text` / `selection_id` | Biri zorunlu. Kullanıcı bir butona veya liste öğesine tıkladıysa seçimin `id`'sini `selection_id` olarak gönderin. |
| `message_id` | Önerilir. Aynı `message_id` 10 dakika içinde tekrar gelirse işlenmez (`duplicate: true`). |
| `line` | Birden fazla flow'unuz varsa hangisinin başlayacağını seçmek için (flow tetikleyicisinde `api:<line>`). |
| `variables` | Flow içinde kullanılacak değişkenler (en fazla 20). |

Yanıt: `202 { "data": { "accepted": true, "duplicate": false }, "status": 202 }`. **Bot cevabı bu yanıtta dönmez.**

- 202 yalnızca mesajın alındığını gösterir. Eşleşen yayında bir flow yoksa veya bot o kişi için susturulmuşsa
  mesaj işlenmez ve callback gelmez.
- Sınırlar: kişi başına 10 saniyede 20, hesap başına dakikada 600 mesaj (aşılırsa `429`).
- Callback adresiniz art arda hata verirse yeni mesajlar kısa süre `503` ile reddedilir.
- Kanal ayarlanmamış veya kapalıysa `409`.

## 3. Callback'leri alın

Bot her mesajı callback adresinize `POST` eder:

```json
{ "event_id": "uuid", "type": "text", "contact_id": "kullanici-42", "timestamp": 1764770000, "text": "Size nasıl yardımcı olabilirim?" }
```

| `type` | Ek alan |
|---|---|
| `text` | `text` |
| `media` | `media: { media_type: image \| video \| document, url, caption?, filename? }` |
| `buttons` | `buttons: { body, header?, footer?, buttons: [ { id, title } ] }` |
| `list` | `list: { body, button_text?, header?, footer?, sections: [ { title?, rows: [ { id, title, description? } ] } ] }` |
| `handoff` | Bot konuşmayı temsilciye devretti; bot bu kişi için susturulur. |

**İmza doğrulaması:** her istekte `X-Timestamp` ve `X-Signature` header'ları gelir.

```
X-Signature = "sha256=" + hex( HMAC-SHA256( secret, X-Timestamp + "." + ham_gövde ) )
```

İmzayı **ham gövde** üzerinden hesaplayın ve sabit zamanlı karşılaştırın; eski zaman damgalarını (ör. 5 dakikadan eski)
reddedin. Örnek alıcı: senaryo 15.

- Adresiniz 5 saniye içinde 2xx dönmelidir; yönlendirmeler (3xx) izlenmez. Başarısız callback **tekrar denenmez**.
- Kullanıcı butona tıkladığında seçimin `id`'sini bir sonraki `POST /flow/api/messages` isteğinde `selection_id` olarak gönderin.

## 4. Botu susturma / açma

| Uç | Gövde | Açıklama |
|---|---|---|
| `POST /flow/api/contacts/pause` | `{ "contact_id": "..." }` | Botu bu kişi için susturur (24 saat). Temsilciniz konuşmayı devraldığında kullanın. |
| `POST /flow/api/contacts/resume` | `{ "contact_id": "..." }` | Botu yeniden açar. |
| `GET /flow/api/contacts/paused?contact_id=a,b` | | `{ "a": true, "b": false }` (en fazla 100 kişi) |

Pause ve resume yanıtı: `{ "bot_paused": true, "conversation_state": "bot | handoff | agent | idle", "reason": "..." }`.
