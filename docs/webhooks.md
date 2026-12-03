# Webhook'lar

WhatsApp Business, Web Chat, Instagram ve Flow olaylarını kendi sunucunuzda anında almak için.
Örnek alıcı (5 dilde): senaryo **15-webhook-receiver**.

## Genel kurallar

- Adresiniz **https** olmalı ve herkese açık bir adrese çıkmalıdır. Yerelde denemek için bir tünel servisi kullanın.
- Olayı alınca **hemen 2xx** dönün, işlemeyi sonra yapın. Süre sınırı: WhatsApp Business / Web Chat / Instagram 10 sn, Flow 5 sn.
- Başarısız çağrılar (2xx dışı yanıt, zaman aşımı, 3xx yönlendirme) **tekrar denenmez**. Önemli verileri ayrıca
  rapor/liste uçlarından da kontrol edin.
- Webhook ayarlarındaki değişikliklerin etkinleşmesi birkaç dakika sürebilir.

## WhatsApp Business, Web Chat ve Instagram

### Kayıt

| Kanal | Uçlar |
|---|---|
| WhatsApp Business | `GET/POST /wabusiness/webhooks`, `PUT/DELETE /wabusiness/webhooks/:id` |
| Web Chat | `GET/POST /webchat/webhooks`, `PUT/DELETE /webchat/webhooks/:id` |
| Instagram | `GET/POST /instagram/webhooks`, `PUT/DELETE /instagram/webhooks/:id` |

```bash
curl -X POST https://api.vatansms.net/webchat/webhooks \
  -H "X-Api-Key: $VATANSMS_API_KEY" -H "Content-Type: application/json" \
  -d '{"callback_url":"https://ornek.com/webhooks/channel","hook_name":"crm","secret":"uzun-rastgele-bir-deger","is_active":true}'
```

- `callback_url` ve `hook_name` zorunludur. Her kanal için ilgili lisans gerekir.
- **Güncelleme (PUT) tüm alanları değiştirir:** `secret` gönderilmezse silinir.
- Yanıt `{ "data": { "ID": 7, "callback_url": "...", "hook_name": "...", "secret": "...", "is_active": true, ... }, "status": 201 }` biçimindedir.

### Doğrulama

Her istekte `X-Webhook-Secret` header'ı, kayıtta verdiğiniz `secret` değerinin **kendisini** taşır (imza değildir).
Sabit zamanlı karşılaştırın ve uyuşmayan istekleri `401` ile reddedin. Bu yüzden `secret` olarak uzun, rastgele bir değer kullanın.

### Olay biçimi

```json
{ "event_type": "webchat.message.received", "timestamp": 1764770000, "data": { ... } }
```

| `event_type` | Kanal | `data` |
|---|---|---|
| `message.received` | WhatsApp Business | `message_id, phone_number_id, from, to, message_type, message_payload, timestamp` |
| `message.status` | WhatsApp Business (serbest mesaj) | `message_id, status (sent \| delivered \| read \| failed), from, to, phone_number_id, timestamp, error_code?, error_message?` |
| `message.reaction` | WhatsApp Business | `message_id, from, reacted_to, emoji, to, phone_number_id, timestamp` |
| `campaign.started` | WhatsApp Business | `campaign_id, campaign_name, status, total_pending, template_id, template_name, send_date` |
| `campaign.progress` | WhatsApp Business | `campaign_id, campaign_name, completed_reports: [ { report_id, to, status, error_code?, error_message? } ]` |
| `campaign.completed` | WhatsApp Business | `campaign_id, campaign_name, status, total_sent, total_failed, total_delivered, total_read` |
| `webchat.message.received` | Web Chat | `message_id, chat_id, widget_id, visitor_id, visitor_name, visitor_email, visitor_phone, text, selection_id?, timestamp` |
| `instagram.message.received` | Instagram | `message_id, instagram_account_id, igsid, message_type, text, message_payload, reply_to_mid?, timestamp` |

- WhatsApp Business `message.status` olayında `from` alanı **müşterinin**, `to` alanı sizin numaranızdır.
- `message.status`'ta `error_code: 131047`, mesajın 24 saat penceresi dışında gönderildiğini gösterir.

## Flow API kanalı

Flow callback'leri farklı çalışır: adres `PUT /flow/api/config` ile kaydedilir ve istekler **HMAC imzalıdır**.

```
X-Timestamp: 1764770000
X-Signature: sha256=<hex(HMAC-SHA256(secret, X-Timestamp + "." + ham_gövde))>
```

Gövde ve olay türleri: [flow-api.md](flow-api.md#3-callbackleri-alın).
