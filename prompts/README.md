# Yapay zekâ asistanları için hazır istemler

Bu klasördeki istemler, VatanSMS.Net entegrasyonunu ChatGPT, Gemini, Cursor, Copilot gibi
yapay zekâ kod asistanlarına **doğru şekilde** yaptırmanız için hazırlandı.

## Nasıl kullanılır?

1. Asistana önce [`llms-full.txt`](../llms-full.txt) dosyasını verin: dosyayı ekleyin ya da içeriğini yapıştırın.
   Bu dosya API'nin doğrulanmış referansıdır; asistanın uç veya alan adı uydurmasını engeller.
   Dosya İngilizcedir, çünkü yapay zekâ modelleri İngilizce talimatları en tutarlı şekilde uygular.
   Projeniz ve istemleriniz Türkçe olsa bile bu dosyayı kullanmanızı öneririz. Türkçe sürüm: [`llms-full.tr.txt`](../llms-full.tr.txt).
2. Ardından aşağıdaki istemlerden birini kopyalayın, `[köşeli parantez]` içindeki yerleri kendi projenize göre doldurun.

Cursor / Copilot gibi projenizin içinde çalışan bir asistan kullanıyorsanız `llms-full.txt`
dosyasını projenize kopyalayıp istemde dosya adını belirtmeniz yeterlidir.

| İstem | Ne için? |
|---|---|
| [otp-integration.md](otp-integration.md) | Üyelik, giriş (2FA), şifre sıfırlama için SMS doğrulama kodu |
| [notifications.md](notifications.md) | Sipariş, kargo, randevu bildirimleri (WhatsApp / SMS, ileri tarihli, iptal) |
| [whatsapp-inbox.md](whatsapp-inbox.md) | Gelen WhatsApp mesajlarını kendi CRM / destek ekranınızda göstermek ve yanıtlamak |
| [delivery-reports.md](delivery-reports.md) | Teslim raporlarını kendi sisteminize işlemek ve WhatsApp → SMS yedekli gönderim |
| [review-integration.md](review-integration.md) | Mevcut VatanSMS entegrasyonunuzu hatalara karşı gözden geçirtmek |

İstemlerin İngilizce sürümleri: [`prompts/en/`](en/)

> Asistanın yazdığı kodu canlıya almadan önce kendi test numaranızla deneyin.
> API anahtarınızı istemlere yazmayın; asistan kodu ortam değişkeninden okuyacak şekilde yazmalıdır.
