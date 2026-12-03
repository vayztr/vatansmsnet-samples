"""02a - Sipariş / kargo bildirimi (WhatsApp, kişiye özel mesaj)

Her alıcıya farklı içerik gönderir: POST /bulk/wp/nton
Önizleme adımı yoktur, istek kabul edildiği anda gönderim başlar.

Çalıştırma: python 02a_whatsapp_order_notification.py
"""
from vatansms_client import env, normalize_phone, print_json, run, wp_request


def main() -> None:
    reg_id = env("VATANSMS_REG_ID")

    # Kendi sisteminizden gelen siparişler (örnek veri)
    orders = [
        {"phone": env("TEST_PHONE"), "name": "Ayşe", "order_no": "SP-10023",
         "cargo": "Yurtiçi Kargo", "tracking": "7300123456"},
    ]

    response = wp_request("POST", "/bulk/wp/nton", json={
        # "send_date": "2026-12-17T13:15:00+03:00",  # ileri tarihli gönderim için (saat dilimi zorunlu)
        "messages": [
            {
                "reg_id": reg_id,
                "target": normalize_phone(o["phone"]),  # +905551234567
                "message": (
                    f"Merhaba {o['name']}, {o['order_no']} numaralı siparişiniz kargoya verildi.\n"
                    f"Kargo: {o['cargo']}\nTakip no: {o['tracking']}"
                ),
            }
            for o in orders
        ],
    })

    print_json("Yanıt", response)
    # Her mesaj için ayrı bir reportId döner. Teslimat durumunu sorgulamak için saklayın.
    for r in response.get("reports") or []:
        print(f"{r['phone']} -> reportId: {r['reportId']}")


if __name__ == "__main__":
    run(main)
