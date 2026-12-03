# Numara ve Tarih Biçimleri

## Telefon numarası

**Kısa kural:** Her yerde uluslararası biçimi (E.164) kullanın: `+905551234567`.
Bu biçim hem SMS'te hem WhatsApp'ta sorunsuz çalışır.

| API | Kabul edilen | Dikkat |
|---|---|---|
| SMS (`/api/v1/*`) | `05551234567`, `5551234567`, `905551234567`, `+90 555 123 45 67` … | Rakam dışı karakterler atılır, **son 10 hane** alınır ve başına `+90` eklenir. Bu nedenle SMS API **yalnızca Türkiye numaralarına** gönderir. |
| WhatsApp önizleme (`/bulk/preview/wp`) | Sadece `+905551234567` | Başında `+` olmayan numaralar hata vermez, **geçersiz sayılır** ve `count_invalid_numbers` içinde döner. `905551234567` yazılırsa mesaj gitmez. |
| WhatsApp NtoN (`/bulk/wp/nton`) | `+905551234567` veya `905551234567` | Ülke kodu zorunludur. `05551234567` geçersizdir. |

Her dildeki örnekte bu dönüşümü yapan bir `normalizePhone` yardımcı fonksiyonu bulunur.

## Tarih / saat

SMS ve WhatsApp **farklı tarih biçimleri** bekler.

| API | Alan | Biçim | Örnek |
|---|---|---|---|
| SMS 1toN / NtoN | `send_time` | `YYYY-MM-DD HH:mm:ss`, **Türkiye saati** | `2026-12-17 13:15:00` |
| WhatsApp | `send_date` | RFC 3339, **saat dilimi zorunlu** | `2026-12-17T13:15:00+03:00` |

### SMS `send_time` hakkında
- Gönderdiğiniz saat **her zaman Türkiye saati (UTC+3)** olarak yorumlanır. Sonuna saat dilimi
  ekleseniz bile (`Z`, `+00:00` gibi) dikkate alınmaz.
- Boş bırakılırsa mesaj **hemen** gönderilir.
- Geçmiş bir saat ya da 1 dakikadan daha yakın bir saat verilirse mesaj **2 dakika sonraya**
  planlanır. Hata dönmez.
- Okunamayan bir tarih verilirse de hata dönmez, mesaj hemen gönderilir. Tarihi bu yüzden
  her zaman yukarıdaki biçimde gönderin.
- OTP ucunda `send_time` yoktur, OTP her zaman hemen gönderilir.

### WhatsApp `send_date` hakkında
- Saat dilimi eksikse (`2026-12-17 13:15:00` gibi) istek **reddedilir**.
  `/bulk/wp/nton` bu durumda `invalid send_date format` döner.
- Boş bırakılırsa hemen gönderilir.

## Mesaj karakter tipi (SMS `message_type`)

| Değer | Ne zaman? |
|---|---|
| `normal` | Türkçe karakter içermeyen mesajlar |
| `turkce` | `ç ğ ı ö ş ü` gibi Türkçe karakter içeren mesajlar |
| `unicode` | Emoji veya diğer alfabeler. Bir SMS'e en az karakter bu tipte sığar. |

Bir mesajın kaç kredi tuttuğu bu tipe ve mesajın uzunluğuna göre sunucuda hesaplanır.
Gönderimden sonra dönen yanıttaki `amount` alanı harcanan krediyi gösterir.
`add_cancel_link: true` gönderilirse mesaja ret linki eklenir ve mesaj uzar.

## Mesaj içerik tipi (SMS `message_content_type`)

| Değer | Anlamı |
|---|---|
| `bilgi` (varsayılan) | Bilgilendirme: OTP, sipariş, kargo, randevu |
| `ticari` | Kampanya, duyuru, reklam. Numaralar gönderimden önce İYS'de sorgulanır, izni olmayanlar gönderime otomatik olarak dahil edilmez. Hiçbirinin izni yoksa `gönderilecek numara bulunamadı` döner ve kredi harcanmaz. Hesapta İYS tanımı yoksa `ticari mesaj gönderimi için iys tanımlamanız bulunmamaktadır` döner. |

## Ret linki (`add_cancel_link`)

`true` gönderilirse mesajın sonuna bir ret linki eklenir. Linke tıklayan numara engellenir ve sonraki
gönderimlerinize dahil edilmez. Bu özellik için hesabınızda **aktif bir ret linki paketi** olmalıdır,
yoksa istek `cancel link aktif değil` hatasıyla döner. OTP mesajlarında ret linki kullanmayın.
