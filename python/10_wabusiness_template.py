"""10 - WhatsApp Business: onaylı şablonla gönderim ve kampanya raporu (resmi WhatsApp API'si)

  POST /api/v1/wabusiness/template/send          -> şablonla kampanya oluşturur (her alıcıya kendi değişkenleri)
  GET  /api/v1/wabusiness/campaigns/:id/reports  -> alıcı bazında gönderim durumu

Önemli (ayrıntılar: docs/whatsapp-business.md):
 - business_device_id: Panel > WhatsApp Business > Numaralarım sayfasındaki "Phone Number ID" (metin).
 - template_id: onaylı (APPROVED) şablonun Meta kimliği.
 - Şablon değişkenleri (params.body) şablondaki sırayla verilir: {{1}}, {{2}} ...
 - Gönderim hızı için requests_per_minute veya complete_in_seconds zorunludur.
 - Kara listedeki numaralar atlanır ve yanıtta "warnings" olarak döner.

Çalıştırma: python 10_wabusiness_template.py
"""
import time

from vatansms_client import env, print_json, run, wa_number, wp_request

REPORT_STATUS = {1: "Bekliyor", 2: "Gönderildi", 3: "Başarısız", 4: "İletildi", 5: "Okundu", 6: "Kuyrukta"}


def main() -> None:
    # Örnek şablon gövdesi: "Merhaba {{1}}, {{2}} numaralı siparişiniz kargoya verildi."
    recipients = [{"phone": env("TEST_PHONE"), "name": "Ayşe", "order_no": "SP-10023"}]

    res = wp_request("POST", "/api/v1/wabusiness/template/send", json={
        "business_device_id": env("VATANSMS_WABA_PHONE_NUMBER_ID"),
        "template_id": env("VATANSMS_WABA_TEMPLATE_ID"),
        "campaign_name": "Kargo bildirimi",
        "requests_per_minute": 60,
        # "send_date": "2026-12-20T10:00:00+03:00",  # ileri tarihli gönderim
        # Görsel başlıklı şablonlarda: "image_url": "https://.../urun.jpg"
        "recipients": [
            {
                "to": wa_number(r["phone"]),  # 905551234567
                "params": {"body": [{"value": r["name"]}, {"value": r["order_no"]}]},  # {{1}}, {{2}}
            }
            for r in recipients
        ],
    })

    print_json("Yanıt", res)
    campaign_id = res["data"]["campaign_id"]
    for w in res.get("warnings") or []:
        print(f"Atlandı: {w['to']} ({w['message']})")

    # Kampanya kuyruğa alınır; birkaç saniye sonra alıcı bazındaki durumu sorgula.
    # Kesin sonuçlar (iletildi/okundu/başarısız) için webhook kullanın: senaryo 15.
    time.sleep(10)
    reports = wp_request("GET", f"/api/v1/wabusiness/campaigns/{campaign_id}/reports", params={"count": 50})
    print(f"\nKampanya {campaign_id} raporu:")
    for r in reports["data"].get("reports") or []:
        error = f" ({r['error']})" if r.get("error") else ""
        print(f"  {r['to']}: {REPORT_STATUS.get(r['status'], r['status'])}{error}")


if __name__ == "__main__":
    run(main)
