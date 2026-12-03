"""02b - Randevu hatırlatma (SMS, ileri tarihli) ve iptal

1) Randevudan 1 saat önce gidecek kişiye özel SMS'i planlar: POST /api/v1/NtoN
2) Randevu iptal edilirse planlanmış SMS'i iptal eder: POST /api/v1/cancel/future-sms
   İptal edilen gönderimin kredisi hesabınıza iade edilir.

Çalıştırma: python 02b_sms_appointment_reminder.py
"""
from datetime import datetime, timedelta, timezone

from vatansms_client import env, normalize_phone, print_json, run, sms_post, sms_send_time


def main() -> None:
    # Örnek: yarın aynı saatteki randevu için 1 saat önce hatırlatma
    appointment = datetime.now(timezone.utc) + timedelta(days=1)
    reminder_at = appointment - timedelta(hours=1)

    scheduled = sms_post("/api/v1/NtoN", {
        "sender": env("VATANSMS_SENDER"),
        "message_type": "turkce",
        "message_content_type": "bilgi",
        "send_time": sms_send_time(reminder_at),  # "YYYY-MM-DD HH:mm:ss", Türkiye saati
        "phones": [
            {
                "phone": normalize_phone(env("TEST_PHONE")),
                "message": f"Sayın Ayşe Hanım, {sms_send_time(appointment)[:16]} randevunuzu hatırlatırız.",
            },
        ],
    })

    print_json("Planlama yanıtı", scheduled)
    # Bu id'yi randevu kaydınızla birlikte saklayın; iptal için gerekir.
    sms_id = scheduled["id"]

    # --- Randevu iptal edildiğinde ---
    cancelled = sms_post("/api/v1/cancel/future-sms", {"id": sms_id})
    print_json("İptal yanıtı", cancelled)
    # Not: Gönderim zamanı geçmiş bir SMS iptal edilemez ("cannot cancel past campaigns").


if __name__ == "__main__":
    run(main)
