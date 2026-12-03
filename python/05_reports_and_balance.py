"""05 - Raporlama ve bakiye takibi

  1) Bakiye: SMS kredisi (POST /api/v1/user/information) ve WhatsApp kredisi (GET /user/detail)
  2) SMS: son 7 günün gönderimleri (POST /api/v1/report/between) ve bir gönderimin
     numara bazında sonucu (POST /api/v1/report/detail)
  3) WhatsApp: son gönderimler (GET /reports/multi) ve bir gönderimin numara bazında sonucu (GET /reports)

Durum kodları ve hangi kimliğin hangi uçla sorgulanacağı: docs/status-codes.md
SMS rapor uçları yalnızca ana hesabın API anahtarıyla çalışır.

Çalıştırma: python 05_reports_and_balance.py [sms-id] [whatsapp-report-id]
  sms-id             : SMS gönderim yanıtındaki "id" (ör. 14528263)
  whatsapp-report-id : WhatsApp gönderim yanıtındaki "reportId" / "report_id"
Verilmezse son gönderimler kullanılır.
"""
import sys
from datetime import datetime, timedelta, timezone

from vatansms_client import run, sms_post, wp_request

WP_STATES = {1: "Başarılı", 2: "Başarısız", 3: "WhatsApp kullanmıyor", 4: "Beklemede", 5: "Duraklatıldı"}


def utc(dt: datetime) -> str:
    """report/between start_date / end_date UTC olarak yorumlanır ("YYYY-MM-DD HH:mm:ss").
    Yanıttaki tarihler ise Türkiye saatiyle döner."""
    return dt.astimezone(timezone.utc).strftime("%Y-%m-%d %H:%M:%S")


def main() -> None:
    sms_id_arg = sys.argv[1] if len(sys.argv) > 1 else None
    wp_report_id_arg = sys.argv[2] if len(sys.argv) > 2 else None

    # 1) Bakiye
    info = sms_post("/api/v1/user/information", {})
    detail = wp_request("GET", "/user/detail")  # hesap bilgileri de döner; yalnızca kredileri kullanıyoruz
    print(f"SMS kredisi: {info['data'].get('credit')}   WhatsApp kredisi: {detail['data']['wp_credit']}")

    # 2) SMS raporları
    now = datetime.now(timezone.utc)
    between = sms_post("/api/v1/report/between", {
        "start_date": utc(now - timedelta(days=7)),
        "end_date": utc(now),
    })
    sms_list = between.get("data") or []  # gönderim yoksa null döner
    print(f"\nSon 7 günde {len(sms_list)} SMS gönderimi:")
    for s in sms_list[:5]:
        print(f"  id {s['id']} | {s['created_at']} | {s['count']} numara, {s['success']} başarılı, "
              f"{s['fail']} başarısız | {s['sender']}")

    sms_id = sms_id_arg or (sms_list[0]["id"] if sms_list else None)
    if sms_id:
        sms_detail = sms_post("/api/v1/report/detail", {"report_id": int(sms_id)})
        print(f"\nSMS {sms_id} numara bazında sonuç:")
        for r in sms_detail.get("data") or []:
            print(f"  {r['phone']}: {r['status_description'] or 'Sonuç bekleniyor'}")

    # 3) WhatsApp raporları
    multi = wp_request("GET", "/reports/multi", params={"source": 1, "page": 1, "count": 5})
    wp_list = multi.get("wp") or []
    print(f"\nSon WhatsApp gönderimleri (toplam {multi.get('wpTotalCount')}):")
    for w in wp_list:
        status = "tamamlandı" if w["state"] == 1 else WP_STATES.get(w["state"], w["state"])
        print(f"  {w['report_id']} | {w['campaign_name']} | {w['total_count']} numara, {w['success']} başarılı, "
              f"{w['fail']} başarısız | {status}")

    wp_report_id = wp_report_id_arg or (wp_list[0]["report_id"] if wp_list else None)
    if wp_report_id:
        wp_detail = wp_request("GET", "/reports",
                               params={"source": 1, "report_id": wp_report_id, "page": 1, "count": 100})
        print(f"\nWhatsApp {wp_report_id} numara bazında sonuç:")
        for r in wp_detail.get("wp") or []:
            read = " (okundu)" if r.get("is_read") else ""
            print(f"  +{r['country_code']}{r['phone']}: {WP_STATES.get(r['state'], r['state'])}{read}")


if __name__ == "__main__":
    run(main)
