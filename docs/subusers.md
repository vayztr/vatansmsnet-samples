# Alt Kullanıcı Yönetimi

Bayi, şube veya departman yapısında ana hesabınızın altında ayrı hesaplar açmak için kullanılır.
Her alt kullanıcının kendi kredisi ve başlıkları olur.

Bu uçlarda API anahtarı `X-Api-Key` header'ında gönderilir; istek alanları **JSON gövdede** gönderilir.
Query string ile gönderilen alanlar (`/subuser?name=...`) dikkate alınmaz.

| İşlem | Uç |
|---|---|
| Oluştur | `POST /subuser` |
| Listele | `GET /subuser` |
| Getir | `GET /subuser/:id` |
| Güncelle | `PUT /subuser/:id` |
| Sil | `DELETE /subuser/:id` |

## Oluşturma: `POST /subuser`

```json
{
  "name": "Kadıköy",
  "surname": "Şubesi",
  "username": "kadikoy_sube",
  "password": "Gizli!Sifre7",
  "phone": "+905551234567",
  "email": "kadikoy@firma.com",
  "sms_credit_limit": 1000,
  "wp_credit_limit": 500,
  "senders": [16428]
}
```

| Alan | Zorunlu | Açıklama |
|---|---|---|
| `name`, `surname` | Evet | En fazla 50 karakter |
| `username` | Evet | En fazla 50 karakter. Türkçe karakterler sadeleştirilir (ş→s, ı→i …) ve boşluklar kaldırılır. Alt kullanıcı panele bu ad ve `password` ile girer. |
| `password` | Evet | Alt kullanıcının panel giriş şifresi |
| `phone` | Evet | **Ülke koduyla**: `+905551234567`. Sistem genelinde benzersiz olmalıdır. |
| `email` | Evet | Sistem genelinde benzersiz olmalıdır |
| `sms_credit_limit` | Hayır | Alt kullanıcıya verilecek SMS kredisi. **Ana hesabınızdan düşülür.** |
| `wp_credit_limit` | Hayır | Alt kullanıcıya verilecek WhatsApp kredisi. **Ana hesabınızdan düşülür.** |
| `senders` | Hayır | Alt kullanıcının kullanabileceği başlıklar: **ana hesabınızın başlık id'leri** (`POST /api/v1/senders` yanıtındaki `id`) |

Yanıt: `{"status":200,"data":"işlem başarılı"}`. **Yanıtta yeni alt kullanıcının id'si yoktur**;
id'yi `GET /subuser` listesinden `username` ile bulun.

Hata mesajları:

| Mesaj | Sebep |
|---|---|
| `en fazla 200 adet alt kullanıcı oluşturabilirsiniz` | Hesap başına en fazla 200 alt kullanıcı |
| `bu telefon ve email ile altkullanıcı oluşturamazsınız` | Telefon veya e-posta başka bir hesapta kayıtlı |
| `sms veya whatsapp kredi limitlerinizi kontrol edip tekrar deneyiniz` | Ana hesapta verilmek istenen kadar kredi yok |
| `bu id ile ilgili herhangi bir kullanıcı adı bulunamadı` | `senders` içindeki id ana hesabınıza ait bir başlık değil |

## Listeleme: `GET /subuser` ve getirme: `GET /subuser/:id`

```json
{
  "status": 200,
  "data": [
    {
      "id": 5821, "name": "Kadıköy", "surname": "Şubesi", "username": "kadikoy_sube",
      "phone": "905551234567", "email": "kadikoy@firma.com",
      "sms_credit": 1000, "wp_credit": 500, "sendername": [99311]
    }
  ]
}
```

- Alt kullanıcı yoksa `data` `null` döner.
- `sms_credit` / `wp_credit`: alt kullanıcının **kalan** kredisi.
- `sendername`: alt kullanıcıya kopyalanan başlık kayıtlarının id'leridir; **ana hesabın başlık id'leriyle aynı değildir**.
  Bu id'leri güncelleme isteğinin `senders` alanına göndermeyin (aşağıya bakın).

## Güncelleme: `PUT /subuser/:id`

```json
{
  "name": "Kadıköy",
  "surname": "Merkez Şubesi",
  "username": "kadikoy_sube",
  "phone": "+905551234567",
  "email": "kadikoy@firma.com",
  "senders": [16428, 16429]
}
```

- **Tam güncellemedir:** `name`, `surname`, `username`, `phone`, `email` her istekte gönderilmelidir.
- **`senders` alt kullanıcının başlıklarını tamamen değiştirir.** Korumak istediğiniz tüm başlıkları
  (ana hesap id'leriyle) gönderin; boş liste veya alanın hiç gönderilmemesi alt kullanıcının **tüm başlıklarını kaldırır**.
  Hangi başlıkları verdiğinizi kendi sisteminizde ana hesap id'leriyle saklamanızı öneririz.
- Kredi ve şifre bu uçla değiştirilmez; bunlar için paneli kullanın.
- Yanıt: güncellenmiş kullanıcı (`data.id`, `data.name`, `data.surname`, `data.username`, `data.phone`, `data.email` …).

## Silme: `DELETE /subuser/:id`

Alt kullanıcı ve başlıkları silinir; **alt kullanıcıda kalan SMS ve WhatsApp kredisi ana hesaba iade edilir.**

```json
{
  "status": 200,
  "data": "Alt kullanıcıya ait tüm veriler silindi. 500 adet whatsapp kredisi, 1000 sms adet kredisi ana hesaba eklendi. "
}
```

## Yetkiler

API ile oluşturulan alt kullanıcının panel yetkileri (SMS gönderme, raporlar, WhatsApp, rehber …) **kapalı başlar**.
Alt kullanıcının paneli kullanabilmesi için yetkileri panelde **Alt Kullanıcılar** bölümünden verin.

## Alt kullanıcıların farkları

| Konu | Davranış |
|---|---|
| Kredi | Her alt kullanıcının kendi kredisi vardır; gönderimler alt kullanıcının kredisinden düşer. |
| Başlıklar | Alt kullanıcı yalnızca kendisine verilen başlıkları kullanabilir. |
| Kara liste | Her kullanıcının kara listesi ayrıdır. |
| SMS raporları (`/api/v1/report/*`) | Yalnızca ana hesabın API anahtarıyla sorgulanabilir. |
