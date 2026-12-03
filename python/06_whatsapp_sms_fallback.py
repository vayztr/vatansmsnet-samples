"""06 - WhatsApp → SMS yedekli gönderim

  1) POST /bulk/wp/nton                 -> mesajları WhatsApp ile gönderir (her mesaja bir reportId)
  2) GET  /reports?source=1&report_id=  -> her mesajın durumunu kesinleşene kadar sorgular
  3) POST /api/v1/NtoN                  -> WhatsApp'a ulaşmayan numaralara aynı mesajı SMS ile gönderir

WhatsApp durumları (docs/status-codes.md):
  1 Başarılı | 2 Başarısız | 3 Numara WhatsApp kullanmıyor | 4 Beklemede | 5 Duraklatıldı
2 ve 3 durumundaki mesajların WhatsApp kredisi otomatik iade edilir; bu örnek onları SMS ile tekrar gönderir.

Gerçek uygulamada reportId'leri veritabanınıza kaydedip sorgulamayı arka plandaki bir işte (cron/queue) yapın;
bu örnek anlaşılır olması için tek seferde bekler.

Çalıştırma: python 06_whatsapp_sms_fallback.py
"""
import time

from vatansms_client import env, normalize_phone, print_json, run, sms_post, wp_request

POLL_INTERVAL_SECONDS = 15     # sorgulama aralığı
MAX_WAIT_SECONDS = 10 * 60     # en fazla bekleme süresi
FINAL_STATES = {1, 2, 3}
FALLBACK_STATES = {2, 3}


def main() -> None:
    # Gönderilecek mesajlar (örnek veri)
    messages = [
        {"phone": env("TEST_PHONE"), "text": "Randevunuz yarın saat 15:00'te. İptal için bizi arayın."},
    ]

    # 1) WhatsApp ile gönder
    sent = wp_request("POST", "/bulk/wp/nton", json={"messages": [
        {"reg_id": env("VATANSMS_REG_ID"), "target": normalize_phone(m["phone"]), "message": m["text"]}
        for m in messages
    ]})

    # reportId -> mesaj eşlemesi (yanıt, gönderilen sırayla her mesaj için bir rapor döner)
    pending = {r["reportId"]: {**messages[i], "state": 4} for i, r in enumerate(sent["reports"])}
    print(f"{len(pending)} WhatsApp mesajı gönderildi, sonuçlar bekleniyor...")

    # 2) Durumları kesinleşene kadar sorgula
    results = {}
    deadline = time.monotonic() + MAX_WAIT_SECONDS
    while pending and time.monotonic() < deadline:
        time.sleep(POLL_INTERVAL_SECONDS)
        for report_id, msg in list(pending.items()):
            res = wp_request("GET", "/reports", params={"source": 1, "report_id": report_id})
            rows = res.get("wp") or []
            state = rows[0]["state"] if rows else 4
            if state in FINAL_STATES:
                results[report_id] = {**msg, "state": state}
                del pending[report_id]
                print(f"  {normalize_phone(msg['phone'])}: durum {state}")

    # Süre dolduğunda hâlâ bekleyen mesajlar için SMS gönderilmez: WhatsApp mesajı daha sonra
    # iletilirse kişiye aynı mesaj iki kez ulaşır. Bunları bir sonraki kontrolde tekrar sorgulayın.
    for msg in pending.values():
        print(f"  {normalize_phone(msg['phone'])}: hâlâ beklemede")

    # 3) WhatsApp'a ulaşamayanlara SMS gönder
    fallback = [m for m in results.values() if m["state"] in FALLBACK_STATES]
    if not fallback:
        print("\nSMS ile tekrar gönderilecek numara yok.")
        return

    sms = sms_post("/api/v1/NtoN", {
        "sender": env("VATANSMS_SENDER"),
        "message_type": "turkce",
        "message_content_type": "bilgi",
        "phones": [{"phone": normalize_phone(m["phone"]), "message": m["text"]} for m in fallback],
    })
    print_json(f"\n{len(fallback)} numaraya SMS gönderildi", sms)


if __name__ == "__main__":
    run(main)
