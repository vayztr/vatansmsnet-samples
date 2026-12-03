# Rapor ve Durum Kodları

Gönderim sonuçlarını sorgulamak için SMS ve WhatsApp'ta **farklı uçlar** kullanılır. Bu sayfada hangi
gönderimin hangi uçla sorgulanacağı ve dönen durum değerlerinin ne anlama geldiği anlatılır.

## Hangi id, hangi uç?

| Gönderim | Yanıtta dönen kimlik | Raporu sorgulayan uç |
|---|---|---|
| SMS (`/api/v1/otp`, `1toN`, `NtoN`) | `id` (sayı, ör. `14528263`) | `POST /api/v1/report/detail` (numara bazında), `POST /api/v1/report/single` (gönderim özeti) |
| WhatsApp kişiye özel (`/bulk/wp/nton`) | her mesaj için `reports[].reportId` (uuid) | `GET /reports?source=1&report_id=<reportId>` |
| WhatsApp toplu (`/bulk/wp`) | `data.report_id` (uuid) | `GET /reports?source=1&report_id=<report_id>` |

## SMS raporları

SMS rapor uçlarında da API anahtarı **gövdede** `api_key` alanında gönderilir.
Bu uçlar yalnızca **ana hesabın** API anahtarıyla çalışır.

### Numara bazında sonuç: `POST /api/v1/report/detail`

```json
{ "api_key": "...", "report_id": 14528263 }
```

```json
{
  "code": 200,
  "status": "success",
  "data": [
    {
      "id": 912345,
      "phone": "905551234567",
      "message": "Doğrulama kodunuz: 482913",
      "status_description": "İletim başarılı.",
      "result_time": "2026-12-03 09:41:12",
      "created_at": "2026-12-03 09:41:05"
    }
  ]
}
```

| `status_description` | Anlamı |
|---|---|
| `İletim başarılı.` | Mesaj alıcıya iletildi |
| `İletim başarısız. Gönderim zaman aşımına uğradı.` | İletilemedi |
| `""` (boş) | Sonuç henüz kesinleşmedi (bekliyor / gönderiliyor) |

- Numara bazındaki kayıtlar gönderimden birkaç saniye sonra oluşur. Gönderimin hemen ardından `data` boş (`null`) dönebilir; kısa bir süre sonra tekrar sorgulayın.
- Bu uçta sayfalama parametresi (`page`) kullanmayın; tüm numaralar tek yanıtta döner.
- Dönen tarihler `YYYY-MM-DD HH:mm:ss` biçiminde ve **Türkiye saatindedir**.

### Gönderim özeti: `POST /api/v1/report/single`

```json
{ "api_key": "...", "report_id": 14528263 }
```

```json
{
  "code": 200,
  "status": "success",
  "data": {
    "id": 14528263, "message": "…", "sender": "BASLIK", "credit_before": 327542,
    "count": 1, "success": 1, "fail": 0,
    "created_at": "2026-12-03 09:41:05", "completed_at": "2026-12-03 09:41:12"
  }
}
```

Bulunamayan bir `report_id` için hata dönmez; `data.id` değeri `0` olan boş bir özet döner. `data.id != 0` kontrolü yapın.

### Tarih aralığındaki gönderimler: `POST /api/v1/report/between`

```json
{ "api_key": "...", "start_date": "2026-12-01 00:00:00", "end_date": "2026-12-03 23:59:59" }
```

- `start_date` ve `end_date` zorunludur; biçim yalnızca `YYYY-MM-DD HH:mm:ss` ve **UTC** olarak yorumlanır
  (Türkiye saatinden 3 saat geri). Örneğin Türkiye saatiyle 1 Aralık 00:00'dan itibaren aramak için
  `2026-11-30 21:00:00` gönderin.
