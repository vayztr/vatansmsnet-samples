# Yanıt ve Hata Biçimleri

Uçlar geliştirildikleri döneme göre **farklı yanıt gövdeleri** döner. Örneklerdeki istemciler
bu farkları tek bir hata mesajına çevirir. Kendi kodunuzda da **HTTP durum koduna** bakmanızı ve
hata metnini aşağıdaki alanlardan sırasıyla okumanızı öneririz:
`description` → `message` → `data`.

## SMS uçları (`/api/v1/*`)

Başarılı:
```json
{
  "id": 16589,
  "code": 200,
  "status": "success",
  "description": "SMS gönderimi başarıyla tamamlandı.",
  "quantity": 9840,
  "numberCount": 1,
  "amount": 1
}
```

| Alan | Anlamı |
|---|---|
| `id` | Gönderim (rapor) numarası. İleri tarihli bir gönderimi iptal etmek için saklayın. |
| `numberCount` | Geçerli numara sayısı |
| `amount` | Bu gönderimde harcanan SMS kredisi |
| `quantity` | Gönderimden sonra kalan SMS kredisi |

Hatalı:
```json
{ "code": 400, "status": "ERROR", "description": "Invalid sender name" }
```
Doğrulama hatası (eksik veya hatalı alan):
```json
{ "message": "...", "status": 400 }
```

## WhatsApp uçları

`/bulk/preview/wp`, `/bulk/wp`, `/wp/*` uçları yanıtı `data` alanına sarar:
```json
{ "status": 201, "data": { "id": "c5464210-98a6-4413-becc-22580e0bea6c", "...": "..." } }
```
Bu uçlarda hata olursa `data` alanında hata metni döner:
```json
{ "status": 400, "data": "yetersiz whatsapp bakiyesi" }
```

`/bulk/wp/nton` yanıtı sarmalanmaz:
```json
{
  "code": 200,
  "status": "OK",
  "description": "NtoN messages sent successfully",
  "reports": [ { "reportId": "0b6f…", "phone": "+905551234567" } ]
}
```
Bu uçta hata olursa yanıt `{ "message": "...", "status": 400 }` biçimindedir.

## Kimlik doğrulama hatası (tüm uçlar)
```json
{ "message": "Unauthorized" }
```
