"""03b - Toplu duyuru / kampanya (WhatsApp, görsel veya PDF ekli)

İki adımlıdır:
  1) POST /bulk/preview/wp  (multipart/form-data) -> numaraları kontrol eder, krediyi hesaplar, bir "id" döner
  2) POST /bulk/wp          (JSON: { id })        -> gönderimi başlatır
Önizleme 120 saniye geçerlidir; ikinci adımı bu süre içinde çağırın.

Çalıştırma: python 03b_whatsapp_campaign_with_file.py [dosya-yolu]
"""
import sys
from pathlib import Path

from vatansms_client import env, normalize_phone, print_json, run, wp_request


def main() -> None:
    file_path = sys.argv[1] if len(sys.argv) > 1 else None  # isteğe bağlı: ./kampanya.jpg veya ./katalog.pdf

    data = {
        "reg_id": env("VATANSMS_REG_ID"),
        "message": "Yeni sezon kataloğumuz yayında! Detaylar ekte.",
        # Numaralar virgülle ayrılır ve MUTLAKA "+" ile başlamalıdır, yoksa geçersiz sayılır.
        "numbers": ",".join(normalize_phone(p) for p in [env("TEST_PHONE")]),
        "campaign_name": "Yeni sezon kataloğu",
        "now": "true",
        "send_speed": "1",
        # İleri tarih için: "now": "false", "send_date": "2026-12-20T10:00:00+03:00"
    }
    files = {}
    if file_path:
        files["bulk_wp_file"] = (Path(file_path).name, open(file_path, "rb"))
    # Numaraları Excel ile yüklemek için: files["bulk_wp_excel_numbers"] = ("numaralar.xlsx", open(..., "rb"))

    # requests, files verilmezse gövdeyi multipart değil form-urlencoded gönderir; bu uç her ikisini de kabul eder.
    preview = wp_request("POST", "/bulk/preview/wp", data=data, files=files or None)["data"]
    print(f"\nÖnizleme: geçerli {preview['count_valid_numbers']}, geçersiz {preview['count_invalid_numbers']}, "
          f"kara listede {preview['count_blacklisted_numbers']}, harcanacak kredi {preview['total_wp_credit']}, "
          f"gönderim sonrası kalan {preview['wp_credit_after_send']}")
    if preview["count_invalid_numbers"]:
        print("Geçersiz numaralar:", preview["top10_invalid_numbers"])

    if preview["count_valid_numbers"] == 0:
        print("Gönderilecek geçerli numara yok, gönderim yapılmadı.")
        return

    sent = wp_request("POST", "/bulk/wp", json={"id": preview["id"]})
    print_json("Gönderim yanıtı", sent)
    print(f"\nreport_id: {sent['data']['report_id']}")


if __name__ == "__main__":
    run(main)
