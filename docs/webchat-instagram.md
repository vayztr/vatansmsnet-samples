# Web Chat ve Instagram DM API

Sitenizdeki sohbet penceresi (Web Chat) ve Instagram DM mesajlarını kendi sisteminizde okuyup yanıtlamak için.
API anahtarı `X-Api-Key` header'ında gönderilir. Her kanal için hesabınızda **ilgili lisans** aktif olmalıdır;
yoksa `403` döner: `{ "data": "Web chat lisansınız bulunmamaktadır", "status": 403 }`.

## Ortak yanıt biçimi

```json
{ "success": true, "status": 200, "message": "OK", "data": { ... } }
```

Hata:

```json
{ "success": false, "status": 422, "message": "Validation failed.", "errors": [ { "field": "text", "code": "REQUIRED", "message": "text is required." } ] }
```

- Listeler en yeni önce gelir. `count` varsayılan 20, en fazla 100.
- Sonraki sayfa için yanıttaki `next_cursor` değerini `cursor` olarak gönderin; `next_cursor` `null` ise son sayfadasınız.
- Mesaj gönderiminde başarılı yanıtın `message` alanı `"Message sent."` olur.

## Web Chat: `/api/v1/webchat`

| Uç | Açıklama |
|---|---|
| `GET /chats?count=20&cursor=&widget_id=` | Sohbetler: `id, widget_id, visitor_id, visitor_name, visitor_email, visitor_phone, unread_count, last_message_at, created_at` |
| `GET /chats/:id/messages?count=20&cursor=` | Mesajlar: `id, chat_id, author (visitor \| bot \| agent), text, selection_id, created_at` |
| `POST /message/send` | `{ "chat_id": 12, "text": "..." }`: yalnızca metin, en fazla 4096 karakter |

- Bot veya temsilcinin gönderdiği butonlu/medyalı mesajlar listede yalnızca metin olarak görünür.
- API ile gönderilen yanıt sohbet botunu duraklatmaz.
- Bulunamayan sohbet: `404` `CHAT_NOT_FOUND`.
- `widget_id`, panelde oluşturduğunuz sohbet penceresinin sayısal kimliğidir; her sohbet ve webhook olayında da `widget_id` alanı döner.

## Instagram: `/api/v1/instagram`

| Uç | Açıklama |
|---|---|
| `GET /accounts` | Bağlı hesaplar: `id, username, ig_user_id, token_expired` (`token_expired: true` ise hesabı panelden yeniden bağlayın) |
| `GET /chats?instagram_account_id=&count=20&cursor=` | Sohbetler: `id, instagram_account_id, igsid, username, unread_count, last_message_at` |
| `GET /messages?instagram_account_id=&igsid=&count=20&cursor=` | Mesajlar: `id, mid, igsid, sent_by_us, message_type, text, message_payload, timestamp` (her iki parametre zorunlu) |
| `POST /message/send` | Metin: `{ "instagram_account_id": 3, "to": "<igsid>", "text": "..." }`; medya: `"media_type": "image" \| "video" \| "audio" \| "file", "media_url": "https://..."` |

- Kişi `igsid` ile tanımlanır.
- **24 saat kuralı:** kişiye yalnızca size son yazdığı andan itibaren 24 saat içinde yanıt verebilirsiniz. Pencere kapalıysa
  `403` ve `MESSAGING_WINDOW_CLOSED` döner.
- Metin ve medya aynı mesajda gönderilemez; ayrı mesajlar olarak gönderin.
- Instagram mesajı reddederse `502` ve `SEND_FAILED` döner (`errors[0].message` alanında Instagram'ın açıklaması yer alır).
- `message_type`: 1 metin, 2 görsel, 3 video, 4 ses, 5 dosya, 6 paylaşım, 7 hikâye bahsetme, 8 hikâye yanıtı,
  9 hızlı yanıt, 10 buton (postback), 12 desteklenmeyen, 13 silinmiş.

## Yeni mesajları anında almak

Listeleri sık sık sorgulamak yerine webhook kaydedin: `webchat.message.received` ve `instagram.message.received`.
Kayıt ve olay biçimleri: [webhooks.md](webhooks.md).