- Yanıttaki `created_at` ve `completed_at` ise **Türkiye saatiyle** döner.
- `data` dizisi `report/single` ile aynı alanları içerir. Panelden yapılan gönderimler de listelenir.
- Eşleşen gönderim yoksa `data` `null` döner.

## WhatsApp raporları

WhatsApp rapor uçlarında API anahtarı `X-Api-Key` header'ında gönderilir.

### Numara bazında sonuç: `GET /reports?source=1&report_id=<uuid>`

Örnek yanıt (kısaltılmış):

```json
{
  "wp": [
    {
      "ID": 7781,
      "report_id": "7ec96f9b-ba0e-4a04-9c6d-245b67a0bbed",
      "phone": "5551234567",
      "country_code": "90",
      "content": "Merhaba Ayşe, …",
      "state": 1,
      "is_read": false,
      "send_date_from_core": "2026-12-03T12:41:10+03:00"
    }
  ],
  "wpTotalCount": 1,
  "sms": null,
  "smsTotalCount": 0,
  "status": 200
}
```

| `state` | Anlamı | Kesin mi? |
|---|---|---|
| `1` | Başarılı (gönderildi) | Evet |
| `2` | Başarısız | Evet |
| `3` | Numara WhatsApp kullanmıyor | Evet |
| `4` | Beklemede | Hayır, sonuç bekleniyor |
| `5` | Duraklatıldı | Hayır, gönderim devam ettirilince işlenir |

- `3` her iki rapor ucunda da "WhatsApp kullanmıyor" anlamındadır; "beklemede" `4`'tür.
- `2` ve `3` durumundaki mesajların WhatsApp kredisi hesaba otomatik olarak iade edilir.
- Mesajın okunduğu bilgisi ayrı bir durum değildir; `is_read` alanıyla gelir ve sonradan `true` olabilir.
- `source=1` WhatsApp, `source=0` SMS demektir. `source` gönderilmezse SMS kabul edilir.
- Yanıt `data` alanına sarılı değildir; sonuçlar `wp` dizisindedir. Sayfalama: `page` ve `count` (varsayılan 10).

### Kampanya listesi: `GET /reports/multi?source=1&page=1&count=10`

Hesaptaki WhatsApp gönderimlerini (kampanyaları) en yeniden eskiye listeler. Her kayıtta `report_id`,
`total_count`, `success`, `fail`, `campaign_name`, `send_time` ve `state` bulunur.

- Kampanya `state` değeri `1` ise gönderim **tamamlanmıştır**; başarılı/başarısız sayıları için
  `success` ve `fail` alanlarına bakın. `4` beklemede, `5` duraklatılmış demektir.
- Bu uç `report_id` ile süzme yapmaz. Belirli bir gönderimin sonucu için `/reports?source=1&report_id=...` kullanın.
- Tarih süzgeci: `start_date` ve `end_date` (`YYYY-MM-DD`, Türkiye saati).

## Bakiye

| Bilgi | Uç | Alan |
|---|---|---|
| SMS kredisi | `POST /api/v1/user/information` (gövdede `api_key`) | `data.credit` |
| SMS ve WhatsApp kredisi | `GET /user/detail` (`X-Api-Key` header) | `data.sms_credit`, `data.wp_credit` |

`/user/detail` hesap bilgilerini de (ad, e-posta, adres vb.) döndürür; yalnızca ihtiyacınız olan alanları kullanın ve loglamayın.

## Teslim raporlarını takip etme

SMS ve WhatsApp teslim sonuçları için müşteri adresine bildirim (webhook) gönderilmez; sonuçlar yukarıdaki uçlar
sorgulanarak alınır. Önerilen yöntem:

1. Gönderim yanıtındaki kimliği (`id` / `reportId`) kendi kaydınızla saklayın.
2. Sonuç bekleyen kayıtları arka planda belirli aralıklarla (ör. 1 dakikada bir) sorgulayın.
3. Kesin duruma ulaşan kayıtları güncelleyip sorgulamayı bırakın.
