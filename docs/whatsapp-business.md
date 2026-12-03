# WhatsApp Business API (resmi WhatsApp API'si)

Meta onaylı WhatsApp Business numaranız üzerinden şablon ve serbest mesaj gönderimi. API anahtarı
`X-Api-Key` header'ında gönderilir.

| İşlem | Uç |
|---|---|
| Şablonla gönderim (kampanya) | `POST /api/v1/wabusiness/template/send` |
| Serbest mesaj | `POST /api/v1/wabusiness/message/send` |
| Şablon oluşturma | `POST /api/v1/wabusiness/template` |
| Kampanyalar | `GET /api/v1/wabusiness/campaigns` |
| Kampanya raporu | `GET /api/v1/wabusiness/campaigns/:id/reports` |
| Webhook yönetimi | `GET/POST /wabusiness/webhooks`, `PUT/DELETE /wabusiness/webhooks/:id` ([webhooks.md](webhooks.md)) |

## Numara ve kimlikler

- **Phone Number ID:** Panel > WhatsApp Business > **Numaralarım** sayfasında her numaranın "Phone Number ID" değeri
  yer alır. Gönderim uçlarında hangi numaradan gönderileceğini bu değer belirler.
- **Alıcı numarası:** ülke kodu + numara, **`+` olmadan**: `905551234567`. `/message/send` bu biçim dışındaki
  numaraları reddeder: `Geçersiz WhatsApp numarası, alan_kodu+telefon_numarası formatında olmalıdır: örn 905301234567`.
- **template_id:** onaylı şablonun Meta kimliği. `POST /api/v1/wabusiness/template` yanıtında `template_id` olarak döner.

## Şablonla gönderim: `POST /api/v1/wabusiness/template/send`

24 saat penceresi dışındaki müşterilere (bildirim, hatırlatma, kampanya) yalnızca onaylı şablonla yazılabilir.

```json
{
  "business_device_id": "123456789012345",
  "template_id": "1234567890",
  "campaign_name": "Kargo bildirimi",
  "requests_per_minute": 60,
  "recipients": [
    { "to": "905551234567", "params": { "body": [ { "value": "Ayşe" }, { "value": "SP-10023" } ] } }
  ]
}
```

| Alan | Açıklama |
|---|---|
| `business_device_id` | **Phone Number ID** (metin) |
| `template_id`, `campaign_name`, `recipients` | Zorunlu |
| `recipients[].params.body` | Şablon gövdesindeki değişkenler, **şablondaki sırayla** (`{{1}}`, `{{2}}` …). Adlandırılmış (NAMED) şablonlarda her öğeye `key` de verin. |
| `recipients[].params.header` | Başlıktaki metin değişkenleri |
| `recipients[].params.buttons` | Buton değişkenleri: `{ "sub_type": "url", "index": 0, "value": "..." }` |
| `requests_per_minute` / `complete_in_seconds` | Gönderim hızı; **en az biri zorunludur** |
| `image_url` / `video_url` / `document_url` | Medyalı başlığı olan şablonlarda tüm alıcılar için aynı medya |
| `send_date` | İleri tarihli gönderim, RFC 3339: `2026-12-20T10:00:00+03:00` |

Yanıt:

```json
{
  "success": true, "status": 200, "message": "Campaign created successfully.",
  "data": { "campaign_id": 42, "campaign_name": "Kargo bildirimi", "recipient_count": 1, "queued_count": 1, "status": "QUEUED", "created_at": "..." }
}
```

- Kara listedeki numaralar atlanır; yanıtta `warnings: [{ "to", "code": "BLACKLISTED_RECIPIENT", "message" }]` döner.
- Hatalar: `422 Validation failed.`, `400 Business device not found.`, `404 Template not found.`. Şablonun onaylı olmaması,
  gönderim hızının verilmemesi veya numaranın kalite/doğrulama durumu gibi sebepler `500 Internal server error.` döner.

## Serbest mesaj: `POST /api/v1/wabusiness/message/send`

Müşterinin size **son yazdığı andan itibaren 24 saat** içinde şablonsuz mesaj gönderebilirsiniz.

```json
{
  "phone_number_id": "123456789012345",
  "to": "905551234567",
  "message_type": 1,
  "payload": { "text_message": { "message": "Merhaba, talebiniz alındı." } }
}
```

| `message_type` | `payload` |
|---|---|
| 1 metin | `{ "text_message": { "message": "..." } }` |
| 2 görsel | `{ "image_message": { "url": "https://...", "caption": "..." } }` |
| 4 belge | `{ "document_message": { "url": "https://...", "filename": "fatura.pdf", "caption": "..." } }` (`filename` zorunlu) |
| 7 video | `{ "video_message": { "url": "https://...", "caption": "..." } }` |
| 9 konum | `{ "location_message": { "latitude": 41.0, "longitude": 29.0, "name": "", "address": "" } }` |
| 10 butonlu | `{ "interactive_buttons_message": { "body_text": "...", "buttons": [ { "id": "evet", "title": "Evet" } ] } }` (1–3 buton) |
| 10 listeli | `{ "interactive_list_message": { "body_text": "...", "button_text": "Seç", "sections": [ { "title": "...", "rows": [ { "id": "...", "title": "..." } ] } ] } }` |

Yanıt: `{ "status": 200, "data": { "message_id": "wamid.HBgM..." } }`. Hata yanıtları `{ "status": 400, "data": "hata metni" }` biçimindedir.

- **24 saat penceresi istek anında kontrol edilmez.** Pencere dışındaki mesaj kabul edilir, ardından WhatsApp
  `message.status` webhook'unda `status: "failed"` ve `error_code: 131047` bildirir. Pencere dışında şablon kullanın.
- Alıcı gelen mesajlarda engellenmişse `403` döner.

## Kampanyalar ve raporlar

`GET /api/v1/wabusiness/campaigns?count=10` ve `GET /api/v1/wabusiness/campaigns/:id/reports?count=50`.
Yanıtlar `{ "status": 200, "data": { "campaigns" | "reports": [...], "next_cursor": 123 | null } }` biçimindedir;
sonraki sayfa için `cursor=<next_cursor>` gönderin.

| Rapor `status` | Anlamı |
|---|---|
| 1 | Bekliyor |
| 2 | Gönderildi |
| 3 | Başarısız (`error` alanında ayrıntı) |
| 4 | İletildi |
| 5 | Okundu |
| 6 | Kuyrukta |

| Kampanya `campaign_status` | Anlamı |
|---|---|
| 1 | Planlandı |
| 2 | Gönderiliyor |
| 3 | Duraklatıldı |
| 4 | Tamamlandı |

Anlık teslim bilgisi için webhook kullanın: `campaign.progress` (kampanya mesajları) ve `message.status` (serbest mesajlar).
Ayrıntılar: [webhooks.md](webhooks.md).
