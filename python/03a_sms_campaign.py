"""03a - Toplu duyuru / kampanya (SMS, herkese aynı mesaj, ret linkli)

POST /api/v1/1toN

Ticari içerikli (kampanya, reklam) mesajlarda:
 - message_content_type: "ticari" gönderin. İYS izni olmayan numaralar gönderime otomatik olarak dahil edilmez.
   Listedeki numaraların hiçbirinin izni yoksa "gönderilecek numara bulunamadı" hatası döner ve kredi harcanmaz.
 - add_cancel_link: True ile mesaja ret linki eklenir. Linke tıklayan numara engellenir
   ve sonraki gönderimlerinize dahil edilmez.
   Ret linki için hesabınızda aktif "ret linki" paketi olmalıdır; yoksa "cancel link aktif değil" hatası döner.

Çalıştırma: python 03a_sms_campaign.py
"""
from vatansms_client import env, normalize_phone, print_json, run, sms_post

ADD_CANCEL_LINK = True  # hesabınızda ret linki paketi yoksa False yapın


def main() -> None:
    # Kendi listenizden gelen numaralar. Aynı istekte çok sayıda numara gönderebilirsiniz.
    recipients = [env("TEST_PHONE")]

    response = sms_post("/api/v1/1toN", {
        "sender": env("VATANSMS_SENDER"),
        "message_type": "turkce",
        "message_content_type": "ticari",
        "message": "Hafta sonuna özel tüm ürünlerde %20 indirim! Kod: HAFTASONU20",
        "phones": [normalize_phone(p) for p in recipients],
        "add_cancel_link": ADD_CANCEL_LINK,
        # "send_time": "2026-12-20 10:00:00",  # ileri tarihli gönderim (Türkiye saati)
    })

    print_json("Yanıt", response)
    print(f"\nGeçerli numara: {response.get('numberCount')}, harcanan kredi: {response.get('amount')}, "
          f"kalan kredi: {response.get('quantity')}")


if __name__ == "__main__":
    run(main)
