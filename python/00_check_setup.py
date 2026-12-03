"""00 - Kurulum kontrolü

API anahtarınızın çalıştığını doğrular. .env dosyasına yazmanız gereken
SMS başlığını (VATANSMS_SENDER) ve WhatsApp cihazının reg_id değerini (VATANSMS_REG_ID) listeler.

Çalıştırma: python 00_check_setup.py
"""
from vatansms_client import env, run, sms_post, wp_request


def main() -> None:
    env("VATANSMS_API_KEY")

    # SMS başlıkları: POST /api/v1/senders  (api_key gövdede)
    senders = sms_post("/api/v1/senders", {}).get("data") or []  # kayıt yoksa data: null döner
    print("\nSMS başlıklarınız (VATANSMS_SENDER):")
    if not senders:
        print("  - Tanımlı başlık yok. Panelden başlık başvurusu yapın.")
    for s in senders:
        print(f"  - {s['sender']}")

    # WhatsApp cihazları: GET /wp/device  (X-Api-Key header)
    devices = wp_request("GET", "/wp/device").get("data") or []
    print("\nWhatsApp cihazlarınız (VATANSMS_REG_ID):")
    if not devices:
        print("  - Bağlı cihaz yok. Panelden WhatsApp numaranızı bağlayın.")
    for d in devices:
        status = f"bağlantı kopmuş ({d['logout_date']})" if d.get("logout_date") else "bağlı"
        print(f"  - reg_id: {d['registration_id']}  numara: {d['device_number']}  durum: {status}")

    print("\nKurulum tamam: API anahtarınız çalışıyor.")


if __name__ == "__main__":
    run(main)
