# Laravel örneği

VatanSMS.Net API'sini bir Laravel 12 uygulamasına eklemenin önerilen yolu. Projede şunlar var:

| Dosya | Ne işe yarar? |
|---|---|
| [`config/vatansms.php`](config/vatansms.php) | API anahtarı, başlık, `reg_id` ve OTP ayarları (`.env` dosyasından okunur) |
| [`app/Services/VatanSms/VatanSmsClient.php`](app/Services/VatanSms/VatanSmsClient.php) | API istemcisi: gönderim, iptal, raporlar (`smsReport`, `smsReportSummary`, `whatsAppReport`), bakiye (`smsCredit`, `whatsAppCredit`), kara liste. SMS ve WhatsApp kimlik doğrulama farkını kendi içinde çözer. |
| [`app/Services/VatanSms/Format.php`](app/Services/VatanSms/Format.php) | Numara ve tarih biçimleri (`+905551234567`, `send_time`, `send_date`) |
| [`app/Services/VatanSms/OtpService.php`](app/Services/VatanSms/OtpService.php) | OTP üretme, gönderme ve doğrulama: hash'li saklama, deneme sınırı, tekrar gönderme bekleme süresi |
| [`app/Http/Controllers/OtpController.php`](app/Http/Controllers/OtpController.php) | `POST /otp/send` ve `POST /otp/verify` uçları |
| [`app/Notifications/Channels/`](app/Notifications/Channels) | Laravel bildirim kanalları: `VatanSmsChannel`, `VatanWhatsAppChannel` |
| [`app/Notifications/OrderShipped.php`](app/Notifications/OrderShipped.php) | Örnek bildirim: sipariş kargoya verildi (WhatsApp veya SMS) |
| [`tests/Feature/VatanSmsTest.php`](tests/Feature/VatanSmsTest.php) | API'ye istek atmadan (`Http::fake`) çalışan testler |

## Kurulum

```bash
cd laravel
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate          # users tablosuna phone sütunu eklenir
```

`.env` dosyasında `VATANSMS_API_KEY` değerini doldurun, sonra kurulumu kontrol edin:

```bash
php artisan vatansms:check   # başlıklarınızı ve WhatsApp reg_id değerlerinizi listeler
```

Listelenen başlığı `VATANSMS_SENDER`, `reg_id` değerini `VATANSMS_REG_ID` olarak `.env` dosyasına yazın.

## Deneme

```bash
php artisan vatansms:otp 05551234567              # OTP gönderir, gelen kodu sorup doğrular
php artisan vatansms:order 05551234567            # sipariş bildirimini WhatsApp ile gönderir
php artisan vatansms:order 05551234567 --sms      # ... SMS ile gönderir

php artisan serve
curl -X POST localhost:8000/otp/send   -H 'Accept: application/json' -d phone=05551234567
curl -X POST localhost:8000/otp/verify -H 'Accept: application/json' -d phone=05551234567 -d code=123456

php artisan test                                  # API'ye istek atmaz, kredi harcamaz
```

## Kendi projenize taşıma

1. `config/vatansms.php` ve `app/Services/VatanSms/` klasörünü kopyalayın.
2. `AppServiceProvider::register()` içindeki `VatanSmsClient` kaydını ekleyin.
3. Bildirim göndermek için `app/Notifications/Channels/` klasörünü kopyalayın. Modelinize
   `routeNotificationForVatanSms()` / `routeNotificationForVatanWhatsApp()` metotlarını ekleyin
   (örnek: [`app/Models/User.php`](app/Models/User.php)).

```php
$user->notify(new OrderShipped('SP-10023', 'Yurtiçi Kargo', '7300123456'));          // WhatsApp
$user->notify(new OrderShipped('SP-10023', 'Yurtiçi Kargo', '7300123456', 'sms'));   // SMS
```

Raporlar, bakiye ve kara liste:

```php
$client = app(\App\Services\VatanSms\VatanSmsClient::class);

$client->smsReport($smsId);                 // numara bazında SMS sonucu (status_description)
$client->whatsAppReport($reportId);         // numara bazında WhatsApp sonucu (state: 1..5)
$client->smsCredit(); $client->whatsAppCredit();
$client->addToBlacklist('05551234567');     // ülke kodu otomatik eklenir

// Alt kullanıcı (bayi / şube). Kredi limitleri ana hesaptan düşülür; senders = ana hesabın başlık id'leri.
$id = $client->createSubUser([
    'name' => 'Kadıköy', 'surname' => 'Şubesi', 'username' => 'kadikoy_sube', 'password' => '...',
    'phone' => '05551234567', 'email' => 'kadikoy@firma.com', 'sms_credit_limit' => 1000, 'senders' => [16428],
]);
$client->deleteSubUser($id);                // kalan kredi ana hesaba iade edilir
```

Durum kodları: [docs/status-codes.md](../docs/status-codes.md) · Alt kullanıcı kuralları: [docs/subusers.md](../docs/subusers.md)

`OrderShipped` bildirimi `ShouldQueue` olduğu için kuyrukta gönderilir. Kuyruğu çalıştırmayı unutmayın:
`php artisan queue:work`.

Biçimler, hata mesajları ve sık yapılan hatalar için ana dizindeki [README](../README.md) ve
[docs/](../docs) klasörüne bakın.
